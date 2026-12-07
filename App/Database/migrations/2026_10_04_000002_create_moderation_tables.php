<?php

declare(strict_types=1);

/**
 * Moderasyon tabloları: moderation_logs (append-only), user_warnings, user_bans, user_mod_notes.
 * IF NOT EXISTS ile tekrar çalıştırılabilir. user_id/actor_id bilerek FK değildir (günlük/geçmiş kullanıcı silinse de kalır;
 * UserMergeService user_id sütunlarını otomatik taşır).
 */
return [
    'up' => function (\PDO $pdo) {
        $opt = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS moderation_logs (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                actor_id INT UNSIGNED NULL,
                actor_role_id SMALLINT UNSIGNED NULL,
                action VARCHAR(48) NOT NULL,
                target_type VARCHAR(24) NULL,
                target_id INT UNSIGNED NULL,
                forum_id INT UNSIGNED NULL,
                topic_id INT UNSIGNED NULL,
                user_id INT UNSIGNED NULL,
                reason VARCHAR(500) NULL,
                meta JSON NULL,
                ip VARBINARY(16) NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_actor (actor_id, created_at),
                KEY idx_forum (forum_id, created_at),
                KEY idx_action (action, created_at),
                KEY idx_target (target_type, target_id),
                KEY idx_user (user_id)
            ) $opt
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS user_warnings (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id INT UNSIGNED NOT NULL,
                issued_by INT UNSIGNED NULL,
                post_id INT UNSIGNED NULL,
                topic_id INT UNSIGNED NULL,
                forum_id INT UNSIGNED NULL,
                points SMALLINT NOT NULL DEFAULT 0,
                title VARCHAR(160) NOT NULL,
                note TEXT NULL,
                expires_at DATETIME NULL,
                revoked_at DATETIME NULL,
                revoked_by INT UNSIGNED NULL,
                revoke_reason VARCHAR(500) NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_user (user_id, created_at),
                KEY idx_expires (expires_at)
            ) $opt
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS user_bans (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id INT UNSIGNED NOT NULL,
                banned_by INT UNSIGNED NULL,
                reason VARCHAR(500) NOT NULL DEFAULT '',
                public_reason VARCHAR(255) NULL,
                expires_at DATETIME NULL,
                lifted_at DATETIME NULL,
                lifted_by INT UNSIGNED NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_user_active (user_id, lifted_at, expires_at)
            ) $opt
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS user_mod_notes (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id INT UNSIGNED NOT NULL,
                author_id INT UNSIGNED NULL,
                note TEXT NOT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_user (user_id, created_at)
            ) $opt
        ");

        // ── Eski kurulum yükseltmesi: admin_id/reason şeklindeki tablolar yeni şemaya taşınır. ──
        $hasCol = static function (string $table, string $col) use ($pdo): bool {
            $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
            $st->execute([$table, $col]);
            return (int) $st->fetchColumn() > 0;
        };
        $hasIdx = static function (string $table, string $idx) use ($pdo): bool {
            $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?');
            $st->execute([$table, $idx]);
            return (int) $st->fetchColumn() > 0;
        };
        $addCol = static function (string $table, string $col, string $ddl) use ($pdo, $hasCol): void {
            if (!$hasCol($table, $col)) {
                $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$col` $ddl");
            }
        };

        // user_warnings: eski (admin_id, reason) → yeni (issued_by, title, note, revoked_*).
        $addCol('user_warnings', 'issued_by', 'INT UNSIGNED NULL AFTER user_id');
        $addCol('user_warnings', 'post_id', 'INT UNSIGNED NULL');
        $addCol('user_warnings', 'topic_id', 'INT UNSIGNED NULL');
        $addCol('user_warnings', 'forum_id', 'INT UNSIGNED NULL');
        $addCol('user_warnings', 'title', "VARCHAR(160) NOT NULL DEFAULT '' AFTER points");
        $addCol('user_warnings', 'note', 'TEXT NULL');
        $addCol('user_warnings', 'revoked_at', 'DATETIME NULL');
        $addCol('user_warnings', 'revoked_by', 'INT UNSIGNED NULL');
        $addCol('user_warnings', 'revoke_reason', 'VARCHAR(500) NULL');
        // Eski admin_id sütunu NOT NULL (varsayılansız) bırakılırsa yeni INSERT'ler patlar → nullable yap.
        if ($hasCol('user_warnings', 'admin_id')) {
            $pdo->exec('ALTER TABLE user_warnings MODIFY COLUMN admin_id INT UNSIGNED NULL');
        }
        $pdo->exec('UPDATE user_warnings SET issued_by = admin_id WHERE issued_by IS NULL AND admin_id IS NOT NULL');
        $pdo->exec("UPDATE user_warnings SET title = COALESCE(NULLIF(reason, ''), 'Uyarı') WHERE title = ''");
        if (!$hasIdx('user_warnings', 'idx_user')) {
            $pdo->exec('ALTER TABLE user_warnings ADD KEY idx_user (user_id, created_at)');
        }
        if (!$hasIdx('user_warnings', 'idx_expires')) {
            $pdo->exec('ALTER TABLE user_warnings ADD KEY idx_expires (expires_at)');
        }

        // user_bans: eski (admin_id) → yeni (banned_by, public_reason, lifted_*).
        $addCol('user_bans', 'banned_by', 'INT UNSIGNED NULL AFTER user_id');
        $addCol('user_bans', 'public_reason', 'VARCHAR(255) NULL');
        $addCol('user_bans', 'lifted_at', 'DATETIME NULL');
        $addCol('user_bans', 'lifted_by', 'INT UNSIGNED NULL');
        if ($hasCol('user_bans', 'admin_id')) {
            $pdo->exec('ALTER TABLE user_bans MODIFY COLUMN admin_id INT UNSIGNED NULL');
        }
        $pdo->exec('UPDATE user_bans SET banned_by = admin_id WHERE banned_by IS NULL AND admin_id IS NOT NULL');
        if (!$hasIdx('user_bans', 'idx_user_active')) {
            $pdo->exec('ALTER TABLE user_bans ADD KEY idx_user_active (user_id, lifted_at, expires_at)');
        }

        // user_mod_notes: eski kurulumda author_id olmayabilir.
        $addCol('user_mod_notes', 'author_id', 'INT UNSIGNED NULL AFTER user_id');
    },
    'down' => function (\PDO $pdo) {
        foreach (['user_mod_notes', 'user_bans', 'user_warnings', 'moderation_logs'] as $t) {
            $pdo->exec("DROP TABLE IF EXISTS $t");
        }
    },
];
