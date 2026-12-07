<?php

declare(strict_types=1);

/**
 * Blog eklentisi: tablolar, varsayılan kategoriler ve izinler. Tekrar çalıştırılabilir (IF NOT EXISTS / INSERT IGNORE).
 * FK yok (çekirdek kalıbı); bütünlük uygulamada.
 */
return [
    'up' => function (\PDO $pdo) {
        $opt = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

        $pdo->exec("CREATE TABLE IF NOT EXISTS blog_categories (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            slug VARCHAR(100) NOT NULL,
            name VARCHAR(120) NOT NULL,
            description VARCHAR(300) NOT NULL DEFAULT '',
            color VARCHAR(7) NOT NULL DEFAULT '#1B5E6B',
            seo_title VARCHAR(160) NULL,
            seo_desc VARCHAR(300) NULL,
            sort_order INT NOT NULL DEFAULT 0,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            post_count INT UNSIGNED NOT NULL DEFAULT 0,
            UNIQUE KEY uq_blog_cat_slug (slug)
        ) $opt");

        $pdo->exec("CREATE TABLE IF NOT EXISTS blog_posts (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            category_id BIGINT UNSIGNED NULL,
            slug VARCHAR(190) NOT NULL,
            title VARCHAR(180) NOT NULL,
            excerpt VARCHAR(400) NOT NULL DEFAULT '',
            body MEDIUMTEXT NULL,
            cover_path VARCHAR(255) NULL,
            cover_alt VARCHAR(160) NULL,
            status VARCHAR(10) NOT NULL DEFAULT 'draft',
            is_featured TINYINT(1) NOT NULL DEFAULT 0,
            is_pinned TINYINT(1) NOT NULL DEFAULT 0,
            allow_comments TINYINT(1) NOT NULL DEFAULT 1,
            view_count INT UNSIGNED NOT NULL DEFAULT 0,
            comment_count INT UNSIGNED NOT NULL DEFAULT 0,
            like_count INT UNSIGNED NOT NULL DEFAULT 0,
            reading_min SMALLINT UNSIGNED NOT NULL DEFAULT 1,
            seo_title VARCHAR(160) NULL,
            seo_desc VARCHAR(300) NULL,
            noindex TINYINT(1) NOT NULL DEFAULT 0,
            reject_note VARCHAR(300) NULL,
            published_at DATETIME NULL,
            deleted_at DATETIME NULL,
            created_at DATETIME NULL,
            updated_at DATETIME NULL,
            UNIQUE KEY uq_blog_post_slug (slug),
            KEY idx_blog_pub (status, published_at),
            KEY idx_blog_cat (category_id),
            KEY idx_blog_user (user_id)
        ) $opt");

        $pdo->exec("CREATE TABLE IF NOT EXISTS blog_tags (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            slug VARCHAR(80) NOT NULL,
            name VARCHAR(60) NOT NULL,
            post_count INT UNSIGNED NOT NULL DEFAULT 0,
            UNIQUE KEY uq_blog_tag_slug (slug)
        ) $opt");

        $pdo->exec("CREATE TABLE IF NOT EXISTS blog_post_tag (
            post_id BIGINT UNSIGNED NOT NULL,
            tag_id BIGINT UNSIGNED NOT NULL,
            PRIMARY KEY (post_id, tag_id),
            KEY idx_blog_pt_tag (tag_id)
        ) $opt");

        $pdo->exec("CREATE TABLE IF NOT EXISTS blog_comments (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            post_id BIGINT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            parent_id BIGINT UNSIGNED NULL,
            body TEXT NOT NULL,
            status VARCHAR(10) NOT NULL DEFAULT 'approved',
            created_at DATETIME NULL,
            updated_at DATETIME NULL,
            KEY idx_blog_cm_post (post_id, status),
            KEY idx_blog_cm_user (user_id)
        ) $opt");

        $pdo->exec("CREATE TABLE IF NOT EXISTS blog_likes (
            post_id BIGINT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            created_at DATETIME NULL,
            PRIMARY KEY (post_id, user_id)
        ) $opt");

        $pdo->exec("CREATE TABLE IF NOT EXISTS blog_settings (
            `key` VARCHAR(60) NOT NULL PRIMARY KEY,
            `value` TEXT NULL
        ) $opt");

        if ((int) $pdo->query('SELECT COUNT(*) FROM blog_categories')->fetchColumn() === 0) {
            $ins = $pdo->prepare('INSERT IGNORE INTO blog_categories (slug, name, description, color, sort_order) VALUES (?, ?, ?, ?, ?)');
            foreach ([['genel', 'Genel', 'Topluluk ve site hakkında yazılar.', '#1B5E6B', 10], ['duyurular', 'Duyurular', 'Yenilikler ve resmi duyurular.', '#8A4B0F', 20], ['rehberler', 'Rehberler', 'Nasıl yapılır yazıları ve ipuçları.', '#7A3B69', 30]] as $c) {
                $ins->execute($c);
            }
        }

        // İzinler: staff rollerine verilir (yöneticinin elle değiştirdiği değer ezilmez).
        $defs = [
            'blog.view' => ['Blogu görüntüleyebilir.', 1],
            'blog.write' => ['Blog yazısı yazabilir (taslak / onaya gönderme).', 0],
            'blog.publish' => ['Yazılarını onay beklemeden yayınlayabilir.', 0],
            'blog.comment' => ['Blog yazılarına yorum yapabilir ve beğenebilir.', 1],
            'blog.moderate' => ['Onay kuyruğu, yorum moderasyonu ve herkesin yazısını düzenleme.', 0],
            'blog.manage' => ['Blog ayarları, kategoriler ve etiketler.', 0],
        ];
        $insP = $pdo->prepare('INSERT IGNORE INTO permission_definitions (`key`, `group`, description, default_value) VALUES (?, ?, ?, ?)');
        foreach ($defs as $key => $d) {
            $insP->execute([$key, 'Blog', $d[0], $d[1]]);
        }
        $ids = [];
        foreach ($pdo->query('SELECT id, `key` FROM permission_definitions', \PDO::FETCH_ASSOC) as $r) {
            $ids[$r['key']] = (int) $r['id'];
        }
        $seed = $pdo->prepare('INSERT IGNORE INTO group_permissions (role_id, permission_id, value) VALUES (?, ?, 1)');
        foreach ($pdo->query('SELECT id FROM roles WHERE is_staff = 1')->fetchAll(\PDO::FETCH_COLUMN) as $roleId) {
            foreach (array_keys($defs) as $key) {
                if (isset($ids[$key])) {
                    $seed->execute([(int) $roleId, $ids[$key]]);
                }
            }
        }
    },
    'down' => function (\PDO $pdo) {
        $pdo->exec("DELETE FROM permission_definitions WHERE `key` LIKE 'blog.%'");
    },
];
