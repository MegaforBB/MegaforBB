<?php

declare(strict_types=1);

namespace App\Services\Update;

/**
 * Özel güncelleme kanalı (yalnızca .env → UPDATE_CHANNEL_KEY olan site, örn. megaforbb.org).
 *
 * Nasıl çalışır:
 *  - Yayıncı `tools/release.php channel-publish` ile TEK SEFERLİK bir "bırakma" (drop) yükler: imzalı manifest + şifreli paket,
 *    sunucuda `_ch/<sha256('mfbb-channel|'+anahtar)>/` altına konur. Anahtar sunucuda saklanmaz; klasör adı anahtarı vermez.
 *  - Site, kapı betiği `channel.php` üzerinden (anahtarı HTTPS ile göndererek) manifesti ve paketi indirir. Anahtarı bilmeyen biri
 *    ne manifesti ne paketi görebilir ({} döner); kapı olmadan klasör adı tahmin edilemez.
 *  - Güncelleme başarıyla uygulanınca site `ack` çağırır: sunucudaki bırakma SİLİNİR. Başarısız olursa bırakma yerinde kalır (yeniden denenir).
 *  - Manifest, normal sürümlerle AYNI Ed25519 anahtarıyla imzalıdır; paket, kanal anahtarından türetilen anahtarla şifrelidir.
 *    Kanal anahtarı ele geçirilse bile sahte paket yüklenemez (imza), yalnızca bırakma okunabilir/silinebilir.
 *  - Kanal sürüm numarasını DEĞİŞTİRMEZ; her bırakmanın benzersiz bir kimliği (id) vardır ve aynı id ikinci kez uygulanmaz.
 */
final class Channel
{
    public static function key(): string
    {
        $k = trim((string) env('UPDATE_CHANNEL_KEY', ''));

        return preg_match('/^[A-Za-z0-9]{32,80}$/', $k) === 1 ? $k : '';
    }

    public static function enabled(): bool
    {
        return self::key() !== '';
    }

    /** Sunucudaki bırakma klasörünün adı (anahtardan türer; anahtar sunucuda tutulmaz). */
    public static function dirHash(string $key): string
    {
        return hash('sha256', 'mfbb-channel|' . $key);
    }

    /** Kanal paketinin şifre anahtarı (32 bayt): kanal anahtarına bağlı, genel paket anahtarından farklı. */
    public static function packageKey(string $key): string
    {
        return sodium_crypto_generichash('mfbb-channel-pkg|' . $key, '', 32);
    }

    private static function stateFile(): string
    {
        return UpdateService::dir('channel.json');
    }

    /** @return array<string,mixed> */
    public static function state(): array
    {
        $f = self::stateFile();
        $d = is_file($f) ? json_decode((string) file_get_contents($f), true) : null;

        return (is_array($d) ? $d : []) + ['applied' => [], 'pending' => null, 'checked_at' => null, 'error' => null];
    }

    /** @param array<string,mixed> $s */
    private static function save(array $s): void
    {
        $f = self::stateFile();
        file_put_contents($f . '.tmp', json_encode($s, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
        rename($f . '.tmp', $f);
    }

    public static function markApplied(string $id): void
    {
        $s = self::state();
        $s['applied'] = array_slice(array_values(array_unique(array_merge((array) $s['applied'], [$id]))), -200);
        $s['pending'] = null;
        self::save($s);
    }

    // ───────────────────────── Sunucu ile konuşma ─────────────────────────

    private static function localDir(string $key): ?string
    {
        $base = RemoteStore::baseUrl();

        return str_starts_with($base, 'local:') ? substr($base, 6) . '/_ch/' . self::dirHash($key) : null;
    }

    /** Manifest zarfını (latest.json biçimi) döndürür; bırakma yoksa null. */
    private static function fetchEnvelope(string $key): ?array
    {
        $local = self::localDir($key);
        if ($local !== null) {
            $raw = is_file($local . '/latest.json') ? (string) file_get_contents($local . '/latest.json') : '';
        } else {
            $store = new RemoteStore();
            $raw = $store->getString('channel.php', ['a' => 'm', 'k' => $key]);
        }
        $env = json_decode($raw, true);

        return is_array($env) && isset($env['payload'], $env['sig']) ? $env : null;
    }

    /**
     * İmzası ve biçimi doğrulanmış bekleyen bırakma manifesti ya da null.
     *
     * @return array<string,mixed>|null
     */
    public static function fetchManifest(string $key): ?array
    {
        $env = self::fetchEnvelope($key);
        if ($env === null) {
            return null;
        }
        $raw = (string) $env['payload'];
        if (!UpdateCrypto::verify($raw, (string) $env['sig'], (string) env('UPDATE_PUBLIC_KEY', UpdateKeys::PUBLIC_KEY))) {
            throw new \RuntimeException(lang('admin.update.err_bad_signature'));
        }
        $m = json_decode($raw, true);
        if (!is_array($m) || ($m['app'] ?? '') !== UpdateService::APP || empty($m['channel'])
            || preg_match('/^[A-Za-z0-9._-]{3,64}$/', (string) ($m['id'] ?? '')) !== 1
            || preg_match('/^[A-Za-z0-9._-]+\.pkg$/', (string) ($m['pkg'] ?? '')) !== 1 || preg_match('/^[a-f0-9]{64}$/', (string) ($m['pkg_sha256'] ?? '')) !== 1
            || !is_array($m['files'] ?? null) || $m['files'] === [] || (int) ($m['pkg_size'] ?? 0) <= 0) {
            throw new \RuntimeException(lang('admin.update.err_manifest_format'));
        }
        foreach ($m['files'] as $p => $sha) {
            if (!UpdateService::validPath((string) $p) || preg_match('/^[a-f0-9]{64}$/', (string) $sha) !== 1) {
                throw new \RuntimeException(lang('admin.update.err_unsafe_path', ['path' => $p]));
            }
        }

        return $m;
    }

    /** Paketi indirir (kapı betiği üzerinden). */
    public static function download(string $key, string $pkg, string $dest): void
    {
        $local = self::localDir($key);
        if ($local !== null) {
            if (!@copy($local . '/' . $pkg, $dest)) {
                throw new \RuntimeException(lang('admin.update.err_download', ['name' => $pkg]));
            }

            return;
        }
        (new RemoteStore())->get('channel.php', $dest, ['a' => 'p', 'k' => $key, 'n' => $pkg], 300);
    }

    /** Başarılı uygulamadan sonra sunucudaki bırakmayı siler. Hata fırlatmaz; sonucu döndürür. */
    public static function acknowledge(string $key): bool
    {
        try {
            $local = self::localDir($key);
            if ($local !== null) {
                foreach (glob($local . '/*') ?: [] as $f) {
                    @unlink($f);
                }
                @rmdir($local);

                return !is_dir($local);
            }
            $r = json_decode((new RemoteStore())->post('channel.php', ['a' => 'ack', 'k' => $key]), true);

            return is_array($r) && !empty($r['ok']);
        } catch (\Throwable) {
            return false;
        }
    }

    /** Bekleyen bırakma var mı? Sonucu channel.json'a yazar. Hata fırlatmaz; kanal kapalıysa null döner. */
    public static function check(): ?array
    {
        $key = self::key();
        if ($key === '') {
            return null;
        }
        $s = self::state();
        $s['checked_at'] = date('Y-m-d H:i:s');
        $s['error'] = null;
        $s['pending'] = null;
        try {
            $m = self::fetchManifest($key);
            if ($m !== null && !in_array((string) $m['id'], (array) $s['applied'], true)) {
                $s['pending'] = [
                    'id' => (string) $m['id'],
                    'title' => (string) ($m['title'] ?? $m['id']),
                    'notes' => array_values(array_map('strval', (array) ($m['notes'] ?? []))),
                    'created' => (string) ($m['created'] ?? ''),
                    'files' => count($m['files']),
                    'requires_version' => (string) ($m['requires_version'] ?? ''),
                ];
            }
        } catch (\Throwable $e) {
            $s['error'] = $e->getMessage();
        }
        self::save($s);

        return $s;
    }
}
