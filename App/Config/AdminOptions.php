<?php

declare(strict_types=1);

namespace App\Config;

/**
 * Yönetim paneli "Seçenekler" kaydı (XenForo Options benzeri) — tek gerçek kaynak.
 *
 * - groups(): 13 seçenek grubu ve her grubun sekmeleri (mevcut form sayfalarına bağlanır).
 * - settings(): ayar anahtarı => 'grup/sekme' (her anahtarın tek evi). Seçenek dışı sayfalar
 *   (portal, tema, emoji...) için grup = nav bölümü; bkz. otherPages().
 * - meta(): yalnız varsayılandan farklı anahtarlar için ek bilgi: ['also' => [grup,...], 'type' => 'secret'].
 * - groupForPath(): istek yolundan sekme kabuğu (hangi grup/sekme aktif).
 *
 * Metinler Inc\Lang\{tr,en}.d\acp-options.php içindedir:
 *   etiket  admin.opt.{key}        açıklama admin.opt.{key}.desc      anahtar kelime admin.opt.{key}.kw
 *   grup    admin.opt.group.{id}   (.desc)      sekme admin.opt.tab.{group}.{tab}
 *   sayfa   admin.opt.page.{bölüm}.{sayfa}
 * DB şeması/değerleri değişmez; `settings.group` sütunu kullanılmaz.
 */
final class AdminOptions
{
    /** group/tab => anahtar listesi (boşlukla ayrılmış). Sıra = sayfadaki sıra. */
    private const MAP = [
        'basic/general' => 'forum_logo_url forum_favicon_url show_site_title_next_to_logo maintenance_mode home_page_type home_page_custom_url error_404_action error_404_redirect_url enable_timeline timeline_title timeline_description documentation_enabled social_facebook social_instagram social_linkedin social_twitter social_youtube social_show_header social_show_footer social_show_sidebar cron_token composer_binary_path npx_binary_path',
        'registration/registration' => 'registration_require_email_verification registration_requires_approval registration_requires_invite registration_show_first_name registration_show_last_name login_require_email_code profile_comments_enabled',
        'profile/postbit' => 'postbit_advanced_enabled postbit_advanced_template postbit_simple_accent_color postbit_simple_custom_css postbit_simple_custom_field_keys postbit_simple_enabled_fields postbit_simple_layout postbit_top_left_blocks postbit_top_left_items postbit_top_right_blocks postbit_top_right_items postbit_top_stats_position',
        'messages/topics' => 'max_post_length max_topic_title_length max_poll_options max_profile_message_length edit_timeout_minutes post_editor enable_inline_quotes hide_content_from_guests show_signatures_to_guests lightbox_all_images_enabled topic_post_scrubber_enabled posts_per_page topics_per_page antibump_enabled antibump_seconds min_time_between_posts min_time_between_topics',
        'notifications/communication' => 'messages_enabled notifications_enabled notification_toast_enabled',
        'email/mail' => 'mail_driver mail_from_address mail_from_name smtp_host smtp_port smtp_username smtp_password smtp_encryption',
        'seo/seo' => 'seo_site_name seo_description seo_keywords og_title og_description og_image og_type schema_json robots_txt_content sef_url_mode sef_topic_url_mode',
        'pwa/pwa' => 'pwa_enabled pwa_push_enabled pwa_forum_title pwa_forum_short_title pwa_meta_description pwa_theme_color pwa_background_color pwa_icon_192 pwa_icon_512 pwa_icons_maskable pwa_direction pwa_locale',
        'storage/storage' => 'storage_driver storage_local_path storage_aws_s3_bucket storage_aws_s3_key storage_aws_s3_secret storage_aws_s3_region storage_aws_s3_prefix storage_aws_s3_cdn_url storage_r2_bucket storage_r2_key storage_r2_secret storage_r2_endpoint storage_r2_prefix storage_r2_cdn_url',
        'performance/cache' => 'cache_driver cache_key_prefix redis_host redis_port redis_username redis_password',
        'performance/varnish' => 'varnish_enabled varnish_servers varnish_secret',
        'performance/minify' => 'minify_html minify_css minify_js minify_consolidated consolidate_assets cdn_url gzip_enabled',
        'performance/assets' => 'lazy_load_images image_optimize jquery_enabled jquery_cdn_url ajax_enabled',
        'spam/spamzombie' => 'spam_control_enabled spam_min_post_length zombie_control_enabled zombie_inactive_months',
        'spam/sfs' => 'sfs_enabled sfs_check_email sfs_check_ip sfs_check_username sfs_expire_days sfs_min_confidence sfs_min_frequency',
        'spam/censorship' => 'censorship_enabled censorship_word_action censorship_apply_posts censorship_apply_signatures censorship_apply_topic_titles temp_mail_block_enabled blocked_usernames_enabled',
        'security/firewall' => 'security_attack_mode security_enabled security_notification_email_enabled security_global_rate_enabled security_global_rate_per_minute security_global_rate_block_minutes security_headers_enabled security_hsts_enabled security_cooldown_reply security_cooldown_new_topic security_cooldown_edit_post security_cooldown_edit_topic security_cooldown_login security_cooldown_register security_cooldown_send_pm security_cooldown_report security_cooldown_like security_violations_before_block security_violation_window_minutes security_block_duration_minutes security_suspicious_blocks_threshold security_suspicious_block_minutes security_block_message security_tracking_enabled security_log_retention_days analytics_visitor_log_enabled analytics_log_retention_minutes rtbh_enabled rtbh_action rtbh_attack_redirect_url captcha_provider captcha_on_login captcha_on_register captcha_on_contact recaptcha_version recaptcha_site_key recaptcha_secret_key recaptcha_score_threshold turnstile_site_key turnstile_secret_key',
        'advanced/debug' => 'app_debug',
        // --- Seçenek dışı (ayrı sayfa sahipleri; grup = nav bölümü) ---
        'content/portal' => 'portal_card_1 portal_card_2 portal_card_3 portal_latest_articles_count portal_latest_comments_count portal_latest_topics_count article_comments_enabled article_forum_id articles_view_mode members_list_enabled',
        'content/son_olaylar' => 'portal_forum_ids portal_tab_limit portal_tab_max portal_tab_visibility son_olaylar_settings',
        'content/hero' => 'hero_title hero_description hero_visible hero_f1_title hero_f1_desc hero_f1_icon hero_f2_title hero_f2_desc hero_f2_icon hero_f3_title hero_f3_desc hero_f3_icon hero_f4_title hero_f4_desc hero_f4_icon portal_hero_badge portal_hero_title portal_hero_description portal_hero_btn_primary_label portal_hero_btn_primary_url portal_hero_btn_secondary_label portal_hero_btn_secondary_url portal_features_intro portal_cta_title portal_cta_text portal_cta_btn_label portal_cta_btn_url portal_card_view_all_label portal_block_empty_text',
        'content/documentation' => 'documentation_title',
        'content/smiley' => 'smiley_enabled smiley_use_gif smiley_gif_max_size_kb',
        'users/reputation' => 'reputation_enabled',
        'appearance/theme' => 'custom_css custom_js theme_button_radius theme_card_bg_color theme_card_border_color theme_footer_bg_color theme_footer_text_color theme_header_bg_color theme_header_text_color theme_menu_bg_color theme_menu_text_color theme_primary_color active_admin_theme active_frontend_theme',
        'setup/menus' => 'top_menu_items footer_menu_items footer_quick_links',
        'setup/languages' => 'default_locale',
    ];

    /** Başka bir grupta da bulunan ("→ şurada da var") anahtarlar. */
    private const ALSO = [
        'captcha_on_register' => ['registration'],
        'captcha_on_login' => ['registration'],
        'temp_mail_block_enabled' => ['registration'],
        'blocked_usernames_enabled' => ['registration'],
        'sfs_check_email' => ['registration'],
        'sfs_check_ip' => ['registration'],
        'sfs_check_username' => ['registration'],
        'pwa_push_enabled' => ['notifications'],
        'security_notification_email_enabled' => ['email'],
        'seo_site_name' => ['pwa'],
        'seo_description' => ['pwa'],
    ];

    /** Değeri/açıklaması arama dizinine girmeyecek gizli alanlar. */
    private const SECRETS = 'smtp_password storage_aws_s3_key storage_aws_s3_secret storage_r2_key storage_r2_secret redis_password varnish_secret recaptcha_secret_key turnstile_secret_key cron_token';

    /** Seçenek dışı sayfalar: "bölüm/sayfa" => admin-göreli yol. */
    private const OTHER_PAGES = [
        'content/portal' => '/portal-settings',
        'content/son_olaylar' => '/son-olaylar',
        'content/hero' => '/hero',
        'content/documentation' => '/documentation-settings',
        'content/smiley' => '/smileys',
        'users/reputation' => '/reputations',
        'appearance/theme' => '/themes/settings',
        'setup/menus' => '/settings/menu',
        'setup/languages' => '/languages',
    ];

    /**
     * 13 seçenek grubu.
     *
     * @return array<string, array{icon:string,label_key:string,desc_key:string,tabs:list<array{id:string,label_key:string,path:string,match:list<string>}>}>
     *   path = admin-göreli URL (sorgu içerebilir); match = tam yol ya da '/ön/*' (ön ek).
     */
    public static function groups(): array
    {
        $defs = [
            'basic' => ['ti-info-circle', [['general', '/settings/general', ['/settings/general']]]],
            'registration' => ['ti-user-plus', [['registration', '/user-settings?tab=registration', ['/user-settings']]]],
            'profile' => ['ti-id', [['postbit', '/user-settings?tab=postbit', ['/user-settings']]]],
            'messages' => ['ti-message-2', [['topics', '/topic-post-settings', ['/topic-post-settings']]]],
            'notifications' => ['ti-bell', [['communication', '/communication-settings', ['/communication-settings']]]],
            'email' => ['ti-mail', [['mail', '/settings/mail', ['/settings/mail']]]],
            'seo' => ['ti-world-search', [['seo', '/settings/seo', ['/settings/seo']]]],
            'pwa' => ['ti-device-mobile', [['pwa', '/pwa-settings', ['/pwa-settings']]]],
            'storage' => ['ti-cloud-upload', [['storage', '/settings/storage', ['/settings/storage']]]],
            'performance' => ['ti-bolt', [
                ['cache', '/performance/cache', ['/performance', '/performance/cache']],
                ['varnish', '/performance/varnish', ['/performance/varnish']],
                ['minify', '/performance/minify', ['/performance/minify']],
                ['assets', '/performance/assets', ['/performance/assets']],
            ]],
            'spam' => ['ti-shield-x', [
                ['spamzombie', '/spam-zombie', ['/spam-zombie']],
                ['sfs', '/stop-forum-spam', ['/stop-forum-spam']],
                ['censorship', '/censorship', ['/censorship', '/censorship/*']],
            ]],
            'security' => ['ti-lock', [
                ['firewall', '/security', ['/security']],
                ['twofa', '/security/twofa', ['/security/twofa']],
            ]],
            'advanced' => ['ti-adjustments', [['debug', '/settings/debug', ['/settings/debug']]]],
        ];
        $out = [];
        foreach ($defs as $id => [$icon, $tabs]) {
            $t = [];
            foreach ($tabs as [$tid, $path, $match]) {
                $t[] = ['id' => $tid, 'label_key' => "admin.opt.tab.$id.$tid", 'path' => $path, 'match' => $match];
            }
            $out[$id] = [
                'icon' => $icon,
                'label_key' => "admin.opt.group.$id",
                'desc_key' => "admin.opt.group.$id.desc",
                'tabs' => $t,
            ];
        }
        return $out;
    }

    /**
     * anahtar => 'grup/sekme'. Seçenek dışı sayfa sahipleri de dahildir (grup = bölüm).
     *
     * @return array<string, string>
     */
    public static function settings(): array
    {
        static $cache = null;
        if ($cache === null) {
            $cache = [];
            foreach (self::MAP as $loc => $keys) {
                foreach (explode(' ', $keys) as $k) {
                    $cache[$k] = $loc;
                }
            }
        }
        return $cache;
    }

    /**
     * Varsayılandan farklı anahtarlar için ek bilgi.
     *
     * @return array<string, array{also?:list<string>,type?:string}>
     */
    public static function meta(): array
    {
        $m = [];
        foreach (self::ALSO as $k => $g) {
            $m[$k]['also'] = $g;
        }
        foreach (explode(' ', self::SECRETS) as $k) {
            $m[$k]['type'] = 'secret';
        }
        return $m;
    }

    /** Anahtarın bulunduğu sayfanın admin-göreli yolu (sorgu dahil), yoksa null. */
    public static function pagePath(string $key): ?string
    {
        $loc = self::settings()[$key] ?? null;
        if ($loc === null) {
            return null;
        }
        if (isset(self::OTHER_PAGES[$loc])) {
            return self::OTHER_PAGES[$loc];
        }
        [$gid, $tid] = explode('/', $loc, 2);
        foreach (self::groups()[$gid]['tabs'] ?? [] as $tab) {
            if ($tab['id'] === $tid) {
                return $tab['path'];
            }
        }
        return null;
    }

    /**
     * Seçenek dışı sayfalar: "bölüm/sayfa" => ['label_key' => ..., 'path' => ...].
     *
     * @return array<string, array{label_key:string,path:string}>
     */
    public static function otherPages(): array
    {
        $out = [];
        foreach (self::OTHER_PAGES as $loc => $path) {
            $out[$loc] = ['label_key' => 'admin.opt.page.' . str_replace('/', '.', $loc), 'path' => $path];
        }
        return $out;
    }

    /** Gruba ait ayar sayısı (hub kartı). */
    public static function countForGroup(string $groupId): int
    {
        $n = 0;
        foreach (self::settings() as $loc) {
            if (strncmp($loc, $groupId . '/', strlen($groupId) + 1) === 0) {
                $n++;
            }
        }
        return $n;
    }

    /**
     * İstek yolundan Seçenekler kabuğu. Yol; sorgu ve yönetici ön eki içerebilir.
     * Eşleşme yoksa null (kabuk gösterilmez). `/security` ile `/security/log` ayrıdır.
     *
     * @return array{id:string,icon:string,label_key:string,desc_key:string,tab:string,tabs:list<array{id:string,label_key:string,path:string,active:bool}>}|null
     */
    public static function groupForPath(string $path): ?array
    {
        $query = (string) (parse_url($path, PHP_URL_QUERY) ?? '');
        $p = (string) (parse_url($path, PHP_URL_PATH) ?? $path);
        $prefix = '/' . trim((string) (function_exists('env') ? env('ADMIN_PATH', 'admin') : 'admin'), '/');
        if ($p === $prefix || strncmp($p, $prefix . '/', strlen($prefix) + 1) === 0) {
            $p = substr($p, strlen($prefix));
        }
        $p = '/' . trim($p, '/');

        $groups = self::groups();
        $hit = null; // [gid, tid, uzunluk]

        if ($p === '/user-settings') {
            parse_str($query, $q);
            $tab = (string) ($q['tab'] ?? ($_GET['tab'] ?? ''));
            $hit = $tab === 'postbit' ? ['profile', 'postbit', 1] : ['registration', 'registration', 1];
        } else {
            foreach ($groups as $gid => $g) {
                foreach ($g['tabs'] as $tab) {
                    foreach ($tab['match'] as $m) {
                        $prefixMatch = str_ends_with($m, '/*');
                        $base = $prefixMatch ? substr($m, 0, -2) : $m;
                        $ok = $p === $base || ($prefixMatch && strncmp($p, $base . '/', strlen($base) + 1) === 0);
                        if ($ok && ($hit === null || strlen($base) > $hit[2])) {
                            $hit = [$gid, $tab['id'], strlen($base)];
                        }
                    }
                }
            }
        }
        if ($hit === null) {
            return null;
        }
        $g = $groups[$hit[0]];
        $tabs = [];
        foreach ($g['tabs'] as $tab) {
            $tabs[] = ['id' => $tab['id'], 'label_key' => $tab['label_key'], 'path' => $tab['path'], 'active' => $tab['id'] === $hit[1]];
        }
        return [
            'id' => $hit[0],
            'icon' => $g['icon'],
            'label_key' => $g['label_key'],
            'desc_key' => $g['desc_key'],
            'tab' => $hit[1],
            'tabs' => $tabs,
        ];
    }
}
