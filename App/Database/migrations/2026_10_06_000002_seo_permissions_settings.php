<?php

declare(strict_types=1);

/**
 * SeoPro izinleri + varsayılan ayarlar. Tekrar çalıştırılabilir (INSERT IGNORE / yoksa ekle);
 * yöneticinin değiştirdiği değerlere dokunmaz.
 */
return [
    'up' => function (\PDO $pdo) {
        $g = 'SEO';
        $defs = [
            'seo.manage' => ['SEO eklentisi: tüm ayarlar, sitemap, robots.txt, yönlendirme, içe aktarma.', 0],
            'seo.edit_content' => ['SEO eklentisi: kategori/forum/konu/makale SEO alanlarını düzenleyebilir.', 0],
            'seo.view_audit' => ['SEO eklentisi: denetim ve 404 kayıtlarını görebilir.', 0],
        ];
        $ins = $pdo->prepare('INSERT IGNORE INTO permission_definitions (`key`, `group`, description, default_value) VALUES (?, ?, ?, ?)');
        foreach ($defs as $key => $d) {
            $ins->execute([$key, $g, $d[0], $d[1]]);
        }
        $ids = [];
        foreach ($pdo->query('SELECT id, `key` FROM permission_definitions', \PDO::FETCH_ASSOC) as $r) {
            $ids[$r['key']] = (int) $r['id'];
        }
        $seed = $pdo->prepare('INSERT IGNORE INTO group_permissions (role_id, permission_id, value) VALUES (?, ?, 1)');
        // Yönetici dışındaki staff rolleri yalnız içerik düzenleme + denetim görüntüleme alır (ayar/yönlendirme yalnız yönetici).
        foreach ($pdo->query('SELECT id FROM roles WHERE is_staff = 1')->fetchAll(\PDO::FETCH_COLUMN) as $roleId) {
            foreach (['seo.edit_content', 'seo.view_audit'] as $k) {
                if (isset($ids[$k])) {
                    $seed->execute([(int) $roleId, $ids[$k]]);
                }
            }
        }

        // Varsayılan ayarlar (yalnız yoksa). Başlık şablonları bilerek boş: boşsa çözümleyici yerleşik varsayılanları kullanır.
        $defaults = [
            'seopro.enabled' => '1', 'seopro.safe_mode' => '0', 'seopro.force_index' => '0', 'seopro.title_sep' => ' - ',
            'seopro.default_robots' => 'index,follow,max-image-preview:large,max-snippet:-1',
            'seopro.canonical_strip_params' => 'utm_*,fbclid,gclid,sort,period,sid,return,ref',
            'seopro.canonical_keep_page' => '1', 'seopro.rel_prevnext' => '1', 'seopro.hreflang_enabled' => '0',
            'seopro.noindex_views' => 'search,login,register,tag_filter,sort_params,members_list',
            'seopro.noindex_paginated_from' => '0',
            'seopro.profile_noindex_min_posts' => '5', 'seopro.profile_noindex_guests_only' => '0',
            'seopro.title_max_px' => '580', 'seopro.desc_max_chars' => '160',
            'seopro.sitemap.enabled' => '1', 'seopro.sitemap.ttl' => '3600', 'seopro.sitemap.per_file' => '10000',
            'seopro.sitemap.types' => 'forums,topics,articles,docs,profiles,pages', 'seopro.sitemap.exclude_noindex' => '1',
            'seopro.sitemap.topics_min_replies' => '0', 'seopro.sitemap.profile_min_posts' => '5',
            'seopro.robots_txt_mode' => 'auto', 'seopro.robots_block_ai' => '0',
            'seopro.404_log' => '1',
            'seopro.schema.organization' => '1', 'seopro.schema.website' => '1', 'seopro.schema.searchaction' => '0',
            'seopro.schema.breadcrumb' => '1', 'seopro.schema.discussion' => '1', 'seopro.schema.article' => '1',
            'seopro.schema.profile' => '1', 'seopro.schema.collection' => '1',
            'seopro.tw_card' => 'summary_large_image',
        ];
        $has = $pdo->prepare('SELECT 1 FROM settings WHERE `key` = ?');
        $add = $pdo->prepare('INSERT INTO settings (`key`, `value`, `group`) VALUES (?, ?, \'seopro\')');
        foreach ($defaults as $k => $v) {
            $has->execute([$k]);
            if (!$has->fetchColumn()) {
                $add->execute([$k, $v]);
            }
        }
    },
    'down' => function (\PDO $pdo) {
        $pdo->exec("DELETE FROM permission_definitions WHERE `key` LIKE 'seo.%'");
    },
];
