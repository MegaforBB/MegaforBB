# MegaforBB Eklenti Geliştirme Kılavuzu

> Sürüm: MegaforBB 1.12.x · Dil: Türkçe · Hedef kitle: MegaforBB için eklenti yazan geliştiriciler
>
> Bu kılavuzdaki her bilgi çekirdek kaynak koduna ve çalışan eklentilere (Vitrin, Blog, SEO Pro, İdea Panosu) dayanır.
> Kodda doğrulayamadığım yerler **⚠ Doğrulanmadı / Dikkat** notuyla işaretlidir.

---

## İçindekiler

1. [Mimariye genel bakış](#1-mimariye-genel-bakış)
2. [Hızlı başlangıç: 10 dakikada "Merhaba" eklentisi](#2-hızlı-başlangıç-10-dakikada-merhaba-eklentisi)
3. [Eklenti yapısı ve yaşam döngüsü](#3-eklenti-yapısı-ve-yaşam-döngüsü)
4. [plugin.json ve plugin.php referansı](#4-pluginjson-ve-pluginphp-referansı)
5. [Hook sistemi: Action, Filter, Event](#5-hook-sistemi-action-filter-event)
6. [Hook kataloğu (tam liste)](#6-hook-kataloğu-tam-liste)
7. [Yönlendirme (routes.php)](#7-yönlendirme-routesphp)
8. [Kontrolörler](#8-kontrolörler)
9. [Görünümler (Twig) ve tema uyumu](#9-görünümler-twig-ve-tema-uyumu)
10. [Çeviri sistemi](#10-çeviri-sistemi)
11. [Veritabanı: migrasyon, model, ayarlar](#11-veritabanı-migrasyon-model-ayarlar)
12. [İzinler ve yetkilendirme](#12-izinler-ve-yetkilendirme)
13. [Çekirdek API referansı](#13-çekirdek-api-referansı)
14. [Bildirimler (UserAlertService)](#14-bildirimler-useralertservice)
15. [Entegrasyon tarifleri](#15-entegrasyon-tarifleri)
16. [Çekirdek sınıf genişletme (XFCP)](#16-çekirdek-sınıf-genişletme-xfcp)
17. [Güvenlik kontrol listesi](#17-güvenlik-kontrol-listesi)
18. [Önbellek ve performans](#18-önbellek-ve-performans)
19. [Test ve hata ayıklama](#19-test-ve-hata-ayıklama)
20. [Dağıtım ve sürümleme](#20-dağıtım-ve-sürümleme)
21. [Sık yapılan hatalar (gerçek vakalardan)](#21-sık-yapılan-hatalar-gerçek-vakalardan)
22. [Tam örnek: "Notlar" eklentisi](#22-tam-örnek-notlar-eklentisi)
23. [Ek: hızlı başvuru tabloları](#23-ek-hızlı-başvuru-tabloları)

---

## 1. Mimariye genel bakış

MegaforBB, Symfony (HttpFoundation, Routing, DI, EventDispatcher, Security-CSRF) ve Laravel'in veritabanı katmanı
(Eloquent, `illuminate/database`) bileşenlerini kendi çekirdeği **Forecor** üzerinde birleştirir. Şablon motoru **Twig 3**'tür.

```
public/index.php          ön denetleyici (tüm web istekleri)
public/cron.php           zamanlanmış görevler (token ile)
Forecor/Core/             Application, Router, Event, Events, helpers.php, SessionManager
Forecor/Config/events.php çekirdek olay→dinleyici haritası
Forecor/bin/migrate.php   CLI migrasyon çalıştırıcı
App/Controllers|Models|Services|Events|Listeners|Config|Core   çekirdek uygulama
App/Database/migrations/  TÜM migrasyonlar (çekirdek + eklentiler) burada
Inc/Module/<Ad>/          çekirdek modüller (kapatılamaz): Docs, Articles, Contrib, Editor, Style
Inc/Plugin/<Ad>/          EKLENTİLER (bu kılavuzun konusu)
Inc/Template/frontend|admin/<tema>/   temalar
Inc/Lang/                 çekirdek çeviriler
Content/                  yazılabilir veri (önbellek, günlük, yedek, özel dosyalar) — güncelleme paketine GİRMEZ
Library/vendor/           Composer bağımlılıkları (vendor-dir)
```

Namespace eşlemesi (`composer.json` → `autoload.psr-4`):

| Namespace | Dizin |
|---|---|
| `App\` | `App/` |
| `Forecor\Core\`, `Forecor\` | `Forecor/Core/`, `Forecor/` |
| `Plugins\` | `Inc/Plugin/` |
| `Modules\` | `Inc/Module/` |

Yani `Inc/Plugin/Notlar/Controllers/NotController.php` dosyasının sınıfı `Plugins\Notlar\Controllers\NotController` olmalıdır.
Klasör adı = eklenti kimliği = Twig ad alanı (`@Notlar`) = namespace parçası. **Büyük/küçük harfi birebir tutun.**

### Eklenti ile modül farkı

| | Eklenti (`Inc/Plugin`) | Modül (`Inc/Module`) |
|---|---|---|
| Kapatılabilir | Evet (Yönetim → Eklentiler) | Hayır, her zaman yüklenir |
| `plugin.php` (hook) | Evet | Hayır |
| `routes.php`, `views/` | Evet | Evet |
| Dağıtım | Güncelleme paketi / Vitrin zip'i | Çekirdek ile |

---

## 2. Hızlı başlangıç: 10 dakikada "Merhaba" eklentisi

Hedef: `/merhaba` adresinde, temanıza uyumlu bir sayfa gösteren eklenti.

**1) Klasör:** `Inc/Plugin/Merhaba/`

**2) `plugin.json`**

```json
{
    "name": "Merhaba",
    "version": "1.0.0",
    "description": "İlk eklentim.",
    "author": "Ben"
}
```

**3) `plugin.php`** (hook kayıtları; boş bile olsa dosya ZORUNLUDUR — eklenti bu dosyadan keşfedilir)

```php
<?php

declare(strict_types=1);

return [
    'events'  => [],
    'actions' => [],
    'filters' => [],
];
```

**4) `routes.php`**

```php
<?php

declare(strict_types=1);

/** @var \Forecor\Core\Router $router */
$router->get('/merhaba', 'Plugins\\Merhaba\\Controllers\\MerhabaController@index');
```

**5) `Controllers/MerhabaController.php`**

```php
<?php

declare(strict_types=1);

namespace Plugins\Merhaba\Controllers;

use App\Controllers\BaseController;

class MerhabaController extends BaseController
{
    public function index(): string
    {
        $user = $this->app->auth()->user();

        return $this->layout('@Merhaba/index', [
            'pageTitle' => 'Merhaba',
            'who' => $user ? $user->username : 'ziyaretçi',
        ], false);
    }
}
```

**6) `views/index.html.twig`**

```twig
{% extends "base.html.twig" %}
{% block content %}
<main style="padding:24px">
  <h1>Merhaba, {{ core_e(who) }}!</h1>
</main>
{% endblock %}
```

**7) Etkinleştirme.** Eklenti klasörde olduğu anda **varsayılan olarak etkindir** (devre dışı listesinde değilse).
Yönetim → Eklentiler'den kapatıp açabilirsiniz. Rota önbelleği gerekiyorsa eklenti açılıp kapatılınca otomatik silinir.

`/merhaba` adresini açın. Sayfa çıkmıyorsa bkz. [Test ve hata ayıklama](#19-test-ve-hata-ayıklama).

---

## 3. Eklenti yapısı ve yaşam döngüsü

### 3.1 Önerilen yapı

```
Inc/Plugin/Ornek/
├── plugin.json        zorunlu değil ama önerilir (ad, sürüm, açıklama, yazar)
├── plugin.php         ZORUNLU: keşif ve hook kayıtları
├── routes.php         rotalar (isteğe bağlı)
├── install.php        etkinleştirmede bir kez (isteğe bağlı)
├── uninstall.php      "Kaldır" butonunda (isteğe bağlı)
├── PluginHooks.php    hook geri çağrıları (kendi adlandırmanız)
├── Controllers/       Controllers/Admin/ → yönetim denetleyicileri
├── Models/            Eloquent modelleri
├── Services/          iş mantığı
├── Events/ Listeners/ kendi olaylarınız
├── views/             Twig: @Ornek ad alanı (frontend/ ve admin/ alt klasörleri önerilir)
└── lang/              tr.php, en.php (otomatik yüklenir)
```

### 3.2 Keşif ve yükleme

`App\Services\PluginLoader` her istekte şunları yapar:

1. `Inc/Plugin/*` dizinlerinden **`plugin.php` olanları** eklenti sayar (alfabetik).
2. `settings` tablosundaki `plugins_disabled` (JSON) listesindekileri atlar.
3. Her etkin eklentinin `plugin.php` dosyasını `require` eder → `events`, `actions`, `filters` okunur.
4. `routes.php` dosyalarını yükler (`$router` değişkeni hazırdır).
5. `views/` klasörünü Twig'e `@EklentiAdı` ad alanı olarak ekler.

> ⚠ **Dikkat — `plugin.php` birden çok kez `require` edilir** (olaylar ve hook'lar için ayrı yüklenir). Dosyada
> yan etki yapan kod (dosya yazma, DB sorgusu) çalıştırmayın; yalnızca `return [...]` bırakın. İdempotent çağrılar
> (ör. `core_extend_class`) kabul edilebilir.

> ⚠ **Hatalar sessizdir.** `routes.php` içindeki bir istisna yakalanıp yutulur (uygulama kırılmasın diye); rotalarınız
> eksik görünüyorsa önce günlüğe bakın. Buna karşılık bir **PHP fatal hatası** (ör. sınıf imza uyumsuzluğu) tüm siteyi
> 500'e düşürür — eklentiyi her zaman yerelde deneyin (bkz. [bölüm 21](#21-sık-yapılan-hatalar-gerçek-vakalardan)).

### 3.3 Etkinleştirme, devre dışı bırakma, kurulum, kaldırma

| Eylem | Ne olur |
|---|---|
| Klasörü kopyalama | Eklenti **etkin** sayılır (disabled listesinde yoksa). `install.php` henüz çalışmamıştır. |
| Yönetim → Eklentiler → Devre dışı | Adı `plugins_disabled` listesine eklenir; hook/rota/görünüm yüklenmez. Veri silinmez. |
| Devre dışıyken Etkinleştir | Eklenti **kurulu değilse** önce `install.php` çalışır; başarısızsa etkinleşmez ve hata gösterilir. Sonra listeden çıkarılır. |
| Kaldır | `uninstall.php` çalışır (hata olsa da devam eder), kurulum işareti silinir, eklenti devre dışı listesine alınır. |

`install.php` / `uninstall.php` ortamı: iki dosyada da `$basePath` (string), `$app`/`$application` (Application) kullanılabilir.
`install.php` bir istisna fırlatırsa kurulum **başarısız** sayılır. Bu yüzden:

```php
<?php
declare(strict_types=1);

use Illuminate\Database\Capsule\Manager as DB;

$pdo = DB::connection()->getPdo();
if ($pdo->query("SHOW TABLES LIKE 'ornek_kayit'")->fetchColumn() === false) {
    $def = require rtrim((string) $basePath, '/\\') . '/App/Database/migrations/2026_10_01_000001_ornek_tablolar.php';
    ($def['up'])($pdo);
}
```

> **Önerilen model:** tabloları **migrasyon dosyasıyla** oluşturun (güncelleme sistemi migrasyonları kendiliğinden çalıştırır),
> `install.php`'yi yalnızca "tablo yoksa migrasyonu çalıştır" yedeği olarak kullanın. **Kaldırırken veriyi silmeyin**
> (Vitrin, Blog, SEO Pro, İdea Panosu böyle davranır).

### 3.4 Kapalı modül deseni

Eklentinizin kendi "modül açık/kapalı" ayarı varsa, **yönetim rotalarını her zaman kaydedin** (kapalıyken tekrar açabilmek için),
kamuya açık rotaları ise yalnızca modül açıkken kaydedin:

```php
$enabled = app()?->cache()->get('ornek.enabled');
if ($enabled === null) {
    $enabled = \Plugins\Ornek\Models\Setting::enabled();
    app()?->cache()->set('ornek.enabled', $enabled, 60);
}
// yönetim rotaları (her zaman) ...
if (!$enabled) {
    $router->get('/ornek', $c . 'OrnekController@disabled');
    $router->get('/ornek/{*path}', $c . 'OrnekController@disabled');
    return;
}
// kamuya açık rotalar ...
```

---

## 4. plugin.json ve plugin.php referansı

### 4.1 plugin.json

Çekirdek yalnızca şu dört alanı okur (`PluginLoader::getPluginMetadata`):

| Alan | Açıklama |
|---|---|
| `name` | Görünen ad (yoksa klasör adı) |
| `version` | Sürüm (`1.0.0` biçimi önerilir; Vitrin sürüm karşılaştırması için de kullanılır) |
| `description` | Yönetim → Eklentiler listesinde gösterilir |
| `author` | Yazar |

Başka alanlar (ör. `requires`) çekirdek tarafından **yorumlanmaz**; kendi amaçlarınız için ekleyebilirsiniz.

### 4.2 plugin.php

```php
return [
    'events' => [
        // Symfony olayları: olay adı => [ [Sınıf::class, 'yöntem'], ... ]
        'topic.created' => [
            [\Plugins\Ornek\Listeners\KonuAcildi::class, 'onTopicCreated'],
        ],
    ],
    'actions' => [
        // HTML döndüren kancalar
        'layout.footer_extra' => [
            [\Plugins\Ornek\PluginHooks::class, 'footer'],        // öncelik 10
            [\Plugins\Ornek\PluginHooks::class, 'footer2', 5],    // 3. eleman = öncelik
        ],
    ],
    'filters' => [
        // Veri dönüştüren kancalar
        'admin.menu'          => [[\Plugins\Ornek\PluginHooks::class, 'adminMenu']],
        'layout.view_data'    => [[\Plugins\Ornek\PluginHooks::class, 'viewData', 15]],
        'translator.lines'    => [[\Plugins\Ornek\PluginHooks::class, 'translatorLines']],
    ],
];
```

Kurallar (`PluginLoader::loadHooks` / `loadListeners`):

- **Geri çağrı biçimi:** `[Sınıf::class, 'yöntem']` — yöntem **`public static`** olmalıdır (action/filter için). Anonim fonksiyon bu dosyada
  kullanılabilir (`is_callable` ise), ancak dosya birden çok kez yüklendiği için sınıf yöntemi önerilir.
- **Öncelik:** dizinin 3. elemanı (`0..n`, küçük olan önce; varsayılan `10`). Aynı kanca için aynı eklentideki i. kayıt `öncelik + i` alır.
- **Olay dinleyicileri (`events`)** farklıdır: `[Sınıf::class, 'yöntem']` biçiminde **örnek yöntemi** olmalıdır; çekirdek sınıfı
  `new $class()` ile **bağımsız değişkensiz** üretir (constructor parametresi vermeyin).
- Aynı kanca birden çok eklenti tarafından kullanılabilir; sıralamayı öncelik belirler.

---

## 5. Hook sistemi: Action, Filter, Event

MegaforBB'de **üç ayrı** genişletme mekanizması vardır. Karıştırmayın:

| | Action | Filter | Event |
|---|---|---|---|
| Sınıf | `App\Services\HookService::doAction` | `HookService::applyFilters` | Symfony `EventDispatcher` (`$app->event()->dispatch`) |
| Amaç | Şablona/sayfaya **HTML enjekte etmek**, işlem tetiklemek | Bir **değeri dönüştürmek** (zincir) | Bir şey **oldu** bildirimi (yan etki) |
| Dönüş | Geri çağrıların döndürdüğü **string'ler birleştirilir** | Her geri çağrı `$value`'yu alır, yenisini döndürür | Yok (nesne üzerinde değişiklik yapılabilir) |
| Kayıt | `plugin.php → 'actions'` | `plugin.php → 'filters'` | `plugin.php → 'events'` |
| Hata | **Yutulur** (diğerleri çalışır) | **Yutulur** (filtre atlanır, değer değişmez) | Yayılır |

> ⚠ **Action ve filter içindeki istisnalar yutulur** (`try/catch (\Throwable)`): eklentiniz hata verirse sayfa bozulmaz ama
> özelliğiniz de **sessizce çalışmaz**. Geliştirirken kanca gövdesini bir `try/catch` ile sarıp `error_log` yazın.

### 5.1 Action örneği (HTML enjeksiyonu)

```php
public static function footer($app): string
{
    return '<div class="ornek-banner">Merhaba!</div>';
}
```

Geri çağrı `string` döndürürse çıktıya eklenir; başka tür döndürürse yok sayılır. Tema, çıktıyı `{{ footer_extra|raw }}` ile yazar.

### 5.2 Filter örneği (veri dönüştürme)

```php
public static function adminMenu(array $navGroups): array
{
    foreach ($navGroups as &$group) {
        if (($group['id'] ?? '') === 'addons') {
            $group['children'][] = [
                'icon' => 'ti-star',
                'label' => lang('ornek.admin_title'),
                'url' => core_url(env('ADMIN_PATH', 'admin') . '/ornek'),
                'match' => '/' . env('ADMIN_PATH', 'admin') . '/ornek',
            ];
        }
    }
    unset($group);

    return $navGroups;   // MUTLAKA değeri döndürün
}
```

> Filtre geri çağrısı değeri **döndürmezse** zincir `null` ile devam eder. Her zaman döndürün.

### 5.3 Event örneği

```php
// plugin.php
'events' => [
    'user.registered' => [[\Plugins\Ornek\Listeners\HosGeldin::class, 'onUserRegistered']],
],

// Listeners/HosGeldin.php
namespace Plugins\Ornek\Listeners;

use App\Events\UserRegistered;

class HosGeldin
{
    public function onUserRegistered(UserRegistered $event): void
    {
        $user = $event->user;               // App\Models\User
        // ... hoş geldin bildirimi, kayıt günlüğü vb.
    }
}
```

Kendi olayınızı fırlatmak:

```php
app()?->event()->dispatch(new \Plugins\Ornek\Events\KayitEklendi($kayit), \Plugins\Ornek\Events\KayitEklendi::NAME);
```

(`Symfony\Contracts\EventDispatcher\Event` türetin; sabit `NAME` kullanın — İdea Panosu'nun `Events/` klasörü örnektir.)

### 5.4 Twig `hook()` işlevi ≠ Action

Şablonlarda `{{ hook('ad', {…}) }}` işlevi **action değil, olay** tetikler (`core_event_dispatch`). HTML enjeksiyonu için action
çıktısını kontrolör/`layout()` üzerinden şablona taşıyan çekirdek yolları kullanın (`header_extra`, `footer_extra`, `sidebar_blocks`).

---

## 6. Hook kataloğu (tam liste)

Aşağıdaki liste çekirdek kodda **gerçekten çağrılan** noktalardır (kaynak taramasıyla doğrulandı).

### 6.1 Action'lar

| Ad | Argümanlar | Nerede | Not |
|---|---|---|---|
| `layout.header_extra` | `$app` | `BaseController::layout` | Çıktı `header_extra` olarak temaya gider (head içinde yazılır). |
| `layout.footer_extra` | `$app` | `BaseController::layout` | `footer_extra`; sayfa sonuna yazılır. |
| `layout.sidebar_blocks` | `$app` | `BaseController::layout` | `sidebar_blocks`; yan çubukta `megafor-sidebar-hooks` içinde. |
| `before_topic_create` | `$forum, $user` | `ForumController` | Konu oluşturulmadan önce. |
| `after_topic_create` | `$topic, $forum` | `TopicService`, zamanlanmış konu cron'u | Konu oluşturulduktan sonra. |
| `before_post_create` | `$topic, $user` | `TopicController` | |
| `after_post_create` | `$post, $topic, $user` | `TopicService` | |
| `admin.forum.form_extra` | `$forum` (yeni forumda `null`) | `AdminForumController` | **HTML döndürün**: forum formunda ek alan. |
| `admin.forum.saved` | `$forum` | `AdminForumController` | Forum formu kaydedildikten sonra; ek alanınızı burada `$_POST`'tan okuyup saklayın. |

### 6.2 Filter'lar

| Ad | Değer (ilk argüman) | Ek argümanlar | Nerede / amaç |
|---|---|---|---|
| `admin.menu` | menü grupları `array` | — | Yönetim menüsü. Grup `id`'leri: `home, content, users, appearance, comms, setup, tools, addons`. Eski kimlikler (`dashboard→addons, forum→addons, security→comms, performance→setup, portal→content, communication→comms, settings→setup`) uyumluluk için eşlenir; **bilinmeyen id = `addons`**. Çocuk öğe: `icon, label, url, match`. |
| `layout.view_data` | şablon verisi `array` | `$contentView` | Her `BaseController::layout()` çağrısında **en son** çalışır. Sayfa verisini değiştirmek için. SeoPro öncelik 20'dedir. |
| `translator.lines` | `array` (anahtar=>metin) | `$locale` | Çeviri eklemek (bkz. [bölüm 10](#10-çeviri-sistemi)). |
| `search.sources` | `array` | — | Site aramasına kaynak eklemek. |
| `member.profile_extras` | `array` | — | Üye profiline sekme/akış eklemek. |
| `user.profile_data` | profil verisi `array` | `$user` | `MemberController` profil sayfası verisi. |
| `topic.view_data` | konu sayfası verisi `array` | `$topic` | `TopicController`. |
| `post.display_data` | tek ileti verisi | `$topic` | Her ileti için çağrılır. |
| `topic_create_allowed_types` | `['topic','article','poll','question']` | `$forum` | İzin verilen konu türleri. |
| `topic_list_types` | `['topic','question']` | — | Konu listesi türleri. |
| `seo.sitemap_response` | `null` | `$app` | `string` (XML) döndürürseniz çekirdek `sitemap.xml` yerine onu sunar (SEO Pro böyle yapar). |
| `seo.robots_response` | `null` | `$app` | Aynı mantıkla `robots.txt`. |
| `cron.reports` | `$reports` `array` | `$app` | `public/cron.php` çalışırken tetiklenir; **zamanlanmış işinizi burada yürütüp** `$reports[] = '...'` satırı ekleyin. |

### 6.3 Event'ler (Symfony)

Olay adları `App\Events\*::NAME` veya `Forecor\Core\Events::*` sabitleridir. Çekirdek dinleyici haritası `Forecor/Config/events.php`.

| Olay adı | Yük sınıfı (public alanlar) | Fırlatıldığı yer (doğrulandı) |
|---|---|---|
| `topic.created` (`thread.created` takma adı) | `App\Events\TopicCreated` (`topic`, `data`) | `TopicService` |
| `post.created` | `PostCreated` (`post`, `data`) | `TopicService` |
| `topic.edited` | `TopicEdited` (`topic`, `editor`, `body`, `title`) | `TopicController` |
| `topic.deleted` | `TopicDeleted` (`topic`, `deletedByUserId`) | `TopicController` |
| `post.liked` | `PostLiked` (`post`, `userWhoLiked`) | `TopicController` |
| `post.reported` | `PostReported` (`post`, `reporter`) | `TopicController` |
| `reputation.given` | `ReputationGiven` (`fromUser`, `toUser`, `value`, `postId`) | `MemberController` |
| `user.registered` | `UserRegistered` (`user`) | `AuthController` |
| `user.login` | `UserLogin` (`user`) | `AuthController` |
| `post.deleted` | `PostDeleted` (`post`, `deletedByUserId`) | ⚠ Sabit tanımlı; kod taramasında fırlatıldığı bir yer **bulunamadı**. Buna güvenmeden önce kendi kurulumunuzda deneyin. |

> Çekirdek olaylarını dinleyen örnek: `App\Listeners\SendPostLikedNotification`.

---

## 7. Yönlendirme (routes.php)

`routes.php` içinde `$router` (`Forecor\Core\Router`) hazırdır. API: `$router->get($yol, $işleyici)` ve `$router->post(...)`.
**Başka HTTP yöntemi yoktur** (PUT/DELETE yok); silme için `POST /.../sil` kullanın (çekirdeğin ve eklentilerin deseni).

```php
$c = 'Plugins\\Ornek\\Controllers\\';
$router->get('/ornek', $c . 'OrnekController@index');
$router->get('/ornek/{slug}', $c . 'OrnekController@show');
$router->post('/ornek/{slug}/yorum', $c . 'YorumController@store');
$router->get('/ornek/{*yol}', $c . 'OrnekController@catchAll');   // joker: kalan her şey
```

### 7.1 İşleyici biçimi

- `'Tam\\Namespace\\Sınıf@yöntem'` — eklentilerde **tam nitelikli** sınıf adı kullanın. (Ad alanı yoksa `App\Controllers\` varsayılır.)
- Sınıf `new` ile değil **DI konteyneri** ile (`autowire`) üretilir: constructor'da **tip belirtilmiş** bağımlılıklar çözülür.
  `BaseController` constructor'ı `Forecor\Core\Application $app` alır; kendi constructor'ınızı yazarsanız `Application` tipini koruyun.
- Rota parametreleri **sırayla** yönteme geçer; yöntem imzasındaki tip (`int`, `string`) kullanılarak otomatik **cast** edilir.
- Yöntem **`string` (HTML) döndürmeli** ya da kendisi `echo`/`header()`/`exit` yapmalıdır. `$this->redirect()` ve `$this->json()` çıktı verip sonlandırır.

### 7.2 Çözümleme kuralları (tuzaklar)

1. **Sıra önemlidir**: sabit yollar (`/blog/yaz`) `{slug}` jokerinden **önce** kaydedilmelidir; aksi hâlde `yaz` slug sanılır.
   Slug üretirken sabit yol sözcüklerini **yasaklı listeye** alın (Vitrin `RESERVED`, Blog `RESERVED`).
2. **Yol segmentleri slug'a çevrilir** (`url_path_sanitize`): gelen yol küçük harfe/ASCII'ye benzetilir, `_` gibi karakterler **silinir**
   (noktalı segmentler değişmeden geçer). `/ornek/dosya_adi` ile `/ornek/dosyaadi` aynı olur. Kendi kimliklerinizde `[a-z0-9-]` kullanın.
3. **Nginx uzantılı adresleri statik dosya sanır**: `/ornek/stil.css` gibi sanal adresler çoğu sunucuda 404 verir.
   Dinamik CSS/JS adreslerinde **uzantı kullanmayın** (`/ornek/varlik/stil`, `/ornek/varlik/betik`).
4. **Yönetim rotaları** `env('ADMIN_PATH', 'admin')` öneklidir; sabit `/admin/...` yazmayın.
5. Çekirdek rota önbelleği (`Content/storage/cache/routes_core_compiled.php`) yalnızca **çekirdek** rotaları içerir; eklenti rotaları her istekte
   `routes.php`'den yüklenir. Eklenti aç/kapa işlemi bu önbelleği zaten temizler.
6. Router yalnızca `GET`/`POST` eşler; eşleşmezse 404 sayfası gösterilir.

### 7.3 İstek verisi

Standart PHP süper küresellerini kullanın (`$_GET`, `$_POST`, `$_FILES`, `$_SERVER`). Oturum: `$this->app->session()` (Symfony Session).

---

## 8. Kontrolörler

### 8.1 Üye (ön yüz) kontrolörü: `App\Controllers\BaseController`

Kullanışlı korumalı yöntemler:

| Yöntem | Açıklama |
|---|---|
| `layout(string $view, array $data = [], bool $withSidebar = false): string` | Tam sayfa (üst bilgi + içerik + alt bilgi). `$view` `'@Eklenti/yol'` (uzantısız). Üçüncü parametre çekirdeğin yan çubuğu (son/popüler konular). |
| `view(string $view, array $data = []): string` | Yalnızca verilen şablonu (tema düzeni olmadan) çizer. ⚠ **Şablon hatasını yutar** ve `<!-- View not found -->` yorumu döndürür; hata ayıklarken `layout()` ya da `$this->app->twig('frontend')->render()` kullanın. |
| `redirect(string $url, int $code = 302): void` | `Location` + `exit`. |
| `json(array $data, int $status = 200): void` | JSON yanıt. |
| `isAjaxRequest(): bool` | `X-Requested-With` denetimi. |
| `getSetting(string $key, $default)` / `setSetting(...)` | Çekirdek `settings` tablosu (istek içi önbellekli). |
| `locale(): string` | Etkin dil (`tr`, `en`…). |
| `storage(): StorageService` | Yerel / S3 depolama (bkz. 13.5). |
| `isStaffUser($user)` | Rolün `is_staff` bayrağı. |

`layout()` **sayfa verisine** çekirdek anahtarlarını da ekler (`user`, `isStaff`, `site_name`, `top_menu_items`, `seo_*`, `og_*`, …).
Sayfa başlığı için `pageTitle` verin.

> ⚠ `layout()` `seo_description`, `og_*`, `canonical_url`, `schema_json` anahtarlarını **ayardan yazar ve sizin verdiğinizi ezer**.
> Sayfaya özel SEO için `layout.view_data` filtresi kullanın (bkz. [15.5](#155-sayfaya-özel-seo-meta)).

Oturumdaki kullanıcı: `$this->app->auth()->user()` → `App\Models\User|null`.

### 8.2 Yönetim kontrolörü: `App\Controllers\AdminController`

```php
class OrnekAdminController extends \App\Controllers\AdminController
{
    public function index(): string
    {
        // AdminController::__construct zaten şunu yapar:
        //  - giriş yapılmamışsa /login'e yönlendirir
        //  - 'admin.access_panel' izni yoksa 403
        //  - admin 2FA sorusu varsa doğrulatır
        $this->requireAnyPerm('ornek.manage');        // kendi iznin

        return $this->view('@Ornek/admin/index', ['tab' => 'items']);   // '@' önekli: eklenti admin şablonu
    }
}
```

`AdminController::view()` yönetim temasını (`active_admin_theme`) kullanır ve şunları ekler: `adminPath`, `user`, menü verisi, sürüm bilgisi…
Eklenti şablonu `'@Eklenti/yol'` ile çağrılır. Yardımcılar: `forbidden()`, `requireAdmin()` (yalnız role_id=1), `requireAnyPerm(...$keys)`,
`auditLog($action, $targetType, $targetId, …)` (denetim günlüğü; hata verirse sessiz).

> Yönetim kontrolörü sınıfı adında/ad alanında `Admin` geçmelidir (çekirdek bunu "yönetim isteği" saymak için kullanır; yönetim
> çıktısına HTML/JS küçültme uygulanmaz).

### 8.3 Form + CSRF deseni

Her `POST` formunda CSRF belirteci kullanın. Çekirdek `core_csrf_field($id)` / `core_csrf_valid($id, $token)` sunar; `$id` serbest bir ad.
Eklentiler tek kimlik kullanır (`'blog'`, `'showcase'`; yönetim için `'blog_admin'`):

```php
// şablon
<form method="post" action="{{ core_url('ornek') }}">
  {{ core_csrf_field('ornek')|raw }}
  ...
</form>

// kontrolör
if (!core_csrf_valid('ornek', (string) ($_POST['_token'] ?? ''))) {
    $this->app->session()->getFlashBag()->add('error', lang('common.invalid_csrf'));
    $this->redirect(core_url('ornek'));
}
```

### 8.4 Flash mesajları ve form geri doldurma

```php
$this->app->session()->getFlashBag()->add('success', 'Kaydedildi');   // temanın bildirim alanı gösterir
$this->app->session()->set('ornek_old', $_POST);                      // doğrulama hatasında formu geri doldurmak için
```

Okuma tarafında `$s->get('ornek_old', [])` + `$s->remove('ornek_old')`.

### 8.5 Giriş gerektiren sayfa

```php
$u = $this->app->auth()->user();
if (!$u) {
    $this->redirect(core_url('login') . '?return=' . rawurlencode(core_url('ornek/yeni')));
}
```

Giriş sayfası geri dönüş adresini **`return`** parametresiyle alır (`redirect` DEĞİL). Adres göreli (`/…`) ya da aynı site mutlak URL'si olmalıdır;
çekirdek güvenli değilse yok sayar.

### 8.6 Hız sınırı deseni (önbellekle)

```php
public static function throttle(string $key, int $max, int $windowSec): bool
{
    $cache = app()?->cache();
    if (!$cache || $max <= 0) { return true; }
    $d = $cache->get('ornek.rl.' . $key) ?? ['n' => 0, 't' => time()];
    if (time() - (int) $d['t'] >= $windowSec) { $d = ['n' => 0, 't' => time()]; }
    $d['n']++;
    $cache->set('ornek.rl.' . $key, $d, $windowSec + 5);
    return (int) $d['n'] <= $max;
}
```

---

## 9. Görünümler (Twig) ve tema uyumu

### 9.1 Ad alanı ve şablon çözümleme

- Eklentinin `views/` klasörü Twig'e **`@EklentiAdı`** ad alanıyla eklenir: `@Ornek/frontend/index` → `Inc/Plugin/Ornek/views/frontend/index.html.twig`.
- `{% extends "base.html.twig" %}` **etkin temanın** `base.html.twig`'ine çözülür (ön yüz için `active_frontend_theme`, yönetim için `active_admin_theme`).
  Tema'da bulunamazsa `default` temaya düşer.
- Çekirdek modüller de aynı mekanizmayı kullanır (`@Docs`, `@Editor`…). ⚠ Modül ve eklenti ad alanları çakışırsa **modül kazanır**; eklenti adınızı çekirdek modül adlarından farklı seçin.

### 9.2 Tema iskeleti (blok adları)

Tema `base.html.twig` dosyaları şu blokları sunar (forum2014 doğrulandı):

| Blok | Amaç |
|---|---|
| `content` | Ana içerik — **her sayfa bunu doldurur** |
| `head_extra` | `<head>` içine ek: stil bağlantısı vb. |
| `body_class` | `<body>` sınıfı |
| `portal_css` | portal stilleri |

> ⚠ Temalarda `scripts` bloğu **yoktur**. JS'i `head_extra` içine koymayın (aşağıya bakın).

### 9.3 JS yükleme: "soft-nav" tuzağı

Tema sayfalar arası geçişi (soft navigation) **yalnızca sayfa kapsayıcısını** (`#mfbb-page-container`) değiştirerek yapar:

- Kapsayıcının **dışındaki** (`<head>`) betikler soft-nav'da **çalıştırılmaz**.
- Kapsayıcı **içindeki** betikler çalıştırılır; ancak aynı `src`'li bir betik zaten yüklüyse **tekrar çalıştırılmaz**.
- Stil dosyaları (`<link rel=stylesheet>`) head'den birleştirilir (CSS çalışır).

Sonuç: JS'inizi `head_extra`'ya koyarsanız, kullanıcı başka bir sayfadan size **tıklayarak** geldiğinde betiğiniz hiç çalışmaz (sayfa yenilenince çalışır).
**Çözüm deseni (Vitrin ve Blog bunu kullanır):**

```twig
{# içerik bloğunun SONUNDA #}
<script src="{{ core_url('ornek/varlik/betik') }}?v={{ ver }}"></script>
```

```js
(function () {
  'use strict';
  function init() {
    document.querySelectorAll('[data-ornek]').forEach(function (el) {
      if (el.__o) return; el.__o = 1;          // çift bağlamayı önle
      /* ... */
    });
  }
  function bindOnce() {                         // belge düzeyi dinleyiciler yalnız bir kez
    if (window.__ornekBound) return; window.__ornekBound = 1;
    document.addEventListener('click', function (e) { /* temsilci dinleyici */ });
  }
  bindOnce(); init();
  document.addEventListener('mfbb:soft-nav:loaded', init);   // her geçişte yeniden bağla
})();
```

Soft-nav bitince `document`'e `mfbb:soft-nav:loaded` (ve `window`'a `mfbb-soft-nav-loaded`) olayı gönderilir.
Üst menüdeki etkin sekme de çekirdek tarafından her geçişte güncellenir.

### 9.4 CSS ve JS'in sunumu

Eklentinin statik dosyaları için çekirdekte genel bir rota **yoktur**. İki seçenek:

1. **Kendi `AssetController`'ınız** (önerilen): beyaz listeli dosya, `ETag`, `Cache-Control: immutable` (`?v=` ile). Bkz. Vitrin/Blog `AssetController`.
   Adresleri **uzantısız** yapın (`/ornek/varlik/stil`).
2. `public/` altına dosya (güncelleme paketiyle gelir; uzantılı adres sorun değildir çünkü gerçek dosyadır).

> Çekirdeğin HTML/CSS/JS küçültücüsü (ayara bağlı) **yalnızca yönetim dışı** sayfalarda çalışır ve satır içi `<script>`'teki `//` yorumlarını
> bozabilir. Satır içi JS yazmak zorundaysanız `/* */` kullanın; tercihen harici dosya kullanın.

### 9.5 Tema uyumu: CSS değişkenleri

Eklenti sayfalarınız her temada uyumlu görünsün diye renkleri **sabit yazmak yerine tema değişkenlerinden** okuyun:

```css
.ornek-wrap{
  --bg:var(--f14-surface,var(--theme-card-bg,#fff));
  --line:var(--f14-border,var(--theme-card-border,#e5e7eb));
  --link:var(--f14-link,var(--primary-color,#206bc4));
  --accent:var(--f14-primary,var(--primary-color,#206bc4));
  --r:var(--f14-radius,3px);
  font-family:var(--f14-font,inherit);
}
```

- **forum2014** teması `--f14-*` değişkenleri; **varsayılan** tema `--primary-color`, `--theme-card-*` değişkenleri sunar.
- Her tasarım değişikliğini **etkin temada ve varsayılan temada** deneyin (arşivli temalar `humanizer`, `RetroDSG` güncellenmez).
- Tema `a { … }`, `ul/ol { list-style:none }`, başlık ağırlığı gibi sıfırlamalar uygular: içerik alanında `list-style`, `font-weight` gibi özellikleri **açıkça** verin.
- Tailwind sınıfları (ör. makale sayfasındaki breadcrumb) temalarda hazır gelir; **yeni/keyfi** sınıf eklemek yerine sayfada zaten kullanılan sınıfları tercih edin.

### 9.6 Twig işlevleri ve süzgeçleri

Çekirdeğin Twig'e eklediği (hepsi `App\Core\TemplateEngine`'de):

| İşlev | Açıklama |
|---|---|
| `core_url('yol')`, `base_url`, `full_site_url` | Site adresi (alt dizin kurulumlarında doğru önek). **Her bağlantıda `core_url` kullanın.** |
| `core__('anahtar', {param: değer})`, `lang(...)`, `admin__(...)` | Çeviri (bkz. bölüm 10) |
| `core_e(metin)` | HTML kaçışlama |
| `core_csrf_field('id')`, `core_csrf_token('id')` | CSRF |
| `asset_url('uploads/x.webp')` | Yüklenen dosyanın genel adresi (yerel/S3) |
| `theme_asset_url`, `theme_asset_ver`, `public_asset_ver` | Tema/genel varlık ve önbellek sürümü (mtime) |
| `avatar_fallback_url(kullanıcıAdı)`, `avatar_display_name` | Avatar yedeği |
| `core_sanitize_html`, `core_body_to_html`, `core_display_post_html`, `core_process_mentions`, `core_process_post_refs`, `core_quote_bb_to_html` | İçerik işleme |
| `topic_url`, `topic_url_path(_by_id)`, `post_url_path(_by_id)`, `member_url_path`, `conversation_url_path(_by_id)`, `notification_url_path`, `attachment_url_path`, `article_url_path_by_id` | Çekirdek nesne adresleri |
| `core_redirect_url_safe`, `core_config`, `env` | Yardımcılar |
| `hook(ad, yük)` | **Olay** tetikler (bkz. 5.4) |
| `flash(anahtar)` | Flash mesajı okur |
| `attachment_icon`, `attachment_format_size`, `render_twig_string` | Ek işlevler |

Süzgeçler: `time_ago`, `url_encode`, `rtrim`, `clamp`, `floatval`, `smileys`, `lang_html`, `schema_ld_json`, `json_decode_array`, `filter_visible_columns`
(+ Twig'in standart süzgeçleri). **`string` süzgeci yoktur.**

### 9.7 Twig'de dikkat edilecekler

- **Makrolar blok dışında, dosyanın en üstünde tanımlanmalıdır** (`{% macro %}` blok içindeyse çalışmaz). Diğer dosyadan `{% import '@Ornek/x' as m %}`.
- `{% for x in liste if koşul %}` **Twig 3'te kaldırılmıştır**; `|filter(x => …)` kullanın.
- `strict_variables` **kapalıdır**: tanımsız değişken hata vermez, boş çıkar — yazım hatası sessiz kalır.
- Şablon önbelleği `Content/storage/views` içindedir ve **hata ayıklama kapalıyken şablon değişikliklerini izlemez**:
  yerelde şablon değiştirdiğinizde ilgili derlenmiş dosyaları silin ya da `APP_DEBUG=true` yapın. Canlıda güncelleme motoru önbelleği temizler.
- Kullanıcı girdisini her zaman `core_e()` ile yazın; yalnızca **sizin temizlediğiniz** HTML için `|raw`.

---

## 10. Çeviri sistemi

- Anahtar biçimi: `eklenti.anahtar` (nokta ile). Yer tutucu: `:param`.
- Dosyalar: `Inc/Plugin/<Ad>/lang/tr.php`, `en.php` — **`return ['ornek.baslik' => 'Başlık', …];`**
- Çekirdek `Translator`, `Inc/Plugin/*/lang/<dil>.php` dosyalarını **otomatik tarar** (eklenti devre dışı olsa bile) ve ayrıca
  `translator.lines` filtresinden de satır alır. İkisinden birini kullanmanız yeterlidir; Vitrin/Blog güvenlik için ikisini de kullanır.
- Yedek zinciri: istenen dil → varsayılan dil → `en` → `tr`.
- Yönetici, **Yönetim → Dil** ekranından DB tabanlı geçersiz kılma (override) yapabilir; dosya satırlarının üstüne biner.
- Eksik anahtarlar günlüğe yazılır (`Content/storage/logs/i18n-missing.log`) ve anahtarın kendisi görünür.

```php
// PHP
lang('ornek.hata_uzun', ['n' => 50]);          // 'Metin en az :n karakter olmalı.'
// Twig
{{ core_e(core__('ornek.baslik')) }}
{{ core_e(core__('ornek.sonuc', {n: toplam})) }}
```

> **Kural:** `tr.php` ve `en.php` **aynı anahtar kümesini** içermelidir (parite). Dinamik anahtarlar (`'ornek.durum_' ~ durum`) için her değeri tanımlayın.

```php
public static function translatorLines(array $lines, string $locale): array
{
    $file = __DIR__ . '/lang/' . ($locale === 'en' ? 'en' : 'tr') . '.php';
    $extra = is_file($file) ? require $file : [];
    return array_merge($lines, is_array($extra) ? $extra : []);
}
```

---

## 11. Veritabanı: migrasyon, model, ayarlar

### 11.1 Migrasyonlar

Tüm migrasyonlar **`App/Database/migrations/`** içindedir (eklentinin kendi klasörü yoktur). Dosya adı `YYYY_MM_DD_NNNNNN_ad.php`,
alfabetik sırayla çalışır; `migrations` tablosu hangi dosyaların çalıştığını tutar. Çalıştırma:

```
php Forecor/bin/migrate.php            # bekleyenleri çalıştır
php Forecor/bin/migrate.php --status   # durum
php Forecor/bin/migrate.php --rollback # son batch'i geri al
```

Güncelleme motoru bekleyen migrasyonları kendiliğinden çalıştırır.

```php
<?php
declare(strict_types=1);

return [
    'up' => function (\PDO $pdo) {
        $opt = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        $pdo->exec("CREATE TABLE IF NOT EXISTS ornek_kayit (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            baslik VARCHAR(160) NOT NULL,
            created_at DATETIME NULL,
            updated_at DATETIME NULL,
            KEY idx_ornek_user (user_id)
        ) $opt");
    },
    'down' => function (\PDO $pdo) {
        // Veri kaybını önlemek için kasıtlı olarak boş.
    },
];
```

**Altın kurallar**

1. **İdempotent** olsun: `CREATE TABLE IF NOT EXISTS`, `INSERT IGNORE`, `SHOW COLUMNS` ile sütun var mı bak, sonra `ALTER`.
2. **Eski migrasyonu asla değiştirmeyin** — yeni tarihli bir dosya ekleyin (çalışmış kurulumlar eskiyi tekrar çalıştırmaz).
3. Güncelleme sırasında bir migrasyon istisna fırlatırsa **tüm güncelleme geri alınır**. Kritik olmayan işlerde (ör. örnek içerik) `try { … } catch (\Throwable $e) { error_log(…); }` ile **asla fırlatmayın**.
4. Yabancı anahtar (FK) kullanmayın — çekirdek deseni budur; bütünlüğü uygulama sağlar.
5. Tablo adlarına **eklenti öneki** verin (`blog_`, `showcase_`, `seo_`) ve çekirdek tablo adlarıyla (`users`, `topics`, `posts`, `settings`…) çakışmayın.
6. `Content/` güncelleme paketine **girmez**: migrasyonla dosya "dağıtamazsınız"; gerekiyorsa migrasyon dosyayı yerelde **üretir** (Vitrin zip'leri böyle oluşur).
7. Yüklü sürüm bilgisi gerekiyorsa `\App\Version::VERSION` kullanın.

### 11.2 Eloquent modelleri

```php
namespace Plugins\Ornek\Models;

use Illuminate\Database\Eloquent\Model;

class Kayit extends Model
{
    protected $table = 'ornek_kayit';
    protected $fillable = ['user_id', 'baslik'];
    protected $casts = ['created_at' => 'datetime'];
}
```

- Bağlantı çekirdek tarafından kurulur (Capsule); modeller doğrudan kullanılabilir. Ham sorgu: `Illuminate\Database\Capsule\Manager as DB` → `DB::table('x')`, `DB::statement(...)`, `DB::connection()->getPdo()`.
- **Eloquent'in kendi statik/örnek yöntem adlarını gölgelemeyin.** Vakası: modele `public static function on(...)` yazmak `Model::on($connection)` ile imza çakıştı ve **tüm site** 500 verdi.
  Aynı şekilde ilişki sanılan yöntem adları (`user()`, `tags()`) ilişki dışı amaçla kullanılmamalı; hesaplanmış alan için **accessor** (`getXAttribute`) yazın.
- Tarih sütunları `created_at/updated_at` otomatik yönetilir (`$timestamps = false` ile kapatılır).
- Çekirdek modeller: `App\Models\User, Topic, Post, Forum, Category, Tag, Notification, Setting, Role, PermissionDefinition, GroupPermission, UserWarning, UserBan, UserModNote, PostReport, Attachment, PrivateMessage, Conversation, Poll, Prefix, Page, Announcement, …`. (`Category`/`Tag` adları çekirdekte vardır; kendi modellerinizi **kendi namespace**'inizde tanımlayın.)

### 11.3 Ayarları saklamak

| Yol | Ne zaman |
|---|---|
| Çekirdek `settings` tablosu: `App\Models\Setting::getValue($k, $d)` / `setValue($k, $v, 'grup')`, `$app->getSetting($k)` | Birkaç basit değer; anahtarlara **eklenti öneki** verin (`ornek_x`). |
| Kendi ayar tablonuz (`ornek_settings`: `key`, `value`) | Çok sayıda ayar (Vitrin/Blog böyle) — istek içi önbellekli küçük bir `Setting` modeli yazın. |

Vitrin/Blog `Setting` deseni: `every()` (tek sorgu, statik önbellek), `get/int/flag/set`. `set()` önbelleği sıfırlar.

---

## 12. İzinler ve yetkilendirme

### 12.1 Model

- `permission_definitions` tablosu: `key`, `group`, `description`, `default_value` (0/1).
- `group_permissions`: `role_id`, `permission_id`, `value` (rol bazlı açık/kapalı).
- `content_permissions`: forum/kategori bazlı geçersiz kılmalar (çekirdek içerik için).

`User::hasPermission($key, $içerik = null)` sırası (`App\Traits\HasPermissions`):

1. `role_id === 1` (Yönetici) → **her zaman izinli**.
2. **Tanımsız** izin → **reddedilir** (güvenli taraf).
3. (İçerik verildiyse) içerik/üst forum/kategori geçersiz kılması.
4. Rolün grup izni.
5. Tanımın `default_value`'su.

### 12.2 Eklenti izni tanımlama (migrasyon)

```php
$pdo->prepare('INSERT IGNORE INTO permission_definitions (`key`, `group`, description, default_value) VALUES (?, ?, ?, ?)')
    ->execute(['ornek.yaz', 'Örnek', 'Örnek kaydı oluşturabilir.', 0]);

// Personel rollerine tohumla (yöneticinin elle değiştirdiği değer ezilmez)
$ids = [];
foreach ($pdo->query('SELECT id, `key` FROM permission_definitions', \PDO::FETCH_ASSOC) as $r) { $ids[$r['key']] = (int) $r['id']; }
$seed = $pdo->prepare('INSERT IGNORE INTO group_permissions (role_id, permission_id, value) VALUES (?, ?, 1)');
foreach ($pdo->query('SELECT id FROM roles WHERE is_staff = 1')->fetchAll(\PDO::FETCH_COLUMN) as $roleId) {
    $seed->execute([(int) $roleId, $ids['ornek.yaz']]);
}
```

Yönetici izni **Yönetim → Gruplar ve izinler**'de eklentinizin grubunda görünür. Anahtar adı: `eklenti.eylem`.

### 12.3 Kodda denetim

```php
use App\Services\Moderation\ModPermissionService;

ModPermissionService::can($user, 'ornek.yaz');           // null kullanıcı → false; Yönetici → true
ModPermissionService::isAdmin($user);
ModPermissionService::canAccessPanel($user);             // admin.access_panel
```

Çekirdek izin anahtarlarından bazıları: `admin.access_panel`, `mod.access_cp`, `mod.edit_post`, `mod.delete_post`, `mod.warn`, `mod.ban_user`,
`mod.view_reports`, `mod.handle_reports`, `mod.user_notes`…

> **Misafirler** için `can()` her zaman `false`'tur; "herkese açık" okuma denetimini izinle değil, kendi kodunuzla yapın.
> Her **yazan** uç noktada (store/update/delete) yetkiyi sunucuda **yeniden** doğrulayın; gizli düğme güvenlik değildir.

---

## 13. Çekirdek API referansı

### 13.1 `Forecor\Core\Application` (`$this->app` / `app()`)

| Yöntem | Açıklama |
|---|---|
| `auth(): AuthService` | `->user()` (User\|null), `login()`, `logout()`, `register()` … |
| `session(): Symfony\Session` | `get/set/remove`, `getFlashBag()` |
| `cache(): App\Services\Cache` | `get/set($k,$v,$ttl)/delete/has/clear` (file veya Redis) |
| `hooks(): HookService` | `addAction/addFilter/doAction/applyFilters/hasAction/hasFilter` |
| `event(): EventDispatcher` | `dispatch($olay, $ad)`; ilk çağrıda dinleyiciler ve eklenti hook'ları yüklenir |
| `twig('frontend'\|'admin')` | Şablon motoru |
| `translator()` | Çeviri servisi |
| `getSetting($k, $d)` / `getSettingRaw` | `settings` tablosu (istek önbellekli; saldırı modu ön ayarını uygular) |
| `getBasePath()`, `getBaseUrlPath()` | Proje kökü / URL alt dizini |
| `mail()`, `security()`, `captcha()`, `censorship()` | E-posta, güvenlik, captcha, sansür servisleri |
| `getContainer()` | Symfony DI konteyneri |

### 13.2 Global yardımcılar (`Forecor/Core/helpers.php`)

| Alan | İşlevler |
|---|---|
| Uygulama | `app()`, `now()`, `env()`, `core_config('app.url')`, `validator($data, $rules)` |
| URL | `core_url`, `base_url`, `full_site_url`, `asset_url`, `theme_asset_url`, `app_url_base_path`, `core_redirect_url_safe` |
| Nesne adresleri | `topic_url[_path[_by_id]]`, `post_url_path[_by_id]`, `member_url_path`, `resolve_member`, `resolve_topic_id`, `conversation_url_path[_by_id]`, `notification_url_path`, `attachment_url_path`, `article_url_path_by_id` |
| Çeviri | `lang()`, `core__()`, `admin__()` |
| Güvenlik/içerik | `core_e`, `core_sanitize_html`, `core_sanitize_signature`, `core_csrf_field/token/valid`, `core_hide_guest_content` |
| İçerik biçimlendirme | `core_body_to_html`, `core_display_post_html`, `core_process_mentions`, `core_process_post_refs`, `core_extract_mentioned_user_ids` |
| Avatar | `avatar_fallback_url`, `avatar_display_name`, `banned_avatar_url` |
| Olay | `core_event_dispatch($ad, $yük)` |
| Genişletme | `core_extend_class`, `core_make` (bkz. bölüm 16) |

`core_sanitize_html($html)` çekirdeğin HTML temizleyicisidir (olay işleyicileri, `style` süzgeci). ⚠ İzin verdiği etiket kümesi geniştir
(`iframe/embed/video` dahil olabilir); kullanıcı içeriği için önce `strip_tags($html, '<izinli><etiketler>')` ile daraltıp sonra `core_sanitize_html` kullanın
(Vitrin/Blog `cleanHtml` deseni).

### 13.3 Doğrulama

```php
$v = validator($_POST, ['baslik' => 'required|min:3|max:160', 'mail' => 'email', 'url' => 'url', 'n' => 'numeric', 'tur' => 'in:a,b']);
if ($v->fails()) { $hata = $v->firstError(); /* $v->errors() */ }
```

Kurallar: `required, min, max, email, in, url, numeric`. Karmaşık kurallar için kendi denetiminizi yazın.

### 13.4 Ayarlar (çekirdek)

`App\Models\Setting::getValue($key, $default)`, `getCached($key, $default, $ttl)`, `hasKey($key)`, `setValue($key, $value, $group = 'forum')`.

### 13.5 Depolama ve görsel

`App\Services\StorageService` (`new StorageService($app->getBasePath())`): `put($yol, $içerik)`, `putFile($yol, $geçiciDosya)`, `get`, `exists`, `delete`, `url`, `getDriver()`,
`isCloudEnabled()`. Yerel/S3 sürücüsünü yönetici seçer; kodunuz her ikisinde çalışmalıdır. Genel dosyalar `uploads/...` göreli yoluyla saklanır ve `asset_url()` ile adreslenir.

`App\Services\ImageProcessor::processToWebp($geçiciYol): ?string` — görseli doğrular/küçültür ve geçici bir **WebP** dosyası döndürür (GD veya Imagick gerekir).

Yükleme deseni (Blog `saveImage`):

```php
if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) { /* hata */ }
if ($f['size'] > $maxMb * 1048576) { /* hata */ }
$info = @getimagesize($f['tmp_name']);
if (!$info || !in_array($info['mime'] ?? '', ['image/jpeg', 'image/png', 'image/webp'], true)) { /* hata */ }
$webp = ImageProcessor::processToWebp($f['tmp_name']);
$rel = 'uploads/ornek/' . bin2hex(random_bytes(12)) . '.webp';       // istemci adı ASLA kullanılmaz
(new StorageService($basePath))->putFile($rel, $webp);
@unlink($webp);
```

**Herkese açık OLMAYAN dosyalar** (ücretli indirme, özel belge) için `Content/storage/<eklenti>/…` altında tutup bir kontrolörle (yetki kontrolüyle) sunun; `uploads/` herkese açıktır.

### 13.6 Denetim günlüğü ve moderasyon

`AdminController::auditLog($eylem, $hedefTürü, $hedefId, $forumId, $kullanıcıId, $meta)` → `ModLogService::record` (hata verirse sessiz).

### 13.7 Zamanlanmış görevler

Çekirdek `public/cron.php` dosyasını (token ile, genelde 5 dakikada bir) çalıştırır. Eklentiniz için ayrı cron tanımlamak yerine `cron.reports` filtresine bağlanın:

```php
public static function cronReports(array $reports, $app): array
{
    $n = \Plugins\Ornek\Services\Temizlik::calistir();
    $reports[] = "Ornek: {$n} eski kayıt temizlendi.";
    return $reports;
}
```

⚠ `cron.reports` filtresi **tüm** cron çalışmasında tetiklenir; işinizi kendi zaman denetimiyle (son çalışma zamanı ayarı) sınırlayın.

---

## 14. Bildirimler (UserAlertService)

```php
use App\Services\Alerts\UserAlertService;

(new UserAlertService())->insert($alacakKullaniciId, 'ornek_yeni_kayit', [
    'from_user_id' => (int) $gonderen->id,
    'from_username' => (string) $gonderen->username,
    'url' => core_url('ornek/' . $kayit->slug),
    'message' => lang('ornek.bildirim_yeni', ['title' => $kayit->baslik]),
]);
```

- Kendinize bildirim gitmez; banlı alıcıya ve karşılıklı engellemede gitmez; kullanıcının bildirim tercihi (bilinen türler için) uygulanır.
- **Bilinmeyen (kendi) türler** için bildirim listesi `data['message']` (yoksa `data['title']`) metnini ve `data['url']` bağlantısını gösterir — bu yüzden her bildirimde **`message` ve `url`** verin.
- Hata durumunda `false` döner, istisna fırlatmaz; yine de iş akışınızı `try/catch` ile koruyun.
- İçerik silinince ilgili bildirimleri `deleteForContent($tür, $id)` ile temizleyebilirsiniz.

---

## 15. Entegrasyon tarifleri

### 15.1 Yönetim menüsüne öğe

Bkz. 5.2 (`admin.menu`). Menü verisini çekirdek `AdminNav::withPlugins` işler. ⚠ Çocuk öğedeki `perm` anahtarı şimdilik **güvenilir bir kapı değildir** (kod yalnızca `User::can()` yöntemi varsa kullanır ve çekirdek öğelerin tümü `perm => null`'dır); menü öğesini gizlemek yerine **kontrolörde** `requireAnyPerm()` / `ModPermissionService::can()` ile erişimi denetleyin.

### 15.2 Site aramasına kaynak

```php
// filtre: search.sources
public static function searchSources(array $sources): array
{
    $sources['ornek'] = [
        'icon' => 'fa-star',
        'label' => lang('ornek.nav_label'),
        'search' => static function (string $query, int $limit, int $offset): array {
            $like = '%' . addcslashes($query, '%_\\') . '%';
            $q = \Plugins\Ornek\Models\Kayit::query()->where('baslik', 'like', $like);
            $total = (clone $q)->count();
            $items = $q->orderByDesc('id')->offset($offset)->limit($limit)->get()->map(fn ($k) => [
                'id' => (int) $k->id, 'title' => $k->baslik, 'slug' => $k->slug, 'username' => '',
                'category_name' => lang('ornek.nav_label'), 'status' => '', 'vote_count' => 0, 'views_count' => 0,
                'snippet' => mb_substr((string) $k->ozet, 0, 200), 'created_at' => $k->created_at?->format('Y-m-d') ?? '',
                'url' => core_url('ornek/' . rawurlencode((string) $k->slug)),
            ])->all();
            return ['items' => $items, 'total' => $total];
        },
    ];
    return $sources;
}
```

### 15.3 Üye profiline sekme/akış (`member.profile_extras`)

Tanım anahtarları (`BaseController::profileExtras` dokümanı): `label`, `icon`, `count(userId)`, `monthly(userId, since)`, `stream(userId, limit)`, `list(userId)`, `list_view`, `list_title(name)`.
Rota `GET /member/{username}/<ad>` → `MemberController`'ı genişleten kontrolör `$this->extraSection($username, 'anahtar')` çağırır (bkz. Vitrin `MemberShowcaseController`, Blog `MemberBlogController`).
**Yalnızca yayınlanmış/herkese açık** kayıtları döndürün (taslak sızdırmayın).

### 15.4 Yan çubuk / üst / alt bilgiye HTML

`layout.sidebar_blocks`, `layout.header_extra`, `layout.footer_extra` action'ları (bölüm 6.1). Çıktıyı **kaçışlanmış/güvenli** üretin.

### 15.5 Sayfaya özel SEO meta

`BaseController::layout()` taban SEO değişkenlerini ayarlardan yazar; sayfanıza özel değer için kontrolörden `blog_seo` gibi bir anahtar geçip `layout.view_data` filtresiyle uygulayın:

```php
// kontrolör
return $this->layout('@Ornek/show', ['kayit' => $k, 'ornek_seo' => [
    'seo_description' => $k->ozet,
    'canonical_url' => $url,
    'og_type' => 'article',
    'og_title' => $k->baslik,
    'og_image' => $gorselUrl,
    'schema_json' => json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
]], false);

// plugin.php → 'layout.view_data' => [[PluginHooks::class, 'viewData', 15]]   // SeoPro (20) bunun SONRASINDA çalışır
public static function viewData(array $data, string $contentView = ''): array
{
    if (!str_starts_with($contentView, '@Ornek/') || empty($data['ornek_seo'])) { return $data; }
    foreach ($data['ornek_seo'] as $k => $v) { if ($v !== null && $v !== '') { $data[$k] = $v; } }
    return $data;
}
```

Geçerli anahtarlar: `pageTitle` (başlık), `seo_description`, `seo_keywords`, `canonical_url`, `og_title`, `og_description`, `og_image`, `og_type`, `schema_json`.
SEO Pro etkinse bu değerleri **taban** alır ve kendi şablonlarıyla işler. `noindex` için `header('X-Robots-Tag: noindex, follow')` gönderin.

### 15.6 Sitemap / robots

`seo.sitemap_response` ve `seo.robots_response` filtreleri `string` döndürürse çekirdek çıktısının yerini alır. SEO Pro etkin sitelerde sitemap'e **kendi içeriğinizi** eklemek için SEO Pro'nun `SitemapService` parçalarına eklenti yazmanız gerekir (şimdilik genel bir kanca yoktur).

### 15.7 Forum formuna ek alan

`admin.forum.form_extra` (HTML döndür) + `admin.forum.saved` (`$_POST`'tan oku, kaydet).

### 15.8 Konu türleri

`topic_create_allowed_types` ve `topic_list_types` filtreleriyle çekirdeğin konu türü listesini değiştirebilirsiniz.

---

## 16. Çekirdek sınıf genişletme (XFCP)

Çekirdek bir servisin **yöntemini geçersiz kılmak** için XenForo tarzı sınıf genişletme vardır (`App\Core\ClassProxyManager`).

```php
// plugin.php (return'den ÖNCE) — idempotent çağrı
core_extend_class(\App\Services\TopicService::class, \Plugins\Ornek\Extend\TopicService::class);

// Plugins\Ornek\Extend\TopicService
namespace Plugins\Ornek\Extend;

class TopicService extends XFCP_TopicService     // XFCP_ önekli sanal ata sınıf
{
    public function createTopic(/* aynı imza */)
    {
        // önce/sonra ek iş
        return parent::createTopic(...func_get_args());
    }
}
```

- `XFCP_<Sınıf>` bir **sanal** sınıftır; otomatik yükleyici çalışma anında `class_alias` ile zincirdeki önceki sınıfa bağlar. Birden çok eklenti zincir oluşturur.
- Genişletme **yalnızca `core_make(Sınıf::class, ...$args)` ile üretilen** yerlerde devreye girer. Kod taramasında `core_make` çağrıları ağırlıkla `TopicService` için bulunur
  (`ForumController`, `TopicController`). Yani yalnızca bu tür noktalarda etkilidir.
- ⚠ **Doğrulanmadı / Dikkat:** `core_extend_class` çekirdek kodunda şimdilik hiçbir eklenti tarafından kullanılmıyor; mekanizmayı üretimde kullanmadan önce hedef sınıfta
  `core_make` kullanıldığını ve imza uyumunu mutlaka yerelde sınayın. **İmza uyuşmazlığı fatal hata** verir ve siteyi düşürür. Mümkün olduğunda action/filter/event kullanın;
  genişletmeyi son çare yapın.

---

## 17. Güvenlik kontrol listesi

| Alan | Kural |
|---|---|
| **CSRF** | Her `POST` formunda belirteç üretin ve sunucuda doğrulayın (8.3). AJAX POST'larda da belirteç gönderin. |
| **XSS** | Çıktıda `core_e()`; kullanıcı HTML'i yalnızca temizledikten sonra `|raw`. Yorumları kaçışlayın (`htmlspecialchars` + `nl2br`). |
| **SQL** | Eloquent veya parametreli `prepare`. Kullanıcı girdisini sorguya **birleştirmeyin**; `LIKE` için `addcslashes($q, '%_\\')`. |
| **Yetki** | Her uçta (özellikle yazan ve silen) izni sunucuda doğrulayın; sahiplik kontrolü (`user_id`) ekleyin; yönetim için `AdminController` + izin. |
| **Dosya yükleme** | Boyut, `getimagesize`/MIME + sihirli bayt, rastgele ad, **istemci adını asla kullanma**; indirme dosyalarını `uploads/` DIŞINDA tut. Zip açma varsa girdi sayısı/boyut sınırı. |
| **Açık yönlendirme** | Kullanıcıdan gelen yönlendirme adreslerini `core_redirect_url_safe()` veya benzeri bir doğrulamadan geçirin; yalnızca `https?://` bağlantı kabul edin (`javascript:` reddedin). |
| **Hız sınırı** | Oluşturma/yorum/indirme uçlarına sınır koyun (8.6). Yönetimi muaf tutabilirsiniz. |
| **Bilgi sızıntısı** | Yayında olmayan kaydı yetkisiz kullanıcıya **404** ile gösterin (varlığını sızdırmayın). |
| **Kaldırma** | Veri silmeyin; kullanıcıyı onay olmadan geri dönüşsüz işlemlere sokmayın. |
| **Gizli bilgi** | API anahtarlarını dosyaya değil ayara koyun; günlüklere yazmayın. |
| **Çalışma zamanı** | `APP_ENV=Production`; yerel/staging'de sayfalar otomatik noindex olur. |

---

## 18. Önbellek ve performans

- `Application::cache()`: `file` (varsayılan) veya `redis` sürücüsü; anahtarlara **eklenti öneki** verin (`ornek.enabled`). Kısa TTL (60 sn) ayar bayrakları için yeterlidir; ayar kaydedilince `delete`.
- İstek içi statik önbellek (`Setting::every()` gibi) sayfa başına tek sorgu sağlar.
- N+1'den kaçının: `with(['user:id,username,avatar_path', …])`, yalnızca gereken sütunlar, `limit`.
- Sayaçları (yorum/beğeni sayısı) satırda tutup işlem sonrası **yeniden hesaplayın**; "araçlar" ekranında tümünü yeniden hesaplama düğmesi sunun.
- Sayfalama: `offset/limit` + `count()`; büyük listelerde kısaltılmış sayfa numaraları.
- Varlık önbelleği: `?v=<dosya mtime hash>` ile `Cache-Control: public, max-age=31536000, immutable`.
- Şablon önbelleği: bkz. 9.7 (yerelde şablon değişikliğinin görünmemesi **önbellek** kaynaklıdır).

---

## 19. Test ve hata ayıklama

### 19.1 Günlükler

`Content/storage/logs/megaforbb-YYYY-MM-DD.log` — yakalanmamış hatalar ve `error_log` çıktıları (`[ERROR] … URI=…`). Eksik çeviriler: `i18n-missing.log`. Güncelleme: `update.log`.

### 19.2 Belirti → neden tablosu

| Belirti | Olası neden |
|---|---|
| Tüm site 500 | Eklenti sınıfında **fatal** (imza uyumsuzluğu, sözdizimi). Günlüğe bakın; eklenti klasörünü geçici olarak taşıyın. |
| Rota 404 | `routes.php` istisnası yutuldu; sıra (joker önce); slug sanitize; modül kapalı koşulu; `plugin.php` yok. |
| Sayfa boş / `<!-- View not found -->` | `view()` hatayı yutuyor; şablon adı/ad alanı yanlış. `layout()` ile deneyin. |
| Şablon değişikliği görünmüyor | Twig önbelleği (9.7). |
| Hook çalışmıyor | Geri çağrı istisna atıyor (yutulur); `public static` değil; filtre değer döndürmüyor; plugin.php biçimi. |
| JS yalnızca yenilemede çalışıyor | Betik `head`'de (9.3). |
| CSS/JS canlıda 404 | Uzantılı sanal adres (7.2 madde 3). |
| Çeviri anahtarı olduğu gibi görünüyor | Anahtar `tr.php`/`en.php`'de yok; `i18n-missing.log`'a bakın. |
| Menü/izin görünmüyor | İzin tanımlı değil (tanımsız izin reddedilir); `admin.menu` değeri döndürülmedi. |

### 19.3 Öz-test deseni (isteğe bağlı ama önerilir)

Çekirdek eklentileri bir CLI öz-testiyle gelir (`tools/showcase-selftest.php`, `tools/blog-selftest.php`, `tools/seopro-selftest.php`): migrasyonu **iki kez** çalıştırır,
saf yardımcıları dener ve veri işlemlerini bir **transaction** içinde yapıp **geri alır**:

```php
$pdo->beginTransaction();
try { /* ekle, sorgula, assert */ } finally { $pdo->rollBack(); }
```

Çalıştırma: `php -d extension=pdo_mysql -d extension=mbstring -d extension=openssl -d extension=curl -d extension=fileinfo tools/<ad>-selftest.php`.

### 19.4 Yerel kontrol listesi

1. `php -l` ile tüm `.php` dosyalarını sözdizimi denetiminden geçirin.
2. Migrasyonu iki kez çalıştırın.
3. Hem etkin temada hem varsayılan temada sayfaları açın; masaüstü + dar ekran.
4. Misafir, üye, yetkili üye, yönetici olarak deneyin.
5. Sayfalar arası **tıklayarak** gezin (soft-nav) ve doğrudan adresi yenileyerek açın.
6. `tr`/`en` dil parite denetimi.

---

## 20. Dağıtım ve sürümleme

### 20.1 Eklentiyi dağıtmak (üçüncü taraf)

Paket = `.zip`; kök klasör eklenti adı:

```
Ornek.zip
├── Ornek/                 → Inc/Plugin/Ornek/ altına kopyalanır
│   ├── plugin.json, plugin.php, routes.php, ...
└── migrations/            → App/Database/migrations/ altına kopyalanır
    └── 2026_10_01_000001_ornek_tablolar.php
```

Kurulum adımları (KURULUM.txt olarak paketleyin): klasörü kopyala → migrasyonları kopyala → **Yönetim → Sistem güncelleme → "Veritabanını güncelle"** (veya `php Forecor/bin/migrate.php`) → Yönetim → Eklentiler'den etkinleştir.

Vitrin'e (`/vitrin`) yükleyerek de dağıtabilirsiniz (kapak, döküman, sürüm notu, ücretli/ücretsiz, indirme şartları).

### 20.2 Çekirdekle birlikte gelen eklenti (MegaforBB ekibi)

Çekirdek dağıtımı **uzaktan güncelleme sistemiyle** yapılır; elle sunucuya dosya atılmaz. Ayrıntı: `GUNCELLEME.md`. Özet:

1. `App/changelog.php` en üstüne yeni sürüm girişi (yoksa `publish` durur).
2. Veritabanı değişikliği = **yeni, idempotent migrasyon** (eskileri değiştirme).
3. `php tools/release.php publish X.Y.Z --dry-run`, sonra `--dry-run` olmadan.
4. Sürümün tek kaynağı `App/Version.php` (`release.php` yazar; elle düzenlemeyin). Composer bağımlılığı değiştiyse `--with-vendor`.

Önemli noktalar:

- `Content/` pakete girmez; `public/uploads/`, `.env`, `tools/` asla yazılmaz.
- Yeni gelen bir eklenti klasörü **etkin** sayılır; "yönetici açana kadar kapalı" davranışı istiyorsanız kendi `module_enabled` ayarınızı varsayılan **kapalı** tutun (Blog böyle yapar) — var olan sayfaları (`/blog` gibi) gölgelememek için.
- Sürüm numarası: SemVer. Yeni eklenti = minor; düzeltme = patch.
- `plugin.json → version` alanını eklenti değişince artırın (Vitrin/zip adlarında kullanılır).

### 20.3 Başlangıç içeriği (seed) eklemek

Bir eklenti ilk açıldığında örnek içerik eklenecekse **bir kez** ve **geri alınamaz işaretle** yapın (Blog `SeedService`): `seeded` ayarı en yüksek tamamlanan grup numarasıdır;
işlemden **önce** işaretleyin (eşzamanlı istek çifte eklemesin), yönetici sildiyse yeniden eklemeyin. Yeni grup = yeni numara.

---

## 21. Sık yapılan hatalar (gerçek vakalardan)

| # | Hata | Sonuç | Doğrusu |
|---|---|---|---|
| 1 | Modele `public static function on(...)` yazmak | `Model::on()` ile imza çakışması → **tüm site 500** | Eloquent yöntem adlarını gölgeleme (`flag`, `isOn` gibi adlar) |
| 2 | CSS/JS'i `/.../stil.css` gibi uzantılı sanal adresten sunmak | Nginx statik dosya sanıp **404**; sayfa stilsiz | Uzantısız adres: `/…/varlik/stil` |
| 3 | JS'i `head_extra`'ya koymak | Başka sayfadan tıklayınca JS çalışmaz (soft-nav) | Betiği içerik bloğuna koy + `mfbb:soft-nav:loaded` ile yeniden bağla |
| 4 | Satır içi `<script>`'te `//` yorum | HTML/JS küçültücü satırları birleştirir → betik bozulur | Harici dosya veya `/* */` |
| 5 | Büyük satır içi `<style>` | Her sayfaya KB'lar; küçültücü `calc()`/`content` bozabilir | Harici, önbelleklenen CSS |
| 6 | `?redirect=` ile giriş sonrası dönüş | Giriş sayfası `return` parametresini okur → anasayfaya düşer | `?return=` kullan |
| 7 | `layout()`'a `seo_description` vermek | Çekirdek ayardan **ezer** | `layout.view_data` filtresi (15.5) |
| 8 | Makroyu `{% block %}` içinde tanımlamak | Makro çağrısı çalışmaz | Dosyanın en üstünde tanımla |
| 9 | `{% for x in y if … %}` | Twig 3'te yok → hata | `|filter(x => …)` |
| 10 | Sabit yolu `{slug}`'dan sonra kaydetmek | `/blog/yaz` slug sanılır | Sabitleri önce kaydet + slug yasaklı listesi |
| 11 | Slug/kimlikte `_` kullanmak | Yol sanitize `_`'yi siler → eşleşme bozulur | `[a-z0-9-]` |
| 12 | Migrasyonda kritik olmayan iş için istisna fırlatmak | **Tüm güncelleme geri alınır** | `try/catch` + `error_log`, asla fırlatma |
| 13 | Eski migrasyonu düzenlemek | Çalışmış kurulumlar yeniden çalıştırmaz | Yeni tarihli migrasyon |
| 14 | `view()` ile hata ayıklamak | Şablon hatası `<!-- View not found -->` ile gizlenir | `layout()` / doğrudan `twig()->render()` |
| 15 | Hook geri çağrısında hata | Sessiz yutulur, özellik "çalışmaz" | `try/catch` + `error_log`; filtre **değer döndürmeli** |
| 16 | Yönetim sınıfının adında `Admin` olmaması | Yönetim isteği sayılmaz (küçültme uygulanır) | `Controllers/Admin/XxxAdminController` |
| 17 | Şablon değiştirip önbelleği temizlememek | Eski sayfa görünür (yerelde) | `Content/storage/views` içindeki ilgili dosyaları sil / `APP_DEBUG` |
| 18 | Tanımsız izin anahtarı kullanmak | `hasPermission` **reddeder** | Önce `permission_definitions`'a ekle |
| 19 | Kullanıcı HTML'ini yalnızca `core_sanitize_html` ile temizlemek | `iframe/embed` geçebilir | Önce `strip_tags` ile izinli etiketler |
| 20 | İndirme dosyalarını `uploads/`'a koymak | Herkese açık | `Content/storage/...` + yetki kontrollü kontrolör |

---

## 22. Tam örnek: "Notlar" eklentisi

Üyelerin kişisel not tuttuğu; yönetimin tüm notları gördüğü küçük bir eklenti. Kapsar: rota, kontrolör, model, migrasyon, izin, çeviri, yönetim menüsü,
site araması, hook, CSRF, flash, şablon. (Dosya yolları `Inc/Plugin/Notlar/…`; migrasyon `App/Database/migrations/`.)

### 22.1 `plugin.json`

```json
{ "name": "Notlar", "version": "1.0.0", "description": "Üyeler için kişisel notlar.", "author": "Ben" }
```

### 22.2 Migrasyon `App/Database/migrations/2026_11_01_000001_notlar_tablolar.php`

```php
<?php

declare(strict_types=1);

return [
    'up' => function (\PDO $pdo) {
        $opt = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        $pdo->exec("CREATE TABLE IF NOT EXISTS notlar_not (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            baslik VARCHAR(160) NOT NULL,
            metin TEXT NULL,
            created_at DATETIME NULL,
            updated_at DATETIME NULL,
            KEY idx_notlar_user (user_id)
        ) $opt");

        $pdo->prepare('INSERT IGNORE INTO permission_definitions (`key`, `group`, description, default_value) VALUES (?, ?, ?, ?)')
            ->execute(['notlar.use', 'Notlar', 'Kişisel not tutabilir.', 1]);
        $pdo->prepare('INSERT IGNORE INTO permission_definitions (`key`, `group`, description, default_value) VALUES (?, ?, ?, ?)')
            ->execute(['notlar.manage', 'Notlar', 'Tüm notları görebilir ve silebilir.', 0]);
    },
    'down' => function (\PDO $pdo) {
        // Veri kaybını önlemek için kasıtlı olarak boş.
    },
];
```

### 22.3 `plugin.php`

```php
<?php

declare(strict_types=1);

return [
    'events' => [],
    'actions' => [
        'layout.footer_extra' => [[\Plugins\Notlar\PluginHooks::class, 'footer']],
    ],
    'filters' => [
        'translator.lines' => [[\Plugins\Notlar\PluginHooks::class, 'translatorLines']],
        'admin.menu'       => [[\Plugins\Notlar\PluginHooks::class, 'adminMenu']],
        'search.sources'   => [[\Plugins\Notlar\PluginHooks::class, 'searchSources']],
    ],
];
```

### 22.4 `install.php` / `uninstall.php`

```php
<?php
// install.php
declare(strict_types=1);

use Illuminate\Database\Capsule\Manager as DB;

$pdo = DB::connection()->getPdo();
if ($pdo->query("SHOW TABLES LIKE 'notlar_not'")->fetchColumn() === false) {
    $def = require rtrim((string) $basePath, '/\\') . '/App/Database/migrations/2026_11_01_000001_notlar_tablolar.php';
    ($def['up'])($pdo);
}
```

```php
<?php
// uninstall.php
declare(strict_types=1);
// Kaldırılırken veri silinmez.
```

### 22.5 `routes.php`

```php
<?php

declare(strict_types=1);

/** @var \Forecor\Core\Router $router */
$c = 'Plugins\\Notlar\\Controllers\\';
$admin = env('ADMIN_PATH', 'admin');

// Yönetim (her zaman kayıtlı)
$router->get('/' . $admin . '/notlar', $c . 'Admin\\NotlarAdminController@index');
$router->post('/' . $admin . '/notlar/{id}/sil', $c . 'Admin\\NotlarAdminController@destroy');

// Üye
$router->get('/notlar', $c . 'NotController@index');
$router->post('/notlar', $c . 'NotController@store');
$router->post('/notlar/{id}/sil', $c . 'NotController@destroy');
```

### 22.6 `Models/Not.php`

```php
<?php

declare(strict_types=1);

namespace Plugins\Notlar\Models;

use Illuminate\Database\Eloquent\Model;

class Not extends Model
{
    protected $table = 'notlar_not';
    protected $fillable = ['user_id', 'baslik', 'metin'];
}
```

### 22.7 `Controllers/NotController.php`

```php
<?php

declare(strict_types=1);

namespace Plugins\Notlar\Controllers;

use App\Controllers\BaseController;
use App\Models\User;
use App\Services\Moderation\ModPermissionService;
use Plugins\Notlar\Models\Not;

class NotController extends BaseController
{
    private function me(): User
    {
        $u = $this->app->auth()->user();
        if (!$u instanceof User) {
            $this->redirect(core_url('login') . '?return=' . rawurlencode(core_url('notlar')));
        }
        if (!ModPermissionService::can($u, 'notlar.use')) {
            http_response_code(403);
            exit('403');
        }

        return $u;
    }

    private function csrf(): void
    {
        if (!core_csrf_valid('notlar', (string) ($_POST['_token'] ?? ''))) {
            $this->app->session()->getFlashBag()->add('error', lang('common.invalid_csrf'));
            $this->redirect(core_url('notlar'));
        }
    }

    public function index(): string
    {
        $u = $this->me();

        return $this->layout('@Notlar/index', [
            'pageTitle' => lang('notlar.title'),
            'notlar' => Not::query()->where('user_id', $u->id)->orderByDesc('id')->limit(100)->get(),
        ], false);
    }

    public function store(): void
    {
        $u = $this->me();
        $this->csrf();
        $baslik = trim(strip_tags((string) ($_POST['baslik'] ?? '')));
        if (mb_strlen($baslik) < 2 || mb_strlen($baslik) > 160) {
            $this->app->session()->getFlashBag()->add('error', lang('notlar.err_baslik'));
            $this->redirect(core_url('notlar'));
        }
        Not::query()->create([
            'user_id' => $u->id,
            'baslik' => $baslik,
            'metin' => mb_substr(trim(strip_tags((string) ($_POST['metin'] ?? ''))), 0, 5000),
        ]);
        $this->app->session()->getFlashBag()->add('success', lang('notlar.saved'));
        $this->redirect(core_url('notlar'));
    }

    public function destroy(int $id): void
    {
        $u = $this->me();
        $this->csrf();
        // Sahiplik denetimi: yalnızca kendi notu
        Not::query()->where('id', $id)->where('user_id', $u->id)->delete();
        $this->redirect(core_url('notlar'));
    }
}
```

### 22.8 `Controllers/Admin/NotlarAdminController.php`

```php
<?php

declare(strict_types=1);

namespace Plugins\Notlar\Controllers\Admin;

use App\Controllers\AdminController;
use App\Services\Moderation\ModPermissionService;
use Plugins\Notlar\Models\Not;

class NotlarAdminController extends AdminController
{
    private function need(): void
    {
        if (!ModPermissionService::can($this->app->auth()->user(), 'notlar.manage')) {
            $this->forbidden();
        }
    }

    public function index(): string
    {
        $this->need();

        return $this->view('@Notlar/admin/index', [
            'pageTitle' => lang('notlar.admin_title'),
            'notlar' => Not::query()->orderByDesc('id')->limit(200)->get(),
        ]);
    }

    public function destroy(int $id): void
    {
        $this->need();
        if (!core_csrf_valid('notlar_admin', (string) ($_POST['_token'] ?? ''))) {
            $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/notlar'));
        }
        Not::query()->where('id', $id)->delete();
        $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/notlar'));
    }
}
```

### 22.9 `PluginHooks.php`

```php
<?php

declare(strict_types=1);

namespace Plugins\Notlar;

use Plugins\Notlar\Models\Not;

final class PluginHooks
{
    public static function translatorLines(array $lines, string $locale): array
    {
        $file = __DIR__ . '/lang/' . ($locale === 'en' ? 'en' : 'tr') . '.php';
        $extra = is_file($file) ? require $file : [];

        return array_merge($lines, is_array($extra) ? $extra : []);
    }

    public static function adminMenu(array $navGroups): array
    {
        $adminPath = (string) env('ADMIN_PATH', 'admin');
        foreach ($navGroups as &$group) {
            if (($group['id'] ?? '') === 'addons') {
                $group['children'][] = [
                    'icon' => 'ti-notes', 'label' => lang('notlar.admin_title'),
                    'url' => core_url($adminPath . '/notlar'), 'match' => '/' . $adminPath . '/notlar',
                ];
            }
        }
        unset($group);

        return $navGroups;
    }

    /** Action: HTML döndürür (alt bilgiye eklenir). */
    public static function footer($app): string
    {
        return '<!-- Notlar eklentisi etkin -->';
    }

    public static function searchSources(array $sources): array
    {
        // Not: kişisel notlar herkese açık aramada gösterilmez — örnek amaçlı boş kaynak yerine hiçbir şey eklemiyoruz.
        return $sources;
    }
}
```

### 22.10 `views/index.html.twig`

```twig
{% extends "base.html.twig" %}
{% block content %}
<div class="notlar-wrap" style="padding:16px;max-width:760px">
  <h1>{{ core_e(core__('notlar.title')) }}</h1>

  <form method="post" action="{{ core_url('notlar') }}" style="display:grid;gap:8px;margin:16px 0">
    {{ core_csrf_field('notlar')|raw }}
    <input name="baslik" maxlength="160" required placeholder="{{ core_e(core__('notlar.baslik')) }}">
    <textarea name="metin" rows="4" maxlength="5000" placeholder="{{ core_e(core__('notlar.metin')) }}"></textarea>
    <button type="submit">{{ core_e(core__('notlar.ekle')) }}</button>
  </form>

  {% for n in notlar %}
    <article style="border-top:1px solid #ddd;padding:8px 0">
      <strong>{{ core_e(n.baslik) }}</strong>
      <p>{{ core_e(n.metin)|nl2br }}</p>
      <form method="post" action="{{ core_url('notlar/' ~ n.id ~ '/sil') }}">
        {{ core_csrf_field('notlar')|raw }}<button type="submit">{{ core_e(core__('notlar.sil')) }}</button>
      </form>
    </article>
  {% else %}
    <p>{{ core_e(core__('notlar.bos')) }}</p>
  {% endfor %}
</div>
{% endblock %}
```

> `core_e()` HTML-güvenli işaretli döner; `|nl2br` ile birlikte kullanım örnektir — kullanıcı metni zaten kaçışlandığı için güvenlidir.

### 22.11 `lang/tr.php` ve `lang/en.php`

```php
<?php
// tr.php
declare(strict_types=1);

return [
    'notlar.title' => 'Notlarım',
    'notlar.admin_title' => 'Notlar',
    'notlar.baslik' => 'Başlık',
    'notlar.metin' => 'Not metni',
    'notlar.ekle' => 'Ekle',
    'notlar.sil' => 'Sil',
    'notlar.bos' => 'Henüz notunuz yok.',
    'notlar.saved' => 'Not kaydedildi.',
    'notlar.err_baslik' => 'Başlık 2-160 karakter olmalı.',
];
```

`en.php` aynı anahtarlarla İngilizce metinler içermelidir.

### 22.12 Deneme

1. Dosyaları yerleştirin; `php Forecor/bin/migrate.php` çalıştırın.
2. `/notlar` adresini açın (giriş gerekir).
3. Yönetim → Eklentiler'de "Notlar"ın göründüğünü, `Yönetim → Eklentiler → Notlar` menüsünü kontrol edin.
4. `Yönetim → Gruplar ve izinler → Notlar`'dan izinleri bir role verin/kaldırın ve etkisini görün.

---

## 23. Ek: hızlı başvuru tabloları

### 23.1 Dosya → görev

| Dosya | Görevi |
|---|---|
| `plugin.php` | Keşif + `events/actions/filters` kayıtları |
| `routes.php` | `$router->get/post` |
| `install.php` | Etkinleştirmede bir kez (kurulu değilse) |
| `uninstall.php` | "Kaldır" |
| `views/` | Twig, `@Ad` ad alanı |
| `lang/<dil>.php` | Çeviriler (otomatik taranır) |
| `App/Database/migrations/` | Tablolar + izinler + başlangıç verisi |

### 23.2 Kanca özeti

| Tür | Kayıt anahtarı | Geri çağrı | Dönüş |
|---|---|---|---|
| Action | `actions` | `public static fn(...$args): string` | HTML (birleşir) |
| Filter | `filters` | `public static fn($value, ...$args)` | Yeni değer |
| Event | `events` | `public fn(EventNesnesi $e): void` (örnek yöntemi) | — |

### 23.3 Yönetim menüsü grup kimlikleri

`home` · `content` · `users` · `appearance` · `comms` · `setup` · `tools` · `addons` (eklentiler için varsayılan; bilinmeyen kimlik `addons`'a düşer).

### 23.4 Hızlı denetim listesi (yayından önce)

- [ ] `php -l` temiz; hiçbir Eloquent yöntem adı gölgelenmedi
- [ ] Migrasyon idempotent, fırlatmıyor; eski migrasyon değişmedi
- [ ] Her POST'ta CSRF; her yazan uçta sunucu tarafı yetki + sahiplik
- [ ] Çıktılar `core_e`; kullanıcı HTML'i daraltılıp temizlendi
- [ ] CSS/JS uzantısız adresten; JS içerik bloğunda + `mfbb:soft-nav:loaded`
- [ ] Rotalar: sabitler `{slug}`'dan önce; slug yasaklı listesi; admin yolları `ADMIN_PATH`'li
- [ ] `tr.php`/`en.php` parite; dinamik anahtarların hepsi tanımlı
- [ ] İzinler `permission_definitions`'ta tanımlı ve gerekirse staff rollerine tohumlandı
- [ ] Etkin tema + varsayılan temada, masaüstü + mobilde denendi; misafir/üye/yönetici
- [ ] Kaldırma veri silmiyor; yeni modül varsayılan **kapalı** (mevcut sayfaları gölgeleme riski varsa)
- [ ] Giriş yönlendirmesi `?return=` ile

---

*Bu kılavuz, MegaforBB'nin 1.12.x kaynak koduna göre hazırlanmıştır. Çekirdekte bir kanca/imza değişirse ilgili tablo güncellenmelidir; şüphe duyduğunuz yerde
kaynağa (`App/Services/HookService.php`, `App/Services/PluginLoader.php`, `Forecor/Core/Application.php`, `App/Controllers/BaseController.php`) bakın.*
