<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Database connection
    |--------------------------------------------------------------------------
    |
    | The connection of the tags, tag names and taggables tables. Null uses
    | the application's default connection. A custom model that sets its own
    | $connection keeps it.
    |
    */

    'connection' => null,

    /*
    |--------------------------------------------------------------------------
    | Models
    |--------------------------------------------------------------------------
    |
    | The models the package reads, writes and returns. Each must be the
    | package model or a subclass of it.
    |
    */

    'models' => [
        'tag' => \Pharaonic\Laravel\Tags\Models\Tag::class,
        'tag_name' => \Pharaonic\Laravel\Tags\Models\TagName::class,
        'taggable' => \Pharaonic\Laravel\Tags\Models\Taggable::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Tables
    |--------------------------------------------------------------------------
    |
    | The package migration creates the tables with these names. Changing a
    | name after the migration ran does not rename the existing table.
    |
    */

    'tables' => [
        'tags' => 'tags',
        'tag_names' => 'tag_names',
        'taggables' => 'taggables',
    ],

    /*
    |--------------------------------------------------------------------------
    | Key types
    |--------------------------------------------------------------------------
    |
    | "tag_key_type" is the primary key of the tags table: integer, uuid or
    | ulid. "key_type" is the key of the tagged models, as the taggables table
    | stores it: integer, uuid, ulid or string (up to 64 characters, for models
    | with different key types). Both are read by the migration: choose them
    | before it runs.
    |
    */

    'tag_key_type' => 'integer',

    'key_type' => 'integer',

    /*
    |--------------------------------------------------------------------------
    | Events
    |--------------------------------------------------------------------------
    |
    | Dispatch the package events. Inside a database transaction they are
    | dispatched once the outermost transaction commits, and never when it
    | rolls back. Tag::withoutTagEvents() turns them off for one callback.
    |
    */

    'events' => true,

    /*
    |--------------------------------------------------------------------------
    | Name normalizer
    |--------------------------------------------------------------------------
    |
    | The class that turns a tag name into its identity, so "Laravel",
    | "laravel" and " LARAVEL " are one tag. It implements
    | Pharaonic\Laravel\Tags\Contracts\TagNormalizer. Changing it after tags
    | exist does not rewrite the stored identities.
    |
    */

    'normalizer' => \Pharaonic\Laravel\Tags\Support\TagNameNormalizer::class,

    /*
    |--------------------------------------------------------------------------
    | Slugs
    |--------------------------------------------------------------------------
    |
    | Laravel Sluggable options for the "slug" column of tags: any of
    | separator, on_update, max_length, ascii_only and ascii_lang. Unset
    | options use the pharaonic.sluggable configuration.
    |
    */

    'slug' => [
        'on_update' => false,
    ],

    /*
    |--------------------------------------------------------------------------
    | Policy
    |--------------------------------------------------------------------------
    |
    | auto_create: create a tag for an unknown name, or refuse the name.
    | A model can override it with its own autoCreatesTags() method.
    |
    */

    'policy' => [
        'auto_create' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Clean up on delete
    |--------------------------------------------------------------------------
    |
    | Detach the tags of a tagged model when it is deleted. A soft delete
    | keeps them unless cleanup_on_soft_delete is on, so a restored model
    | keeps its tags. A force delete, or the delete of a model without
    | SoftDeletes, removes them unless cleanup_on_force_delete is off.
    |
    */

    'cleanup_on_soft_delete' => false,

    'cleanup_on_force_delete' => true,

];
