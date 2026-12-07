<?php
declare(strict_types=1);

namespace App\Services\Update;

/**
 * Güncelleme paketi şifreleme (libsodium secretstream, 1 MB parçalar) ve manifest imzası (Ed25519).
 * Şifreleme: paket gizliliği + parça bazlı bütünlük. İmza: paketin gerçekten yayıncıdan geldiğinin kanıtı.
 */
final class UpdateCrypto
{
    private const MAGIC = 'MFU1';
    private const CHUNK = 1048576;

    public static function encryptFile(string $in, string $out, string $key): void
    {
        $src = fopen($in, 'rb');
        $dst = fopen($out, 'wb');
        if ($src === false || $dst === false) {
            throw new \RuntimeException(lang('admin.update.err_encrypt_open'));
        }
        [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($key);
        fwrite($dst, self::MAGIC . $header);
        $next = (string) fread($src, self::CHUNK);
        do {
            $cur = $next;
            $next = (string) fread($src, self::CHUNK);
            $tag = $next === '' ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE;
            $c = sodium_crypto_secretstream_xchacha20poly1305_push($state, $cur, '', $tag);
            fwrite($dst, pack('N', strlen($c)) . $c);
        } while ($next !== '');
        fclose($src);
        fclose($dst);
    }

    /** Bozuk, kesik veya yanlış anahtarlı paket için exception atar. */
    public static function decryptFile(string $in, string $out, string $key): void
    {
        $src = fopen($in, 'rb');
        $dst = fopen($out, 'wb');
        if ($src === false || $dst === false) {
            throw new \RuntimeException(lang('admin.update.err_decrypt_open'));
        }
        $hdrLen = SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES;
        $head = (string) fread($src, 4 + $hdrLen);
        if (strlen($head) !== 4 + $hdrLen || substr($head, 0, 4) !== self::MAGIC) {
            throw new \RuntimeException(lang('admin.update.err_pkg_format'));
        }
        $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull(substr($head, 4), $key);
        $final = false;
        while (!feof($src)) {
            $len = fread($src, 4);
            if ($len === '' || $len === false) {
                break;
            }
            if ($final || strlen($len) !== 4) {
                throw new \RuntimeException(lang('admin.update.err_pkg_corrupt'));
            }
            $n = (int) unpack('N', $len)[1];
            $c = (string) fread($src, $n);
            if ($n < 17 || strlen($c) !== $n) {
                throw new \RuntimeException(lang('admin.update.err_pkg_truncated'));
            }
            $r = sodium_crypto_secretstream_xchacha20poly1305_pull($state, $c);
            if ($r === false) {
                throw new \RuntimeException(lang('admin.update.err_pkg_decrypt'));
            }
            fwrite($dst, $r[0]);
            $final = $r[1] === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL;
        }
        fclose($src);
        fclose($dst);
        if (!$final) {
            throw new \RuntimeException(lang('admin.update.err_pkg_incomplete'));
        }
    }

    public static function sign(string $data, string $secretKeyB64): string
    {
        return base64_encode(sodium_crypto_sign_detached($data, (string) base64_decode($secretKeyB64, true)));
    }

    public static function verify(string $data, string $sigB64, string $publicKeyB64): bool
    {
        $sig = base64_decode(trim($sigB64), true);
        $pk = base64_decode($publicKeyB64, true);
        if ($sig === false || $pk === false || strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES || strlen($pk) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            return false;
        }

        return sodium_crypto_sign_verify_detached($sig, $data, $pk);
    }
}
