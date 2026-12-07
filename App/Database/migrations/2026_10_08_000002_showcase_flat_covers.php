<?php

declare(strict_types=1);

/**
 * Vitrin tasarım yenilemesi: paketli kaynakların üretilmiş gradyanlı SVG kapakları ve sahte "özellik kartı" ekran görüntüleri kaldırılır;
 * kapaksız kaynaklar için arayüz düz renkli monogram kapak üretir. Gerçek ekran görüntüsüne (varsayılan tema .webp) dokunulmaz.
 * Tekrar çalıştırılabilir, exception fırlatmaz.
 */
return [
    'up' => function (\PDO $pdo) {
        try {
            if ($pdo->query("SHOW TABLES LIKE 'showcase_items'")->fetchColumn() === false) {
                return;
            }
            $paths = $pdo->query("SELECT cover_path AS p FROM showcase_items WHERE cover_path LIKE 'uploads/showcase/bundled-%-cover.svg'
                UNION SELECT path FROM showcase_screenshots WHERE path LIKE 'uploads/showcase/bundled-%-features.svg'")->fetchAll(\PDO::FETCH_COLUMN);
            $pdo->exec("UPDATE showcase_items SET cover_path = NULL WHERE cover_path LIKE 'uploads/showcase/bundled-%-cover.svg'");
            $pdo->exec("DELETE FROM showcase_screenshots WHERE path LIKE 'uploads/showcase/bundled-%-features.svg'");
            if (class_exists(\App\Services\StorageService::class)) {
                $base = defined('MEGAFORBB_BASE_PATH') ? (string) MEGAFORBB_BASE_PATH : dirname(__DIR__, 3);
                $storage = new \App\Services\StorageService(rtrim(str_replace('\\', '/', $base), '/'));
                foreach ($paths as $p) {
                    try {
                        $storage->delete((string) $p);
                    } catch (\Throwable $e) {
                        // dosya zaten yoksa sorun değil
                    }
                }
            }
        } catch (\Throwable $e) {
            error_log('[showcase flat covers] ' . $e->getMessage());
        }
    },
    'down' => function (\PDO $pdo) {
        // Kasıtlı olarak boş.
    },
];
