<?php

declare(strict_types=1);

/**
 * Vitrin: sürümler zip yüklemek yerine (veya yanında) harici bir indirme bağlantısı taşıyabilir.
 * Tekrar çalıştırılabilir (sütun varsa dokunmaz). showcase_items.external_url artık TÜM ücretli kaynaklarda "satın alma bağlantısı"dır.
 */
return [
    'up' => function (\PDO $pdo) {
        if ($pdo->query("SHOW TABLES LIKE 'showcase_versions'")->fetchColumn() === false) {
            return;
        }
        if ($pdo->query("SHOW COLUMNS FROM showcase_versions LIKE 'download_url'")->fetchColumn() === false) {
            $pdo->exec('ALTER TABLE showcase_versions ADD COLUMN download_url VARCHAR(500) NULL AFTER file_sha256');
        }
    },
    'down' => function (\PDO $pdo) {
        // Veri kaybını önlemek için kasıtlı olarak boş.
    },
];
