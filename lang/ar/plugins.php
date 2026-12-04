<?php

return [
    'plugin_manager' => 'مدير الإضافات',
    'no_plugins_installed' => 'لا توجد إضافات مثبتة',
    'plugin' => 'الإضافة',
    'type' => 'النوع',
    'status' => 'الحالة',
    'actions' => 'الإجراءات',
    'enabled' => 'مفعّلة',
    'disabled' => 'معطّلة',
    'required' => 'مطلوبة',
    'disable' => 'تعطيل',
    'enable' => 'تفعيل',
    'cannot_disable' => 'هذه الإضافة تحمي اللوحة ولا يمكن تعطيلها.',
    'install_via' => 'ثبّت الإضافات عبر',
    'summary' => ':registered إضافة مسجلة · :enabled مفعّلة',
    'dependencies' => 'التبعيات',
    'dependency_enabled' => 'مثبتة ومفعّلة',
    'dependency_disabled' => 'مثبتة لكن معطّلة',
    'dependency_missing' => 'غير مثبتة',
    'types' => [
        'authentication' => 'المصادقة',
        'authorization' => 'الصلاحيات',
        'formfield' => 'حقل نموذج',
        'theme' => 'سمة',
        'generic' => 'عامة',
        'unknown' => 'غير معروفة',
    ],
    'settings' => 'الإعدادات',
    'labels' => [
        'authentication' => 'تسجيل الدخول بالجلسة',
        'authorization' => 'وصول قائم على الأدوار',
    ],
    'descriptions' => [
        'authentication' => 'تسجّل الدخول عبر حارس الجلسة في التطبيق المضيف ونموذج المستخدم الخاص به.',
        'authorization' => 'الأدوار والصلاحيات مخزنة في جداول Tardis.',
    ],
];
