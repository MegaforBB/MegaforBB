<?php

/** Yönetim süpürmesi: system_settings (i18n). */
return [
    'admin.system_settings.debug_title' => 'Debug Mode',
    'admin.system_settings.debug_desc' => 'APP_DEBUG status and the latest error log lines',
    'admin.system_settings.social_header' => 'Header',
    'admin.system_settings.social_footer' => 'Footer',
    'admin.system_settings.social_sidebar' => 'Sidebar',
    'admin.system_settings.menu_url_ph' => 'URL or https://...',
    'admin.system_settings.menu_url_ph_members' => 'members or https://...',
    'admin.system_settings.local_dir_title' => 'Local upload directory',
    'admin.system_settings.local_dir_desc' => 'When the storage type is <strong>Local disk</strong>, avatars, covers and attachments are written to this directory. The URL always stays <code>/uploads/...</code>; only the physical location on the server changes. If <strong>AWS S3 or R2</strong> is selected, uploads go to the cloud and this setting is not used.',
    'admin.system_settings.local_dir_label' => 'Upload root directory (inside the project)',
    'admin.system_settings.local_dir_uploads' => 'uploads (in the project root)',
    'admin.system_settings.local_dir_hint' => 'Default: <code>uploads</code>. Choose <code>Content/storage/uploads</code> to keep all content in one place.',
    'admin.system_settings.sync_note' => 'After changing the upload root directory, <strong>press Save first</strong>. Then, to move all files from the old directory to the current one and update the database references:',
    'admin.system_settings.sync_btn' => 'Sync uploads to the current directory',
    'admin.system_settings.debug_card_title' => 'Debug mode (APP_DEBUG)',
    'admin.system_settings.debug_intro' => 'You can turn debug mode on or off from the panel with the switch below. The value is stored in the database and overrides <code>APP_DEBUG</code> in <code>.env</code>.',
    'admin.system_settings.debug_on_label' => 'Debug mode is on',
    'admin.system_settings.debug_effective' => 'Effective value:',
    'admin.system_settings.debug_off_msg' => '<strong>Debug off:</strong> Server errors (exceptions, PHP errors) are not shown on screen to users; they are only written to the log file. All errors are kept in <code>Content/storage/logs/megaforbb-YYYY-MM-DD.log</code>. You can turn debug mode on above to diagnose problems during development; keep it off on production for security.',
    'admin.system_settings.debug_on_msg' => '<strong>Debug on:</strong> Caught errors are written to the log file and also shown in the browser (Whoops page or PHP warnings). Turning debug mode off on a live server is recommended for security.',
    'admin.system_settings.recent_log_lines' => 'Latest error log lines',
];
