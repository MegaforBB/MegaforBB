<?php

declare(strict_types=1);

/**
 * Kullanıcı birleştirme: silinen ikincil hesabın eski kullanıcı adı burada saklanır;
 * /member/ESKI_AD isteği ana profile 301 ile yönlenir. Tekrar çalıştırılabilir (IF NOT EXISTS).
 * user_id bilerek FK değildir (birleştirme servisi user_id sütunlarını otomatik taşır).
 */
return [
    'up' => function (\PDO $pdo) {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS user_username_history (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id INT UNSIGNED NOT NULL,
                old_username VARCHAR(64) NOT NULL,
                reason VARCHAR(32) NOT NULL DEFAULT 'merge',
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_old_username (old_username),
                KEY idx_user_id (user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    },
    'down' => function (\PDO $pdo) {
        $pdo->exec('DROP TABLE IF EXISTS user_username_history');
    },
];
