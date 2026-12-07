<?php

declare(strict_types=1);

/**
 * Botble lisans sistemi çekirdekten kaldırıldı; settings tablosundaki lisans anahtarlarını temizler.
 * Tekrar çalıştırılabilir: silinecek satır yoksa hiçbir şey yapmaz.
 */
return [
    'up' => function (\PDO $pdo) {
        $pdo->exec("DELETE FROM settings WHERE `key` IN ('license_status', 'license_activated_at', 'license_domain', 'license_key_masked')");
    },
];
