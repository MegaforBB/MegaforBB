<?php

/** Yönetim süpürmesi: system_settings (i18n). */
return [
    'admin.system_settings.debug_title' => 'Debug Modu',
    'admin.system_settings.debug_desc' => 'APP_DEBUG durumu ve son hata log satırları',
    'admin.system_settings.social_header' => 'Üst alan (header)',
    'admin.system_settings.social_footer' => 'Alt alan (footer)',
    'admin.system_settings.social_sidebar' => 'Kenar çubuğu',
    'admin.system_settings.menu_url_ph' => 'URL veya https://...',
    'admin.system_settings.menu_url_ph_members' => 'members veya https://...',
    'admin.system_settings.local_dir_title' => 'Yerel yükleme dizini',
    'admin.system_settings.local_dir_desc' => 'Depolama türü <strong>Yerel disk</strong> iken avatar, kapak ve ek dosyalar bu dizine yazılır. URL her zaman <code>/uploads/...</code> kalır; sadece sunucudaki fiziksel konum değişir. <strong>AWS S3 veya R2</strong> seçiliyse yüklemeler buluta gider, bu ayar kullanılmaz.',
    'admin.system_settings.local_dir_label' => 'Yükleme kök dizini (proje içinde)',
    'admin.system_settings.local_dir_uploads' => 'uploads (proje kökünde)',
    'admin.system_settings.local_dir_hint' => 'Varsayılan: <code>uploads</code>. İçeriği tek yerde toplamak için <code>Content/storage/uploads</code> seçebilirsiniz.',
    'admin.system_settings.sync_note' => 'Yükleme kök dizinini değiştirdikten sonra <strong>önce Kaydet</strong>\'e basın. Ardından eski dizindeki tüm dosyaları mevcut dizine taşımak ve veritabanı referanslarını güncellemek için:',
    'admin.system_settings.sync_btn' => 'Yüklemeleri mevcut dizine senkronize et',
    'admin.system_settings.debug_card_title' => 'Debug modu (APP_DEBUG)',
    'admin.system_settings.debug_intro' => 'Debug modunu aşağıdaki anahtarla panelden açıp kapatabilirsiniz. Değer veritabanında saklanır ve <code>.env</code> içindeki <code>APP_DEBUG</code> değerini geçersiz kılar.',
    'admin.system_settings.debug_on_label' => 'Debug modu açık',
    'admin.system_settings.debug_effective' => 'Etkin değer:',
    'admin.system_settings.debug_off_msg' => '<strong>Debug kapalı:</strong> Sunucu hataları (exception, PHP error) kullanıcıya ekranda gösterilmez; yalnızca log dosyasına yazılır. Tüm hatalar <code>Content/storage/logs/megaforbb-YYYY-MM-DD.log</code> dosyasında tutulur. Geliştirme sırasında sorun tespiti için yukarıdan debug modunu açabilirsiniz; canlı ortamda güvenlik için kapalı bırakın.',
    'admin.system_settings.debug_on_msg' => '<strong>Debug açık:</strong> Yakalanan hatalar hem log dosyasına yazılır hem de tarayıcıda (Whoops sayfası veya PHP uyarıları) gösterilir. Canlı sunucuda güvenlik için debug modunu kapatmanız önerilir.',
    'admin.system_settings.recent_log_lines' => 'Son hata log satırları',
];
