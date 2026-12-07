<?php

declare(strict_types=1);

/**
 * Vitrin: MegaforBB ile gelen tüm eklenti ve temaları (arşivlenmiş olanlar dahil) vitrine ekler.
 * Kaynak listesi: Inc/Plugin/Showcase/bundled.php. Her forumda KENDİ kurulu dizininden zip üretilir
 * (Content/ güncelleme paketine girmediği için dosyalar burada oluşturulur), kapak/ekran görüntüsü üretilir, kayıt açılır.
 *
 * Tekrar çalıştırılabilir (slug varsa atlanır) ve ASLA exception fırlatmaz: hata = güncellemenin geri alınması demektir,
 * oysa vitrin içeriği kritik değildir. Hatalar error_log'a yazılır.
 */
return [
    'up' => function (\PDO $pdo) {
        try {
            $base = defined('MEGAFORBB_BASE_PATH') ? (string) MEGAFORBB_BASE_PATH : dirname(__DIR__, 3);
            $base = rtrim(str_replace('\\', '/', $base), '/');
            $defsFile = $base . '/Inc/Plugin/Showcase/bundled.php';

            if (!is_file($defsFile) || $pdo->query("SHOW TABLES LIKE 'showcase_items'")->fetchColumn() === false || !class_exists(\ZipArchive::class)) {
                return;
            }
            $defs = require $defsFile;
            $ownerId = (int) $pdo->query('SELECT id FROM users WHERE role_id = 1 ORDER BY id LIMIT 1')->fetchColumn();
            if ($ownerId <= 0 || !is_array($defs)) {
                return;
            }
            $now = date('Y-m-d H:i:s');
            $compat = class_exists(\App\Version::class) ? \App\Version::VERSION : null;
            $storage = class_exists(\App\Services\StorageService::class) ? new \App\Services\StorageService($base) : null;

            $pdo->exec("INSERT IGNORE INTO showcase_categories (slug, name, type, icon, sort_order) VALUES ('tema-yonetim', 'Yönetim paneli temaları', 'theme', 'fa-sliders', 7)");

            $filesDir = $base . '/Content/storage/showcase/files';
            if (!is_dir($filesDir)) {
                @mkdir($filesDir, 0775, true);
            }
            @file_put_contents(dirname($filesDir) . '/.htaccess', "Require all denied\nDeny from all\n");

            $x = static fn (string $s): string => htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');

            // Kapak (1280x800): gradyan + tür + başlık + özet. SVG: yazı tipi/GD bağımlılığı yok, Türkçe karakter sorunsuz.
            $coverSvg = static function (array $d, string $ver) use ($x): string {
                [$a, $b] = $d['colors'];
                $label = $d['type'] === 'theme' ? 'TEMA' : 'EKLENTİ';
                $words = preg_split('/\s+/', (string) $d['title']) ?: [];
                $lines = [];
                $cur = '';
                foreach ($words as $w) {
                    if ($cur !== '' && mb_strlen($cur . ' ' . $w) > 15) {
                        $lines[] = $cur;
                        $cur = $w;
                    } else {
                        $cur = trim($cur . ' ' . $w);
                    }
                }
                $lines[] = $cur;
                $lines = array_slice($lines, 0, 3);
                $fs = max(max(array_map('mb_strlen', $lines)) > 12 ? 78 : 96, 60);
                $y0 = 330 - (count($lines) - 1) * ($fs * 0.5);
                $t = '';
                foreach ($lines as $i => $ln) {
                    $t .= '<text x="80" y="' . (int) ($y0 + $i * $fs * 1.05) . '" font-size="' . $fs . '" font-weight="800" fill="#fff">' . $x($ln) . '</text>';
                }
                $sum = mb_substr((string) $d['summary'], 0, 70) . (mb_strlen((string) $d['summary']) > 70 ? '…' : '');

                return '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
                    . '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1280 800" width="1280" height="800" font-family="Segoe UI,Helvetica,Arial,sans-serif">'
                    . '<defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="' . $x($a) . '"/><stop offset="1" stop-color="' . $x($b) . '"/></linearGradient></defs>'
                    . '<rect width="1280" height="800" fill="url(#g)"/>'
                    . '<circle cx="1110" cy="130" r="280" fill="#fff" opacity=".08"/><circle cx="1000" cy="720" r="200" fill="#fff" opacity=".06"/>'
                    . '<rect x="80" y="90" rx="22" ry="22" width="' . (60 + mb_strlen($label) * 24) . '" height="52" fill="#fff" opacity=".18"/>'
                    . '<text x="104" y="127" font-size="30" font-weight="700" fill="#fff" letter-spacing="4">' . $x($label) . '</text>'
                    . $t
                    . '<text x="80" y="600" font-size="34" fill="#fff" opacity=".92">' . $x($sum) . '</text>'
                    . '<text x="80" y="730" font-size="30" font-weight="600" fill="#fff" opacity=".85">MegaforBB · v' . $x($ver) . '</text>'
                    . '</svg>';
            };

            // Özellik kartı (ekran görüntüsü alanı): açık zemin, madde işaretli liste.
            $featureSvg = static function (array $d) use ($x): string {
                $rows = '';
                foreach (array_slice((array) $d['features'], 0, 7) as $i => $f) {
                    $rows .= '<text x="140" y="' . (290 + $i * 78) . '" font-size="38" fill="#0f172a">' . $x((string) $f) . '</text>'
                        . '<text x="80" y="' . (290 + $i * 78) . '" font-size="40" font-weight="800" fill="' . $x($d['colors'][0]) . '">✓</text>';
                }

                return '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
                    . '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1280 800" width="1280" height="800" font-family="Segoe UI,Helvetica,Arial,sans-serif">'
                    . '<rect width="1280" height="800" fill="#f8fafc"/><rect width="1280" height="14" fill="' . $x($d['colors'][0]) . '"/>'
                    . '<text x="80" y="140" font-size="56" font-weight="800" fill="#0f172a">' . $x((string) $d['title']) . '</text>'
                    . '<text x="80" y="200" font-size="30" fill="#475569">Öne çıkan özellikler</text>'
                    . $rows . '</svg>';
            };

            $putPublic = static function (string $rel, string $contents) use ($storage, $base): bool {
                if ($storage !== null) {
                    return $storage->put($rel, $contents);
                }
                $full = $base . '/public/' . $rel;
                @mkdir(dirname($full), 0775, true);

                return @file_put_contents($full, $contents) !== false;
            };

            $skip = '#(^|/)(\.git|\.svn|node_modules|\.idea|\.vscode)(/|$)|(\.log|\.bak|\.tmp|Thumbs\.db|\.DS_Store)$#i';

            $insertItem = $pdo->prepare('INSERT INTO showcase_items
                (user_id, category_id, type, slug, title, summary, description, docs, license, cover_path, status, gate, price_cents, currency, is_featured, published_at, approved_by, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'published\', \'login\', 0, \'POINTS\', ?, ?, ?, ?, ?)');
            $insertVer = $pdo->prepare('INSERT INTO showcase_versions
                (item_id, user_id, version, changelog, file_stored, file_orig_name, file_ext, file_size, file_sha256, compat_min, status, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, \'zip\', ?, ?, ?, \'published\', ?, ?)');

            foreach ($defs as $d) {
                $stored = null;
                $itemId = 0;
                try {
                    $exists = $pdo->prepare('SELECT 1 FROM showcase_items WHERE slug = ?');
                    $exists->execute([$d['slug']]);
                    $src = $base . '/' . $d['dir'];
                    if ($exists->fetchColumn() || !is_dir($src)) {
                        continue;
                    }
                    $metaFile = is_file($src . '/plugin.json') ? $src . '/plugin.json' : $src . '/theme.json';
                    $meta = is_file($metaFile) ? (json_decode((string) file_get_contents($metaFile), true) ?: []) : [];
                    $ver = preg_match('/^\d+(\.\d+){0,3}$/', (string) ($meta['version'] ?? '')) ? (string) $meta['version'] : '1.0.0';

                    // 1) zip (kök klasör = dizin adı)
                    $root = basename($src);
                    $stored = 'sc_' . bin2hex(random_bytes(16)) . '.bin';
                    $target = $filesDir . '/' . $stored;
                    $zip = new \ZipArchive();
                    if ($zip->open($target, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
                        throw new \RuntimeException('zip açılamadı: ' . $d['slug']);
                    }
                    $count = 0;
                    $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::LEAVES_ONLY);
                    foreach ($it as $f) {
                        $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($src) + 1));
                        if ($f->isFile() && !preg_match($skip, $rel)) {
                            $zip->addFile($f->getPathname(), $root . '/' . $rel);
                            $count++;
                        }
                    }
                    if (!$zip->close() || $count === 0 || !is_file($target)) {
                        throw new \RuntimeException('zip yazılamadı: ' . $d['slug']);
                    }

                    // 2) görseller: real_screenshot işaretliyse temanın gerçek ekran görüntüsü kapak; yoksa üretilen kapak
                    $coverRel = 'uploads/showcase/bundled-' . $d['slug'] . '-cover';
                    $coverPath = null;
                    $shot = $src . '/screenshot.png';
                    if (!empty($d['real_screenshot']) && is_file($shot) && class_exists(\App\Services\ImageProcessor::class)) {
                        $tmp = sys_get_temp_dir() . '/sc_' . bin2hex(random_bytes(6)) . '.png';
                        if (@copy($shot, $tmp)) {
                            $webp = \App\Services\ImageProcessor::processToWebp($tmp);
                            if ($webp !== null && $putPublic($coverRel . '.webp', (string) file_get_contents($webp))) {
                                $coverPath = $coverRel . '.webp';
                            }
                            @unlink($tmp);
                            if ($webp !== null) {
                                @unlink($webp);
                            }
                        }
                    }
                    if ($coverPath === null && $putPublic($coverRel . '.svg', $coverSvg($d, $ver))) {
                        $coverPath = $coverRel . '.svg';
                    }
                    $featPath = 'uploads/showcase/bundled-' . $d['slug'] . '-features.svg';
                    $featOk = $putPublic($featPath, $featureSvg($d));

                    // 3) kayıtlar
                    $cat = $pdo->prepare('SELECT id FROM showcase_categories WHERE slug = ?');
                    $cat->execute([$d['category']]);
                    $catId = (int) $cat->fetchColumn() ?: null;

                    $pdo->beginTransaction();
                    $insertItem->execute([
                        $ownerId, $catId, $d['type'], $d['slug'], $d['title'], $d['summary'], $d['description'], $d['docs'],
                        'MegaforBB', $coverPath, !empty($d['featured']) ? 1 : 0, $now, $ownerId, $now, $now,
                    ]);
                    $itemId = (int) $pdo->lastInsertId();
                    $insertVer->execute([
                        $itemId, $ownerId, $ver, 'MegaforBB ile birlikte gelen sürüm.', $stored, $root . '-' . $ver . '.zip',
                        (int) filesize($target), (string) hash_file('sha256', $target), $compat, $now, $now,
                    ]);
                    $verId = (int) $pdo->lastInsertId();
                    $pdo->prepare('UPDATE showcase_items SET latest_version_id = ? WHERE id = ?')->execute([$verId, $itemId]);
                    if ($featOk) {
                        $pdo->prepare('INSERT INTO showcase_screenshots (item_id, path, sort_order) VALUES (?, ?, 0)')->execute([$itemId, $featPath]);
                    }
                    $pdo->commit();
                } catch (\Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    if ($stored !== null) {
                        @unlink(($filesDir ?? '') . '/' . $stored);
                    }
                    error_log('[showcase bundled] ' . ($d['slug'] ?? '?') . ': ' . $e->getMessage());
                }
            }
        } catch (\Throwable $e) {
            error_log('[showcase bundled] ' . $e->getMessage());
        }
    },
    'down' => function (\PDO $pdo) {
        // Veri kaybını önlemek için kasıtlı olarak boş.
    },
];
