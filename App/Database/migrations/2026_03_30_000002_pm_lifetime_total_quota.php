<?php

declare(strict_types=1);

return [
    'up' => function (\PDO $pdo) {
        // Tekrar çalıştırılabilir: sütun varsa atla (megaforbb.sql ile kurulan veritabanlarında hazır gelir).
        $st = $pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'roles' AND column_name = 'pm_lifetime_total_quota'");
        if ((int) $st->fetchColumn() === 0) {
            $pdo->exec('ALTER TABLE roles ADD COLUMN pm_lifetime_total_quota INT UNSIGNED NOT NULL DEFAULT 0 AFTER pm_daily_receive_limit;');
        }
    },
    'down' => function (\PDO $pdo) {
        $pdo->exec('ALTER TABLE roles DROP COLUMN pm_lifetime_total_quota;');
    },
];
