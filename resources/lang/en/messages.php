<?php

declare(strict_types=1);

return [

    'invalid_setting' => 'The setting [:setting] must be :expected.',
    'invalid_name' => 'A tag name must contain at least one visible character.',
    'name_too_long' => 'A tag name can have up to :max characters.',
    'invalid_type' => 'A tag type must be null or a non-empty string of up to :max characters other than "*"; [:type] given.',
    'invalid_locale' => 'The locale [:locale] is not a valid locale of up to 16 characters.',
    'name_taken' => 'The name [:name] already belongs to the tag [:tag] of this type.',
    'concurrent_change' => 'The tags changed while this operation ran. Try again.',
    'policy_auto_create' => 'The tags [:names] do not exist, and the tag policy does not create tags.',
    'integer_key' => 'The tag key [:key] is not an integer. Pass tags with other keys as Tag models.',
    'invalid_tag' => 'A tag must be a name, a Tag model or an integer key; :type given.',
    'names_only' => 'Only tag names can be given here.',
    'models_or_keys' => 'Only Tag models and integer keys can be given here.',
    'type_mismatch' => 'The tag [:tag] is not of the type [:type].',
    'unsaved_taggable' => 'The model [:model] is not saved: save it before changing its tags.',
    'type_too_long' => 'The morph type of [:model] is longer than :max characters. Register a shorter alias with Relation::morphMap().',
    'key_mismatch' => 'The key of [:model] does not fit the taggables key type [:type] (pharaonic.tags.key_type).',
    'key_too_long' => 'The key of [:model] is longer than :max characters.',
    'invalid_metadata' => 'Tagging metadata must be an array that can be encoded as JSON.',
    'merge_self' => 'A tag cannot be merged into itself.',
    'merge_type' => 'Only tags of the same type can be merged.',
    'immutable_scope' => 'The type of a saved tag cannot change.',
    'invalid_model_class' => 'The class [:class] is not an Eloquent model.',
    'invalid_taggable' => 'Tags can only be given to Eloquent models; :type given.',
    'table_exists' => 'The table [:table] already exists, so pharaonic/laravel-tags cannot create it. Set pharaonic.tags.tables to other names, or rename the existing table.',

    'command_dry_run' => 'Dry run: nothing is changed. Run again with --apply to apply.',
    'prune_unknown_type' => 'Skipped the taggings of [:type]: it is not a model class or morph alias.',
    'prune_other_connection' => 'Skipped the taggings of [:type]: its table is on another connection.',
    'prune_orphans_found' => ':count taggings of missing [:type] models would be deleted.',
    'prune_orphans_deleted' => 'Deleted :count taggings of missing [:type] models.',
    'prune_unused_found' => ':count unused tags would be deleted.',
    'prune_unused_deleted' => 'Deleted :count unused tags.',

    'unexpected_type' => 'Expected :expected, got :actual.',
];
