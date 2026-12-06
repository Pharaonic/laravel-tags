<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Actions;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Pharaonic\Laravel\Tags\Events\TagsAttached;
use Pharaonic\Laravel\Tags\Models\Tag;
use Pharaonic\Laravel\Tags\Support\EventSwitch;
use Pharaonic\Laravel\Tags\Support\ModelResolver;
use Pharaonic\Laravel\Tags\Support\TaggableLinks;
use Pharaonic\Laravel\Tags\Support\TagResolver;
use Pharaonic\Laravel\Tags\Support\TransactionRunner;

/**
 * Attach tags to models: one model through HasTags, many through Tag::bulkAttach().
 *
 * Each chunk of up to 500 models of one class is one transaction: the models'
 * rows are locked, the tags resolved (unknown names created when the policy
 * allows it), the policy checked against the models' tags after the write, and
 * the missing taggings inserted in one statement. A tagging that exists keeps
 * its position; it takes the given metadata when that differs. Chunks commit
 * one after the other: a failure leaves the earlier chunks written.
 *
 * @internal
 */
final class AttachTagsAction
{
    /**
     * @param  list<Model>  $models
     * @param  array<array-key, mixed>|null  $metadata
     * @return array{created: int, tags: list<Tag>}
     */
    public function handle(array $models, mixed $tags, ?string $type, ?array $metadata): array
    {
        $items = TagResolver::parse($tags);
        $encoded = TaggableLinks::encode($metadata);
        $created = 0;
        $resolved = [];

        if ($items === []) {
            return ['created' => 0, 'tags' => []];
        }

        $connection = ModelResolver::taggable()->getConnection();

        foreach (TaggableLinks::group($models) as $group) {
            $autoCreate = TagResolver::autoCreates(current($group) ?: null);

            foreach (array_chunk($group, TaggableLinks::CHUNK, true) as $chunk) {
                /** @var array{0: list<Tag>, 1: array<string, list<Tag>>} $result */
                $result = TransactionRunner::run($connection, function () use ($connection, $chunk, $items, $type, $autoCreate, $metadata, $encoded): array {
                    TaggableLinks::lock($connection, $chunk);

                    $tags = TagResolver::resolveForWrite($items, $type, $autoCreate);

                    return [$tags, $this->write($chunk, $tags, $metadata, $encoded)];
                });

                [$resolved, $attached] = $result;

                foreach ($attached as $key => $new) {
                    $created += count($new);
                    $model = $chunk[$key];

                    $model->unsetRelation('tags');
                    EventSwitch::dispatch($connection, new TagsAttached($model, new Collection($new)));
                }
            }
        }

        return ['created' => $created, 'tags' => $resolved];
    }

    /**
     * Insert the missing taggings and update changed metadata. Returns the
     * tags each model received: [model key => tags].
     *
     * @param  array<string, Model>  $models
     * @param  list<Tag>  $tags
     * @param  array<array-key, mixed>|null  $metadata
     * @return array<string, list<Tag>>
     */
    private function write(array $models, array $tags, ?array $metadata, ?string $encoded): array
    {
        $current = TaggableLinks::current($models);
        $taggable = ModelResolver::taggable();
        $now = $taggable->freshTimestampString();
        $rows = [];
        $attached = [];

        foreach ($models as $key => $model) {
            [$morphType, $morphKey] = TaggableLinks::morph($model);
            $links = $current[$key] ?? [];
            $position = 0;

            foreach ($links as $link) {
                $position = max($position, $link['position']);
            }

            foreach ($tags as $tag) {
                $tagKey = TagResolver::keyString($tag->getKey());
                $link = $links[$tagKey] ?? null;

                if ($link !== null) {
                    if ($metadata !== null && ! TaggableLinks::holds($link['metadata'], $metadata)) {
                        $taggable->newQuery()->toBase()->where('id', $link['id'])->update(['metadata' => $encoded, 'updated_at' => $now]);
                    }

                    continue;
                }

                $rows[] = [
                    'tag_id' => $tag->getKey(),
                    'taggable_type' => $morphType,
                    'taggable_id' => $morphKey,
                    'position' => ++$position,
                    'metadata' => $encoded,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                $attached[$key][] = $tag;
            }
        }

        if ($rows !== []) {
            TaggableLinks::insert($rows);
        }

        return $attached;
    }
}
