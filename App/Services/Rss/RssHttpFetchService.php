<?php

declare(strict_types=1);

namespace App\Services\Rss;

/**
 * Basit HTTP GET (Guzzle yok); RSS URL'lerini çeker.
 */
class RssHttpFetchService
{
    private const UA = 'MegaforBB-RssImporter/1.0 (+https://www.php.net/)';

    public function get(string $url, int $timeoutSeconds = 20): ?string
    {
        $url = trim($url);
        if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }
        if (!preg_match('#^https?://#i', $url)) {
            return null;
        }

        // SSRF: her adımda host'u çöz, yalnızca genel (public) IP'ye izin ver, IP'yi CURLOPT_RESOLVE ile sabitle
        // (DNS rebinding) ve yönlendirmeleri elle, yeniden doğrulayarak izle.
        if (!function_exists('curl_init')) {
            return null;
        }
        for ($hop = 0; $hop <= 5; ++$hop) {
            $parts = parse_url($url);
            $host = is_array($parts) ? trim((string) ($parts['host'] ?? ''), '[]') : '';
            $scheme = strtolower((string) ($parts['scheme'] ?? ''));
            if ($host === '' || !in_array($scheme, ['http', 'https'], true)) {
                return null;
            }
            $port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
            $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
            if ($ips === []) {
                return null;
            }
            foreach ($ips as $ip) {
                if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                    return null;
                }
            }
            $ch = curl_init($url);
            if ($ch === false) {
                return null;
            }
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_HEADER => true,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_RESOLVE => [$host . ':' . $port . ':' . (str_contains($ips[0], ':') ? '[' . $ips[0] . ']' : $ips[0])],
                CURLOPT_CONNECTTIMEOUT => $timeoutSeconds,
                CURLOPT_TIMEOUT => $timeoutSeconds,
                CURLOPT_USERAGENT => self::UA,
                CURLOPT_SSL_VERIFYPEER => true,
            ]);
            $resp = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $hdrLen = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
            curl_close($ch);
            if (!is_string($resp)) {
                return null;
            }
            if ($code >= 300 && $code < 400) {
                if (!preg_match('/^Location:\s*(\S+)/mi', substr($resp, 0, $hdrLen), $m)) {
                    return null;
                }
                $loc = $m[1];
                if (!preg_match('#^https?://#i', $loc)) {
                    $loc = $scheme . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '') . '/' . ltrim($loc, '/');
                }
                $url = $loc;
                continue;
            }
            $body = substr($resp, $hdrLen);
            if ($body === '' || $code >= 400) {
                return null;
            }

            return $body;
        }

        return null;
    }
}
