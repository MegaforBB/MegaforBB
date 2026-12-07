<?php

declare(strict_types=1);

/**
 * Çekirdekteki (şimdiye dek etkisiz) forums.indexing_mode=0 ayarını SeoPro'ya taşır: o forumdaki konular noindex.
 * Yalnız satır yoksa ekler (yöneticinin SeoPro'da yaptığı değişiklik ezilmez). Tekrar çalıştırılabilir.
 */
return [
    'up' => function (\PDO $pdo) {
        try {
            if ($pdo->query("SHOW TABLES LIKE 'seo_forum_meta'")->fetchColumn() === false) {
                return;
            }
            $has = $pdo->query("SHOW COLUMNS FROM forums LIKE 'indexing_mode'")->fetchColumn();
            if ($has === false) {
                return;
            }
            $now = date('Y-m-d H:i:s');
            $pdo->exec("INSERT IGNORE INTO seo_forum_meta (target_type, target_id, robots_index, noindex_topics, notes, created_at, updated_at)
                SELECT 'forum', id, 0, 1, 'Çekirdek indexing_mode=0 ayarından aktarıldı', '$now', '$now' FROM forums WHERE indexing_mode = 0");
        } catch (\Throwable $e) {
            error_log('[seopro seed] ' . $e->getMessage());
        }
    },
    'down' => function (\PDO $pdo) {
        // Kasıtlı olarak boş.
    },
];
