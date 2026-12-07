<?php

/**
 * Regresyon öz sınaması (CLI). Sunucu ya da MySQL gerekmez (bellek içi SQLite).
 *
 *   php -d extension=pdo_sqlite -d extension=mbstring tools/regression-selftest.php
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}

$base = dirname(__DIR__);
define('MEGAFORBB_BASE_PATH', $base);
require $base . '/Forecor/Core/env.php';
require $base . '/Forecor/Core/helpers.php';
require $base . '/Library/vendor/autoload.php';

use App\Core\TemplateEngine;
use App\Services\LayoutDataService;
use Illuminate\Database\Capsule\Manager as DB;

$fail = 0;
$t = static function (string $name, bool $ok, string $got = '') use (&$fail): void {
    echo ($ok ? '  ok   ' : '  FAIL ') . $name . ($ok || $got === '' ? '' : "  -> {$got}") . "\n";
    $fail += $ok ? 0 : 1;
};

$db = new DB();
$db->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
$db->setAsGlobal();
$db->bootEloquent();
// şablon motoru etkin tema ve eklentileri ayarlardan okur
DB::schema()->create('settings', function ($c) {
    $c->string('key');
    $c->text('value')->nullable();
});
// bağlantılarda kullanıcı adı görünen adres modu
DB::table('settings')->insert(['key' => 'sef_url_mode', 'value' => 'slug']);

// --- 1) url_encode: Twig'in yerleşiği gibi hem metin hem dizi (sorgu dizesi) kabul etmeli
echo "url_encode filtresi\n";
$render = static function (string $tpl) use ($base): string {
    try {
        $twig = (new TemplateEngine($base, 'admin'))->getTwig();

        return $twig->createTemplate($tpl)->render([]);
    } catch (\Throwable $e) {
        return 'HATA: ' . $e->getMessage();
    }
};
$out = $render("{% autoescape false %}{{ {q: 'a b', role: 0, page: 2}|url_encode }}{% endautoescape %}");
$t('dizi sorgu dizesine çevrilir (kullanıcılar sayfalaması)', $out === 'q=a%20b&role=0&page=2', $out);
$out = $render("{% autoescape false %}{{ 'a b/c'|url_encode }}{% endautoescape %}");
$t('metin eskisi gibi kodlanır', $out === 'a%20b%2Fc', $out);
$out = $render('[{{ missing|url_encode }}]');
$t('null boş döner', $out === '[]', $out);

try {
    $out = (new TemplateEngine($base, 'admin'))->getTwig()->render('users/_pager.html.twig', [
        'adminPath' => 'admin', 'page' => 2, 'pages' => 3, 'f' => ['q' => 'ali', 'role' => 0, 'status' => '', 'per' => 50],
    ]);
} catch (\Throwable $e) {
    $out = 'HATA: ' . $e->getMessage();
}
$t('kullanıcılar sayfalayıcısı önceki/sonraki bağlantısını üretir', str_contains($out, 'per=50&amp;page=1') && str_contains($out, 'per=50&amp;page=3'), $out);

// --- 2)"son kayıt olan üye": en büyük id değil, en yeni kayıt tarihi
echo "son kayıt olan üye\n";
DB::schema()->create('users', function ($c) {
    $c->increments('id');
    $c->string('username');
    $c->integer('is_banned')->default(0);
    $c->integer('is_suspended')->default(0);
    $c->dateTime('closed_at')->nullable();
    $c->dateTime('email_verified_at')->nullable();
    $c->dateTime('created_at')->nullable();
    $c->dateTime('deleted_at')->nullable();
    $c->string('url_key')->nullable();
});
foreach (['topics', 'posts'] as $table) {
    DB::schema()->create($table, function ($c) {
        $c->increments('id');
        $c->integer('topic_id')->nullable();
        $c->dateTime('deleted_at')->nullable();
    });
}
DB::schema()->create('forum_stats', function ($c) {
    $c->integer('id');
    $c->integer('total_topics')->default(0);
    $c->integer('total_posts')->default(0);
    $c->integer('total_members')->default(0);
    $c->integer('last_member_id')->nullable();
    $c->string('last_member_username')->nullable();
    $c->dateTime('updated_at')->nullable();
});
DB::table('users')->insert([
    ['id' => 1, 'username' => 'yonetici', 'is_banned' => 0, 'created_at' => '2024-01-01 10:00:00'],
    ['id' => 2, 'username' => 'yeni_uye', 'is_banned' => 0, 'created_at' => '2026-11-11 10:00:00'],
    // dışarıdan aktarılan/birleştirilen hesap: id büyük, kayıt tarihi eski
    ['id' => 900, 'username' => 'aktarilan_eski', 'is_banned' => 0, 'created_at' => '2024-05-05 10:00:00'],
    ['id' => 901, 'username' => 'yasakli', 'is_banned' => 1, 'created_at' => '2026-12-01 10:00:00'],
]);
DB::table('users')->where('id', '!=', 2)->update(['email_verified_at' => '2024-01-01 00:00:00']);
// 'yeni_uye' e-postasını henüz doğrulamadı ama kayıtlı; kapatılan hesap ise sayılmaz
DB::table('users')->insert(['id' => 902, 'username' => 'kapatilan', 'closed_at' => '2026-12-02 00:00:00', 'created_at' => '2026-12-02 00:00:00']);
DB::table('topics')->insert([['id' => 1, 'deleted_at' => null], ['id' => 2, 'deleted_at' => '2026-01-01 00:00:00']]);
DB::table('posts')->insert([['id' => 1, 'topic_id' => 1], ['id' => 2, 'topic_id' => 1], ['id' => 3, 'topic_id' => 2]]);

$app = new class () extends \Forecor\Core\Application {
    public function __construct()
    {
    }

    public function getSetting(string $key, $default = null)
    {
        // canlıdaki gibi: e-posta doğrulaması zorunlu
        return $key === 'registration_require_email_verification' ? '1' : $default;
    }
};
if (!function_exists('now')) {
    function now()
    {
        return \Illuminate\Support\Carbon::now();
    }
}
$stats = (new LayoutDataService($app))->recalculateForumStatsTotals();
$t('en yeni kayıtlı aktif üye gösterilir', $stats['last_member_username'] === 'yeni_uye', (string) $stats['last_member_username']);
// birikmeli sayaçlar kaymış olsa da alt bilgi gerçek tabloları göstermeli
DB::table('forum_stats')->where('id', 1)->update(['total_topics' => 174, 'total_posts' => 296]);
$live = (new LayoutDataService($app))->getStats();
$t('alt bilgi üyesi de aynı', $live->last_member_username === 'yeni_uye', (string) $live->last_member_username);
$t('üye sayısı yasaklı/kapatılmış dışındaki kayıtlı hesaplar (=3)', (int) $live->total_members === 3, (string) $live->total_members);
$t('konu sayısı gerçek tablodan (=1)', (int) $live->total_topics === 1, (string) $live->total_topics);
$t('mesaj sayısı gerçek tablodan (=2)', (int) $live->total_posts === 2, (string) $live->total_posts);

// --- 3) üye bağlantısı tam tur: üretilen adres yönlendirilince AYNI üye bulunmalı
echo "üye bağlantısı\n";
$router = new \Forecor\Core\Router(app_url_base_path());
$router->get('/member/{username}', 'MemberController@profile');
$router->get('/member/{username}/about', 'MemberController@about');
$router->get('/blog/yazar/{username}', 'BlogController@author');
$id = 1000;
foreach (['ali_veli', 'selin baran', 'Mina"', 'İbrahimsarac', 'Şükrü Öz', 'by.yigido-58', 'tuncer.yilmaz', 'soru?isareti', 'yuzde%25', 'duz'] as $name) {
    DB::table('users')->insert(['id' => ++$id, 'username' => $name, 'created_at' => '2020-01-01 00:00:00']);
    $user = \App\Models\User::find($id);
    // şablonlardaki iki kullanım: member_url_path(u) ve username|e('url')
    foreach (['yardımcı' => member_url_path($user), 'şablon' => rawurlencode($name)] as $how => $path) {
        $url = core_url('member/' . $path);
        $match = $router->match('GET', $url);
        $found = $match ? resolve_member((string) ($match['params'][0] ?? '')) : null;
        $t("{$name} ({$how})", $found !== null && (int) $found->id === $id, $url);
    }
}
$match = $router->match('GET', core_url('member/' . rawurlencode('selin baran') . '/about'));
$t('alt sayfa (about) da çözülür', ($match['params'][0] ?? '') === 'selin baran', json_encode($match));
$match = $router->match('GET', core_url('blog/yazar/' . rawurlencode('ali_veli')));
$t('blog yazar sayfası adı korur', ($match['params'][0] ?? '') === 'ali_veli', json_encode($match));
$t('diğer yollar eskisi gibi slug olur', url_path_sanitize('forum/Şükrü Öz') === 'forum/sukru-oz', url_path_sanitize('forum/Şükrü Öz'));

// --- 4) lisans ibaresi: her temanın alt bilgisi MegaforBB ve Megabre'yi içerir
echo "alt bilgi ibaresi\n";
foreach (glob($base . '/Inc/Template/frontend/*/views/footer.html.twig') as $footer) {
    $theme = basename(dirname($footer, 2));
    $t("{$theme}: ortak ibare parçası çağrılıyor", str_contains((string) file_get_contents($footer), "include 'partials/credit.html.twig'"));
}
$out = (string) file_get_contents($base . '/Inc/Template/frontend/default/views/partials/credit.html.twig');
$t('ibare parçası iki adı da taşır', str_contains($out, '>MegaforBB</a>') && str_contains($out, '>Megabre</a>'));

echo $fail === 0 ? "TÜMÜ GEÇTİ\n" : "{$fail} BAŞARISIZ\n";
exit($fail === 0 ? 0 : 1);
