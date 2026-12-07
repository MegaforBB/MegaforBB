<?php

declare(strict_types=1);

/**
 * forum.edit_own_post / forum.delete_own_post artık uygulanıyor (güvenlik denetimi F8). Tanımsız izin reddedildiği için
 * (HasPermissions::hasPermission) tanım satırı yoksa eklenir; varsayılan 1 = mevcut davranış (herkes kendi içeriğini düzenler/siler).
 * Tekrar çalıştırılabilir (INSERT IGNORE).
 */
return [
    'up' => function (\PDO $pdo) {
        $ins = $pdo->prepare('INSERT IGNORE INTO permission_definitions (`key`, `group`, description, default_value) VALUES (?, ?, ?, 1)');
        $ins->execute(['forum.edit_own_post', 'Genel Forum', 'Kendi mesajlarını düzenleyebilir.']);
        $ins->execute(['forum.delete_own_post', 'Genel Forum', 'Kendi mesajlarını silebilir.']);
    },
    'down' => function (\PDO $pdo) {
        // Tanımlar megaforbb.sql ile de gelir; geri alma bunlara dokunmaz.
    },
];
