<?php

declare(strict_types=1);

namespace App\Services\Update;

use Illuminate\Database\Capsule\Manager as Capsule;

/**
 * Uzaktan güncelleme motoru (tasarım: rhsistem ile aynı; ayrıntı: GUNCELLEME.md).
 *
 * Güvenlik: manifest Ed25519 ile imzalı; paket XChaCha20 ile şifreli + SHA-256 doğrulamalı; her dosya ayrıca
 * manifestteki hash ile ve (PHP ise) sözdizimi açısından canlıya dokunmadan ÖNCE denetlenir.
 * Dayanıklılık: tek işlem kilidi (flock — süreç ölürse otomatik düşer), bakım modu, DB + dosya yedeği,
 * dosyaları atomik rename ile değiştirme, hata/kesinti halinde otomatik geri alma (bkz. recover()).
 */
final class UpdateService
{
    public const APP = 'megaforbb';
    public const DEFAULT_SERVER_URL = 'https://com.net.tr/MegaforBB';

    // .htaccess bilerek yok: barındırma firmaları buna PHP sürümü/yönlendirme satırları ekler; üzerine yazmak siteyi bozabilir.
    private const ROOT_FILES = ['composer.json', 'composer.lock'];
    private const ALLOWED_DIRS = ['App', 'Forecor', 'Inc', 'Route', 'public', 'Library'];
    private const DENIED_PREFIXES = ['public/uploads/', 'Content/', 'tools/', '.env', '.git'];
    private const PHASE_PROGRESS = ['init' => 2, 'download' => 10, 'decrypt' => 25, 'verify' => 35, 'backup' => 50, 'apply' => 70, 'migrate' => 85, 'check' => 95, 'done' => 100];
    private const KEEP_BACKUPS = 5;
    /** Sürüm dosyaları sona bırakılır: uygulama yarıda kalırsa "yeni sürüm" görünmez. */
    private const LAST_FILE = 'App/Version.php';

    /**
     * Siteye özel (yalnız özel kanaldan güncellenen) yollar: genel güncelleme bunları ASLA silmez. Yayıncı bu yolları genel
     * paketten çıkardığında (release.php, 1.12.9 sonrası) kurulu sitelerde dosyalar kalır; güncellemeleri özel kanaldan gelir.
     */
    private const PRIVATE_PREFIXES = ['Inc/Template/frontend/megaforbb/'];

    public static function isPrivate(string $path): bool
    {
        foreach (self::PRIVATE_PREFIXES as $p) {
            if (str_starts_with($path, $p)) {
                return true;
            }
        }

        return false;
    }

    private static int $actor = 0;

    public static function root(): string
    {
        return dirname(__DIR__, 3);
    }

    /** Content/storage/update[/alt] — web'den erişimi engelleyen .htaccess ile birlikte oluşturulur. */
    public static function dir(string $sub = ''): string
    {
        $base = self::root() . '/Content/storage/update';
        if (!is_dir($base)) {
            @mkdir($base, 0755, true);
            @file_put_contents($base . '/.htaccess', "Require all denied\n");
        }

        return $sub === '' ? $base : $base . '/' . $sub;
    }

    /** Tek kaynak App/Version.php; her çağrıda dosyadan okunur (güncelleme sonrası opcache/sabit bayatlamasın). */
    public static function currentVersion(): string
    {
        $src = (string) @file_get_contents(self::root() . '/App/Version.php');

        return preg_match("/const VERSION = '(\d+\.\d+\.\d+)'/", $src, $m) === 1 ? $m[1] : '0.0.0';
    }

    private static function publicKey(): string
    {
        return (string) env('UPDATE_PUBLIC_KEY', UpdateKeys::PUBLIC_KEY);
    }

    private static function packageKey(): string
    {
        return (string) base64_decode((string) env('UPDATE_PACKAGE_KEY', UpdateKeys::PACKAGE_KEY), true);
    }

    /** Siteye özel kimlik: ilk kullanımda rastgele üretilir, Content/storage altında kalır (güncellemeler dokunmaz). */
    public static function siteHash(): string
    {
        $f = self::dir('site.id');
        $id = is_file($f) ? trim((string) file_get_contents($f)) : '';
        if (preg_match('/^[a-f0-9]{32}$/', $id) !== 1) {
            $id = bin2hex(random_bytes(16));
            @file_put_contents($f, $id, LOCK_EX);
        }
        $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? parse_url((string) env('APP_URL', ''), PHP_URL_HOST) ?? ''));

        return hash('sha256', $host . '|' . $id);
    }

    // ───────────────────────── Ön koşullar ─────────────────────────

    /** @return list<array{label:string,ok:bool,detail:string,critical:bool}> */
    public static function preflight(): array
    {
        $root = self::root();
        $c = [];
        $add = static function (string $label, bool $ok, string $detail = '', bool $critical = true) use (&$c): void {
            $c[] = ['label' => $label, 'ok' => $ok, 'detail' => $detail, 'critical' => $critical];
        };
        $add('PHP curl eklentisi', function_exists('curl_init'), 'php.ini: extension=curl');
        $add('PHP sodium eklentisi', function_exists('sodium_crypto_sign_detached'), 'php.ini: extension=sodium');
        $add('PHP zip eklentisi', class_exists(\ZipArchive::class), 'php.ini: extension=zip');
        $add('PHP zlib eklentisi', function_exists('gzopen'), 'php.ini: extension=zlib');
        $add('Güncelleme sunucusu ve anahtarlar', RemoteStore::baseUrl() !== '' && self::publicKey() !== '' && strlen(self::packageKey()) === 32, 'UPDATE_SERVER_URL, UpdateKeys');
        $bad = [];
        foreach (['', 'App', 'Forecor', 'Inc', 'Route', 'public', 'Content/storage'] as $d) {
            $p = $root . ($d === '' ? '' : '/' . $d);
            if (is_dir($p) && !is_writable($p)) {
                $bad[] = $d === '' ? '(kök)' : $d;
            }
        }
        $add('Dosya yazma izni', $bad === [], $bad === [] ? '' : 'Yazılamıyor: ' . implode(', ', $bad));
        $free = @disk_free_space($root);
        $add('Boş disk alanı', $free === false || $free > 300 * 1048576, $free === false ? '' : round($free / 1048576) . ' MB boş (en az 300 MB gerekir)');
        try {
            $mb = (float) (Capsule::selectOne('SELECT SUM(data_length + index_length) / 1048576 AS mb FROM information_schema.tables WHERE table_schema = DATABASE()')->mb ?? 0);
            $add('Veritabanı boyutu', $mb < 1024, round($mb) . ' MB — çok büyük veritabanlarında yedek alma bakım süresini uzatır', false);
        } catch (\Throwable) {
        }

        return $c;
    }

    // ───────────────────────── Durum / kayıt ─────────────────────────

    /** @return array<string,mixed> */
    private static function readJson(string $file): array
    {
        $d = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return is_array($d) ? $d : [];
    }

    private static function writeJson(string $file, array $data): void
    {
        $tmp = $file . '.tmp';
        file_put_contents($tmp, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
        rename($tmp, $file);
    }

    /** @return array<string,mixed> */
    public static function state(): array
    {
        return self::readJson(self::dir('state.json')) + ['status' => 'idle', 'phase' => '', 'progress' => 0, 'message' => '', 'log' => []];
    }

    /** @param array<string,mixed> $patch */
    private static function setState(array $patch): void
    {
        if (isset($patch['phase']) && !isset($patch['progress'])) {
            $patch['progress'] = self::PHASE_PROGRESS[$patch['phase']] ?? 0;
        }
        $patch['updated_at'] = date('Y-m-d H:i:s');
        self::writeJson(self::dir('state.json'), $patch + self::state());
    }

    private static function log(string $msg): void
    {
        $st = self::state();
        $st['log'][] = date('H:i:s') . ' ' . $msg;
        self::setState(['log' => array_slice($st['log'], -100), 'message' => $msg]);
        $logDir = self::root() . '/Content/storage/logs';
        @mkdir($logDir, 0755, true);
        @file_put_contents($logDir . '/update.log', '[' . date('Y-m-d H:i:s') . '] ' . $msg . PHP_EOL, FILE_APPEND | LOCK_EX);
    }

    /** @return list<array<string,mixed>> */
    public static function history(): array
    {
        return array_reverse(self::readJson(self::dir('history.json')));
    }

    private static function addHistory(string $from, string $to, string $status, string $message): void
    {
        $h = self::readJson(self::dir('history.json'));
        $h[] = ['at' => date('Y-m-d H:i:s'), 'from' => $from, 'to' => $to, 'status' => $status, 'message' => $message, 'user_id' => self::$actor];
        self::writeJson(self::dir('history.json'), array_slice($h, -50));
    }

    /** @return array<string,mixed> son kontrol sonucu (newer, latest, notes, checked_at, error) */
    public static function available(): array
    {
        $a = self::readJson(self::dir('available.json'));
        if (!empty($a['latest']) && version_compare((string) $a['latest'], self::currentVersion(), '<=')) {
            $a['newer'] = false;
        }

        return $a;
    }

    // ───────────────────────── Kilit / bakım modu ─────────────────────────

    /** @return resource|null */
    private static function lock()
    {
        $h = fopen(self::dir('update.lock'), 'c');
        if ($h !== false && flock($h, LOCK_EX | LOCK_NB)) {
            return $h;
        }

        return null;
    }

    private static function unlock($h): void
    {
        if (is_resource($h)) {
            flock($h, LOCK_UN);
            fclose($h);
        }
    }

    public static function isRunning(): bool
    {
        $h = self::lock();
        if ($h === null) {
            return true;
        }
        self::unlock($h);

        return false;
    }

    private static function maintenanceOn(): void
    {
        file_put_contents(self::dir('maintenance.flag'), date('c'));
    }

    private static function maintenanceOff(): void
    {
        @unlink(self::dir('maintenance.flag'));
    }

    /**
     * public/index.php'de her istekte çağrılır. Güncelleme sürerken siteyi 503 ile kilitler;
     * güncelleyici ölmüşse (kilit boşta ama bayrak duruyor) kendiliğinden geri alma/temizleme yapar.
     *
     * @param callable():bool $isAdmin yalnızca bakım sırasında çağrılır
     */
    public static function gate(string $path, callable $isAdmin): void
    {
        if (!is_file(self::dir('maintenance.flag'))) {
            return;
        }
        if (!self::isRunning()) {
            try {
                self::recover();
            } catch (\Throwable $e) {
                error_log('megaforbb update recover: ' . $e->getMessage());
            }
            if (!is_file(self::dir('maintenance.flag'))) {
                return;
            }
        }
        if (str_ends_with($path, '/update/status') && $isAdmin()) {
            return;
        }
        $failed = self::state()['status'] === 'rollback_failed';
        http_response_code(503);
        header('Retry-After: 30');
        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">' . ($failed ? '' : '<meta http-equiv="refresh" content="15">')
            . '<title>Forum güncelleniyor</title></head><body style="font-family:system-ui,sans-serif;max-width:560px;margin:80px auto;padding:0 16px;color:#1e293b">'
            . ($failed
                ? '<h1 style="font-size:22px">Forum bakımda</h1><p>Güncelleme geri alınamadı; yönetici müdahalesi gerekiyor. Lütfen forum yöneticisiyle iletişime geçin.</p>'
                : '<h1 style="font-size:22px">Forum güncelleniyor</h1><p>Kısa süre içinde tekrar kullanılabilir olacak. Bu sayfa otomatik yenilenir.</p>')
            . '</body></html>';
        exit;
    }

    // ───────────────────────── Uzak sunucu / manifest ─────────────────────────

    public static function validPath(string $p): bool
    {
        if ($p === '' || str_contains($p, '\\') || str_contains($p, "\0") || str_starts_with($p, '/') || preg_match('#(^|/)\.\.?(/|$)#', $p)) {
            return false;
        }
        foreach (self::DENIED_PREFIXES as $d) {
            if ($p === rtrim($d, '/') || str_starts_with($p, $d)) {
                return false;
            }
        }
        if (in_array($p, self::ROOT_FILES, true)) {
            return true;
        }

        return in_array(explode('/', $p, 2)[0], self::ALLOWED_DIRS, true) && str_contains($p, '/');
    }

    /** @return array<string,mixed> imzası doğrulanmış manifest */
    private static function fetchManifest(RemoteStore $store): array
    {
        // latest.json = {"payload": "<manifest json metni>", "sig": "<Ed25519>"} — tek dosya, yayın anında atomik.
        // Sorgu parametreleri yalnızca sunucu erişim kaydında sürüm/site sayımı içindir (v=sürüm, s=siteye özel hash, p=PHP).
        $env = json_decode($store->getString('latest.json', ['v' => self::currentVersion(), 's' => self::siteHash(), 'p' => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION]), true);
        $raw = is_array($env) ? (string) ($env['payload'] ?? '') : '';
        if (!is_array($env)) { // sunucu eksik dosyaya da 200 + HTML dönebilir (soft-404)
            throw new \RuntimeException(lang('admin.update.err_no_release'));
        }
        if ($raw === '' || !UpdateCrypto::verify($raw, (string) ($env['sig'] ?? ''), self::publicKey())) {
            throw new \RuntimeException(lang('admin.update.err_bad_signature'));
        }
        $m = json_decode($raw, true);
        if (!is_array($m) || ($m['app'] ?? '') !== self::APP || preg_match('/^\d+\.\d+\.\d+$/', (string) ($m['version'] ?? '')) !== 1
            || preg_match('/^[A-Za-z0-9._-]+$/', (string) ($m['pkg'] ?? '')) !== 1 || preg_match('/^[a-f0-9]{64}$/', (string) ($m['pkg_sha256'] ?? '')) !== 1
            || !is_array($m['files'] ?? null) || (int) ($m['pkg_size'] ?? 0) <= 0) {
            throw new \RuntimeException(lang('admin.update.err_manifest_format'));
        }
        foreach ($m['files'] as $p => $sha) {
            if (!self::validPath((string) $p) || preg_match('/^[a-f0-9]{64}$/', (string) $sha) !== 1) {
                throw new \RuntimeException(lang('admin.update.err_unsafe_path', ['path' => $p]));
            }
        }

        if (isset($m['patch'])) {
            $pt = $m['patch'];
            $okPatch = is_array($pt) && preg_match('/^\d+\.\d+\.\d+$/', (string) ($pt['base'] ?? '')) === 1
                && preg_match('/^[A-Za-z0-9._-]+$/', (string) ($pt['pkg'] ?? '')) === 1 && preg_match('/^[a-f0-9]{64}$/', (string) ($pt['pkg_sha256'] ?? '')) === 1
                && (int) ($pt['pkg_size'] ?? 0) > 0 && is_array($pt['files'] ?? null);
            if (!$okPatch) {
                unset($m['patch']); // bozuk yama bilgisi: tam pakete düş
            }
        }

        return $m;
    }

    /** Yeni sürüm var mı? Sonucu available.json'a yazar (admin paneli uyarısı buradan okur). Hata fırlatmaz. */
    public static function check(): array
    {
        $a = ['checked_at' => date('Y-m-d H:i:s'), 'current' => self::currentVersion(), 'newer' => false, 'latest' => null, 'notes' => [], 'error' => null];
        try {
            $m = self::fetchManifest(new RemoteStore());
            $a['latest'] = $m['version'];
            $a['notes'] = (array) ($m['notes'] ?? []);
            $a['released_at'] = $m['released_at'] ?? null;
            $a['newer'] = version_compare($m['version'], $a['current'], '>');
            if ($a['newer']) {
                self::notifyAdmins($m['version'], $a['notes']);
            }
        } catch (\Throwable $e) {
            $a['error'] = $e->getMessage();
        }
        self::writeJson(self::dir('available.json'), $a);
        try {
            Channel::check(); // özel kanal (yalnız UPDATE_CHANNEL_KEY olan sitede); hata normal kontrolü bozmaz
        } catch (\Throwable) {
        }

        return $a;
    }

    /** Yeni sürüm için yöneticilere (Yönetici rolü) site bildirimi gönderir; aynı sürüm için tekrar göndermez. Hata fırlatmaz. */
    private static function notifyAdmins(string $version, array $notes): void
    {
        try {
            [$x, $y, $z] = array_map('intval', explode('.', $version));
            $key = $x * 1000000 + $y * 1000 + $z; // content_id: sürüm başına tek bildirim
            $msg = 'Yeni forum sürümü hazır: v' . $version . '. Yönetim > Araçlar > Sistem güncelleme sayfasından tek tıkla güncelleyebilirsiniz.'
                . ($notes !== [] ? ' Yenilikler: ' . implode('; ', array_slice(array_map('strval', $notes), 0, 4)) : '');
            foreach (Capsule::table('users')->where('role_id', 1)->pluck('id') as $uid) {
                $exists = Capsule::table('notifications')->where('user_id', $uid)->where('type', 'system_update')->where('content_id', $key)->exists();
                if (!$exists) {
                    \App\Models\Notification::create([
                        'user_id' => $uid,
                        'type' => 'system_update',
                        'content_type' => 'system_update',
                        'content_id' => $key,
                        'data' => json_encode(['message' => mb_substr($msg, 0, 900), 'url' => core_url((string) env('ADMIN_PATH', 'admin') . '/update'), 'version' => $version], JSON_UNESCAPED_UNICODE),
                        'auto_read' => 0,
                    ]);
                }
            }
        } catch (\Throwable $e) {
            error_log('megaforbb update notify: ' . $e->getMessage());
        }
    }

    /** Son kontrolden 24 saat geçtiyse kontrol eder (cron çalışmayan kurulumlar için yedek yol). */
    public static function checkIfDue(): void
    {
        $f = self::dir('available.json');
        if (!is_file($f) || time() - (int) filemtime($f) > 86400) {
            self::check();
        }
    }

    // ───────────────────────── Güncelleme ─────────────────────────

    /**
     * Ön kontrolleri yapar ve kilidi alır. Dönen kilit execute()'a verilir.
     *
     * @return resource
     */
    public static function begin(int $actorId, bool $needsServer = true)
    {
        self::$actor = $actorId;
        // Yalnızca veritabanı güncellemesi uzak sunucu/zip gerektirmez.
        foreach ($needsServer ? self::preflight() : [] as $c) {
            if (!$c['ok'] && $c['critical']) {
                throw new \RuntimeException($c['label'] . ' sorunu: ' . $c['detail']);
            }
        }
        $h = self::lock();
        if ($h === null) {
            throw new \RuntimeException(lang('admin.update.err_busy'));
        }
        try {
            $st = self::state();
            if ($st['status'] === 'running') { // önceki işlem ölmüş: önce onu geri al
                self::recoverLocked($st);
            } elseif ($st['status'] === 'rollback_failed') {
                throw new \RuntimeException(lang('admin.update.err_prev_rollback'));
            }
            self::writeJson(self::dir('state.json'), ['status' => 'running', 'phase' => 'init', 'progress' => 2, 'message' => lang('admin.update.state_starting'), 'log' => [],
                'from' => self::currentVersion(), 'to' => null, 'backup_dir' => null, 'error' => null, 'started_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')]);
        } catch (\Throwable $e) {
            self::unlock($h);
            throw $e;
        }

        return $h;
    }

    /** @param resource $lock begin()'den gelen kilit; iş bitince bırakılır. */
    public static function execute($lock): void
    {
        @ignore_user_abort(true);
        @set_time_limit(0);
        @ini_set('memory_limit', '512M');
        // Uygulama sırasında dosyalar değişecek: sonradan lazım olacak sınıfları eski (çalışan) sürümden şimdi yükle.
        class_exists(DbDumper::class);
        class_exists(MigrationRunner::class);
        $from = self::currentVersion();
        $to = '';
        $work = self::dir('work');
        try {
            self::rrmdir($work);
            mkdir($work . '/stage', 0755, true);

            self::setState(['phase' => 'download']);
            self::log('Sunucuya bağlanılıyor ve sürüm bilgisi doğrulanıyor…');
            $store = new RemoteStore();
            $m = self::fetchManifest($store);
            $to = $m['version'];
            self::setState(['to' => $to]);
            if (!version_compare($to, $from, '>')) {
                throw new \RuntimeException(lang('admin.update.err_up_to_date', ['version' => $from]));
            }
            if (!empty($m['min_version']) && version_compare($from, (string) $m['min_version'], '<')) {
                throw new \RuntimeException(lang('admin.update.err_min_version', ['min' => $m['min_version']]));
            }
            if (!empty($m['requires_php']) && version_compare(PHP_VERSION, (string) $m['requires_php'], '<')) {
                throw new \RuntimeException(lang('admin.update.err_requires_php', ['required' => $m['requires_php'], 'current' => PHP_VERSION]));
            }
            $free = @disk_free_space(self::root());
            if ($free !== false && $free < (int) $m['pkg_size'] * 4 + 100 * 1048576) {
                throw new \RuntimeException(lang('admin.update.err_disk'));
            }

            $root = self::root();
            $changed = $created = $replaced = [];
            foreach ($m['files'] as $p => $sha) {
                $abs = $root . '/' . $p;
                if (!is_file($abs)) {
                    $changed[] = $created[] = $p;
                } elseif (hash_file('sha256', $abs) !== $sha) {
                    $changed[] = $replaced[] = $p;
                }
            }
            // Yama: yalnızca bir önceki sürümden bu sürüme değişen dosyaları içerir. Kurulu sürüm = yama tabanı ve
            // gereken tüm dosyalar yamada varsa küçük paket indirilir; aksi halde tam pakete düşülür.
            $pk = ['pkg' => $m['pkg'], 'pkg_sha256' => $m['pkg_sha256'], 'pkg_size' => (int) $m['pkg_size']];
            $kind = 'tam paket';
            if (isset($m['patch']) && $m['patch']['base'] === $from && array_diff($changed, array_map('strval', $m['patch']['files'])) === []) {
                $pk = ['pkg' => $m['patch']['pkg'], 'pkg_sha256' => $m['patch']['pkg_sha256'], 'pkg_size' => (int) $m['patch']['pkg_size']];
                $kind = 'yama paketi';
            }
            self::log('v' . $to . ' ' . $kind . ' indiriliyor (' . round($pk['pkg_size'] / 1048576, 2) . ' MB)…');
            $enc = $work . '/pkg.enc';
            for ($try = 1; ; $try++) {
                try {
                    $store->get($pk['pkg'], $enc);
                    if (filesize($enc) !== $pk['pkg_size'] || hash_file('sha256', $enc) !== $pk['pkg_sha256']) {
                        throw new \RuntimeException(lang('admin.update.err_pkg_verify'));
                    }
                    break;
                } catch (\Throwable $e) {
                    if ($try >= 3) {
                        throw $e;
                    }
                    self::log('İndirme yeniden deneniyor (' . $try . '/3): ' . $e->getMessage());
                    sleep(2);
                }
            }

            self::setState(['phase' => 'decrypt']);
            self::log('Paket şifresi çözülüyor…');
            UpdateCrypto::decryptFile($enc, $work . '/pkg.zip', self::packageKey());
            @unlink($enc);

            self::setState(['phase' => 'verify']);
            self::log('Dosyalar doğrulanıyor (hash + PHP sözdizimi)…');
            $zip = new \ZipArchive();
            if ($zip->open($work . '/pkg.zip', \ZipArchive::RDONLY) !== true) {
                throw new \RuntimeException(lang('admin.update.err_zip_open'));
            }
            foreach ($changed as $p) {
                $in = $zip->getStream($p);
                if ($in === false) {
                    throw new \RuntimeException(lang('admin.update.err_pkg_missing_file', ['path' => $p]));
                }
                $dest = $work . '/stage/' . $p;
                @mkdir(dirname($dest), 0755, true);
                $out = fopen($dest, 'wb');
                $hc = hash_init('sha256');
                while (($buf = fread($in, 262144)) !== false && $buf !== '') {
                    hash_update($hc, $buf);
                    fwrite($out, $buf);
                }
                fclose($in);
                fclose($out);
                if (!hash_equals($m['files'][$p], hash_final($hc))) {
                    throw new \RuntimeException(lang('admin.update.err_file_hash', ['path' => $p]));
                }
                if (str_ends_with($p, '.php')) {
                    try {
                        token_get_all((string) file_get_contents($dest), TOKEN_PARSE);
                    } catch (\ParseError $e) {
                        throw new \RuntimeException(lang('admin.update.err_php_syntax', ['path' => $p, 'error' => $e->getMessage()]));
                    }
                }
            }
            $zip->close();

            // Silinecekler: yalnızca önceki güncellemenin kendi kurduğu (installed.json) ve yeni pakette artık olmayan dosyalar.
            // Kullanıcının eklediği eklenti/tema dosyaları installed.json'da olmadığı için asla silinmez.
            $installed = self::readJson(self::dir('installed.json'));
            $deleted = [];
            foreach (array_keys((array) ($installed['files'] ?? [])) as $p) {
                if (!isset($m['files'][$p]) && self::validPath((string) $p) && is_file($root . '/' . $p) && !self::isPrivate((string) $p)
                    && (!str_starts_with((string) $p, 'Library/vendor/') || !empty($m['includes_vendor']))) {
                    $deleted[] = (string) $p;
                }
            }
            self::log(count($changed) . ' dosya değişecek, ' . count($deleted) . ' dosya silinecek.');

            // ── Yedek (canlıya dokunmadan önce) ──
            self::setState(['phase' => 'backup']);
            self::maintenanceOn();
            $bdir = $root . '/Content/storage/backups/update-' . $from . '-to-' . $to . '-' . date('Ymd-His');
            @mkdir($bdir, 0755, true);
            @file_put_contents(dirname($bdir) . '/.htaccess', "Require all denied\n");
            self::setState(['backup_dir' => $bdir]);
            self::log('Veritabanı yedekleniyor…');
            $db = DbDumper::dump($bdir . '/db.sql.gz');
            if (!DbDumper::verify($bdir . '/db.sql.gz', $db['statements'])) {
                throw new \RuntimeException(lang('admin.update.err_db_backup_verify'));
            }
            self::log('Dosyalar yedekleniyor…');
            $toBackup = array_merge($replaced, $deleted);
            if ($toBackup !== []) {
                $bz = new \ZipArchive();
                if ($bz->open($bdir . '/files.zip', \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
                    throw new \RuntimeException(lang('admin.update.err_file_backup_create'));
                }
                foreach ($toBackup as $p) {
                    $bz->addFile($root . '/' . $p, $p);
                }
                if (!$bz->close()) {
                    throw new \RuntimeException(lang('admin.update.err_file_backup_write'));
                }
                $bz->open($bdir . '/files.zip', \ZipArchive::RDONLY);
                $okCount = $bz->numFiles === count($toBackup);
                $bz->close();
                if (!$okCount) {
                    throw new \RuntimeException(lang('admin.update.err_file_backup_verify'));
                }
            }
            self::writeJson($bdir . '/meta.json', ['from' => $from, 'to' => $to, 'created' => $created, 'restore' => $toBackup,
                'tables' => $db['tables'], 'statements' => $db['statements'], 'complete' => true]);

            // ── Uygulama ──
            self::setState(['phase' => 'apply']);
            self::log('Dosyalar uygulanıyor…');
            usort($changed, static fn ($a, $b) => ($a === self::LAST_FILE) <=> ($b === self::LAST_FILE));
            foreach ($changed as $p) {
                $in = fopen($work . '/stage/' . $p, 'rb');
                self::writeAtomic($root . '/' . $p, $in);
                fclose($in);
            }
            foreach ($deleted as $p) {
                @unlink($root . '/' . $p);
            }
            self::clearCaches();

            self::setState(['phase' => 'migrate']);
            self::log('Veritabanı yapısı güncelleniyor (migrate)…');
            self::log('Migrate tamamlandı: ' . MigrationRunner::run());

            self::setState(['phase' => 'check']);
            self::log('Sağlık kontrolü…');
            foreach ($m['files'] as $p => $sha) {
                if (!is_file($root . '/' . $p) || hash_file('sha256', $root . '/' . $p) !== $sha) {
                    throw new \RuntimeException(lang('admin.update.err_post_verify', ['path' => $p]));
                }
            }
            Capsule::select('SELECT 1');
            if (!Capsule::schema()->hasTable('users')) {
                throw new \RuntimeException(lang('admin.update.err_db_health'));
            }
            if (self::currentVersion() !== $to) {
                throw new \RuntimeException(lang('admin.update.err_version_mismatch', ['current' => self::currentVersion(), 'expected' => $to]));
            }

            self::writeJson(self::dir('installed.json'), ['version' => $to, 'files' => $m['files'], 'installed_at' => date('c')]);
            self::addHistory($from, $to, 'success', 'Güncelleme tamamlandı.');
            self::pruneBackups($root . '/Content/storage/backups');
            self::clearCaches();
            self::maintenanceOff();
            self::setState(['status' => 'success', 'phase' => 'done', 'message' => lang('admin.update.state_updated_to', ['version' => $to])]);
            self::log('Tamamlandı: v' . $from . ' → v' . $to);
            self::check(); // available.json'u yeni duruma getir
        } catch (\Throwable $e) {
            self::fail($e, $from, $to);
        } finally {
            self::rrmdir($work);
            self::unlock($lock);
        }
    }

    /**
     * Özel kanal güncellemesi (bkz. Channel): tek seferlik, siteye özel bırakma. Sürüm numarası DEĞİŞMEZ.
     * Akış normal güncellemeyle aynıdır (doğrula → bakım → yedek → uygula → migrate → sağlık → geri alma); fark: manifest ve paket
     * kanal kapısından gelir, paket kanal anahtarıyla çözülür, başarıdan sonra sunucudaki bırakma silinir (ack).
     *
     * @param resource $lock begin()'den gelen kilit
     */
    public static function executeChannel($lock): void
    {
        @ignore_user_abort(true);
        @set_time_limit(0);
        @ini_set('memory_limit', '512M');
        class_exists(DbDumper::class);
        class_exists(MigrationRunner::class);
        $from = $to = self::currentVersion();
        $work = self::dir('work');
        $id = '';
        try {
            $key = Channel::key();
            if ($key === '') {
                throw new \RuntimeException(lang('admin.update.channel_no_key'));
            }
            self::rrmdir($work);
            mkdir($work . '/stage', 0755, true);

            self::setState(['phase' => 'download', 'to' => $to]);
            self::log('Özel kanal: sunucuya bağlanılıyor ve bırakma doğrulanıyor…');
            $m = Channel::fetchManifest($key);
            if ($m === null) {
                throw new \RuntimeException(lang('admin.update.channel_none'));
            }
            $id = (string) $m['id'];
            if (in_array($id, (array) Channel::state()['applied'], true)) {
                throw new \RuntimeException(lang('admin.update.channel_already', ['id' => $id]));
            }
            if (!empty($m['requires_version']) && version_compare($from, (string) $m['requires_version'], '<')) {
                throw new \RuntimeException(lang('admin.update.err_min_version', ['min' => $m['requires_version']]));
            }
            if (!empty($m['requires_php']) && version_compare(PHP_VERSION, (string) $m['requires_php'], '<')) {
                throw new \RuntimeException(lang('admin.update.err_requires_php', ['required' => $m['requires_php'], 'current' => PHP_VERSION]));
            }
            $free = @disk_free_space(self::root());
            if ($free !== false && $free < (int) $m['pkg_size'] * 4 + 100 * 1048576) {
                throw new \RuntimeException(lang('admin.update.err_disk'));
            }

            $root = self::root();
            $changed = $created = $replaced = [];
            foreach ($m['files'] as $p => $sha) {
                $abs = $root . '/' . $p;
                if (!is_file($abs)) {
                    $changed[] = $created[] = (string) $p;
                } elseif (hash_file('sha256', $abs) !== $sha) {
                    $changed[] = $replaced[] = (string) $p;
                }
            }
            self::log('Özel kanal "' . $id . '" indiriliyor (' . round((int) $m['pkg_size'] / 1048576, 2) . ' MB)…');
            $enc = $work . '/pkg.enc';
            for ($try = 1; ; $try++) {
                try {
                    Channel::download($key, (string) $m['pkg'], $enc);
                    if (filesize($enc) !== (int) $m['pkg_size'] || hash_file('sha256', $enc) !== $m['pkg_sha256']) {
                        throw new \RuntimeException(lang('admin.update.err_pkg_verify'));
                    }
                    break;
                } catch (\Throwable $e) {
                    if ($try >= 3) {
                        throw $e;
                    }
                    self::log('İndirme yeniden deneniyor (' . $try . '/3): ' . $e->getMessage());
                    sleep(2);
                }
            }

            self::setState(['phase' => 'decrypt']);
            self::log('Paket şifresi çözülüyor…');
            UpdateCrypto::decryptFile($enc, $work . '/pkg.zip', Channel::packageKey($key));
            @unlink($enc);

            self::setState(['phase' => 'verify']);
            self::log('Dosyalar doğrulanıyor (hash + PHP sözdizimi)…');
            $zip = new \ZipArchive();
            if ($zip->open($work . '/pkg.zip', \ZipArchive::RDONLY) !== true) {
                throw new \RuntimeException(lang('admin.update.err_zip_open'));
            }
            foreach ($changed as $p) {
                $in = $zip->getStream($p);
                if ($in === false) {
                    throw new \RuntimeException(lang('admin.update.err_pkg_missing_file', ['path' => $p]));
                }
                $dest = $work . '/stage/' . $p;
                @mkdir(dirname($dest), 0755, true);
                $out = fopen($dest, 'wb');
                $hc = hash_init('sha256');
                while (($buf = fread($in, 262144)) !== false && $buf !== '') {
                    hash_update($hc, $buf);
                    fwrite($out, $buf);
                }
                fclose($in);
                fclose($out);
                if (!hash_equals($m['files'][$p], hash_final($hc))) {
                    throw new \RuntimeException(lang('admin.update.err_file_hash', ['path' => $p]));
                }
                if (str_ends_with($p, '.php')) {
                    try {
                        token_get_all((string) file_get_contents($dest), TOKEN_PARSE);
                    } catch (\ParseError $e) {
                        throw new \RuntimeException(lang('admin.update.err_php_syntax', ['path' => $p, 'error' => $e->getMessage()]));
                    }
                }
            }
            $zip->close();
            self::log(count($changed) . ' dosya değişecek (kanal silme yapmaz).');

            // ── Yedek ──
            self::setState(['phase' => 'backup']);
            self::maintenanceOn();
            $bdir = $root . '/Content/storage/backups/update-ch-' . preg_replace('/[^A-Za-z0-9._-]/', '', $id) . '-' . date('Ymd-His');
            @mkdir($bdir, 0755, true);
            @file_put_contents(dirname($bdir) . '/.htaccess', "Require all denied\n");
            self::setState(['backup_dir' => $bdir]);
            self::log('Veritabanı yedekleniyor…');
            $db = DbDumper::dump($bdir . '/db.sql.gz');
            if (!DbDumper::verify($bdir . '/db.sql.gz', $db['statements'])) {
                throw new \RuntimeException(lang('admin.update.err_db_backup_verify'));
            }
            if ($replaced !== []) {
                $bz = new \ZipArchive();
                if ($bz->open($bdir . '/files.zip', \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
                    throw new \RuntimeException(lang('admin.update.err_file_backup_create'));
                }
                foreach ($replaced as $p) {
                    $bz->addFile($root . '/' . $p, $p);
                }
                if (!$bz->close()) {
                    throw new \RuntimeException(lang('admin.update.err_file_backup_write'));
                }
                $bz->open($bdir . '/files.zip', \ZipArchive::RDONLY);
                $okCount = $bz->numFiles === count($replaced);
                $bz->close();
                if (!$okCount) {
                    throw new \RuntimeException(lang('admin.update.err_file_backup_verify'));
                }
            }
            self::writeJson($bdir . '/meta.json', ['from' => $from, 'to' => $to, 'created' => $created, 'restore' => $replaced,
                'tables' => $db['tables'], 'statements' => $db['statements'], 'complete' => true]);

            // ── Uygulama ──
            self::setState(['phase' => 'apply']);
            self::log('Dosyalar uygulanıyor…');
            foreach ($changed as $p) {
                $in = fopen($work . '/stage/' . $p, 'rb');
                self::writeAtomic($root . '/' . $p, $in);
                fclose($in);
            }
            self::clearCaches();

            self::setState(['phase' => 'migrate']);
            self::log('Veritabanı yapısı güncelleniyor (migrate)…');
            self::log('Migrate tamamlandı: ' . MigrationRunner::run());

            self::setState(['phase' => 'check']);
            self::log('Sağlık kontrolü…');
            foreach ($m['files'] as $p => $sha) {
                if (!is_file($root . '/' . $p) || hash_file('sha256', $root . '/' . $p) !== $sha) {
                    throw new \RuntimeException(lang('admin.update.err_post_verify', ['path' => $p]));
                }
            }
            Capsule::select('SELECT 1');
            if (!Capsule::schema()->hasTable('users')) {
                throw new \RuntimeException(lang('admin.update.err_db_health'));
            }

            Channel::markApplied($id);
            self::addHistory($from, $to, 'success', 'Özel kanal: ' . $id . ' uygulandı.');
            self::pruneBackups($root . '/Content/storage/backups');
            self::clearCaches();
            self::maintenanceOff();
            self::setState(['status' => 'success', 'phase' => 'done', 'message' => lang('admin.update.channel_done', ['id' => $id])]);
            self::log('Tamamlandı: özel kanal "' . $id . '".');
            // Tek seferlik: sunucudaki bırakma silinir (başarısızlık güncellemeyi bozmaz; id kaydı yeniden uygulamayı zaten engeller).
            self::log(Channel::acknowledge($key) ? 'Sunucudaki bırakma silindi.' : 'UYARI: sunucudaki bırakma silinemedi (yeniden uygulanmaz; yayıncıya bildirin).');
            Channel::check();
        } catch (\Throwable $e) {
            self::fail($e, $from, $to);
        } finally {
            self::rrmdir($work);
            self::unlock($lock);
        }
    }

    /** Derlenmiş rota önbelleği, Twig şablon önbelleği ve opcache: yeni kod/şablonlar hemen devreye girsin. */
    private static function clearCaches(): void
    {
        $storage = self::root() . '/Content/storage';
        foreach ([\Forecor\Core\Router::ROUTES_CACHE_FILENAME, \Forecor\Core\Router::ROUTES_LEGACY_CACHE_FILENAME] as $n) {
            @unlink($storage . '/cache/' . $n);
        }
        if (is_dir($storage . '/views')) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($storage . '/views', \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $f) {
                if ($f->isFile() && $f->getBasename() !== '.htaccess') {
                    @unlink($f->getPathname());
                }
            }
        }
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
    }

    /** @return array{pending:list<string>} bekleyen = henüz çalışmamış migrasyon dosyaları */
    public static function migrateStatus(): array
    {
        try {
            return ['pending' => MigrationRunner::pending()];
        } catch (\Throwable) {
            return ['pending' => []];
        }
    }

    /** Veritabanı yedeği alıp bekleyen migrasyonları çalıştırır; hata/kesinti halinde yalnızca veritabanını geri yükler. @param resource $lock */
    public static function executeMigrate($lock): void
    {
        @ignore_user_abort(true);
        @set_time_limit(0);
        class_exists(DbDumper::class);
        $v = self::currentVersion();
        try {
            self::setState(['phase' => 'backup', 'to' => $v]);
            self::maintenanceOn();
            $bdir = self::root() . '/Content/storage/backups/migrate-' . date('Ymd-His');
            @mkdir($bdir, 0755, true);
            @file_put_contents(dirname($bdir) . '/.htaccess', "Require all denied\n");
            self::setState(['backup_dir' => $bdir]);
            self::log('Veritabanı yedekleniyor…');
            $db = DbDumper::dump($bdir . '/db.sql.gz');
            if (!DbDumper::verify($bdir . '/db.sql.gz', $db['statements'])) {
                throw new \RuntimeException(lang('admin.update.err_db_backup_verify'));
            }
            self::writeJson($bdir . '/meta.json', ['from' => $v, 'to' => $v, 'created' => [], 'restore' => [], 'tables' => $db['tables'], 'statements' => $db['statements'], 'complete' => true]);
            self::setState(['phase' => 'migrate']);
            self::log('Veritabanı yapısı güncelleniyor (migrate)…');
            $out = MigrationRunner::run();
            Capsule::select('SELECT 1');
            self::addHistory($v, $v, 'success', 'Veritabanı güncellendi.');
            self::maintenanceOff();
            self::setState(['status' => 'success', 'phase' => 'done', 'message' => lang('admin.update.state_db_updated') . ' ' . $out]);
            self::log('Tamamlandı.');
        } catch (\Throwable $e) {
            self::fail($e, $v, $v);
        } finally {
            self::unlock($lock);
        }
    }

    private static function fail(\Throwable $e, string $from, string $to): void
    {
        $st = self::state();
        $err = $e->getMessage();
        self::setState(['error' => $err]);
        self::log('HATA: ' . $err);
        try {
            if (self::rollback($st)) {
                self::log('Değişiklikler geri alındı; forum önceki sürümde çalışıyor.');
            }
            self::maintenanceOff();
            self::setState(['status' => in_array($st['phase'], ['apply', 'migrate', 'check'], true) ? 'rolled_back' : 'failed', 'message' => $err]);
            self::addHistory($from, $to, 'failed', $err);
        } catch (\Throwable $r) {
            self::log('GERİ ALMA BAŞARISIZ: ' . $r->getMessage());
            self::setState(['status' => 'rollback_failed', 'message' => lang('admin.update.state_rollback_failed', ['error' => $r->getMessage(), 'backup' => $st['backup_dir'] ?? '?'])]);
            self::addHistory($from, $to, 'rollback_failed', $r->getMessage());
            // bakım bayrağı bilerek açık bırakılır: bozuk durumda kullanıcı veri yazmasın
        }
    }

    /** İşlem ortasında ölmüş güncellemeyi geri alır (kilit alınabiliyorsa). */
    public static function recover(): void
    {
        $h = self::lock();
        if ($h === null) {
            return;
        }
        try {
            $st = self::state();
            if ($st['status'] === 'running') {
                self::recoverLocked($st);
            } elseif ($st['status'] !== 'rollback_failed') {
                self::maintenanceOff();
            }
        } finally {
            self::unlock($h);
        }
    }

    /** @param array<string,mixed> $st */
    private static function recoverLocked(array $st): void
    {
        $from = (string) ($st['from'] ?? '');
        $to = (string) ($st['to'] ?? '');
        try {
            self::log('Yarım kalmış güncelleme tespit edildi; otomatik geri alınıyor…');
            self::rollback($st);
            self::maintenanceOff();
            self::setState(['status' => 'rolled_back', 'message' => lang('admin.update.state_interrupted')]);
            self::addHistory($from, $to, 'failed', 'Süreç kesildi, otomatik geri alındı.');
        } catch (\Throwable $r) {
            self::setState(['status' => 'rollback_failed', 'message' => lang('admin.update.state_rollback_failed', ['error' => $r->getMessage(), 'backup' => $st['backup_dir'] ?? '?'])]);
            self::addHistory($from, $to, 'rollback_failed', $r->getMessage());
        }
        self::rrmdir(self::dir('work'));
    }

    /**
     * Yedekten dosyaları (ve migrate aşamasına gelindiyse veritabanını) geri yükler.
     *
     * @param array<string,mixed> $st
     * @return bool geri yükleme yapıldı mı
     */
    private static function rollback(array $st): bool
    {
        $phase = (string) ($st['phase'] ?? '');
        $bdir = (string) ($st['backup_dir'] ?? '');
        if (!in_array($phase, ['apply', 'migrate', 'check'], true) || $bdir === '' || !is_file($bdir . '/meta.json')) {
            return false; // canlı sisteme henüz dokunulmadı
        }
        $meta = self::readJson($bdir . '/meta.json');
        if (empty($meta['complete'])) {
            return false;
        }
        $root = self::root();
        if (!empty($meta['restore'])) {
            $zip = new \ZipArchive();
            if ($zip->open($bdir . '/files.zip', \ZipArchive::RDONLY) !== true) {
                throw new \RuntimeException(lang('admin.update.err_backup_open'));
            }
            foreach ($meta['restore'] as $p) {
                $in = $zip->getStream($p);
                if ($in === false) {
                    throw new \RuntimeException(lang('admin.update.err_backup_missing', ['path' => $p]));
                }
                self::writeAtomic($root . '/' . $p, $in);
                fclose($in);
            }
            $zip->close();
        }
        foreach ($meta['created'] as $p) {
            @unlink($root . '/' . $p);
        }
        if (in_array($phase, ['migrate', 'check'], true)) {
            DbDumper::restore($bdir . '/db.sql.gz', $meta['tables']);
        }
        self::clearCaches();

        return true;
    }

    // ───────────────────────── Yardımcılar ─────────────────────────

    /** @param resource $in */
    private static function writeAtomic(string $dest, $in): void
    {
        @mkdir(dirname($dest), 0755, true);
        $tmp = $dest . '.mfu-tmp';
        $out = fopen($tmp, 'wb');
        if ($out === false || stream_copy_to_stream($in, $out) === false || !fclose($out)) {
            @unlink($tmp);
            throw new \RuntimeException(lang('admin.update.err_write', ['path' => $dest]));
        }
        if (!rename($tmp, $dest)) {
            @unlink($tmp);
            throw new \RuntimeException(lang('admin.update.err_replace', ['path' => $dest]));
        }
    }

    private static function rrmdir(string $d): void
    {
        if (!is_dir($d)) {
            return;
        }
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($d, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $f) {
            $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($d);
    }

    private static function pruneBackups(string $dir): void
    {
        $all = glob($dir . '/update-*', GLOB_ONLYDIR) ?: [];
        sort($all);
        foreach (array_slice($all, 0, max(0, count($all) - self::KEEP_BACKUPS)) as $old) {
            self::rrmdir($old);
        }
    }
}
