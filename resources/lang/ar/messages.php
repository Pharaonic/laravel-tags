<?php

declare(strict_types=1);

return [

    'invalid_setting' => 'يجب أن يكون الإعداد [:setting] من النوع :expected.',
    'invalid_name' => 'يجب أن يحتوي اسم الوسم على حرف مرئي واحد على الأقل.',
    'name_too_long' => 'يمكن أن يصل اسم الوسم إلى :max حرفًا.',
    'invalid_type' => 'يجب أن يكون نوع الوسم null أو نصًا غير فارغ حتى :max حرفًا غير "*"؛ أُعطي [:type].',
    'invalid_locale' => 'اللغة [:locale] ليست رمز لغة صالحًا حتى 16 حرفًا.',
    'name_taken' => 'الاسم [:name] يخص بالفعل الوسم [:tag] من هذا النوع.',
    'concurrent_change' => 'تغيّرت الوسوم أثناء تنفيذ هذه العملية. حاول مرة أخرى.',
    'policy_auto_create' => 'الوسوم [:names] غير موجودة، وسياسة الوسوم لا تنشئ وسومًا.',
    'integer_key' => 'مفتاح الوسم [:key] ليس عددًا صحيحًا. مرّر الوسوم ذات المفاتيح الأخرى كنماذج Tag.',
    'invalid_tag' => 'يجب أن يكون الوسم اسمًا أو نموذج Tag أو مفتاحًا عدديًا؛ أُعطي :type.',
    'names_only' => 'يمكن تمرير أسماء الوسوم فقط هنا.',
    'models_or_keys' => 'يمكن تمرير نماذج Tag والمفاتيح العددية فقط هنا.',
    'type_mismatch' => 'الوسم [:tag] ليس من النوع [:type].',
    'unsaved_taggable' => 'النموذج [:model] غير محفوظ: احفظه قبل تغيير وسومه.',
    'type_too_long' => 'نوع التعدد (morph type) لـ [:model] أطول من :max حرفًا. سجّل اسمًا مستعارًا أقصر باستخدام Relation::morphMap().',
    'key_mismatch' => 'مفتاح [:model] لا يناسب نوع مفاتيح جدول الوسوم [:type] (pharaonic.tags.key_type).',
    'key_too_long' => 'مفتاح [:model] أطول من :max حرفًا.',
    'invalid_metadata' => 'يجب أن تكون بيانات الوسم الوصفية مصفوفة يمكن ترميزها بصيغة JSON.',
    'merge_self' => 'لا يمكن دمج الوسم في نفسه.',
    'merge_type' => 'يمكن دمج الوسوم من النوع نفسه فقط.',
    'immutable_scope' => 'لا يمكن تغيير نوع الوسم المحفوظ.',
    'invalid_model_class' => 'الصنف [:class] ليس نموذج Eloquent.',
    'invalid_taggable' => 'يمكن إعطاء الوسوم لنماذج Eloquent فقط؛ أُعطي :type.',
    'table_exists' => 'الجدول [:table] موجود بالفعل، لذلك لا تستطيع pharaonic/laravel-tags إنشاءه. اضبط pharaonic.tags.tables على أسماء أخرى، أو أعد تسمية الجدول الموجود.',

    'command_dry_run' => 'تشغيل تجريبي: لن يتغير شيء. أعد التشغيل مع --apply للتطبيق.',
    'prune_unknown_type' => 'تم تخطي وسوم [:type]: ليس صنف نموذج ولا اسمًا مستعارًا للتعدد.',
    'prune_other_connection' => 'تم تخطي وسوم [:type]: جدوله على اتصال آخر.',
    'prune_orphans_found' => 'سيُحذف :count ربطًا لنماذج [:type] غير موجودة.',
    'prune_orphans_deleted' => 'حُذف :count ربطًا لنماذج [:type] غير موجودة.',
    'prune_unused_found' => 'سيُحذف :count وسمًا غير مستخدم.',
    'prune_unused_deleted' => 'حُذف :count وسمًا غير مستخدم.',

    'unexpected_type' => 'كان المتوقع :expected، لكن وصل :actual.',
];
