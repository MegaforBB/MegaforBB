<?php

declare(strict_types=1);

/** Makale/konu türü sorguları için topics(type, forum_id, id) dizini. Idempotent. */
return [
    'up' => function (\PDO $pdo) {
        $has = $pdo->query("SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'topics' AND INDEX_NAME = 'idx_topics_type_forum'")->fetchColumn();
        if (!$has) {
            $pdo->exec('ALTER TABLE topics ADD INDEX idx_topics_type_forum (type, forum_id, id)');
        }
    },
    'down' => function (\PDO $pdo) {
        $pdo->exec('ALTER TABLE topics DROP INDEX idx_topics_type_forum');
    },
];
