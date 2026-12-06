<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Tests\Feature;

use Pharaonic\Laravel\Tags\Models\Tag;
use Pharaonic\Laravel\Tags\Models\TagName;
use Pharaonic\Laravel\Tags\Tests\Fixtures\Post;
use Pharaonic\Laravel\Tags\Tests\Fixtures\TranslatedTag;
use Pharaonic\Laravel\Tags\Tests\TestCase;

class TranslationTest extends TestCase
{
    protected function configure($config): void
    {
        $config->set('pharaonic.tags.models.tag', TranslatedTag::class);
        $config->set('app.locale', 'en');
        $config->set('app.fallback_locale', 'en');
    }

    public function test_every_translation_resolves_to_the_tag(): void
    {
        $tag = new TranslatedTag;
        $tag->setTranslation('name', 'en', 'Programming');
        $tag->setTranslation('name', 'ar', 'برمجة');
        $tag->save();

        $this->assertSame('Programming', $tag->getAttributes()['name']);
        $this->assertTrue($tag->is(Tag::findByName('programming')));
        $this->assertTrue($tag->is(Tag::findByName('برمجة')));
        $this->assertSame(['ar', 'en'], TagName::query()->where('tag_id', $tag->getKey())->orderBy('locale')->pluck('locale')->all());
    }

    public function test_new_tags_are_created_in_the_current_locale(): void
    {
        app()->setLocale('ar');
        $post = Post::create();

        $tag = $post->attachTag('برمجة');

        $this->assertInstanceOf(TranslatedTag::class, $tag);
        $this->assertSame('برمجة', $tag->getTranslation('name', 'ar'));
        $this->assertSame('برمجة', $tag->getAttributes()['name']);
    }

    public function test_changing_a_translation_updates_the_names(): void
    {
        $tag = new TranslatedTag;
        $tag->setTranslation('name', 'en', 'Programming');
        $tag->setTranslation('name', 'ar', 'برمجة');
        $tag->save();

        $tag = TranslatedTag::query()->findOrFail($tag->getKey());
        $tag->setTranslation('name', 'ar', 'البرمجة');
        $tag->save();

        $this->assertNull(Tag::findByName('برمجة'));
        $this->assertTrue($tag->is(Tag::findByName('البرمجة')));
        $this->assertTrue($tag->is(Tag::findByName('programming')));
    }

    public function test_a_translation_cannot_take_another_tags_name(): void
    {
        Tag::findOrCreate('Code');
        $tag = new TranslatedTag;
        $tag->setTranslation('name', 'en', 'Programming');
        $tag->setTranslation('name', 'fr', 'code');

        $this->expectException(\Pharaonic\Laravel\Tags\Exceptions\TagConflictException::class);

        $tag->save();
    }

    public function test_search_in_a_locale(): void
    {
        $tag = new TranslatedTag;
        $tag->setTranslation('name', 'en', 'Programming');
        $tag->setTranslation('name', 'ar', 'برمجة');
        $tag->save();
        $tag->addAlias('coding');

        $this->assertCount(1, Tag::query()->search('برم', Tag::ANY_TYPE, 'ar')->get());
        $this->assertCount(0, Tag::query()->search('برم', Tag::ANY_TYPE, 'en')->get());
        $this->assertCount(1, Tag::query()->search('cod', Tag::ANY_TYPE, 'en')->get());
    }

    public function test_merging_a_translated_tag_removes_its_translations(): void
    {
        $source = new TranslatedTag;
        $source->setTranslation('name', 'en', 'Coding');
        $source->setTranslation('name', 'ar', 'ترميز');
        $source->save();
        $target = TranslatedTag::query()->create(['name' => 'Programming']);

        $source->mergeInto($target, true);

        $this->assertSame(0, \Illuminate\Support\Facades\DB::table('translated_tag_translations')->where('tag_id', $source->getKey())->count());
        $this->assertTrue($target->is(Tag::findByName('ترميز')));
        $this->assertTrue($target->is(Tag::findByName('coding')));
    }
}
