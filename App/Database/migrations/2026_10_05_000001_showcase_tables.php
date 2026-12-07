<?php

declare(strict_types=1);

/**
 * Vitrin (Showcase) eklentisi: tablolar + varsayılan ayarlar + varsayılan kategoriler. Tekrar çalıştırılabilir
 * (CREATE TABLE IF NOT EXISTS / INSERT IGNORE). FK yok (çekirdek kalıbı); bütünlük uygulamada.
 */
return [
    'up' => function (\PDO $pdo) {
        $opt = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

        $pdo->exec("CREATE TABLE IF NOT EXISTS showcase_categories (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            slug VARCHAR(80) NOT NULL,
            name VARCHAR(120) NOT NULL,
            type VARCHAR(8) NULL,
            icon VARCHAR(60) NULL,
            sort_order INT NOT NULL DEFAULT 0,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            UNIQUE KEY uq_sc_cat_slug (slug)
        ) $opt");

        $pdo->exec("CREATE TABLE IF NOT EXISTS showcase_items (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            category_id BIGINT UNSIGNED NULL,
            type VARCHAR(8) NOT NULL,
            slug VARCHAR(160) NOT NULL,
            title VARCHAR(160) NOT NULL,
            summary VARCHAR(300) NOT NULL DEFAULT '',
            description MEDIUMTEXT NULL,
            description_html MEDIUMTEXT NULL,
            docs MEDIUMTEXT NULL,
            docs_html MEDIUMTEXT NULL,
            license VARCHAR(40) NULL,
            cover_path VARCHAR(255) NULL,
            status VARCHAR(10) NOT NULL DEFAULT 'draft',
            reject_reason VARCHAR(500) NULL,
            latest_version_id BIGINT UNSIGNED NULL,
            demo_url VARCHAR(255) NULL,
            support_url VARCHAR(255) NULL,
            gate VARCHAR(20) NOT NULL DEFAULT 'login',
            price_cents INT UNSIGNED NOT NULL DEFAULT 0,
            currency VARCHAR(8) NOT NULL DEFAULT 'POINTS',
            purchase_mode VARCHAR(10) NULL,
            external_url VARCHAR(255) NULL,
            seller_note VARCHAR(500) NULL,
            download_count INT UNSIGNED NOT NULL DEFAULT 0,
            view_count INT UNSIGNED NOT NULL DEFAULT 0,
            review_count INT UNSIGNED NOT NULL DEFAULT 0,
            rating_sum INT UNSIGNED NOT NULL DEFAULT 0,
            reaction_count INT UNSIGNED NOT NULL DEFAULT 0,
            is_featured TINYINT(1) NOT NULL DEFAULT 0,
            published_at TIMESTAMP NULL DEFAULT NULL,
            approved_by INT UNSIGNED NULL,
            deleted_at TIMESTAMP NULL DEFAULT NULL,
            created_at TIMESTAMP NULL DEFAULT NULL,
            updated_at TIMESTAMP NULL DEFAULT NULL,
            UNIQUE KEY uq_sc_item_slug (slug),
            KEY idx_sc_item_list (status, type, published_at),
            KEY idx_sc_item_user (user_id, status),
            KEY idx_sc_item_cat (category_id, status),
            KEY idx_sc_item_feat (is_featured, published_at)
        ) $opt");

        $pdo->exec("CREATE TABLE IF NOT EXISTS showcase_versions (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            item_id BIGINT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            version VARCHAR(32) NOT NULL,
            changelog TEXT NULL,
            file_stored VARCHAR(80) NOT NULL,
            file_orig_name VARCHAR(255) NOT NULL DEFAULT '',
            file_ext VARCHAR(8) NOT NULL DEFAULT 'zip',
            file_size BIGINT UNSIGNED NOT NULL DEFAULT 0,
            file_sha256 CHAR(64) NOT NULL DEFAULT '',
            compat_min VARCHAR(32) NULL,
            compat_max VARCHAR(32) NULL,
            status VARCHAR(10) NOT NULL DEFAULT 'pending',
            download_count INT UNSIGNED NOT NULL DEFAULT 0,
            created_at TIMESTAMP NULL DEFAULT NULL,
            updated_at TIMESTAMP NULL DEFAULT NULL,
            UNIQUE KEY uq_sc_ver (item_id, version),
            KEY idx_sc_ver_item (item_id, status, id)
        ) $opt");

        $pdo->exec("CREATE TABLE IF NOT EXISTS showcase_screenshots (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            item_id BIGINT UNSIGNED NOT NULL,
            path VARCHAR(255) NOT NULL,
            sort_order SMALLINT NOT NULL DEFAULT 0,
            KEY idx_sc_shot_item (item_id, sort_order)
        ) $opt");

        $pdo->exec("CREATE TABLE IF NOT EXISTS showcase_reviews (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            item_id BIGINT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            parent_id BIGINT UNSIGNED NULL,
            rating TINYINT UNSIGNED NULL,
            body TEXT NOT NULL,
            status VARCHAR(10) NOT NULL DEFAULT 'visible',
            edited_at TIMESTAMP NULL DEFAULT NULL,
            deleted_at TIMESTAMP NULL DEFAULT NULL,
            created_at TIMESTAMP NULL DEFAULT NULL,
            updated_at TIMESTAMP NULL DEFAULT NULL,
            KEY idx_sc_rev_item (item_id, status, id),
            KEY idx_sc_rev_user (user_id)
        ) $opt");

        $pdo->exec("CREATE TABLE IF NOT EXISTS showcase_reactions (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            item_id BIGINT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            type VARCHAR(12) NOT NULL,
            created_at TIMESTAMP NULL DEFAULT NULL,
            UNIQUE KEY uq_sc_react (item_id, user_id),
            KEY idx_sc_react_type (item_id, type)
        ) $opt");

        $pdo->exec("CREATE TABLE IF NOT EXISTS showcase_downloads (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            item_id BIGINT UNSIGNED NOT NULL,
            version_id BIGINT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NULL,
            ip_hash CHAR(64) NOT NULL,
            created_at TIMESTAMP NULL DEFAULT NULL,
            KEY idx_sc_dl_user (version_id, user_id),
            KEY idx_sc_dl_ip (version_id, ip_hash, created_at),
            KEY idx_sc_dl_item (item_id, created_at)
        ) $opt");

        $pdo->exec("CREATE TABLE IF NOT EXISTS showcase_orders (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            item_id BIGINT UNSIGNED NOT NULL,
            buyer_id INT UNSIGNED NOT NULL,
            seller_id INT UNSIGNED NOT NULL,
            mode VARCHAR(10) NOT NULL,
            price_cents INT UNSIGNED NOT NULL DEFAULT 0,
            currency VARCHAR(8) NOT NULL DEFAULT 'POINTS',
            commission_cents INT UNSIGNED NOT NULL DEFAULT 0,
            seller_earn_cents INT UNSIGNED NOT NULL DEFAULT 0,
            status VARCHAR(10) NOT NULL DEFAULT 'pending',
            buyer_note VARCHAR(500) NULL,
            confirmed_by INT UNSIGNED NULL,
            confirmed_at TIMESTAMP NULL DEFAULT NULL,
            created_at TIMESTAMP NULL DEFAULT NULL,
            updated_at TIMESTAMP NULL DEFAULT NULL,
            UNIQUE KEY uq_sc_order (item_id, buyer_id),
            KEY idx_sc_order_seller (seller_id, status),
            KEY idx_sc_order_status (status, created_at)
        ) $opt");

        $pdo->exec("CREATE TABLE IF NOT EXISTS showcase_reports (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            item_id BIGINT UNSIGNED NOT NULL,
            reporter_id INT UNSIGNED NOT NULL,
            reason VARCHAR(20) NOT NULL,
            note VARCHAR(500) NULL,
            status VARCHAR(10) NOT NULL DEFAULT 'pending',
            handled_by INT UNSIGNED NULL,
            handled_at TIMESTAMP NULL DEFAULT NULL,
            created_at TIMESTAMP NULL DEFAULT NULL,
            UNIQUE KEY uq_sc_report (item_id, reporter_id),
            KEY idx_sc_report_status (status, id)
        ) $opt");

        $pdo->exec("CREATE TABLE IF NOT EXISTS showcase_settings (
            `key` VARCHAR(64) NOT NULL PRIMARY KEY,
            `value` TEXT NULL,
            created_at TIMESTAMP NULL DEFAULT NULL,
            updated_at TIMESTAMP NULL DEFAULT NULL
        ) $opt");

        $set = $pdo->prepare('INSERT IGNORE INTO showcase_settings (`key`, `value`) VALUES (?, ?)');
        foreach ([
            'module_enabled' => '1', 'require_approval' => '1', 'max_file_mb' => '25', 'max_cover_mb' => '2',
            'min_shots' => '1', 'max_shots' => '8', 'comment_min_len' => '10', 'commission_bps' => '0',
            'points_enabled' => '1', 'manual_enabled' => '1', 'external_enabled' => '1',
            'submit_per_day' => '5', 'review_per_hour' => '10', 'download_per_min' => '10', 'per_page' => '12',
        ] as $k => $v) {
            $set->execute([$k, $v]);
        }

        $cat = $pdo->prepare('INSERT IGNORE INTO showcase_categories (slug, name, type, icon, sort_order) VALUES (?, ?, ?, ?, ?)');
        foreach ([
            ['genel-cekirdek', 'Çekirdek sürümleri', 'core', 'fa-gear', 1],
            ['tema-genel', 'Genel temalar', 'theme', 'fa-palette', 2],
            ['tema-koyu', 'Koyu temalar', 'theme', 'fa-moon', 3],
            ['eklenti-yonetim', 'Yönetim araçları', 'plugin', 'fa-screwdriver-wrench', 4],
            ['eklenti-topluluk', 'Topluluk & etkileşim', 'plugin', 'fa-users', 5],
            ['eklenti-seo', 'SEO & performans', 'plugin', 'fa-gauge-high', 6],
        ] as $c) {
            $cat->execute($c);
        }
    },
    'down' => function (\PDO $pdo) {
        // Veri kaybını önlemek için kasıtlı olarak boş bırakıldı (eklenti kaldırılsa da tablolar korunur).
    },
];
