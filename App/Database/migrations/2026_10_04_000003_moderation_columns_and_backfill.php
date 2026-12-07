<?php

declare(strict_types=1);

/**
 * Moderasyon sütunları: post_reports (forum/konu/atama/çözüm notu + backfill), topics/posts onay alanları, forums premoderasyon.
 * Her ALTER önce information_schema ile denetlenir; tekrar çalıştırılabilir. is_approved varsayılan 1 → mevcut içerik etkilenmez.
 */
return [
    'up' => function (\PDO $pdo) {
        $has = static function (string $table, string $col) use ($pdo): bool {
            $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
            $st->execute([$table, $col]);
            return (int) $st->fetchColumn() > 0;
        };
        $hasIdx = static function (string $table, string $idx) use ($pdo): bool {
            $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?');
            $st->execute([$table, $idx]);
            return (int) $st->fetchColumn() > 0;
        };
        $add = static function (string $table, string $col, string $ddl) use ($pdo, $has): void {
            if (!$has($table, $col)) {
                $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$col` $ddl");
            }
        };

        // post_reports
        $add('post_reports', 'forum_id', 'INT UNSIGNED NULL');
        $add('post_reports', 'topic_id', 'INT UNSIGNED NULL');
        $add('post_reports', 'assigned_to', 'INT UNSIGNED NULL');
        $add('post_reports', 'resolution_note', 'VARCHAR(500) NULL');
        if (!$hasIdx('post_reports', 'idx_forum_status_created')) {
            $pdo->exec('ALTER TABLE post_reports ADD KEY idx_forum_status_created (forum_id, status, created_at)');
        }
        $pdo->exec('UPDATE post_reports r JOIN posts p ON p.id = r.post_id JOIN topics t ON t.id = p.topic_id SET r.topic_id = t.id, r.forum_id = t.forum_id WHERE r.forum_id IS NULL');

        // topics / posts onay alanları
        foreach (['topics', 'posts'] as $t) {
            $add($t, 'is_approved', 'TINYINT(1) NOT NULL DEFAULT 1');
            $add($t, 'approved_by', 'INT UNSIGNED NULL');
            $add($t, 'approved_at', 'DATETIME NULL');
        }
        if (!$hasIdx('topics', 'idx_approved_forum')) {
            $pdo->exec('ALTER TABLE topics ADD KEY idx_approved_forum (is_approved, forum_id)');
        }
        if (!$hasIdx('posts', 'idx_approved_topic')) {
            $pdo->exec('ALTER TABLE posts ADD KEY idx_approved_topic (is_approved, topic_id)');
        }

        // forums premoderasyon
        $add('forums', 'moderate_new_topics', 'TINYINT(1) NOT NULL DEFAULT 0');
        $add('forums', 'moderate_new_posts', 'TINYINT(1) NOT NULL DEFAULT 0');
    },
    'down' => function (\PDO $pdo) {
        foreach ([
            'ALTER TABLE forums DROP COLUMN moderate_new_topics, DROP COLUMN moderate_new_posts',
            'ALTER TABLE posts DROP INDEX idx_approved_topic, DROP COLUMN is_approved, DROP COLUMN approved_by, DROP COLUMN approved_at',
            'ALTER TABLE topics DROP INDEX idx_approved_forum, DROP COLUMN is_approved, DROP COLUMN approved_by, DROP COLUMN approved_at',
            'ALTER TABLE post_reports DROP INDEX idx_forum_status_created, DROP COLUMN forum_id, DROP COLUMN topic_id, DROP COLUMN assigned_to, DROP COLUMN resolution_note',
        ] as $sql) {
            try {
                $pdo->exec($sql);
            } catch (\Throwable $e) {
            }
        }
    },
];
