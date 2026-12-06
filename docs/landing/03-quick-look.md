---
view: components.packages.quick-look
title: A quick look
subtitle: Tag a post, resolve an alias, and find related posts.
file: app/Http/Controllers/PostController.php
language: php
code: |
  $post->syncTags(['Laravel', 'PHP']);
  $post->attachTag('Laravel 11', 'version');

  Tag::findOrCreate('JavaScript')->addAlias('JS');
  $post->attachTag('js');                       // the JavaScript tag

  $posts = Post::withAllTags(['laravel', 'php'])->latest()->paginate();
  $suggestions = Tag::suggest($request->query('q', ''), 5);
  $related = $post->relatedModels(Tag::ANY_TYPE, true)->limit(4)->get();
---
