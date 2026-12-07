<?php

declare(strict_types=1);

/**
 * Vitrin: TheDev Gri temasını (TheDev'in nötr gri sürümü) her forumda KENDİ kurulu dizininden zip üreterek listeler.
 * Kapak: temanın screenshot.png dosyası; ek ekran görüntüleri: thedevgri/screenshots/*.png (webp'e çevrilir).
 * Kaynak: Inc/Plugin/Showcase/bundled.php ('thedev-gri-tema'). Tekrar çalıştırılabilir (slug varsa atlanır) ve ASLA exception
 * fırlatmaz (hata = güncellemenin geri alınması olurdu; vitrin içeriği kritik değildir).
 */
return [
    'up' => function (\PDO $pdo) {
        $zipTarget = null;
        try {
            $base = defined('MEGAFORBB_BASE_PATH') ? (string) MEGAFORBB_BASE_PATH : dirname(__DIR__, 3);
            $base = rtrim(str_replace('\\', '/', $base), '/');
            $src = $base . '/Inc/Template/frontend/thedevgri';
            $defsFile = $base . '/Inc/Plugin/Showcase/bundled.php';
            if (!is_dir($src) || !is_file($defsFile) || !class_exists(\ZipArchive::class)
                || $pdo->query("SHOW TABLES LIKE 'showcase_items'")->fetchColumn() === false) {
                return;
            }
            $q = $pdo->prepare('SELECT 1 FROM showcase_items WHERE slug = ?');
            $q->execute(['thedev-gri-tema']);
            if ($q->fetchColumn()) {
                return;
            }
            $d = null;
            foreach ((array) require $defsFile as $row) {
                if (($row['slug'] ?? '') === 'thedev-gri-tema') {
                    $d = $row;
                }
            }
            $ownerId = (int) $pdo->query('SELECT id FROM users WHERE role_id = 1 ORDER BY id LIMIT 1')->fetchColumn();
            if ($d === null || $ownerId <= 0) {
                return;
            }
            $now = date('Y-m-d H:i:s');
            $compat = class_exists(\App\Version::class) ? \App\Version::VERSION : null;
            $storage = class_exists(\App\Services\StorageService::class) ? new \App\Services\StorageService($base) : null;
            $ver = '1.0.0';
            $meta = is_file($src . '/theme.json') ? (json_decode((string) file_get_contents($src . '/theme.json'), true) ?: []) : [];
            if (preg_match('/^\d+(\.\d+){0,3}$/', (string) ($meta['version'] ?? ''))) {
                $ver = (string) $meta['version'];
            }

            // 1) zip (kök klasör = thedevgri)
            $filesDir = $base . '/Content/storage/showcase/files';
            if (!is_dir($filesDir)) {
                @mkdir($filesDir, 0775, true);
            }
            @file_put_contents(dirname($filesDir) . '/.htaccess', "Require all denied\nDeny from all\n");
            $stored = 'sc_' . bin2hex(random_bytes(16)) . '.bin';
            $zipTarget = $filesDir . '/' . $stored;
            $skip = '#(^|/)(\.git|\.svn|node_modules|\.idea|\.vscode)(/|$)|(\.log|\.bak|\.tmp|Thumbs\.db|\.DS_Store)$#i';
            $zip = new \ZipArchive();
            if ($zip->open($zipTarget, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException('zip açılamadı');
            }
            $count = 0;
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::LEAVES_ONLY) as $f) {
                $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($src) + 1));
                if ($f->isFile() && !preg_match($skip, $rel)) {
                    $zip->addFile($f->getPathname(), 'thedevgri/' . $rel);
                    $count++;
                }
            }
            if (!$zip->close() || $count === 0 || !is_file($zipTarget)) {
                throw new \RuntimeException('zip yazılamadı');
            }

            // 2) görseller: png → webp, public/uploads/showcase/ altına
            $putPublic = static function (string $rel, string $contents) use ($storage, $base): bool {
                if ($storage !== null) {
                    return $storage->put($rel, $contents);
                }
                $full = $base . '/public/' . $rel;
                @mkdir(dirname($full), 0775, true);

                return @file_put_contents($full, $contents) !== false;
            };
            $toWebp = static function (string $png, string $rel) use ($putPublic): ?string {
                if (!is_file($png) || !class_exists(\App\Services\ImageProcessor::class)) {
                    return null;
                }
                $tmp = sys_get_temp_dir() . '/sc_' . bin2hex(random_bytes(6)) . '.png';
                if (!@copy($png, $tmp)) {
                    return null;
                }
                $webp = \App\Services\ImageProcessor::processToWebp($tmp);
                $ok = $webp !== null && $putPublic($rel, (string) file_get_contents($webp));
                @unlink($tmp);
                if ($webp !== null) {
                    @unlink($webp);
                }

                return $ok ? $rel : null;
            };
            $cover = $toWebp($src . '/screenshot.png', 'uploads/showcase/bundled-thedev-gri-tema-cover.webp');
            $shots = [];
            foreach (['forum' => 'forum.png', 'konu' => 'konu.png'] as $k => $file) {
                $p = $toWebp($src . '/screenshots/' . $file, 'uploads/showcase/bundled-thedev-gri-tema-' . $k . '.webp');
                if ($p !== null) {
                    $shots[] = $p;
                }
            }

            // 3) kayıtlar
            $cat = $pdo->prepare('SELECT id FROM showcase_categories WHERE slug = ?');
            $cat->execute([$d['category']]);
            $catId = (int) $cat->fetchColumn() ?: null;

            $pdo->beginTransaction();
            try {
                $pdo->prepare('INSERT INTO showcase_items
                    (user_id, category_id, type, slug, title, summary, description, docs, license, cover_path, status, gate, price_cents, currency, is_featured, published_at, approved_by, created_at, updated_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'published\', \'login\', 0, \'POINTS\', ?, ?, ?, ?, ?)')->execute([
                    $ownerId, $catId, 'theme', $d['slug'], $d['title'], $d['summary'], $d['description'], $d['docs'],
                    'MegaforBB', $cover, !empty($d['featured']) ? 1 : 0, $now, $ownerId, $now, $now,
                ]);
                $itemId = (int) $pdo->lastInsertId();
                $pdo->prepare('INSERT INTO showcase_versions
                    (item_id, user_id, version, changelog, file_stored, file_orig_name, file_ext, file_size, file_sha256, compat_min, status, created_at, updated_at)
                    VALUES (?, ?, ?, ?, ?, ?, \'zip\', ?, ?, ?, \'published\', ?, ?)')->execute([
                    $itemId, $ownerId, $ver, 'İlk sürüm: Forum 2014 özelliklerinin tamamı, nötr gri geliştirici teması.', $stored, 'thedevgri-' . $ver . '.zip',
                    (int) filesize($zipTarget), (string) hash_file('sha256', $zipTarget), $compat, $now, $now,
                ]);
                $verId = (int) $pdo->lastInsertId();
                $pdo->prepare('UPDATE showcase_items SET latest_version_id = ? WHERE id = ?')->execute([$verId, $itemId]);
                foreach ($shots as $i => $path) {
                    $pdo->prepare('INSERT INTO showcase_screenshots (item_id, path, sort_order) VALUES (?, ?, ?)')->execute([$itemId, $path, $i]);
                }
                $pdo->commit();
                $zipTarget = null; // kayıt tamam: dosya kalsın
            } catch (\Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }
        } catch (\Throwable $e) {
            if ($zipTarget !== null) {
                @unlink($zipTarget);
            }
            error_log('[showcase thedevgri] ' . $e->getMessage());
        }
    },
    'down' => function (\PDO $pdo) {
        // Veri kaybını önlemek için kasıtlı olarak boş.
    },
];
