<?php

declare(strict_types=1);

/**
 * İdea Panosu (Idelist) çekirdekten çıktı, Inc/Plugin/Idelist eklentisi oldu. Tablolar/veri AYNEN kalır (eski migrasyonlar değişmedi).
 * Mevcut forumda idea içeriği yoksa (idea/yorum/oy/kategori yok) veya modül ayarlarda kapatılmışsa eklenti KAPALI işaretlenir;
 * içerik varsa AÇIK kalır (disabled_plugins listesine dokunulmaz). Eklentiyi asla otomatik açmaz (tekrar çalıştırılabilir).
 */
return [
    'up' => function (\PDO $pdo) {
        $has = static function (string $table) use ($pdo): bool {
            return $pdo->query('SHOW TABLES LIKE ' . $pdo->quote($table))->fetchColumn() !== false;
        };
        $used = false;
        foreach (['ideas', 'idea_comments', 'idea_votes', 'idea_categories'] as $t) {
            if ($has($t) && (int) $pdo->query("SELECT COUNT(*) FROM `$t`")->fetchColumn() > 0) {
                $used = true;
                break;
            }
        }
        if ($used && $has('idelist_settings')) {
            $v = $pdo->query("SELECT `value` FROM idelist_settings WHERE `key` = 'module_enabled'")->fetchColumn();
            if ($v === '0') {
                $used = false;
            }
        }
        if ($used) {
            return;
        }
        $raw = (string) \App\Models\Setting::getValue('disabled_plugins', '');
        $list = $raw !== '' && is_array(json_decode($raw, true)) ? json_decode($raw, true) : [];
        if (!in_array('Idelist', $list, true)) {
            $list[] = 'Idelist';
            \App\Models\Setting::setValue('disabled_plugins', json_encode(array_values($list), JSON_UNESCAPED_UNICODE), 'forum');
        }
    },
];
