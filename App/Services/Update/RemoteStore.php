<?php

declare(strict_types=1);

namespace App\Services\Update;

/**
 * Güncelleme sunucusundan SALT-OKUNUR indirme (HTTPS). Adres .env → UPDATE_SERVER_URL (varsayılan: UpdateService::DEFAULT_SERVER_URL).
 * Test için "local:C:\klasor" biçimi yerel bir klasörü sunucu gibi kullanır. İçerik zaten imzalı + şifreli olduğundan
 * düz http:// yalnızca UPDATE_ALLOW_HTTP=1 ile açılır.
 */
final class RemoteStore
{
    public static function baseUrl(): string
    {
        $u = trim((string) env('UPDATE_SERVER_URL', UpdateService::DEFAULT_SERVER_URL));

        return str_starts_with($u, 'local:') ? $u : rtrim($u, '/');
    }

    public function getString(string $name, array $query = []): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'mfu');
        try {
            $this->get($name, $tmp, $query);

            return (string) file_get_contents($tmp);
        } finally {
            @unlink($tmp);
        }
    }

    /** POST (yalnızca özel kanal onayı: sunucudaki tek seferlik bırakmayı silmek için). Yanıt gövdesini döndürür. @param array<string,string> $fields */
    public function post(string $name, array $fields): string
    {
        $base = self::baseUrl();
        if (!str_starts_with($base, 'https://') && !filter_var(env('UPDATE_ALLOW_HTTP', '0'), FILTER_VALIDATE_BOOLEAN)) {
            throw new \RuntimeException(lang('admin.update.err_https_required'));
        }
        $ch = curl_init($base . '/' . $name);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($fields),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_USERAGENT => 'MegaforBB-Updater/' . UpdateService::currentVersion(),
        ]);
        $r = curl_exec($ch);
        curl_close($ch);
        if (!is_string($r)) {
            throw new \RuntimeException(lang('admin.update.err_download', ['name' => $name]));
        }

        return $r;
    }

    /** @param array<string,string> $query manifest isteğinde site özel hash/sürüm bilgisi (yalnızca sayım için) */
    public function get(string $name, string $localPath, array $query = [], ?int $timeout = null): void
    {
        $base = self::baseUrl();
        if (str_starts_with($base, 'local:')) {
            if (!@copy(substr($base, 6) . '/' . $name, $localPath)) {
                throw new \RuntimeException(lang('admin.update.err_download', ['name' => $name]));
            }

            return;
        }
        if (!str_starts_with($base, 'https://') && !filter_var(env('UPDATE_ALLOW_HTTP', '0'), FILTER_VALIDATE_BOOLEAN)) {
            throw new \RuntimeException(lang('admin.update.err_https_required'));
        }
        if (!function_exists('curl_init')) {
            throw new \RuntimeException(lang('admin.update.err_curl_missing'));
        }
        $url = $base . '/' . $name . ($query !== [] ? '?' . http_build_query($query) : '');
        $out = fopen($localPath, 'wb');
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_FILE => $out,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => $timeout ?? ($query !== [] ? 20 : 300), // manifest kısa, paket uzun
            CURLOPT_FAILONERROR => true,
            CURLOPT_HTTPHEADER => ['Cache-Control: no-cache', 'Pragma: no-cache'],
            CURLOPT_USERAGENT => 'MegaforBB-Updater/' . UpdateService::currentVersion(),
        ]);
        $ok = curl_exec($ch);
        $err = curl_error($ch);
        curl_close($ch);
        fclose($out);
        if ($ok === false) {
            @unlink($localPath);
            throw new \RuntimeException(lang('admin.update.err_download', ['name' => $name]) . ($err !== '' ? ' (' . $err . ')' : ''));
        }
    }
}
