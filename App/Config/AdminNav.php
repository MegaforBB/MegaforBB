<?php

declare(strict_types=1);

namespace App\Config;

/**
 * Yönetim paneli menüsünün TEK kaynağı (XenForo tarzı: 8 üst sekme + sol kenar çubuğu).
 *
 * Çıktı: [ ['id','icon','label','url','match'[],'children'=>[ ['heading'=>..] | ['separator'=>true] | ['id','icon','label','url','match'[],'perm'?,'shortcut'?] ]], ... ]
 * Eklentiler eski 'admin.menu' filtresiyle (grup id'sine göre children[]'e ekleyerek) çalışmaya devam eder: bkz. withPlugins().
 */
final class AdminNav
{
    /** Eski grup id'si -> yeni sekme (eklenti uyumluluk shim'i). Bilinmeyen id = addons. */
    private const LEGACY_MAP = [
        'dashboard' => 'addons', 'forum' => 'addons', 'security' => 'comms', 'performance' => 'setup',
        'portal' => 'content', 'communication' => 'comms', 'settings' => 'setup',
    ];

    /** Seçenek grubu id => [ikon, eşleşen yollar (ADMIN_PATH'siz)]. AdminOptions varken oradan türetilir. */
    private const OPTION_FALLBACK = [
        'basic' => ['ti-home-cog', ['/settings/general']],
        'registration' => ['ti-user-cog', ['/user-settings']],
        'profile' => ['ti-id-badge', ['/user-settings?tab=postbit']],
        'messages' => ['ti-message-cog', ['/topic-post-settings']],
        'notifications' => ['ti-bell', ['/communication-settings']],
        'email' => ['ti-mail-cog', ['/settings/mail']],
        'seo' => ['ti-search', ['/settings/seo']],
        'pwa' => ['ti-device-mobile', ['/pwa-settings']],
        'storage' => ['ti-cloud-upload', ['/settings/storage']],
        'performance' => ['ti-rocket', ['/performance']],
        'spam' => ['ti-robot', ['/spam-zombie', '/stop-forum-spam', '/censorship']],
        'security' => ['ti-shield-lock', ['/security', '/security/twofa']],
        'advanced' => ['ti-bug', ['/settings/debug']],
    ];

    /** @return list<array<string,mixed>> */
    public static function tabs(string $adminPath): array
    {
        $p = '/' . $adminPath;
        $i = static fn (string $id, string $icon, string $label, string $path, array $extra = []): array => [
            'id' => $id, 'icon' => $icon, 'label' => lang($label), 'url' => core_url($adminPath . $path),
            'match' => [$p . $path], 'perm' => null,
        ] + $extra;
        // Seçenekler kısayolu: kendi aktif durumu yok.
        $s = static fn (string $id, string $icon, string $label, string $path): array => [
            'id' => 'sc.' . $id, 'icon' => $icon, 'label' => lang($label), 'url' => core_url($adminPath . $path),
            'match' => [], 'perm' => null, 'shortcut' => true,
        ];
        $h = static fn (string $key): array => ['heading' => lang('admin.nav.head.' . $key)];
        $sep = ['separator' => true];

        $options = [];
        foreach (self::optionGroups($adminPath) as $g) {
            $options[] = $g;
        }

        $tab = static fn (string $id, string $icon, array $children, ?string $url = null, array $match = []): array => [
            'id' => $id, 'icon' => $icon, 'label' => lang('admin.nav.tab.' . $id),
            'url' => $url ?? '', 'match' => $match, 'children' => $children,
        ];

        $tabs = [
            $tab('home', 'ti-dashboard', [], core_url($adminPath)),
            $tab('setup', 'ti-settings', array_merge(
                [$h('options')], $options,
                [$h('language'), $i('languages', 'ti-language', 'admin.menu.languages', '/languages')],
                [$h('navigation'), $i('menus', 'ti-menu-2', 'admin.menu.menus', '/settings/menu')]
            ), core_url($adminPath . '/options'), [$p . '/options']),
            $tab('content', 'ti-file-text', [
                $h('forums'),
                $i('forums', 'ti-folders', 'admin.nav.item.forums', '/forums'),
                $i('prefixes', 'ti-tag', 'admin.menu.prefixes', '/prefixes'),
                $i('tags', 'ti-tags', 'admin.menu.tags', '/tags'),
                $h('topics'),
                $i('topic_settings', 'ti-list-details', 'admin.menu.topic_settings', '/topic-settings'),
                $i('trash', 'ti-trash', 'admin.menu.trash', '/trash'),
                $h('pages'),
                $i('pages', 'ti-file-text', 'admin.menu.pages', '/pages'),
                $i('announcements', 'ti-speakerphone', 'admin.menu.announcements_short', '/announcements'),
                $i('ads', 'ti-ad-2', 'admin.menu.ads_short', '/ads'),
                $i('articles_admin', 'ti-news', 'admin.menu.articles', '/articles-admin'),
                $i('documentation', 'ti-book-2', 'admin.menu.documentation', '/documentation-settings'),
                $h('homepage'),
                $i('portal', 'ti-news', 'admin.menu.portal_articles', '/portal-settings'),
                $i('son_olaylar', 'ti-layout-list', 'admin.menu.son_olaylar', '/son-olaylar'),
                $i('hero', 'ti-layout-dashboard', 'admin.menu.hero_card', '/hero'),
                $h('editor'),
                $i('editor_options', 'ti-text-wrap', 'admin.menu.editor_options', '/editor-options'),
                $i('style_props', 'ti-palette', 'admin.menu.style_props', '/themes/properties'),
                $i('smileys', 'ti-mood-smile', 'admin.menu.smileys', '/smileys'),
                $h('resources'),
                $i('rss', 'ti-rss', 'admin.menu.rss_feeds', '/rss-feeds'),
            ]),
            $tab('users', 'ti-users', [
                $h('members'),
                $i('users', 'ti-user', 'admin.menu.user_list', '/users'),
                $i('invitations', 'ti-user-plus', 'admin.menu.invitations', '/invitations'),
                $i('custom_fields', 'ti-forms', 'admin.menu.custom_fields', '/custom-fields'),
                $h('groups'),
                $i('roles', 'ti-users-group', 'admin.menu.roles_groups', '/roles'),
                $i('group_permissions', 'ti-lock-access', 'admin.menu.group_permissions', '/group-permissions'),
                $i('permissions', 'ti-key', 'admin.nav.item.permissions', '/permissions'),
                $h('punishments'),
                $i('bans', 'ti-ban', 'admin.menu.bans', '/policies/bans'),
                $i('warnings', 'ti-alert-triangle', 'admin.menu.warnings', '/policies/warnings'),
                $h('incentive'),
                $i('reputations', 'ti-star', 'admin.menu.reputation', '/reputations'),
                $i('rewards', 'ti-award', 'admin.menu.rewards', '/rewards'),
            ]),
            $tab('comms', 'ti-mail', [
                $h('communication'),
                $i('contact', 'ti-mail-opened', 'admin.menu.incoming_messages', '/contact'),
                $i('send_mail', 'ti-send', 'admin.menu.send_mail', '/communication/send'),
                $i('bulk_mail', 'ti-mail-forward', 'admin.menu.bulk_mail', '/communication/bulk-mail'),
                $i('bulk_message', 'ti-users', 'admin.menu.bulk_message', '/communication/bulk'),
                $i('message_templates', 'ti-file-text', 'admin.menu.message_templates', '/communication/message-templates'),
                $i('mail_templates', 'ti-template', 'admin.menu.mail_templates', '/communication/mail-templates'),
                $h('moderation'),
                $s('censorship', 'ti-filter', 'admin.menu.censorship', '/censorship'),
                $s('spam_zombie', 'ti-robot', 'admin.menu.spam_zombie', '/spam-zombie'),
                $s('stop_forum_spam', 'ti-shield-check', 'admin.menu.stop_forum_spam', '/stop-forum-spam'),
                $s('security', 'ti-shield-cog', 'admin.menu.security_rules', '/security'),
                $s('twofa', 'ti-key', 'admin.menu.twofa', '/security/twofa'),
            ]),
            $tab('appearance', 'ti-color-swatch', [
                $h('styles'),
                $i('themes', 'ti-color-swatch', 'admin.menu.theme_management', '/themes'),
                $i('theme_settings', 'ti-adjustments', 'admin.nav.item.theme_settings', '/themes/settings'),
                $h('layout'),
                $i('widgets', 'ti-layout-sidebar', 'admin.menu.widget_management', '/widgets'),
            ]),
            $tab('tools', 'ti-tool', [
                $h('system'),
                $i('update', 'ti-cloud-download', 'admin.menu.system_update', '/update'),
                $i('file_verification', 'ti-file-check', 'admin.menu.file_verification', '/file-verification'),
                $i('backup', 'ti-database-export', 'admin.menu.backup', '/backup'),
                $i('rebuild', 'ti-refresh', 'admin.menu.rebuild', '/rebuild'),
                $i('cronjobs', 'ti-clock-play', 'admin.menu.cronjobs', '/cronjobs'),
                $h('logs'),
                $i('error_log', 'ti-file-text', 'admin.menu.error_log', '/error-log'),
                $i('security_log', 'ti-file-alert', 'admin.menu.security_log', '/security/log'),
                $i('analytics', 'ti-activity', 'admin.menu.live_traffic', '/analytics'),
                $h('data'), // eklentiler (Import, Reset) buraya eklenir; boş kalırsa budanır
            ]),
            $tab('addons', 'ti-puzzle', [
                $i('plugins', 'ti-puzzle', 'admin.menu.plugins', '/plugins'),
            ]),
        ];

        // Sekme URL'si boşsa ilk gerçek (kısayol olmayan) öğeye gider.
        foreach ($tabs as &$t) {
            if ($t['url'] === '') {
                foreach ($t['children'] as $c) {
                    if (isset($c['url']) && empty($c['shortcut'])) {
                        $t['url'] = $c['url'];
                        break;
                    }
                }
            }
        }
        unset($t);

        return $tabs;
    }

    /**
     * Kurulum > Seçenekler öğeleri. AdminOptions varsa ondan türetilir, yoksa statik 13 satırlık yedek.
     * ponytail: yedek, AdminOptions (WP-B) inince silinecek.
     *
     * @return list<array<string,mixed>>
     */
    private static function optionGroups(string $adminPath): array
    {
        $out = [];
        $groups = null;
        if (class_exists(AdminOptions::class)) {
            try {
                $groups = AdminOptions::groups();
            } catch (\Throwable) {
                $groups = null;
            }
        }
        if (is_array($groups) && $groups !== []) {
            foreach ($groups as $k => $g) {
                $id = is_string($k) ? $k : (string) ($g['id'] ?? '');
                $match = ['/' . $adminPath . '/options/' . $id];
                foreach (($g['tabs'] ?? []) as $t) {
                    foreach ((array) ($t['match'] ?? $t[3] ?? []) as $m) {
                        $match[] = self::full((string) $m, $adminPath);
                    }
                }
                $out[] = self::optItem($adminPath, $id, (string) ($g['icon'] ?? 'ti-settings'), lang((string) ($g['label_key'] ?? 'admin.nav.opt.' . $id)), $match);
            }
            return $out;
        }
        foreach (self::OPTION_FALLBACK as $id => [$icon, $paths]) {
            $match = ['/' . $adminPath . '/options/' . $id];
            foreach ($paths as $m) {
                $match[] = '/' . $adminPath . $m;
            }
            $out[] = self::optItem($adminPath, $id, $icon, lang('admin.nav.opt.' . $id), $match);
        }
        return $out;
    }

    private static function optItem(string $adminPath, string $id, string $icon, string $label, array $match): array
    {
        return ['id' => 'opt.' . $id, 'icon' => $icon, 'label' => $label, 'url' => core_url($adminPath . '/options/' . $id), 'match' => $match, 'perm' => null];
    }

    /** '/settings/x' | '/admin/settings/x' | 'settings/x' -> '/admin/settings/x' */
    public static function full(string $m, string $adminPath): string
    {
        $m = '/' . ltrim($m, '/');
        $p = '/' . $adminPath;
        return ($m === $p || str_starts_with($m, $p . '/') || str_starts_with($m, $p . '?')) ? $m : $p . $m;
    }

    /** Eski 'admin.menu' filtresi + shim; sekme dizisini döndürür. $filter: fn(array $groups): array (null = eklenti yok). */
    public static function withPlugins(array $tabs, ?callable $filter): array
    {
        if ($filter === null) {
            return $tabs;
        }
        $ids = array_column($tabs, 'id');
        $input = $tabs;
        foreach (array_keys(self::LEGACY_MAP) as $legacy) {
            if (!in_array($legacy, $ids, true)) {
                $input[] = ['id' => $legacy, 'hidden' => true, 'children' => []];
            }
        }
        $result = $filter($input);
        if (!is_array($result)) {
            return $tabs;
        }

        $byId = [];
        foreach ($tabs as $t) {
            $byId[$t['id']] = $t;
        }
        $moved = []; // hedef sekme id => eklenecek öğeler
        foreach ($result as $g) {
            $id = (string) ($g['id'] ?? '');
            if (isset($byId[$id])) {
                $byId[$id]['children'] = $g['children'] ?? $byId[$id]['children'];
                continue;
            }
            $kids = array_values(array_filter((array) ($g['children'] ?? []), 'is_array'));
            if ($kids === []) {
                continue;
            }
            $target = self::LEGACY_MAP[$id] ?? 'addons';
            if (empty($g['hidden']) && !isset(self::LEGACY_MAP[$id]) && !empty($g['label'])) {
                array_unshift($kids, ['heading' => (string) $g['label']]); // bilinmeyen grup: başlıkla addons'a
            }
            $moved[$target] = array_merge($moved[$target] ?? [], $kids);
        }
        foreach ($moved as $target => $kids) {
            $byId[$target]['children'] = array_merge($byId[$target]['children'], $kids);
        }

        $out = [];
        foreach ($tabs as $t) {
            $out[] = $byId[$t['id']];
        }
        return $out;
    }

    public static function visible(array $item, $user): bool
    {
        $perm = $item['perm'] ?? null;
        // ponytail: v1 tüm perm=null (yalnız is_staff, kapıyı controller tutar); rol modeli kararlaştırılınca doldurulur.
        return $perm === null || (is_object($user) && method_exists($user, 'can') && (bool) $user->can($perm));
    }

    /** Görünürlük süzmesi + eklenti öğelerini normalleştirme + boş başlık/ayraç budama. */
    public static function prepare(array $tabs, $user, string $adminPath): array
    {
        foreach ($tabs as &$t) {
            $kids = [];
            foreach ($t['children'] as $c) {
                if (isset($c['url'])) {
                    $c['match'] = array_map(static fn ($m) => self::full((string) $m, $adminPath), (array) ($c['match'] ?? []));
                    if (!self::visible($c, $user)) {
                        continue;
                    }
                }
                $kids[] = $c;
            }
            // budama: ardışık/uç başlık-ayraç
            $clean = [];
            foreach ($kids as $n => $c) {
                if (isset($c['heading']) || isset($c['separator'])) {
                    $next = $kids[$n + 1] ?? null;
                    if ($next === null || isset($next['heading']) || isset($next['separator'])) {
                        continue;
                    }
                    if ($clean === [] && isset($c['separator'])) {
                        continue;
                    }
                }
                $clean[] = $c;
            }
            $t['children'] = $clean;
        }
        unset($t);
        return $tabs;
    }

    /**
     * Aktif öğe: yol sınırlı, en uzun eşleşme; sorgulu match ("?tab=x") daha özgül sayılır. Kısayollar sayılmaz.
     *
     * @return array{tab:string,item:?array,heading:string}
     */
    public static function resolve(array $tabs, string $requestUri, string $adminPath): array
    {
        $path = (string) parse_url($requestUri, PHP_URL_PATH);
        parse_str((string) parse_url($requestUri, PHP_URL_QUERY), $query);
        $at = strpos($path . '/', '/' . $adminPath . '/');
        $path = $at === false ? $path : substr($path, $at);
        $path = rtrim($path, '/') ?: '/';

        $score = static function (string $m) use ($path, $query): int {
            $mp = (string) parse_url($m, PHP_URL_PATH);
            parse_str((string) parse_url($m, PHP_URL_QUERY), $mq);
            if (!($path === $mp || str_starts_with($path, rtrim($mp, '/') . '/'))) {
                return 0;
            }
            foreach ($mq as $k => $v) {
                if (($query[$k] ?? null) !== $v) {
                    return 0;
                }
            }
            return strlen($mp) + ($mq ? 1000 : 0);
        };

        $best = ['tab' => 'home', 'item' => null, 'heading' => ''];
        $bestScore = 0;
        foreach ($tabs as $t) {
            foreach ((array) ($t['match'] ?? []) as $m) { // sekmenin kendi eşleşmesi (örn. /options hub)
                $sc = $score((string) $m);
                if ($sc > $bestScore) {
                    $bestScore = $sc;
                    $best = ['tab' => $t['id'], 'item' => null, 'heading' => ''];
                }
            }
            $heading = '';
            foreach ($t['children'] as $c) {
                if (isset($c['heading'])) {
                    $heading = (string) $c['heading'];
                    continue;
                }
                if (isset($c['separator']) || !empty($c['shortcut'])) {
                    continue;
                }
                foreach ((array) ($c['match'] ?? []) as $m) {
                    $sc = $score((string) $m);
                    if ($sc > $bestScore) {
                        $bestScore = $sc;
                        $best = ['tab' => $t['id'], 'item' => $c, 'heading' => $heading];
                    }
                }
            }
        }
        return $best;
    }

    /** @return list<array{label:string,url?:string}> */
    public static function breadcrumb(array $tabs, array $active): array
    {
        foreach ($tabs as $t) {
            if ($t['id'] !== $active['tab']) {
                continue;
            }
            $crumbs = [['label' => $t['label'], 'url' => $t['url']]];
            if ($active['item'] !== null) {
                if ($active['heading'] !== '') {
                    $crumbs[] = ['label' => $active['heading']];
                }
                $crumbs[] = ['label' => $active['item']['label'], 'url' => $active['item']['url']];
            }
            return $crumbs;
        }
        return [];
    }
}
