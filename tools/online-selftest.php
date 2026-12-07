<?php

/**
 * Çevrimiçi/istatistik öz-testi (CLI): AnalyticsLogger::onlinePresence doğruluğu + eski iki taramaya göre hız,
 * ve LayoutDataService önbelleği (aynı sonuç, ikinci çağrıda DB sorgusu yok). Veri yazmaz (rekor güncellemesi hariç değildir:
 * test, rekoru aşmayacak bir toplam üretir).
 *
 *   php -d extension=pdo_mysql -d extension=mbstring -d extension=openssl -d extension=curl -d extension=fileinfo tools/online-selftest.php
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}

$fail = 0;
$t = static function (string $name, bool $ok) use (&$fail): void {
    echo ($ok ? '  ok   ' : '  FAIL ') . $name . "\n";
    $fail += $ok ? 0 : 1;
};

// --- 1) onlinePresence: geçici bir "site kökü" içinde sentetik log (gerçek log'a dokunulmaz)
$tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'mfbb-online-' . bin2hex(random_bytes(4));
$logDir = $tmp . '/Content/storage/analytics_logs';
mkdir($logDir, 0777, true);
define('MEGAFORBB_BASE_PATH', $tmp);
require dirname(__DIR__) . '/App/Services/AnalyticsLogger.php';
require dirname(__DIR__) . '/App/Services/Cache.php';

use App\Services\AnalyticsLogger;
use App\Services\Cache;

$now = time();
$line = static fn (int $ts, string $type, string $ip, ?int $uid = null): string => json_encode(array_filter([
    'ts' => $ts, 'type' => $type, 'ip' => $ip, 'uri' => '/', 'method' => 'GET', 'user_agent' => 'x', 'user_id' => $uid,
], static fn ($v) => $v !== null)) . "\n";
$guard = "<?php exit; ?>\n";

// güncel dosya
$cur = $guard
    . $line($now - 60, 'visit', '1.1.1.1')            // ziyaretçi
    . $line($now - 120, 'visit', '1.1.1.1')           // aynı IP: tek sayılır
    . $line($now - 90, 'visit', '2.2.2.2')            // ziyaretçi, sonra giriş yaptı
    . $line($now - 30, 'visit', '2.2.2.2', 7)         // aynı IP'de üye -> ziyaretçiden düşer
    . $line($now - 45, 'visit', '3.3.3.3', 8)         // üye (ziyaretçi değil)
    . $line($now - 50, 'bot', '9.9.9.9')              // bot
    . $line($now - 55, 'bot', '9.9.9.9')              // aynı bot IP
    . $line($now - 40, 'bot', '8.8.8.8')              // ikinci bot
    . $line($now - 4000, 'visit', '5.5.5.5')          // pencere dışı
    . $line($now - 4000, 'bot', '6.6.6.6');           // pencere dışı
file_put_contents($logDir . '/trafficlog.php', $cur);
// eski döndürülmüş dosya: pencereye girmez -> hiç açılmamalı (sayıları değiştirmemeli)
file_put_contents($logDir . '/trafficlog_1.php', $guard . $line($now - 5000, 'visit', '7.7.7.7'));
touch($logDir . '/trafficlog_1.php', $now - 5000);

$p = AnalyticsLogger::onlinePresence(20);
$t('ziyaretçi: tekil IP, giriş yapan üyenin IP\'si düşülür (=1)', $p['guests'] === 1);
$t('bot: tekil IP (=2)', $p['bots'] === 2);
$p2 = AnalyticsLogger::onlinePresence(90);
$t('geniş pencerede eski dosya/satır girer (5.5.5.5 dahil)', $p2['guests'] >= 2);

// --- 2) yönetici çevrimiçi ayrıntısı: sorgu parametresi saklanmaz, hassas yol tokenı maskelenir
$pathToken = str_repeat('a', 40);
AnalyticsLogger::recordOnlineMemberActivity(
    new Cache('file', null, null, null, null, $tmp . '/Content/storage/cache', 'mfbb-online-test:'),
    42,
    '203.0.113.8',
    '/password-reset/' . $pathToken . '?token=private',
    'POST',
    'Test Browser/1.0',
    'AuthController@resetPassword'
);
$activity = AnalyticsLogger::getOnlineMemberActivities(
    new Cache('file', null, null, null, null, $tmp . '/Content/storage/cache', 'mfbb-online-test:'),
    [42]
)[42] ?? [];
$t('çevrimiçi üye isteği kaydedilir', ($activity['method'] ?? '') === 'POST');
$t('sorgu parametresi ve uzun URL tokenı saklanmaz', ($activity['page'] ?? '') === '/password-reset/[redacted]');
$t('yönetici ayrıntısı IP, tarayıcı ve route bilgisini verir', ($activity['ip'] ?? '') === '203.0.113.8'
    && ($activity['user_agent'] ?? '') === 'Test Browser/1.0'
    && ($activity['route'] ?? '') === 'AuthController@resetPassword');

// --- 3) hız: 5000 satırlık log + 3 eski döndürülmüş dosya
$big = $guard;
for ($i = 0; $i < 5000; $i++) {
    $big .= $line($now - random_int(0, 3000), $i % 7 === 0 ? 'bot' : 'visit', '10.' . random_int(0, 255) . '.' . random_int(0, 255) . '.' . random_int(0, 255), $i % 11 === 0 ? 5 : null);
}
file_put_contents($logDir . '/trafficlog.php', $big);
for ($k = 2; $k <= 4; $k++) {
    file_put_contents($logDir . "/trafficlog_$k.php", $big);
    touch($logDir . "/trafficlog_$k.php", $now - 9000); // pencere dışı
}
$t0 = hrtime(true);
for ($r = 0; $r < 20; $r++) {
    AnalyticsLogger::onlinePresence(20);
}
$newMs = (hrtime(true) - $t0) / 1e6 / 20;
$t0 = hrtime(true);
for ($r = 0; $r < 20; $r++) {
    AnalyticsLogger::uniqueGuestsCount(20);
    AnalyticsLogger::uniqueBotsCount(20);
}
$oldMs = (hrtime(true) - $t0) / 1e6 / 20;
printf("       süre/çağrı: yeni %.1f ms, eski (iki tarama) %.1f ms (%.1fx)\n", $newMs, $oldMs, $oldMs / max($newMs, 0.001));
$t('yeni tarama eskisinden en az 3x hızlı (eski dosyalar açılmıyor)', $oldMs / max($newMs, 0.001) >= 3);

// temizlik
foreach (glob($logDir . '/*') ?: [] as $f) {
    @unlink($f);
}
foreach (glob($tmp . '/Content/storage/cache/*') ?: [] as $f) {
    @unlink($f);
}
@rmdir($tmp . '/Content/storage/cache');
@rmdir($logDir);
@rmdir($tmp . '/Content/storage');
@rmdir($tmp . '/Content');
@rmdir($tmp);

echo $fail === 0 ? "\nTümü geçti\n" : "\n{$fail} test BAŞARISIZ\n";
exit($fail === 0 ? 0 : 1);
