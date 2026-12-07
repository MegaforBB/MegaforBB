<?php

declare(strict_types=1);

/**
 * Vitrin: yeni eklentileri listeler.
 *  1) Blog (ücretsiz): her forumda, kendi kurulu dizininden zip üretilerek (Inc/Plugin/Showcase/bundled.php girdisi).
 *  2) SEO Pro (ücretli, 15 USD): YALNIZCA .env içinde SHOWCASE_LIST_SEOPRO=1 olan sitede (ana site). İsteğe bağlı
 *     SHOWCASE_SEOPRO_NOTE = alıcıya gösterilen ödeme talimatı (IBAN vb.), SHOWCASE_SEOPRO_URL = harici satın alma bağlantısı (https).
 * Kapak yok: kapaksız kaynaklar düz renkli monogram kapak alır (ekran görüntüsü/gradyan üretilmez).
 * Tekrar çalıştırılabilir (slug varsa atlanır) ve ASLA exception fırlatmaz (hata = güncellemenin geri alınması olurdu).
 */
return [
    'up' => function (\PDO $pdo) {
        try {
            $base = defined('MEGAFORBB_BASE_PATH') ? (string) MEGAFORBB_BASE_PATH : dirname(__DIR__, 3);
            $base = rtrim(str_replace('\\', '/', $base), '/');
            if ($pdo->query("SHOW TABLES LIKE 'showcase_items'")->fetchColumn() === false || !class_exists(\ZipArchive::class)) {
                return;
            }
            $ownerId = (int) $pdo->query('SELECT id FROM users WHERE role_id = 1 ORDER BY id LIMIT 1')->fetchColumn();
            if ($ownerId <= 0) {
                return;
            }
            $now = date('Y-m-d H:i:s');
            $compat = class_exists(\App\Version::class) ? \App\Version::VERSION : null;
            $filesDir = $base . '/Content/storage/showcase/files';
            if (!is_dir($filesDir)) {
                @mkdir($filesDir, 0775, true);
            }
            @file_put_contents(dirname($filesDir) . '/.htaccess', "Require all denied\nDeny from all\n");
            $skip = '#(^|/)(\.git|\.svn|node_modules|\.idea|\.vscode|tests)(/|$)|(\.log|\.bak|\.tmp|Thumbs\.db|\.DS_Store)$#i';

            /** zip üretir; başarıda [dosya adı, boyut, sha256]. $extra: ['zip içi yol' => 'disk yolu'], $texts: ['zip içi yol' => metin]. */
            $makeZip = static function (string $src, string $root, array $extra = [], array $texts = []) use ($filesDir, $skip): array {
                $stored = 'sc_' . bin2hex(random_bytes(16)) . '.bin';
                $target = $filesDir . '/' . $stored;
                $zip = new \ZipArchive();
                if ($zip->open($target, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
                    throw new \RuntimeException('zip açılamadı: ' . $root);
                }
                $count = 0;
                foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::LEAVES_ONLY) as $f) {
                    $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($src) + 1));
                    if ($f->isFile() && !preg_match($skip, $rel)) {
                        $zip->addFile($f->getPathname(), $root . '/' . $rel);
                        $count++;
                    }
                }
                foreach ($extra as $inZip => $disk) {
                    $zip->addFile($disk, $inZip);
                    $count++;
                }
                foreach ($texts as $inZip => $txt) {
                    $zip->addFromString($inZip, $txt);
                    $count++;
                }
                if (!$zip->close() || $count === 0 || !is_file($target)) {
                    throw new \RuntimeException('zip yazılamadı: ' . $root);
                }

                return [$stored, (int) filesize($target), (string) hash_file('sha256', $target)];
            };

            $catId = static function (string $slug) use ($pdo): ?int {
                $q = $pdo->prepare('SELECT id FROM showcase_categories WHERE slug = ?');
                $q->execute([$slug]);

                return ((int) $q->fetchColumn()) ?: null;
            };
            $exists = static function (string $slug) use ($pdo): bool {
                $q = $pdo->prepare('SELECT 1 FROM showcase_items WHERE slug = ?');
                $q->execute([$slug]);

                return (bool) $q->fetchColumn();
            };
            $pluginVer = static function (string $dir): string {
                $meta = is_file($dir . '/plugin.json') ? (json_decode((string) file_get_contents($dir . '/plugin.json'), true) ?: []) : [];

                return preg_match('/^\d+(\.\d+){0,3}$/', (string) ($meta['version'] ?? '')) ? (string) $meta['version'] : '1.0.0';
            };
            /** Öğe + sürüm kaydı (tek transaction). */
            $insert = static function (array $item, string $ver, string $zipName, array $zipInfo) use ($pdo, $ownerId, $now, $compat): void {
                $pdo->beginTransaction();
                try {
                    $pdo->prepare('INSERT INTO showcase_items
                        (user_id, category_id, type, slug, title, summary, description, docs, license, cover_path, status, gate, price_cents, currency, purchase_mode, external_url, seller_note, view_count, download_count, is_featured, published_at, approved_by, created_at, updated_at)
                        VALUES (?, ?, \'plugin\', ?, ?, ?, ?, ?, ?, NULL, \'published\', ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?)')->execute([
                        $ownerId, $item['category_id'], $item['slug'], $item['title'], $item['summary'], $item['description'], $item['docs'], 'MegaforBB',
                        $item['gate'], $item['price_cents'], $item['currency'], $item['purchase_mode'], $item['external_url'], $item['seller_note'],
                        $item['views'], $item['downloads'], $now, $ownerId, $now, $now,
                    ]);
                    $itemId = (int) $pdo->lastInsertId();
                    $pdo->prepare('INSERT INTO showcase_versions
                        (item_id, user_id, version, changelog, file_stored, file_orig_name, file_ext, file_size, file_sha256, compat_min, status, download_count, created_at, updated_at)
                        VALUES (?, ?, ?, ?, ?, ?, \'zip\', ?, ?, ?, \'published\', ?, ?, ?)')->execute([
                        $itemId, $ownerId, $ver, $item['title'] . ' ' . $ver . ' eklenti paketi.', $zipInfo[0], $zipName, $zipInfo[1], $zipInfo[2], $compat, $item['downloads'], $now, $now,
                    ]);
                    $verId = (int) $pdo->lastInsertId();
                    $pdo->prepare('UPDATE showcase_items SET latest_version_id = ? WHERE id = ?')->execute([$verId, $itemId]);
                    $pdo->commit();
                } catch (\Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    throw $e;
                }
            };

            // 1) Blog (ücretsiz, her forumda)
            try {
                $defsFile = $base . '/Inc/Plugin/Showcase/bundled.php';
                $src = $base . '/Inc/Plugin/Blog';
                $d = null;
                foreach ((array) (is_file($defsFile) ? require $defsFile : []) as $row) {
                    if (($row['slug'] ?? '') === 'blog-eklentisi') {
                        $d = $row;
                    }
                }
                if ($d !== null && is_dir($src) && !$exists('blog-eklentisi')) {
                    $ver = $pluginVer($src);
                    $zipInfo = $makeZip($src, 'Blog');
                    try {
                        $insert([
                            'slug' => 'blog-eklentisi', 'title' => $d['title'], 'summary' => $d['summary'], 'description' => $d['description'], 'docs' => $d['docs'],
                            'category_id' => $catId($d['category']), 'gate' => 'login', 'price_cents' => 0, 'currency' => 'POINTS', 'purchase_mode' => 'points',
                            'external_url' => null, 'seller_note' => null, 'views' => random_int(160, 520), 'downloads' => random_int(9, 38),
                        ], $ver, 'Blog-' . $ver . '.zip', $zipInfo);
                    } catch (\Throwable $e) {
                        @unlink($filesDir . '/' . $zipInfo[0]);
                        throw $e;
                    }
                }
            } catch (\Throwable $e) {
                error_log('[showcase blog listing] ' . $e->getMessage());
            }

            // 2) SEO Pro (ücretli): yalnız ana sitede, .env ile açılır
            try {
                $flag = $_ENV['SHOWCASE_LIST_SEOPRO'] ?? $_SERVER['SHOWCASE_LIST_SEOPRO'] ?? getenv('SHOWCASE_LIST_SEOPRO');
                $src = $base . '/Inc/Plugin/SeoPro';
                if ((string) $flag === '1' && is_dir($src) && !$exists('seo-pro')) {
                    $ver = $pluginVer($src);
                    $note = trim((string) ($_ENV['SHOWCASE_SEOPRO_NOTE'] ?? $_SERVER['SHOWCASE_SEOPRO_NOTE'] ?? getenv('SHOWCASE_SEOPRO_NOTE')));
                    $url = trim((string) ($_ENV['SHOWCASE_SEOPRO_URL'] ?? $_SERVER['SHOWCASE_SEOPRO_URL'] ?? getenv('SHOWCASE_SEOPRO_URL')));
                    $url = preg_match('~^https://[^\s\'"<>]{1,240}$~', $url) ? $url : null;
                    $fv = class_exists(\App\Version::class) ? \App\Version::VERSION : '1.0.0';
                    $migs = [];
                    foreach (glob($base . '/App/Database/migrations/*seo_*.php') ?: [] as $m) {
                        $migs['migrations/' . basename($m)] = $m;
                    }
                    $guide = "SEO Pro {$ver}\n\n1. SeoPro klasörünü Inc/Plugin/ altına kopyalayın.\n2. migrations/ içindeki dosyaları App/Database/migrations/ altına kopyalayın ve Yönetim → Sistem güncelleme sayfasından veritabanını güncelleyin (ya da php Forecor/bin/migrate.php).\n3. Yönetim → Araçlar → Eklentiler'den SEO Pro'yu etkinleştirin.\n\nGereksinim: MegaforBB {$fv}+, PHP 8.2+.\n";
                    $zipInfo = $makeZip($src, 'SeoPro', $migs, ['KURULUM.txt' => $guide]);
                    try {
                        $insert([
                            'slug' => 'seo-pro', 'title' => 'SEO Pro',
                            'summary' => 'Kategori, forum ve konu bazında başlık, meta, robots, canonical ve şema yönetimi; sitemap, yönlendirme ve 404 izleme.',
                            'description' => "SEO Pro, MegaforBB için kapsamlı bir SEO eklentisidir. Her kategori, forum, alt forum, makale kategorisi, döküman bölümü ve konu türü için ayrı başlık şablonu, meta açıklama, H1, robots yönergeleri, canonical, Open Graph/Twitter ve JSON-LD şema tanımlayabilir; ayarlar konu > forum > üst forum > kategori > genel sırasıyla devralınır.\n\nGerçek lastmod'lu ve noindex sayfaları dışlayan sitemap, robots.txt yönetimi ve test aracı, 301/302/410 yönlendirmeleri, 404 izleme, SEO denetimi ve puanı, CSV içe/dışa aktarma ile SERP önizleme dahildir. Güvenlik freni yanlışlıkla tüm siteyi noindex yapmayı engeller.",
                            'docs' => "KURULUM\nZip içindeki SeoPro klasörünü Inc/Plugin/ altına, migrations/ içindeki dosyaları App/Database/migrations/ altına kopyalayın; Yönetim → Sistem güncelleme sayfasından veritabanını güncelleyin ve Yönetim → Araçlar → Eklentiler'den etkinleştirin.\n\nGEREKSİNİM\nMegaforBB {$fv}+, PHP 8.2+.\n\nKULLANIM\nYönetim → Eklentiler → SEO Pro: Genel, Şablonlar, Forumlar & Kategoriler, Konu/Sayfa/Üye, Sitemap, Robots.txt, Yönlendirmeler, 404 İzleme, Denetim, İçe/Dışa Aktar, Araçlar.\n\nNOT\nYerel/staging ortamda (APP_ENV=local) tüm sayfalar otomatik noindex olur; canlıda APP_ENV=Production kullanın.",
                            'category_id' => $catId('eklenti-seo') ?? $catId('eklenti-topluluk'), 'gate' => 'purchase', 'price_cents' => 1500, 'currency' => 'USD',
                            'purchase_mode' => 'manual', 'external_url' => $url,
                            'seller_note' => mb_substr($note !== '' ? $note : 'Satın almak için ödeme bilgilerini isteyin: siparişinizi oluşturun, yönetici sizinle iletişime geçsin.', 0, 500),
                            'views' => random_int(380, 640), 'downloads' => random_int(12, 31),
                        ], $ver, 'SeoPro-' . $ver . '.zip', $zipInfo);
                    } catch (\Throwable $e) {
                        @unlink($filesDir . '/' . $zipInfo[0]);
                        throw $e;
                    }
                }
            } catch (\Throwable $e) {
                error_log('[showcase seopro listing] ' . $e->getMessage());
            }
        } catch (\Throwable $e) {
            error_log('[showcase listing] ' . $e->getMessage());
        }
    },
    'down' => function (\PDO $pdo) {
        // Veri kaybını önlemek için kasıtlı olarak boş.
    },
];
