<?php

/**
 * Güvenlik düzeltmeleri öz-testi (CLI, veri yazmaz): TopicAccess görünürlük kuralı + core_sanitize_html/core_sanitize_signature payload'ları.
 *
 *   php -d extension=pdo_mysql -d extension=mbstring -d extension=openssl -d extension=curl -d extension=fileinfo tools/access-selftest.php
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}

$basePath = dirname(__DIR__);
define('MEGAFORBB_BASE_PATH', $basePath);
require $basePath . '/Forecor/Core/env.php';
require $basePath . '/Library/vendor/autoload.php';
foreach (['/Forecor/symmod/symfony.php', '/Forecor/Core/config.php', '/Forecor/laramod/laravel.php'] as $f) {
    if (is_file($basePath . $f)) {
        require $basePath . $f;
    }
}

use App\Models\Forum;
use App\Models\Post;
use App\Models\Topic;
use App\Models\User;
use App\Services\TopicAccess;

$fail = 0;
$t = static function (string $name, bool $ok) use (&$fail): void {
    echo ($ok ? '  ok   ' : '  FAIL ') . $name . "\n";
    $fail += $ok ? 0 : 1;
};

// --- Sanitizer: javascript: URL'leri hiçbir biçimde geçmemeli
$bad = [
    '<iframe src="javascript:alert(1)">',
    '<iframe src="javascript:alert(1)"></iframe>',
    '<a href="javascript:alert(1)" title="x href=/y">k</a>',
    '<a href=" javascript:alert(1)">k</a>',
    '<a href="&#106;avascript:alert(1)">k</a>',
    "<a href=\"java\tscript:alert(1)\">k</a>",
    '<A HREF="JaVaScRiPt:alert(1)">k</A>',
    '<embed src="javascript:alert(1)">',
];
foreach ($bad as $h) {
    $o = core_sanitize_html($h);
    $t('sanitize engeller: ' . substr($h, 0, 50), stripos($o, 'javascript') === false && stripos($o, '<iframe') === false);
}
$t('meşru bağlantı korunur', core_sanitize_html('<a href="https://example.com/a" title="t">k</a>') === '<a href="https://example.com/a" title="t">k</a>');
$t('YouTube embed korunur', str_contains(core_sanitize_html('<iframe src="https://www.youtube.com/embed/abc"></iframe>'), 'youtube.com/embed/abc'));
$t('özellik değerinde ham < > kalmaz', !preg_match('/="[^"]*[<>]/', core_sanitize_html('<span title="x <img src=/x onerror=alert(1)>">x</span>')));
$sig = core_sanitize_signature('<a href="javascript:alert(1)" title="x href=/y" onclick="x()">s</a><b onmouseover=1>b</b>');
$t('imza: javascript:/onclick/onmouseover yok', stripos($sig, 'javascript') === false && stripos($sig, 'on') !== 0 && !preg_match('/\son\w+=/i', $sig));

// --- TopicAccess (kaydedilmemiş modeller; yalnız izin/özel izleyici sorguları DB'ye gider)
$forum = Forum::first();
if (!$forum) {
    echo "  (forum yok, TopicAccess testleri atlandı)\n";
} else {
    $mk = static function (array $a) use ($forum): Topic {
        $x = (new Topic())->forceFill(array_merge(['user_id' => 900001, 'is_private' => 0, 'is_approved' => 1, 'status' => Topic::STATUS_PUBLISHED], $a));
        $x->id = 987654321;
        $x->setRelation('forum', $forum);
        return $x;
    };
    $u = static fn (int $id, int $role): User => (new User())->forceFill(['id' => $id, 'role_id' => $role]);
    $owner = $u(900001, 3);
    $other = $u(900002, 3);
    $admin = $u(900003, 1);

    $t('herkese açık konu: misafir görür', TopicAccess::canView(null, $mk([])));
    $t('özel konu: misafir göremez', !TopicAccess::canView(null, $mk(['is_private' => 1])));
    $t('özel konu: izleyici olmayan üye göremez', !TopicAccess::canView($other, $mk(['is_private' => 1])));
    $t('özel konu: sahibi görür', TopicAccess::canView($owner, $mk(['is_private' => 1])));
    $t('özel konu: yönetici görür', TopicAccess::canView($admin, $mk(['is_private' => 1])));
    $t('onay bekleyen konu: misafir göremez', !TopicAccess::canView(null, $mk(['is_approved' => 0])));
    $t('onay bekleyen konu: sahibi görür', TopicAccess::canView($owner, $mk(['is_approved' => 0])));
    $t('iptal edilmiş konu görünmez', !TopicAccess::canView($admin, $mk(['status' => Topic::STATUS_CANCELLED])));
    $t('zamanlanmış konu: sahibi dışı göremez', !TopicAccess::canView($other, $mk(['status' => Topic::STATUS_SCHEDULED])));
    $p = static fn (array $a): Post => (new Post())->forceFill(array_merge(['user_id' => 900001, 'is_approved' => 1], $a));
    $t('onay bekleyen gönderi: başkası göremez', !TopicAccess::canView($other, $mk([]), $p(['is_approved' => 0])));
    $t('onay bekleyen gönderi: sahibi görür', TopicAccess::canView($owner, $mk([]), $p(['is_approved' => 0])));
    $t('silinmiş gönderi: başkası göremez', !TopicAccess::canView($other, $mk([]), $p(['deleted_at' => now()])));
}

echo $fail === 0 ? "\nTümü geçti\n" : "\n{$fail} test BAŞARISIZ\n";
exit($fail === 0 ? 0 : 1);
