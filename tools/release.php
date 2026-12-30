<?php

declare(strict_types=1);

/**
 * İmzalı güncelleme paketi üretir (App\Services\Update\UpdateService'in beklediği biçimde).
 *
 *   php tools/release.php keygen   → yeni imza anahtarı (proje DIŞINA yazılır)
 *   php tools/release.php build    → App/Version.php sürümü için latest.json + .pkg (Content/storage/release-out/)
 *
 * Çıkan iki dosya güncelleme sunucusuna elle yüklenir: önce .pkg, sonra latest.json.
 * Gizli anahtar yolu: MFBB_SIGN_KEY ortam değişkeni, yoksa ~/.megaforbb/imza.key
 * shortcut: yama paketi, özel kanal ve otomatik yükleme yok; paket boyutu/yükleme sorun olursa eklenir.
 */

use App\Services\Update\UpdateCrypto;
use App\Services\Update\UpdateKeys;
use App\Services\Update\UpdateService;

$root = dirname(__DIR__);
foreach (['UpdateCrypto', 'UpdateKeys', 'UpdateService'] as $class) {
    require $root . '/App/Services/Update/' . $class . '.php';
}

function fail(string $msg): never
{
    fwrite(STDERR, 'HATA: ' . $msg . "\n");
    exit(1);
}

$keyFile = getenv('MFBB_SIGN_KEY') ?: (getenv('USERPROFILE') ?: getenv('HOME')) . '/.megaforbb/imza.key';
$cmd = $argv[1] ?? '';

if ($cmd === 'keygen') {
    if (file_exists($keyFile)) {
        fail($keyFile . ' zaten var; üzerine yazılmaz.');
    }
    is_dir(dirname($keyFile)) || mkdir(dirname($keyFile), 0700, true);
    $pair = sodium_crypto_sign_keypair();
    file_put_contents($keyFile, base64_encode(sodium_crypto_sign_secretkey($pair))) || fail('anahtar yazılamadı');
    @chmod($keyFile, 0600);
    echo "Gizli anahtar: $keyFile  (YEDEKLEYİN, kimseyle paylaşmayın)\n";
    echo 'Açık anahtar (UpdateKeys::PUBLIC_KEY): ' . base64_encode(sodium_crypto_sign_publickey($pair)) . "\n";
    exit;
}

if ($cmd !== 'build') {
    fail('kullanım: php tools/release.php keygen|build');
}

$secret = is_file($keyFile) ? trim((string) file_get_contents($keyFile)) : fail($keyFile . ' bulunamadı');
$public = base64_encode(sodium_crypto_sign_publickey_from_secretkey((string) base64_decode($secret, true)));
if ($public !== UpdateKeys::PUBLIC_KEY) {
    fail('gizli anahtar, UpdateKeys::PUBLIC_KEY ile eşleşmiyor.');
}

preg_match("/const VERSION = '(\d+\.\d+\.\d+)'/", (string) file_get_contents($root . '/App/Version.php'), $v) || fail('sürüm okunamadı');
$version = $v[1];
$entry = (require $root . '/App/changelog.php')[$version] ?? fail("App/changelog.php içinde $version girişi yok.");

$paths = ['composer.json', 'composer.lock'];
foreach (['App', 'Forecor', 'Inc', 'Route', 'public', 'Library'] as $dir) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        $paths[] = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
    }
}
$paths = array_values(array_filter($paths, static fn (string $p) => UpdateService::validPath($p) && !UpdateService::isPrivate($p) && $p !== 'public/.htaccess'));
sort($paths);

$out = $root . '/Content/storage/release-out';
is_dir($out) || mkdir($out, 0755, true);
$pkg = "megaforbb-$version.pkg";
$zipFile = "$out/$pkg.zip";

$zip = new ZipArchive();
$zip->open($zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true || fail('zip açılamadı');
$files = [];
foreach ($paths as $p) {
    $data = (string) file_get_contents("$root/$p");
    // Windows çalışma kopyası CRLF'dir; yayınlanan sürümler LF (vendor dosyalarına dokunulmaz).
    if (!str_starts_with($p, 'Library/vendor/') && preg_match('/\.(php|twig|js|css|json|lock|html|md|txt|svg)$/', $p)) {
        $data = str_replace("\r\n", "\n", $data);
    }
    $files[$p] = hash('sha256', $data);
    $zip->addFromString($p, $data);
}
$zip->close() || fail('zip yazılamadı');
UpdateCrypto::encryptFile($zipFile, "$out/$pkg", (string) base64_decode(UpdateKeys::PACKAGE_KEY, true));
unlink($zipFile);

$payload = json_encode([
    'app' => 'megaforbb',
    'version' => $version,
    'released_at' => date('c'),
    'notes' => $entry['summary'] ?? [],
    'requires_php' => '8.2.0',
    'includes_vendor' => true,
    'pkg' => $pkg,
    'pkg_sha256' => hash_file('sha256', "$out/$pkg"),
    'pkg_size' => filesize("$out/$pkg"),
    'files' => $files,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
$sig = UpdateCrypto::sign($payload, $secret);
UpdateCrypto::verify($payload, $sig, UpdateKeys::PUBLIC_KEY) || fail('imza doğrulanamadı');
file_put_contents("$out/latest.json", json_encode(['payload' => $payload, 'sig' => $sig], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)) || fail('latest.json yazılamadı');

echo "v$version: " . count($files) . " dosya, " . round(filesize("$out/$pkg") / 1048576, 1) . " MB → $out\n";
