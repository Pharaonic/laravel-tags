<?php

declare(strict_types=1);

use Pharaonic\Laravel\Tags\Models\Tag;
use Pharaonic\Laravel\Tags\Models\TagName;
use Pharaonic\Laravel\Tags\Tests\Concerns\UsesTranslatedTags;
use Pharaonic\Laravel\Tags\Tests\Fixtures\Post;
use Pharaonic\Laravel\Tags\Tests\Fixtures\TranslatedTag;

uses(UsesTranslatedTags::class);

test('every translation resolves to the tag', function () {
    $tag = new TranslatedTag;
    $tag->setTranslation('name', 'en', 'Programming');
    $tag->setTranslation('name', 'ar', 'برمجة');
    $tag->save();

    $this->assertSame('Programming', $tag->getAttributes()['name']);
    $this->assertTrue($tag->is(Tag::findByName('programming')));
    $this->assertTrue($tag->is(Tag::findByName('برمجة')));
    $this->assertSame(['ar', 'en'], TagName::query()->where('tag_id', $tag->getKey())->orderBy('locale')->pluck('locale')->all());
});

test('new tags are created in the current locale', function () {
    app()->setLocale('ar');
    $post = Post::create();

    $tag = $post->attachTag('برمجة');

    $this->assertInstanceOf(TranslatedTag::class, $tag);
    $this->assertSame('برمجة', $tag->getTranslation('name', 'ar'));
    $this->assertSame('برمجة', $tag->getAttributes()['name']);
});

test('changing a translation updates the names', function () {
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
});

test('a translation cannot take another tags name', function () {
    Tag::findOrCreate('Code');
    $tag = new TranslatedTag;
    $tag->setTranslation('name', 'en', 'Programming');
    $tag->setTranslation('name', 'fr', 'code');

    $this->expectException(\Pharaonic\Laravel\Tags\Exceptions\TagConflictException::class);

    $tag->save();
});

test('search in a locale', function () {
    $tag = new TranslatedTag;
    $tag->setTranslation('name', 'en', 'Programming');
    $tag->setTranslation('name', 'ar', 'برمجة');
    $tag->save();
    $tag->addAlias('coding');

    $this->assertCount(1, Tag::query()->search('برم', Tag::ANY_TYPE, 'ar')->get());
    $this->assertCount(0, Tag::query()->search('برم', Tag::ANY_TYPE, 'en')->get());
    $this->assertCount(1, Tag::query()->search('cod', Tag::ANY_TYPE, 'en')->get());
});

test('merging a translated tag removes its translations', function () {
    $source = new TranslatedTag;
    $source->setTranslation('name', 'en', 'Coding');
    $source->setTranslation('name', 'ar', 'ترميز');
    $source->save();
    $target = TranslatedTag::query()->create(['name' => 'Programming']);

    $source->mergeInto($target, true);

    $this->assertSame(0, \Illuminate\Support\Facades\DB::table('translated_tag_translations')->where('tag_id', $source->getKey())->count());
    $this->assertTrue($target->is(Tag::findByName('ترميز')));
    $this->assertTrue($target->is(Tag::findByName('coding')));
});
