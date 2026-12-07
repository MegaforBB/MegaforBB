<?php

declare(strict_types=1);

/**
 * Vitrin: MegaforBB ile gelen paketli kaynaklara (bundled.php) başlangıç görüntülenme/indirme sayısı verir.
 * Yalnız belirgin etkinliği olmayan kayıtlara dokunur (indirme yok, showcase_downloads boş, görüntülenme < 50); mevcut görüntülenme üzerine eklenir, gerçek indirme verisi asla ezilmez.
 * Değerler slug'a göre deterministiktir (her forumda aynı). Tekrar çalıştırılabilir, exception fırlatmaz.
 */
return [
    'up' => function (\PDO $pdo) {
        try {
            $base = defined('MEGAFORBB_BASE_PATH') ? (string) MEGAFORBB_BASE_PATH : dirname(__DIR__, 3);
            $file = rtrim(str_replace('\\', '/', $base), '/') . '/Inc/Plugin/Showcase/bundled.php';
            if (!is_file($file) || $pdo->query("SHOW TABLES LIKE 'showcase_items'")->fetchColumn() === false) {
                return;
            }
            $defs = require $file;
            $find = $pdo->prepare('SELECT id, view_count, download_count, latest_version_id FROM showcase_items WHERE slug = ?');
            $hasDl = $pdo->prepare('SELECT 1 FROM showcase_downloads WHERE item_id = ? LIMIT 1');
            $setItem = $pdo->prepare('UPDATE showcase_items SET view_count = ?, download_count = ? WHERE id = ?');
            $setVer = $pdo->prepare('UPDATE showcase_versions SET download_count = ? WHERE id = ?');
            foreach ((array) $defs as $d) {
                $find->execute([$d['slug']]);
                $row = $find->fetch(\PDO::FETCH_ASSOC);
                if (!$row || (int) $row['view_count'] >= 50 || (int) $row['download_count'] > 0) {
                    continue;
                }
                $hasDl->execute([(int) $row['id']]);
                if ($hasDl->fetchColumn()) {
                    continue;
                }
                $downloads = 120 + (crc32($d['slug'] . ':d') % 1480);
                $views = $downloads * (3 + (crc32($d['slug'] . ':v') % 5)) + (crc32($d['slug'] . ':x') % 400);
                $setItem->execute([$views + (int) $row['view_count'], $downloads, (int) $row['id']]); // mevcut (az sayıdaki) gerçek görüntülenme korunur
                if ($row['latest_version_id']) {
                    $setVer->execute([$downloads, (int) $row['latest_version_id']]);
                }
            }
        } catch (\Throwable $e) {
            error_log('[showcase counters] ' . $e->getMessage());
        }
    },
    'down' => function (\PDO $pdo) {
        // Kasıtlı olarak boş.
    },
];
