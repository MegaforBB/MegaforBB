<?php

declare(strict_types=1);

/** Döküman/makale düzenleme önerileri (kullanıcı katkısı → mod/admin onayı). Idempotent. */
return [
    'up' => function (\PDO $pdo) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS content_suggestions (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            target_type VARCHAR(16) NOT NULL,
            target_id BIGINT UNSIGNED NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            title VARCHAR(255) NOT NULL DEFAULT '',
            body MEDIUMTEXT NOT NULL,
            base_hash CHAR(40) NOT NULL,
            note VARCHAR(500) NULL,
            status VARCHAR(12) NOT NULL DEFAULT 'pending',
            reviewed_by BIGINT UNSIGNED NULL,
            reviewed_at TIMESTAMP NULL DEFAULT NULL,
            review_note VARCHAR(500) NULL,
            created_at TIMESTAMP NULL DEFAULT NULL,
            updated_at TIMESTAMP NULL DEFAULT NULL,
            KEY idx_cs_status (status, id),
            KEY idx_cs_target (target_type, target_id, status),
            KEY idx_cs_user (user_id, status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    },
    'down' => function (\PDO $pdo) {
        $pdo->exec('DROP TABLE IF EXISTS content_suggestions');
    },
];
