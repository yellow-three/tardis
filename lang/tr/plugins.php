<?php

return [
    'plugin_manager' => 'Eklenti yöneticisi',
    'no_plugins_installed' => 'Kurulu eklenti yok',
    'plugin' => 'Eklenti',
    'type' => 'Tür',
    'status' => 'Durum',
    'actions' => 'İşlemler',
    'enabled' => 'Etkin',
    'disabled' => 'Devre dışı',
    'required' => 'Gerekli',
    'disable' => 'Devre dışı bırak',
    'enable' => 'Etkinleştir',
    'cannot_disable' => 'Bu eklenti paneli korur ve devre dışı bırakılamaz.',
    'install_via' => 'Eklentileri şununla kurun:',
    'summary' => ':registered eklenti kayıtlı · :enabled etkin',
    'dependencies' => 'Bağımlılıklar',
    'dependency_enabled' => 'Kurulu ve etkin',
    'dependency_disabled' => 'Kurulu ama devre dışı',
    'dependency_missing' => 'Kurulu değil',
    'types' => [
        'authentication' => 'Kimlik',
        'authorization' => 'İzin',
        'formfield' => 'Alan',
        'theme' => 'Tema',
        'generic' => 'Genel',
        'unknown' => 'Bilinmeyen',
    ],
    'settings' => 'Ayarlar',
    'labels' => [
        'authentication' => 'Oturumla giriş',
        'authorization' => 'Rol tabanlı erişim',
    ],
    'descriptions' => [
        'authentication' => "Host uygulamanın oturum guard'ı ve kullanıcı modeliyle giriş yapar.",
        'authorization' => 'Tardis tablolarında tutulan roller ve izinler.',
    ],
];
