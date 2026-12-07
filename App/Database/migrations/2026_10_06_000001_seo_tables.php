<?php

declare(strict_types=1);

/**
 * SeoPro eklentisi tabloları. Tekrar çalıştırılabilir (CREATE TABLE IF NOT EXISTS), FK yok.
 *  seo_forum_meta   : kategori / forum / konu türü / makale kategorisi / döküman bölümü başına SEO (devralmalı)
 *  seo_content_meta : tek konu / makale / sayfa / etiket / üye / statik sayfa override
 *  seo_redirects, seo_404_log, seo_audit_results
 */
return [
    'up' => function (\PDO $pdo) {
        $opt = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

        // Ortak robots / canonical / sosyal / şema / sitemap alanları (forum ve içerik tablolarında aynı adlarla).
        $shared = "
            title_tpl VARCHAR(255) NULL, meta_desc VARCHAR(500) NULL, keywords VARCHAR(500) NULL, h1 VARCHAR(255) NULL,
            breadcrumb_name VARCHAR(120) NULL,
            robots_index TINYINT NULL, robots_follow TINYINT NULL, robots_noarchive TINYINT NULL, robots_nosnippet TINYINT NULL,
            robots_noimageindex TINYINT NULL, robots_max_snippet INT NULL, robots_max_image VARCHAR(8) NULL, robots_max_video INT NULL,
            robots_extra VARCHAR(120) NULL, noindex_paginated TINYINT NULL, noindex_empty TINYINT NULL,
            canonical_mode VARCHAR(12) NULL, canonical_url VARCHAR(500) NULL,
            og_title VARCHAR(255) NULL, og_desc VARCHAR(300) NULL, og_image VARCHAR(500) NULL, og_type VARCHAR(20) NULL,
            tw_card VARCHAR(24) NULL, tw_title VARCHAR(255) NULL, tw_desc VARCHAR(300) NULL, tw_image VARCHAR(500) NULL,
            tw_site VARCHAR(40) NULL, tw_creator VARCHAR(40) NULL,
            schema_type VARCHAR(30) NULL, schema_extra MEDIUMTEXT NULL,
            sitemap_include TINYINT NULL, sitemap_priority DECIMAL(2,1) NULL, sitemap_changefreq VARCHAR(8) NULL,
            hreflang TEXT NULL, redirect_url VARCHAR(500) NULL, redirect_code SMALLINT NULL";

        $pdo->exec("CREATE TABLE IF NOT EXISTS seo_forum_meta (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            target_type VARCHAR(16) NOT NULL,
            target_id BIGINT UNSIGNED NOT NULL,
            $shared,
            intro_html MEDIUMTEXT NULL, outro_html MEDIUMTEXT NULL, intro_position VARCHAR(10) NULL,
            topic_title_tpl VARCHAR(255) NULL, topic_desc_tpl VARCHAR(500) NULL, topic_og_title_tpl VARCHAR(255) NULL,
            topic_og_image VARCHAR(500) NULL, topic_schema_type VARCHAR(30) NULL,
            noindex_topics TINYINT NULL, noindex_topics_min_replies SMALLINT NULL,
            sitemap_topics_include TINYINT NULL, sitemap_topics_priority DECIMAL(2,1) NULL, sitemap_topics_changefreq VARCHAR(8) NULL,
            inherit_children TINYINT NOT NULL DEFAULT 1, is_enabled TINYINT NOT NULL DEFAULT 1,
            notes VARCHAR(255) NULL, updated_by INT UNSIGNED NULL,
            created_at TIMESTAMP NULL DEFAULT NULL, updated_at TIMESTAMP NULL DEFAULT NULL,
            UNIQUE KEY uq_sfm_target (target_type, target_id),
            KEY idx_sfm_type (target_type),
            KEY idx_sfm_sitemap (sitemap_include)
        ) $opt");

        $pdo->exec("CREATE TABLE IF NOT EXISTS seo_content_meta (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            content_type VARCHAR(16) NOT NULL,
            ckey VARCHAR(190) NOT NULL,
            $shared,
            faq_json MEDIUMTEXT NULL,
            is_enabled TINYINT NOT NULL DEFAULT 1, updated_by INT UNSIGNED NULL,
            created_at TIMESTAMP NULL DEFAULT NULL, updated_at TIMESTAMP NULL DEFAULT NULL,
            UNIQUE KEY uq_scm (content_type, ckey),
            KEY idx_scm_robots (content_type, robots_index)
        ) $opt");

        $pdo->exec("CREATE TABLE IF NOT EXISTS seo_redirects (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            source_path VARCHAR(500) NOT NULL,
            source_hash CHAR(32) NOT NULL,
            match_type VARCHAR(8) NOT NULL DEFAULT 'exact',
            target_url VARCHAR(500) NOT NULL DEFAULT '',
            code SMALLINT NOT NULL DEFAULT 301,
            preserve_query TINYINT NOT NULL DEFAULT 0,
            is_active TINYINT NOT NULL DEFAULT 1,
            hit_count INT UNSIGNED NOT NULL DEFAULT 0,
            last_hit_at TIMESTAMP NULL DEFAULT NULL,
            note VARCHAR(255) NULL, created_by INT UNSIGNED NULL,
            created_at TIMESTAMP NULL DEFAULT NULL, updated_at TIMESTAMP NULL DEFAULT NULL,
            UNIQUE KEY uq_sr_hash (source_hash),
            KEY idx_sr_active (is_active, match_type)
        ) $opt");

        $pdo->exec("CREATE TABLE IF NOT EXISTS seo_404_log (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            path VARCHAR(500) NOT NULL,
            path_hash CHAR(32) NOT NULL,
            referrer VARCHAR(500) NULL,
            hit_count INT UNSIGNED NOT NULL DEFAULT 1,
            bot_hits INT UNSIGNED NOT NULL DEFAULT 0,
            first_seen_at TIMESTAMP NULL DEFAULT NULL, last_seen_at TIMESTAMP NULL DEFAULT NULL,
            last_ua VARCHAR(255) NULL,
            status VARCHAR(10) NOT NULL DEFAULT 'open',
            redirect_id BIGINT UNSIGNED NULL,
            UNIQUE KEY uq_s404_hash (path_hash),
            KEY idx_s404_seen (last_seen_at),
            KEY idx_s404_hits (hit_count)
        ) $opt");

        $pdo->exec("CREATE TABLE IF NOT EXISTS seo_audit_results (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            url_type VARCHAR(16) NOT NULL,
            content_id BIGINT NOT NULL,
            url VARCHAR(500) NOT NULL,
            score TINYINT NOT NULL DEFAULT 100,
            issues TEXT NULL,
            title_len SMALLINT NOT NULL DEFAULT 0, desc_len SMALLINT NOT NULL DEFAULT 0, word_count INT NOT NULL DEFAULT 0,
            title_hash CHAR(32) NULL, desc_hash CHAR(32) NULL,
            is_indexable TINYINT NOT NULL DEFAULT 1,
            checked_at TIMESTAMP NULL DEFAULT NULL,
            UNIQUE KEY uq_sar (url_type, content_id),
            KEY idx_sar_score (score),
            KEY idx_sar_title (title_hash)
        ) $opt");
    },
    'down' => function (\PDO $pdo) {
        // Veri kaybını önlemek için kasıtlı olarak boş.
    },
];
