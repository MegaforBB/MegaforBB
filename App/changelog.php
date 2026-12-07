<?php

declare(strict_types=1);

/**
 * Sürüm notları — Admin → Sistem güncelleme sayfasında gösterilir.
 * Yeni sürüm yayınlamadan önce EN ÜSTE yeni bir giriş ekleyin (bkz. GUNCELLEME.md); `release.php publish` giriş yoksa durur.
 * Gruplar: 'Yeni', 'İyileştirme', 'Düzeltme', 'Veritabanı'. `--notes` verilmezse 'summary' maddeleri bildirimde kullanılır.
 */
return [
    '1.12.16' => [
        'date' => '2026-12-07',
        'title' => 'Güvenlik güncellemeleri ve açılmayan üye profilleri',
        'summary' => [
            'Kütüphanelerdeki bilinen güvenlik açıkları kapatıldı (Twig, Symfony, Guzzle ve diğerleri)',
            'Adında alt çizgi, boşluk veya özel karakter olan üyelerin profili artık açılıyor',
        ],
        'groups' => [
            'Düzeltme' => [
                'Güvenlik: composer denetimindeki 54 uyarının tamamı giderildi.',
                'Kullanıcı adı adres satırında harf kaybediyordu (ör. ali_veli → aliveli) ve profil "bulunamadı" veriyordu. Üye, blog yazarı ve İdea Panosu kullanıcı sayfaları düzeldi.',
            ],
        ],
    ],
    '1.12.15' => [
        'date' => '2026-12-07',
        'title' => 'Alt bilgi istatistik kartı gerçek verileri gösteriyor',
        'summary' => [
            '"Son kayıt olan üye" ve üye sayısı artık üyeler sayfasıyla aynı; e-postasını henüz doğrulamamış üyeler de sayılır',
            'Konu ve mesaj sayıları gerçek kayıtlardan hesaplanır',
            'Alt bilgide MegaforBB ve Megabre ibaresi (MegaforBB License 1.0)',
        ],
        'groups' => [
            'Düzeltme' => [
                'Alt bilgi kartı yalnız giriş yapabilen hesapları saydığı için en son kayıt olan üyeyi atlayabiliyordu. Artık üye listesi, üye sayısı ve son üye tek tanımı kullanır: yasaklı ve kapatılmış hesaplar dışındaki tüm kayıtlı üyeler.',
                'Konu ve mesaj sayıları zamanla kayabilen sayaçlardan değil gerçek tablolardan sayılır (2 dakikada bir).',
                'Türkçe karakterli kullanıcı adlarında alt bilgi ve diğer sayfalardaki üye bağlantıları 404 veriyordu; düzeltildi.',
            ],
            'Yeni' => [
                'Yazılım MegaforBB License 1.0 ile ücretsizdir. Alt bilgideki "MegaforBB · Megabre" ibaresi lisans gereği görünür kalmalıdır.',
            ],
        ],
    ],
    '1.12.14' => [
        'date' => '2026-12-07',
        'title' => 'Kullanıcılar sayfası ve "son kayıt olan üye" düzeltmeleri',
        'summary' => [
            'Yönetim → Kullanıcılar sayfası birden fazla sayfa olduğunda hata veriyordu; düzeltildi',
            'Alt bilgideki "son kayıt olan üye" artık gerçekten en son kayıt olan üyeyi gösterir',
        ],
        'groups' => [
            'Düzeltme' => [
                'Sayfalama bağlantıları kuran url_encode şablon filtresi dizi kabul etmediği için Kullanıcılar sayfası açılmıyordu. Aynı kalıbı kullanan dil düzenleme, moderasyon kaydı, onay kuyruğu ve uyarı sayfaları da düzeldi.',
                'Son üye, en büyük üye numarasına göre seçiliyordu; dışarıdan aktarılan veya birleştirilen eski hesaplar "en yeni" görünebiliyordu. Artık kayıt tarihine göre seçilir. Veri aktarımı eklentisi de aynı kuralı kullanır.',
            ],
        ],
    ],
    '1.12.13' => [
        'date' => '2026-10-27',
        'title' => 'Forum sayaçları, profil içerikleri ve çevrimiçi üye ayrıntıları',
        'summary' => [
            'Forum listesinde alt forumlardaki konu ve mesaj sayıları da gösterilir',
            'Profillerde erişilemeyen/onaylanmamış konu ve mesaj bağlantıları gösterilmez',
            'Yöneticiler çevrimiçi üyelerin son sayfa ve istek ayrıntılarını görebilir',
        ],
        'groups' => [
            'Düzeltme' => [
                'Kategori forum sayaçları artık alt forumlardaki konu ve mesajları da içerir; ana sayfadaki içerik listesiyle sayaçlar tutarlı olur.',
                'Profil konu, makale ve mesaj listeleri onay görünürlüğü kurallarını uygular; ziyaretçilerin erişemediği içeriklere 404 veren bağlantılar gösterilmez.',
            ],
            'Yeni' => [
                'Yöneticiler çevrimiçi üyelerin son sayfasını, istek yöntemini, route bilgisini, IP adresini, tarayıcı bilgisini ve etkinlik zamanını görebilir. Ayrıntılar sorgu dizeleri kaydedilmeden tutulur; token benzeri yol parçaları maskelenir.',
            ],
        ],
    ],
    '1.12.12' => [
        'date' => '2026-10-06',
        'title' => 'Alt bilgi "hakkında" kutusu artık sayfaya özel açıklamayı göstermiyor',
        'summary' => ['Alt bilgideki site açıklaması, açık olan sayfanın (ör. blog yazısı, konu) özetini gösteriyordu; artık hep site açıklamasını gösterir'],
        'groups' => [
            'Düzeltme' => [
                'Alt bilgi "hakkında" kutusu, SEO eklentisinin/blogun her sayfa için ezdiği meta açıklamayı okuyordu; bu yüzden gezilen sayfanın özeti görünüyordu. Artık Yönetim → SEO\'daki site açıklamasını gösterir (boşsa varsayılan metin). Tüm hazır temalar etkilendi ve düzeltildi.',
            ],
        ],
    ],
    '1.12.11' => [
        'date' => '2026-10-06',
        'title' => 'Tutarlı çevrimiçi/üye istatistikleri ve çok daha düşük sunucu yükü',
        'summary' => ['Footer ve kenar çubuğundaki çevrimiçi/üye sayıları artık aynı tanımı kullanır (botlar toplama girmez)', 'İstatistik hesabı sayfa başına değil dakikada bir yapılır: sayfa başına DB sorgusu ve log taraması kalktı'],
        'groups' => [
            'Düzeltme' => [
                'Çevrimiçi toplamı tek tanıma bağlandı: "Çevrimiçi" = üye + ziyaretçi. Botlar ayrı gösterilir ve toplama ile "rekor"a girmez (footer ile kenar çubuğu artık aynı sayıyı verir).',
                'Ziyaretçi sayımı yanıp sönmüyordu ama eksik sayıyordu: ziyaretçi, günlüğe saklama süresi başına bir kez yazıldığı hâlde son 15 dakikaya bakılıyordu. Sayım penceresi günlük saklama süresiyle uyumlu hâle getirildi.',
                'Giriş yapan bir ziyaretçi, giriş öncesi kaydı yüzünden bir süre hem ziyaretçi hem üye sayılıyordu; artık sayılmaz.',
                '"Üyeler" sayısı yalnızca giriş yapabilen hesapları sayar (yasaklı, kapatılmış, askıdaki ve — doğrulama zorunluysa — doğrulanmamış hesaplar dahil değildir). Bu yüzden bu sayı bir miktar düşebilir.',
                'Bot sıçramalarıyla şişmiş eski "çevrimiçi rekoru" bir kez sıfırlanır ve gerçek rakamlarla yeniden oluşur.',
            ],
            'İyileştirme' => [
                'Performans: footer/kenar çubuğu istatistikleri ve çevrimiçi sayıları artık önbellekten gelir (çevrimiçi 60 sn, istatistik 120 sn; konu/mesaj değişince anında tazelenir). Eskiden her sayfa gösteriminde 6 veritabanı sorgusu ve günlük dosyalarının tamamının iki kez taranması vardı; şimdi sıcak önbellekte sıfır sorgu ve sıfır dosya taraması.',
                'Günlük taraması tek geçişe indi, pencere dışı eski günlük dosyaları hiç açılmaz ve eski satırlar JSON çözülmeden atlanır (ölçüm: tarama başına ≈ 12 kat daha hızlı).',
            ],
            'Veritabanı' => [
                'Çevrimiçi rekoru bir kez sıfırlanır (tekrar çalıştırılabilir; işaret ayarı online_record_reset_v2).',
            ],
        ],
    ],
    '1.12.10' => [
        'date' => '2026-10-06',
        'title' => 'Güvenlik güncellemesi (önerilir): içerik temizleyici, admin 2FA, ek erişimi, giriş sınırı',
        'summary' => ['Mesaj temizleyicideki iki saklı XSS açığı kapatıldı (kapanışsız iframe, sahte href)', 'Admin 2FA artık adres sorgu dizesiyle atlatılamaz; ek dosyalar konu yetkisine tabi; başarısız girişler sınırlandı'],
        'groups' => [
            'Düzeltme' => [
                'Güvenlik: mesaj/imza temizleyicisi (core_sanitize_html) kapanış etiketi olmayan <iframe src="javascript:…"> ve sahte href değeriyle gizlenmiş javascript: bağlantılarını geçirebiliyordu; artık her iframe/bağlantı tek tek doğrulanır, özellik değerlerinde ham < > bırakılmaz.',
                'Güvenlik: Admin 2FA (güvenlik sorusu), adres sorgu dizesine /admin/twofa yazılarak atlatılabiliyordu; muafiyet artık adrese değil denetleyiciye bağlı. 2FA ayar sayfaları doğrulanmamış oturuma kapalı; yanlış cevaplarda 15 dakikada 5 denemeden sonra kilit.',
                'Güvenlik: Ek dosyalar (/attachment/{id}/download ve /uploads/attachments/*) özel konu, kısıtlı forum, onay bekleyen/silinmiş gönderi ve gönderiye bağlanmamış yüklemeler için artık yetkisiz erişime kapalı.',
                'Güvenlik: Başarısız girişler ve e-posta giriş kodu yanlışları ihlal sayılır; eşik aşılınca IP geçici engellenir. E-posta kodu 5 yanlıştan sonra geçersiz olur.',
                'Özel (gizli) konulara, onay bekleyen gönderileri gösteren hover/canlı uçlara ve gönderi görünürlüğüne tek bir ortak yetki kuralı uygulanır (yetkisiz kullanıcı yanıt yazamaz, içerik göremez).',
                'forum.edit_own_post / forum.delete_own_post izinleri artık gerçekten uygulanır (varsayılan: herkese açık, mevcut davranış değişmez).',
                'Aynı üye aynı kişiye (aynı gönderi için) tekrar itibar veremez.',
                'public/index.php APP_DEBUG varsayılanı kapalı; cron token karşılaştırması sabit zamanlı; _t/modcp_smoke.php web üzerinden çalışmaz.',
                'nginx kullananlar için elle adım (güncelleme .htaccess/nginx dosyalarını değiştirmez): sunucu yapılandırmasında *.sql, _dev-dumps/, _t/, tools/, docs/ yollarını reddedin; depodaki SQL dökümlerinde yer alan anahtar/parolaları (SMTP, OpenAI, Turnstile, cron token) değiştirin.',
            ],
            'Veritabanı' => [
                'permission_definitions: forum.edit_own_post ve forum.delete_own_post tanımları yoksa eklenir (tekrar çalıştırılabilir).',
            ],
        ],
    ],
    '1.12.9' => [
        'date' => '2026-10-05',
        'title' => 'Özel güncelleme kanalı (yalnızca anahtarı olan site için, tek seferlik)',
        'summary' => ['Yalnızca .env içinde kanal anahtarı olan siteye gidecek, tek seferlik özel güncelleme kanalı eklendi', 'Diğer sitelerde hiçbir şey değişmez'],
        'groups' => [
            'Yeni' => [
                'Özel güncelleme kanalı: .env içinde UPDATE_CHANNEL_KEY tanımlı olan site, genel sürümlerden ayrı, kendisine özel güncellemeler alabilir. Her güncelleme tek seferliktir; site uyguladıktan sonra sunucudaki paket silinir. Anahtarı olmayan siteler bu kanalı göremez ve etkilenmez.',
                'Sistem güncelleme sayfasında (yalnız kanal anahtarı olan sitede) "Özel güncelleme kanalı" kartı: bekleyen güncelleme, notlar ve uygulama düğmesi. Uygulama, normal güncellemenin tüm güvencelerini (yedek, bakım modu, otomatik geri alma) kullanır.',
            ],
            'İyileştirme' => [
                'Siteye özel dosyalar (megaforbb.org teması) genel güncellemede silinmez; bundan sonra bu dosyalar yalnızca özel kanaldan güncellenir.',
            ],
        ],
    ],
    '1.12.8' => [
        'date' => '2026-10-05',
        'title' => 'Yeni tema: MegaforBB.org (TheDev Gri tabanlı, tamamen koyu)',
        'summary' => ['megaforbb.org için özel tema eklendi: dökümanlar, arama, profil ve editör dahil tamamen koyu', 'Alt bilgide yatay istatistik şeridi'],
        'groups' => [
            'Yeni' => [
                'MegaforBB.org teması: TheDev Gri tabanlıdır; dökümanlar, arama sayfası, fikir panosu, üye profili ve mesaj editörü dahil tüm sayfalar koyu görünür. Başlıkta sürüm etiketi, yeşil etkin sekme çizgisi.',
                'Alt bilgi: Çevrimiçi sayısı ve Çevrimiçi Üyeler düğmesi, konu / mesaj / üye sayıları ve son kayıt olan üye tek bir yatay istatistik şeridinde (yalnız bu temada).',
            ],
        ],
    ],
    '1.12.7' => [
        'date' => '2026-10-05',
        'title' => 'Personel çubuğu yerine başlıkta düğme, alt bilgide Türkiye bloğu tam genişlikte',
        'summary' => ['Üstteki turuncu yönetici çubuğu kaldırıldı; yönetici ve moderatörler için başlıkta kalkan düğmesi geldi', 'Türkiye\'de üretilmiştir bloğu alt bilginin tüm genişliğine yayıldı'],
        'groups' => [
            'İyileştirme' => [
                'Sayfanın en üstündeki turuncu personel çubuğu kaldırıldı. Yerine yalnız yönetici ve moderatörlerin gördüğü, başlıktaki kalkan düğmesi geldi; açılır menüde Moderatör paneli, Onay listesi, Raporlar ve Admin panel bağlantıları ile bekleyen iş sayıları bulunur (tüm temalarda).',
                'Alt bilgide Türkiye\'de üretilmiştir bloğu ilk kolonun altından çıkarıldı, alt bilginin tüm genişliğine yayıldı (tüm temalarda).',
            ],
        ],
    ],
    '1.12.6' => [
        'date' => '2026-10-05',
        'title' => 'Yeni temalar: TheDev ve TheDev Gri; Son Olaylar mobil düzeltmesi',
        'summary' => ['TheDev (lacivert) ve TheDev Gri (nötr gri) GitHub esintili geliştirici temaları eklendi', 'Son Olaylar kartı mobilde taşmıyor ve kaymıyor'],
        'groups' => [
            'Yeni' => [
                'TheDev ve TheDev Gri temaları: Forum 2014 özelliklerinin tamamını sade, GitHub esintili bir görünümle sunar; sütun başlıklı yoğun forum ve konu listeleri, altı çizgili sekmeler, GitHub kod bloğu görünümü, parıltı ve degrade yok. Biri lacivert-gri, diğeri nötr gri. Arama kutusuna / tuşuyla odaklanılır. Yönetim → Görünüm → Temalar sayfasından etkinleştirilir.',
                'Vitrin: TheDev ve TheDev Gri temaları ekran görüntüleriyle ve indirilebilir paketle listelendi.',
            ],
            'Düzeltme' => [
                'Ana sayfadaki Son Olaylar kartı mobilde yatayda kayıyor ve liste kart içinde ayrı kaydırılıyordu. Sekmeler artık alt satıra sarılır, liste sayfayla birlikte akar, uzun başlıklar taşmaz (Forum 2014, Varsayılan, İlüzyon, TheDev ve TheDev Gri temalarında).',
            ],
        ],
    ],
    '1.12.5' => [
        'date' => '2026-10-05',
        'title' => 'Yeni tema: İlüzyon (hack ve güvenlik forumları için koyu tema)',
        'summary' => ['İlüzyon teması eklendi: 2018-22 Invision tarzı, neon yeşil vurgulu koyu görünüm', 'İlüzyon Vitrine ekran görüntüleriyle eklendi'],
        'groups' => [
            'Yeni' => [
                'İlüzyon teması: Forum 2014 özelliklerinin tamamını (postbit, konu listesi, Son Olaylar, kenar çubuğu, alt bilgi) koyu, neon vurgulu bir 2018-22 görünümüyle sunar; kategori kartları, sayaçlı forum satırları, hack temalı simgeler, terminal görünümlü kod blokları. Blog, Vitrin, Makaleler ve Bildirimler sayfaları da temaya uyumludur. Yönetim → Görünüm → Temalar sayfasından etkinleştirilir.',
                'Vitrin: İlüzyon teması ekran görüntüleriyle ve indirilebilir paketle listelendi.',
            ],
        ],
    ],
    '1.12.4' => [
        'date' => '2026-10-05',
        'title' => 'Bildirimler sayfası yenilendi, Yönetim kullanıcı listesine sayfalama ve süzgeç',
        'summary' => ['Bildirimler sayfası artık okunmuş ve okunmamış tüm bildirimleri sayfalı gösterir ve temaya sığar', 'Yönetim kullanıcı listesi sayfalı; arama, rol ve durum süzgeci eklendi'],
        'groups' => [
            'Düzeltme' => [
                'Bildirimler sayfası bildirimleri bir betik içindeki JSON ile taşıyordu; başlığında özel karakter olan bir bildirim listeyi komple boşaltabiliyordu ve tasarım Forum 2014 temasının kapsayıcısına sığmıyordu. Liste artık sunucuda çizilir.',
                'Yönetim kullanıcı listesi tüm üyeleri tek seferde yüklüyordu (binlerce kullanıcıda sayfa donuyordu).',
            ],
            'İyileştirme' => [
                'Bildirimler: kategori sekmeleri sayaçlı, Tümü / Okunmamış / Okunmuş süzgeci, 20 kayıtlık sayfalama. 90 günden eski okunmuş bildirimler temizlenir; son 30 sınırı kaldırıldı.',
                'Yönetim kullanıcılar: kullanıcı adı veya e-posta arama, rol (Yönetici, Moderatör, Üye…) ve durum (aktif, yasaklı) süzgeci, sayfa başına 25 / 50 / 100 / 200 kayıt.',
            ],
        ],
    ],
    '1.12.3' => [
        'date' => '2026-10-05',
        'title' => 'ACİL: Dökümantasyon sayfasında kod örnekleri sayfayı bozuyordu',
        'summary' => ['Kod örneği içeren dökümanlar artık kesilmiyor ve sayfa sonunda ham betik görünmüyor', 'Vitrin ve Blogda giriş sonrası kullanıcı geldiği sayfaya döner'],
        'groups' => [
            'Düzeltme' => [
                'HTML temizleyici, içerikte kaçışlanmış etiket (örneğin kod bloğundaki &lt;div&gt;) görünce tüm içeriği çözüyordu; kod örnekleri gerçek etikete dönüşüp sayfayı kesiyor, sayfa altında ham JavaScript basılıyordu. Artık yalnızca içerikte hiç gerçek HTML etiketi yoksa çözülür.',
                'Vitrin ve Blogda giriş yap bağlantıları return parametresini kullanır; giriş sonrası kullanıcı anasayfaya değil geldiği sayfaya yönlenir.',
            ],
            'İyileştirme' => [
                'MegaforBB Eklenti Geliştirme Kılavuzu (docs/EKLENTI-GELISTIRME-KILAVUZU.md) eklendi.',
            ],
        ],
    ],
    '1.12.2' => [
        'date' => '2026-10-05',
        'title' => 'Breadcrumb makale tasarımıyla birebir, Vitrin yayın tarihleri',
        'summary' => ['Dökümantasyon ve Blog breadcrumb tasarımı Makale sayfasıyla birebir aynı yapıldı', 'Vitrindeki eklenti ve temaların yayın tarihleri 3-4 gün arayla geriye dağıtıldı'],
        'groups' => [
            'İyileştirme' => [
                'Dökümantasyon ve Blog yazı sayfalarında breadcrumb, Makale sayfasındaki ile aynı biçimde (Ana sayfa › bölüm › sayfa, ok ayraçlar, uzun başlıkta kısaltma) gösterilir; satır içi CSS yerine temanın hazır stil sınıfları kullanılır.',
                'Vitrin: eklenti ve temalar en yeniden en eskiye, aralarında 3-4 gün olacak şekilde farklı yayın tarihleri alır.',
            ],
            'Veritabanı' => [
                'Vitrin yayın tarihlerini dağıtan, bir kez çalışan migrasyon.',
            ],
        ],
    ],
    '1.12.1' => [
        'date' => '2026-10-05',
        'title' => 'Blog detay düzeni, 5 yeni blog yazısı, sistem gereksinimleri dökümanı ve Vitrin kayıtları',
        'summary' => ['Blog yazı sayfası artık tüm kapsayıcıyı kullanır: yan sütunda widgetlar', 'Bloga 5 yeni başlangıç yazısı eklenir (bir defa)', 'Dökümantasyona Sistem gereksinimleri sayfası yazıldı', 'Blog eklentisi Vitrine eklendi; SEO Pro ana sitede ücretli olarak listelenebilir'],
        'groups' => [
            'Yeni' => [
                'Blog: modül açık olan sitelerde 5 yeni başlangıç yazısı (rol ve izinler, moderasyon, güvenlik, tema, topluluk katılımı) bir defa eklenir; silinirse yeniden eklenmez.',
                'Dökümantasyon: Sistem gereksinimleri sayfası tam içerikle yazıldı (sunucu, PHP sürümü ve eklentileri, dizin izinleri, kontrol listesi). Sayfa elle düzenlenmişse dokunulmaz.',
                'Vitrin: Blog eklentisi ücretsiz kaynak olarak listelenir. SEO Pro, yalnızca .env içinde SHOWCASE_LIST_SEOPRO=1 olan sitede 15 USD ücretli kaynak olarak listelenir (isteğe bağlı SHOWCASE_SEOPRO_NOTE ve SHOWCASE_SEOPRO_URL).',
            ],
            'İyileştirme' => [
                'Blog yazı sayfası düzeni: içerik ve yan sütun widgetları kapsayıcının tamamını kullanır, içindekiler kutusu ve okuma genişliği hizalandı.',
            ],
            'Veritabanı' => [
                'Vitrin kayıtları ve dökümantasyon sayfası güncellemesi için tekrar çalıştırılabilir migrasyonlar.',
            ],
        ],
    ],
    '1.12.0' => [
        'date' => '2026-10-04',
        'title' => 'Blog eklentisi ve dökümantasyon breadcrumb düzeltmesi',
        'summary' => ['Yeni Blog eklentisi (/blog): kategoriler, etiketler, taslak/onay/zamanlı yayın, yorum, beğeni, RSS ve ayrıntılı yönetim paneli', 'Blog açıldığı anda MegaforBB\'ye dair 5 başlangıç yazısı bir defa eklenir', 'Dökümantasyon sayfasındaki breadcrumb içerikle aynı hizaya alındı, kayma giderildi'],
        'groups' => [
            'Yeni' => [
                'Blog eklentisi: kategoriler, etiketler, kapak görseli, içindekiler, okuma süresi, ilgili yazılar, önceki/sonraki, yazar kutusu, yorum ve yanıtlar, beğeni, RSS (/blog/feed), site araması ve üye profili entegrasyonu, SEO alanları ve JSON-LD şeması.',
                'Yazma akışı: taslak, onaya gönder, yayınla ve ileri tarihe zamanlanmış yayın; izinler blog.write, blog.publish, blog.comment, blog.moderate, blog.manage (Yönetim → Gruplar ve izinler → Blog).',
                'Yönetim → Eklentiler → Blog: panel (istatistikler, onay kuyrukları), yazılar (süzgeç, toplu işlem, çöp), kategoriler, etiketler (birleştirme, temizleme), yorum moderasyonu, ayarlar (görünüm, yorum, RSS, sürükle-bırak sıralı widget\'lar) ve araçlar.',
                'Blog modülü ilk kez açıldığında MegaforBB\'yi tanıtan 5 başlangıç yazısı bir defa eklenir; silinirse yeniden eklenmez.',
            ],
            'İyileştirme' => [
                'Dökümantasyon breadcrumb\'ı sade ve düz hale getirildi: sol kenarı başlıkla aynı hizada, ayraç "/" ve dar ekranda yatay kaydırma yerine satır kaydırma.',
            ],
            'Veritabanı' => [
                'Yeni blog_* tabloları, varsayılan kategoriler ve blog izinleri eklenir (tekrar çalıştırılabilir). Blog modülü yönetici açana kadar kapalıdır.',
            ],
        ],
    ],
    '1.11.4' => [
        'date' => '2026-10-04',
        'title' => 'Üst menüde etkin sekme sayfa geçişlerinde güncellenir',
        'summary' => ['Üst menüde etkin sekme, sayfalar arası hızlı geçişte ilk açılan sekmede takılı kalmıyor'],
        'groups' => [
            'Düzeltme' => [
                'Tema sayfalar arasında yalnız içeriği değiştirdiği için üst menü yenilenmiyor, etkin sekme ilk açılan sayfada takılı kalıyordu. Etkin sekme artık her geçişte sunucunun hesapladığı sonuca göre güncellenir.',
            ],
        ],
    ],
    '1.11.3' => [
        'date' => '2026-10-04',
        'title' => 'Vitrin detay sayfasında sekmeler ve görsel galerisi düzeltildi',
        'summary' => ['Listeden detaya geçince sekmeler ve galeri çalışmıyordu; düzeltildi', 'Vitrin betiği artık sayfalar arası hızlı geçişte de çalışır'],
        'groups' => [
            'Düzeltme' => [
                'Tema, sayfalar arası geçişte yalnız sayfa içeriğini değiştirdiği için head içindeki Vitrin betiği çalışmıyordu: Açıklama/Döküman/Sürümler/Yorumlar sekmeleri ve görsel galerisi tepki vermiyordu. Betik artık sayfa içeriğiyle birlikte yüklenir ve her geçişte yeniden bağlanır.',
            ],
        ],
    ],
    '1.11.2' => [
        'date' => '2026-10-04',
        'title' => 'ACİL: Vitrin sayfalarında stil yüklenmeme sorunu düzeltildi',
        'summary' => ['Nginx kullanan sunucularda Vitrin CSS/JS dosyaları 404 veriyordu; adresler uzantısız hale getirildi', 'Vitrin sayfalarının stili ve betikleri artık her sunucuda yüklenir'],
        'groups' => [
            'Düzeltme' => [
                'Vitrin CSS ve JS dosyaları /vitrin/varlik/stil ve /vitrin/varlik/betik adreslerinden sunulur. Önceki adresler .css/.js ile bittiği için nginx bunları statik dosya sanıp 404 veriyordu ve sayfalar stilsiz görünüyordu.',
            ],
        ],
    ],
    '1.11.1' => [
        'date' => '2026-10-04',
        'title' => 'Vitrin yeniden tasarımı, ücretli kaynaklarda satın alma ve indirme bağlantıları',
        'summary' => ['Vitrin arayüzü baştan tasarlandı: yoğun liste, düz tema kartları, sade detay sayfası', 'Ücretli kaynaklarda satın alma bağlantısı; sürümlere harici indirme bağlantısı', 'Vitrin widget\'ları yönetim panelinde sürükleyerek sıralanır', 'Vitrin sayfalarında CSS/JS ayrı, önbelleklenen dosyalardan gelir (ilk açılışta stil oturmama sorunu giderildi)'],
        'groups' => [
            'Yeni' => [
                'Kaynak eklerken ücretliyse satın alma bağlantısı girilebilir; "Satın al" düğmesi bu adrese götürür. Bağlantı yoksa sayfada her zaman görünür sipariş formu bulunur.',
                'Sürüm eklerken dosya yerine harici indirme bağlantısı (https) verilebilir; indirme düğmesi koşullar sağlandıktan sonra bu adrese yönlendirir.',
                'Yönetim → Vitrin → Ayarlar: widget\'lar sürükle-bırak veya ▲▼ ile sıralanır.',
            ],
            'İyileştirme' => [
                'Vitrin liste, tema ızgarası, widget\'lar ve detay sayfası yeniden tasarlandı; temanın renk değişkenlerini kullanır, gölge/gradyan yoktur, kapaksız kaynaklara düz renkli monogram kapak verilir.',
                'Vitrin CSS ve JS dosyaları sürüm numaralı adreslerden önbelleğe alınarak sunulur; sayfa içi yüklü stil kaldırıldı.',
                'Mobilde filtre ve dokunma hedefleri düzenlendi; uyumluluk bilgisi eksik sınırlarda doğru gösterilir.',
            ],
            'Düzeltme' => [
                'Başka tarayıcıda indirme sayfası doğrudan açıldığında stilin oturmaması giderildi.',
                'Tema kapaklarında monogram kırpılması ve liste sağ kenar hizası düzeltildi.',
            ],
            'Veritabanı' => [
                'Sürümler tablosuna harici indirme bağlantısı sütunu eklenir; paketli düz renkli kapak/örnek görselleri temizlenir (tekrar çalıştırılabilir).',
            ],
        ],
    ],
    '1.11.0' => [
        'date' => '2026-10-05',
        'title' => 'Vitrin sekmeleri ve widget\'ları, etkin menü sekmesi düzeltmesi',
        'summary' => ['Üst menüde etkin sekme artık her sayfada doğru işaretleniyor', 'Vitrin: eklentiler, temalar ve çekirdek ayrı sekmelerde', 'Vitrin yan widget\'ları: en çok indirilenler, en yeniler, rastgele öneri ve daha fazlası (ayarlardan yönetilir)'],
        'groups' => [
            'Yeni' => [
                'Vitrin sayfalarında sağ sütun widget\'ları: en çok indirilen temalar, en çok indirilen eklentiler, en son eklenenler, rastgele öneri, en yüksek puanlılar, öne çıkanlar, kategoriler ve istatistikler. Yönetim → Vitrin → Ayarlar\'dan açılıp kapatılır, madde sayısı ve sırası değiştirilir.',
            ],
            'İyileştirme' => [
                'Vitrin: eklentiler, temalar ve çekirdek ayrı sekmelerde listelenir (Tümü sekmesi kaldırıldı); etkin sekme belirgin, sekme sayaçları arama ve süzgeçlere uyar; varsayılan sekme ayarlanabilir.',
                'Üst menü: etkin sekme tek merkezden hesaplanır (tam eşleşme, en uzun yol öneki, forum/konu sayfalarında forum kökü); mutlak adresli ve index.php öğeleri de doğru eşleşir. Varsayılan temaya etkin sekme stili eklendi.',
                'Vitrin sayfalarında çekirdeğin boş kalan "son/popüler konular" widget\'ları yerine Vitrin widget\'ları gösterilir.',
                'Paketli eklenti ve temalara başlangıç görüntülenme/indirme sayıları verildi (yalnız gerçek indirmesi olmayan kayıtlara, bir kez).',
            ],
            'Veritabanı' => [
                'Yeni tablo yok; paketli Vitrin kayıtlarına başlangıç sayaçları eklenir (tekrar çalıştırılabilir, gerçek indirme verisine dokunmaz).',
            ],
        ],
    ],
    '1.10.0' => [
        'date' => '2026-10-05',
        'title' => 'SEO Pro eklentisi, dökümantasyon breadcrumb ve footer düzenlemeleri',
        'summary' => ['Yeni SEO Pro eklentisi: kategori/forum/konu bazlı başlık, meta, robots, canonical ve şema', 'Sitemap (indeks + türe göre dosyalar), robots.txt yönetimi, yönlendirmeler ve 404 izleme', 'Dökümantasyon sayfasındaki breadcrumb yeniden tasarlandı', 'Footer\'da tekrarlayan marka adı azaltıldı'],
        'groups' => [
            'Yeni' => [
                'SEO Pro eklentisi (Yönetim → Eklentiler → SEO Pro): her kategori, forum, alt forum, konu türü, makale kategorisi ve döküman bölümü için ayrı başlık şablonu, meta açıklama, H1, robots (index/noindex, nosnippet, max-snippet…), canonical, yönlendirme, Open Graph/Twitter, JSON-LD şema, sitemap önceliği ve altındaki konular için şablonlar. Alan bazında devralma: konu > forum > üst forum > kategori > konu türü > genel.',
                'Tek konu/makale/sayfa/üye/etiket için SEO override, toplu işlemler, CSV içe/dışa aktarma, SERP önizleme ve canlı URL denetimi.',
                'Gerçek lastmod\'lu, noindex sayfaları dışlayan, türe göre bölünmüş ve gzip destekli sitemap; robots.txt yönetimi (yapay zekâ botlarını engelleme, test aracı); 301/302/410 yönlendirme kuralları; 404 günlüğü ve tek tıkla yönlendirme; SEO denetimi ve puanı.',
                'Güvenlik freni: yerel/staging ortam otomatik noindex, site geneli noindex için onay yazısı, güvenli mod ve ana sayfa canlı denetimi.',
            ],
            'İyileştirme' => [
                'Dökümantasyon sayfasındaki breadcrumb: ev simgesi, ok ayraçları, tıklanabilir üst bölümler, uzun yollarda yatay kaydırma ve erişilebilir işaretleme.',
                'Footer: marka adı 5 yerine 2 yerde görünür (marka + telif); telif satırı artık sabit "MegaforBB" yerine forum adını kullanır; "Powered by" yalnızca forum adı farklıysa gösterilir.',
                'Çekirdek forumlar ayarındaki "indexing_mode" (kapalı) artık gerçekten uygulanır: SEO Pro yüklüyken o forumdaki konular noindex olur.',
            ],
            'Veritabanı' => [
                'Yeni tablolar: seo_forum_meta, seo_content_meta, seo_redirects, seo_404_log, seo_audit_results; izinler: seo.manage, seo.edit_content, seo.view_audit; varsayılan seopro.* ayarları. Tekrar çalıştırılabilir; indexing_mode=0 forumları SEO Pro satırına aktarılır.',
            ],
        ],
    ],
    '1.9.1' => [
        'date' => '2026-10-05',
        'title' => 'Bakım güncellemesi',
        'summary' => ['Vitrin: MegaforBB ile gelen eklenti ve temalar vitrine eklendi'],
        'groups' => [
            'İyileştirme' => [
                'Vitrin: AI Otomatik Yanıt, İdea Panosu, Veri Aktarımı, Sistem Sıfırlama, Vitrin eklentileri ile Default, Forum 2014, RetroDSG, Humanizer ve Admin Default temaları (arşivlenmiş olanlar dahil) kapak, ekran görüntüsü, açıklama, döküman ve indirilebilir paketle vitrine eklendi.',
            ],
            'Veritabanı' => [
                'Vitrin içerik kayıtları eklenir; tekrar çalıştırılabilir, mevcut kayıtlara dokunmaz.',
            ],
        ],
    ],
    '1.9.0' => [
        'date' => '2026-10-05',
        'title' => 'Vitrin: çekirdek, tema ve eklenti paylaşım mağazası',
        'summary' => ['Yeni Vitrin eklentisi (/vitrin): üyeler çekirdek, tema ve eklenti paylaşır', 'Yorum, puan ve tepki; indirme tepki/yorum/satın alma şartına bağlanabilir', 'Ücretli kaynaklar: forum puanı, manuel onaylı sipariş veya harici satış bağlantısı', 'Yönetim → Eklentiler → Vitrin: onay kuyruğu, kategoriler, ayarlar, siparişler, raporlar'],
        'groups' => [
            'Yeni' => [
                'Vitrin eklentisi (/vitrin): kapak, ekran görüntüleri, zip paketi, açıklama ve döküman zorunlu; taslak → onaya gönder → yayın akışı, sürüm geçmişi ve uyumluluk bilgisi.',
                'İndirme şartı: serbest, giriş, tepki, yorum, tepki veya yorum, satın alma. Şart sunucuda her indirmede denetlenir; dosyalar herkese açık dizinde değil, özel depoda tutulur.',
                'Ücretli satış: forum puanıyla anında satın alma (tek transaction), satıcı onaylı manuel sipariş, harici satış bağlantısı; komisyon ve yönetici iadesi.',
                'Yorum + 1-5 puan, yazar yanıtı, 5 tepki türü, rapor etme, bildirimler, site araması ve üye profili entegrasyonu.',
            ],
            'Veritabanı' => [
                'Yeni tablolar: showcase_categories, showcase_items, showcase_versions, showcase_screenshots, showcase_reviews, showcase_reactions, showcase_downloads, showcase_orders, showcase_reports, showcase_settings; 8 yeni izin (showcase.*). Tekrar çalıştırılabilir.',
            ],
        ],
    ],
    '1.8.0' => [
        'date' => '2026-10-04',
        'title' => 'Stil özellikleri, Forum 2014 footer ve uyum düzenlemeleri, tema arşivi',
        'summary' => ['Yönetim → Stil özellikleri: tema renklerini/yazı tipini şablon düzenlemeden panelden değiştirin', 'Forum 2014 footer’ı default ile aynı bloklara kavuştu (hakkında, hızlı bağlantılar, istatistikler, çevrimiçi)', 'Humanizer ve RetroDSG temaları arşivlendi'],
        'groups' => [
            'Yeni' => [
                'Yönetim → Görünüm → Stil özellikleri (XenForo tarzı): etkin temanın renkleri, köşe yuvarlaklığı ve yazı tipi renk seçicilerle özelleştirilir; tek tek veya toplu varsayılana dönülür. Değerler tema başına saklanır ve tema güncellemelerinde korunur. Forum 2014 (20 özellik) ve Default (10 özellik) için tanımlı.',
            ],
            'İyileştirme' => [
                'Forum 2014 footer: default ile aynı bilgi blokları (site hakkında + sosyal bağlantılar + "Türkiye’de geliştirildi", hızlı bağlantılar, istatistikler + son kayıt olan üye, çevrimiçi üyeler/misafirler/botlar + rekor) 2014 görünümünde.',
                'Forum 2014: başlık/menü degradesi artık değişkenlerden besleniyor; makale, profil, ayar ve giriş gibi default işaretlemesini kullanan sayfalar 2014 görünümüne (düz köşe, degrade düğme, tema renkleri) uyarlandı; dağınık eski footer kuralları temizlendi.',
                'Alt bilgideki "Powered by" bağlantısı megaforbb.org adresine çevrildi.',
                'Humanizer ve RetroDSG temaları arşivlendi: artık güncellenmez, yeni seçilemez (hâlâ kullanan siteler çalışmaya devam eder). Dosyaları tema dizininde durur.',
            ],
            'Veritabanı' => [
                'Yeni tablo yok.',
            ],
        ],
    ],
    '1.7.0' => [
        'date' => '2026-10-04',
        'title' => 'GitHub Docs tarzı döküman tasarımı, toplu makale işlemleri, makale bölümü rozetleri',
        'summary' => ['Döküman ön yüzü GitHub Docs görünümünde yeniden yazıldı', 'Yönetim → Makaleler: toplu taşı/sil/kilitle', 'Makale taşırken yalnızca makale bölümleri listelenir', 'Yönetim → Forumlar: makale kategorileri ve bölümleri rozetle işaretli'],
        'groups' => [
            'Yeni' => [
                'Döküman ön yüzü GitHub Docs (Primer) görünümünde: üst arama çubuğu (/ kısayolu), daraltılabilir sol gezinme, sağda "Bu sayfada" içindekiler, başlık bağlantıları, kod kopyalama düğmesi, "Bu döküman işinize yaradı mı?" kutusu, önceki/sonraki sayfa ve mobil menü.',
                'Yönetim → Makaleler: makaleleri seçip toplu taşıma, silme, kilitleme ve kilit açma; makale bölümüne göre süzme.',
                'Yönetim → Forumlar: makale kategorileri ve makale bölümleri mor rozet ve kenar çizgisiyle ayırt edilir.',
            ],
            'İyileştirme' => [
                'Makale taşırken (tek, toplu ve forum listesindeki toplu işlem) hedef olarak yalnızca makale bölümleri gösterilir; normal konular makale bölümüne taşınamaz. Kural sunucuda da uygulanır.',
            ],
            'Veritabanı' => [
                'Yeni tablo yok.',
            ],
        ],
    ],
    '1.6.2' => [
        'date' => '2026-10-04',
        'title' => 'Yönetim → Makaleler sayfası hata düzeltmesi',
        'summary' => ['Yönetim → Makaleler sayfası "Unknown column title" hatasıyla açılmıyordu; düzeltildi'],
        'groups' => [
            'Düzeltme' => [
                'Yönetim → Makaleler: forum ve kategori adı sütunu yanlış okunduğu için sayfa açılmıyordu; düzeltildi.',
            ],
            'Veritabanı' => [
                'Yeni tablo yok.',
            ],
        ],
    ],
    '1.6.1' => [
        'date' => '2026-10-04',
        'title' => 'Acil düzeltme: güncelleme ekranı ve modül yükleme; eski BBCode içerik desteği',
        'summary' => ['1.6.0 sonrası açılan Sistem güncelleme ekranı hatası ve "Modules\ sınıfı bulunamadı" hatası giderildi', 'XenForo/MyBB içe aktarımından kalan BBCode içerik (resimler, alıntılar vb.) görüntülenirken çevrilir'],
        'groups' => [
            'Düzeltme' => [
                'Yönetim → Sistem güncelleme sayfası şablon hatası yüzünden açılmıyordu; düzeltildi.',
                'Çekirdek modüller (Makale, Döküman, Editör, Katkı) composer önbelleği güncellenmemiş sitelerde "sınıf bulunamadı" hatası veriyordu; modül yükleyici artık kendi kendine yeterli (web, cron ve CLI).',
                'XenForo/MyBB içe aktarımından gelen BBCode içerik (IMG, URL, QUOTE, LIST, COLOR, SIZE, MEDIA vb.) artık görüntülenirken HTML’e çevriliyor; resimler görünüyor. Eski mesajlar düzenlenirken editörde HTML olarak açılır. Yeni içerik BBCode ile yayınlanmaz.',
            ],
            'İyileştirme' => [
                'Yayın öncesi tüm şablonları derleyen tools/twig-lint.php aracı eklendi.',
            ],
            'Veritabanı' => [
                'Yeni tablo yok.',
            ],
        ],
    ],
    '1.6.0' => [
        'date' => '2026-10-04',
        'title' => 'Makale ve Döküman modülleri, kullanıcı katkısı, yeni döküman tasarımı',
        'summary' => ['Makale ve Döküman çekirdek modüllere ayrıldı, yönetimde kendi sayfaları var', 'Kullanıcılar döküman/makale için düzenleme önerebilir; moderatör/yönetici farkı görüp kabul eder', 'Döküman ön yüzü sıfırdan tasarlandı', 'Yönetim → Sistem güncelleme: her sürüm için ayrı sürüm notu sayfası', 'Yeni Editör seçenekleri: editör seçimi ve her editörün düğmeleri/sırası panelden yönetilir; Jodit ve Summernote eklendi, TinyMCE ve CKEditor kaldırıldı'],
        'groups' => [
            'Yeni' => [
                'Düzenleme önerileri: giriş yapmış üyeler döküman sayfası ve makale için düzeltme gönderir; Moderatör Paneli → Düzenleme önerileri ekranında satır satır fark görülür, kabul edilir (uygulanır) ya da reddedilir. Sayfa arada değiştiyse uyarı verilir.',
                'Yeni döküman tasarımı: arama/süzme, daraltılabilir ağaç menü, sağda "Bu sayfada" içindekiler, kod kopyalama, önceki/sonraki sayfa, mobil menü.',
                'Yönetim → Makaleler: makale listesi, makale ayarları (yorumlar, makale forumu, görünüm) ve kategoriler tek sayfada. Döküman ekranına etkinleştirme anahtarı eklendi.',
                'Yönetim → Sistem güncelleme: tüm sürüm notları ve her sürüm için ayrıntı sayfası.',
                'Yönetim → Editör seçenekleri (XenForo tarzı): her editörde hangi düğmelerin görüneceğini, sırasını ve ayırıcıları belirleyin. Spoiler, gizli içerik, emoji/smiley, video ve alıntı gibi özel düğmeler Toast UI, Jodit ve Summernote’un üçünde de aynı çalışır.',
                'Jodit ve Summernote (MIT lisanslı) editör olarak eklendi; dosyalar kendi sunucumuzdan yüklenir.',
            ],
            'Düzeltme' => [
                'Editörde Enter ile yazılan satırların kayıttan sonra aralarında büyük boşluk oluşması düzeltildi (paragraf aralığı editördeki gibi sıkı).',
            ],
            'İyileştirme' => [
                'Makale ve Döküman kodu eklenti olmayan çekirdek modüllere (Inc/Module) taşındı; her biri kendi rota, kontrolcü, model ve görünümlerine sahip.',
                'Makale kategorisi sorgusu her istekte information_schema okumuyor; topics tablosuna (type, forum_id, id) dizini eklendi.',
                'Sürüm notu tarihleri düzenlendi.',
                'Ücretli/ticari lisanslı TinyMCE ve CKEditor kaldırıldı; bunları seçmiş sitelerde etkin editör Toast UI olur. Paket boyutu yaklaşık 13 MB küçüldü.',
            ],
            'Veritabanı' => [
                'Yeni tablo: content_suggestions. topics tablosuna idx_topics_type_forum dizini (büyük forumlarda eklenmesi kısa sürebilir).',
            ],
        ],
    ],
    '1.5.0' => [
        'date' => '2026-09-27',
        'title' => 'Yeni yönetim paneli, ön yüz moderasyon paneli ve güvenlik sertleştirmesi',
        'summary' => [
            'Yönetim paneli yeniden tasarlandı: tek üst çubuk, 8 sekme, Seçenekler hub\'ı ve Ctrl+K ayar araması',
            'Ön yüz Moderatör Paneli: şikayet/onay kuyruğu, uyarı, ban, günlük, kullanıcı notları ve konu/mesaj içi moderasyon menüleri',
            'Güvenlik: CSRF, SSRF, tema editörü/Twig sandbox ve HTML temizleme sertleştirmeleri; moderatör artık yönetim paneline giremez',
            'Dil sistemi tek çözümleme zincirine indirildi; yüzlerce sabit metin çevrilebilir hale getirildi',
        ],
        'groups' => [
            'Yeni' => [
                'Yönetim paneli: XenForo tarzı üst sekmeler (Ana Sayfa, Kurulum, İçerik, Kullanıcılar, İletişim & Moderasyon, Görünüm, Araçlar, Eklentiler), tek header ve sol alt menü.',
                'Kurulum › Seçenekler: tüm ayarlar 13 grupta; ayar adı veya açıklamasıyla arama (Ctrl+K veya /).',
                'Yönetim › Dil: arama, "çevrilmemiş" filtresi, sayfalama ve satır başına "varsayılana dön".',
                'Moderatör Paneli (/moderation): pano, şikayet kuyruğu, onay kuyruğu, üye onayı, uyarılar, banlar, moderasyon günlüğü, kullanıcı arama ve iç notlar.',
                'Konu ve mesaj sayfalarında yetkiye göre moderasyon menüsü: kilitle, sabitle, taşı, birleştir, böl, sil/geri al/kalıcı sil, onayla; forum listesinde toplu işlem çubuğu (4 temada).',
                'Forum bazlı moderatör izinleri: Yönetim › Forumlar › Moderatörler / Forum izinleri.',
            ],
            'İyileştirme' => [
                'Dil: eklenti > DB düzenlemesi > dil dosyası > varsayılan sırasıyla tek çözümleme; dil seçimi doğrulanıyor; eksik anahtarlar geliştirme modunda loglanıyor.',
                'Yönetim ve ön yüz şablonlarındaki sabit Türkçe/İngilizce metinler dil dosyalarına taşındı.',
                'Admin menüsünde 63 öğe yerine 8 sekme; eski adreslerin tamamı çalışmaya devam eder.',
            ],
            'Düzeltme' => [
                'Güvenlik: Moderatör rolü yönetim paneline girebiliyor, yönetici hesabının şifresini değiştirebiliyor ve kendine izin verebiliyordu; yönetim paneli artık "admin.access_panel" iznine bağlı.',
                'Güvenlik: forum, rol, izin matrisi, etiket, önek, davet ve spam-zombi işlemlerine CSRF koruması eklendi; dosya yükleme ve görüntüleyici bildirimi CSRF jetonu istiyor.',
                'Güvenlik: RSS önizleme/çekme SSRF korumalı (özel ve yerel IP\'ler reddedilir); tema editörü .php dosyası yazamaz; Twig şablon dizeleri sandbox\'ta çalışır.',
                'Güvenlik: HTML temizleme tırnaksız olay öznitelikleri ve konumlandırma stillerini kaldırıyor; hesap yeniden etkinleştirmede oturum yenilenir; yedek .env ve .sql dosyalarını almaz.',
                'Sayfa değişiminde (hızlı gezinti) harici script\'ler çalışmıyordu: forum listesinde "tümünü seç" ve konu içi moderasyon menüleri sayfa yenilenene kadar çalışmıyordu.',
                'Portal ayarları formu, Son Olaylar ayarlarının üzerine yazıyordu; SEO formu ayrı formlardan boş alan gönderince sıfırlanıyordu.',
                'Ön yüz: humanizer ve RetroDSG temalarında derlenmeyen şablon ve bozuk karakterli şifre sıfırlama sayfaları düzeltildi.',
            ],
            'Veritabanı' => [
                'Yeni izinler: 40+ "mod.*" izni ve "admin.access_panel"; yeni tablolar: moderasyon günlüğü, uyarılar, banlar, kullanıcı notları; şikayet tablosuna sütunlar.',
                'Moderatör rolü bugünkü yetkilerini korur ve Moderatör Paneli iznini alır; yönetim paneli izni yalnız Yönetici\'dedir.',
                'Manuel adım: yönetim paneline giren Yönetici dışı özel rolleriniz varsa (ör. "yardımcı yönetici") Yönetim › Kullanıcılar › Grup izinleri\'nden "admin.access_panel" izni verin.',
                'Manuel adım (nginx kullanıyorsanız): vhost\'ta .sql dosyalarını engelleyin (.+\\.sql); .htaccess değişikliği güncellemeyle gitmez.',
            ],
        ],
    ],
    '1.4.7' => [
        'date' => '2026-09-22',
        'title' => 'Forum 2014: footer ve makaleler sayfası',
        'summary' => ['Forum 2014: footer sosyal ikonları kare yapıldı, istatistik kutusu küçüldü, makaleler sayfası tam genişlik'],
        'groups' => [
            'Düzeltme' => [
                'Forum 2014: footer sosyal ikonları üstteki menü çubuğundaki gibi kare kutu içinde; istatistik kutusu küçültüldü.',
                'Forum 2014: makaleler ve benzeri sayfalar kapsayıcının tamamını dolduruyor (kenar boşluğu giderildi).',
            ],
            'Veritabanı' => [
                'Yeni tablo yok.',
            ],
        ],
    ],
    '1.4.6' => [
        'date' => '2026-09-18',
        'title' => 'Forum 2014: postbit ve footer istatistik kutusu',
        'summary' => ['Forum 2014: dönem postbiti (unvan, rütbe, seviye, Üye Bilgileri kutusu) ve footer istatistik kutusu'],
        'groups' => [
            'İyileştirme' => [
                'Forum 2014: sol postbit klasik forum postbitine çevrildi (kullanıcı adı, unvan, rütbe etiketi, seviye rozeti, çerçeveli avatar, "Üye Bilgileri" kutusu).',
                'Forum 2014: footer istatistikleri gömme kutu içinde sayı/etiket olarak gösteriliyor.',
            ],
            'Veritabanı' => [
                'Yeni tablo yok.',
            ],
        ],
    ],
    '1.4.5' => [
        'date' => '2026-09-12',
        'title' => 'Forum 2014 teması iyileştirmeleri',
        'summary' => ['Forum 2014: sade footer, yeni renk paleti, son yazanın avatarı, çevrimiçi göstergesi ve gezinti çubuğu düzeltmeleri'],
        'groups' => [
            'İyileştirme' => [
                'Forum 2014: renk paleti vBulletin görünümünden ayrıştırılıp petrol/teal tonlara geçirildi.',
                'Forum 2014: footer sadeleştirildi (hızlı bağlantılar, tek satır istatistik, telif çubuğu).',
                'Forum 2014: konu listesinde son yanıtlayanın avatarı gösteriliyor.',
                'Forum 2014: mesaj kutusunun "üstte" yerleşimi için yatay kullanıcı bandı tasarımı.',
            ],
            'Düzeltme' => [
                'Forum 2014: çevrimiçi kullanıcıdaki büyüyüp küçülen yeşil halka kaldırıldı; kullanıcı bağlantısına tıklamayı engellemiyor.',
                'Forum 2014: konu sayfasındaki mesaj gezinti çubuğu artık sayfa kabının üstüne binmiyor (dar ekranlarda gizlenir).',
            ],
            'Veritabanı' => [
                'Yeni tablo yok.',
            ],
        ],
    ],
    '1.4.4' => [
        'date' => '2026-09-07',
        'title' => 'Forum 2014 teması vBulletin 4 görünümüne geçti',
        'summary' => ['Forum 2014 teması vBulletin 4 tarzında yeniden tasarlandı; konu listesi ve footer düzeltildi'],
        'groups' => [
            'İyileştirme' => [
                'Forum 2014: vBulletin 4 tarzı mavi degrade başlıklar, sekmeli menü, forum satırları, konu listesi ve sol kullanıcı bilgili mesaj kutusu.',
            ],
            'Düzeltme' => [
                'Forum 2014: kategori içindeki konu listesi dar bir sütuna sıkışıp görünmüyordu; düzeltildi.',
                'Forum 2014: sayfa genişliği artırıldı, footer sayfa kabıyla aynı genişliğe getirildi.',
                'Forum 2014: mesaj kutusundaki kullanıcı bilgisi/Rep alanı klasik düz listeye çevrildi; yol çubuğu ve üst butonlar düzeltildi.',
            ],
            'Veritabanı' => [
                'Yeni tablo yok.',
            ],
        ],
    ],
    '1.4.3' => [
        'date' => '2026-09-03',
        'title' => 'Forum 2014 teması ve toplu moderasyon düzeltmesi',
        'summary' => ['Yeni "Forum 2014" teması (2012-2018 klasik forum görünümü)', 'Forum listesinde toplu işlem çubuğu görünmüyordu; düzeltildi'],
        'groups' => [
            'Yeni' => [
                '"Forum 2014" teması: 2012-2018 dönemi klasik forum görünümü (mavi başlık, sekmeli menü, düz forum listeleri, solda kullanıcı bilgili mesajlar). Yönetim → Temalar bölümünden etkinleştirilir.',
            ],
            'Düzeltme' => [
                'Forum konu listesinde konular seçildiğinde toplu işlem çubuğu (taşı, sil, kilitle, gizle, sabitle) sayfa geçişlerinde (soft-nav) görünmüyordu; düzeltildi.',
            ],
            'Veritabanı' => [
                'Yeni tablo yok.',
            ],
        ],
    ],
    '1.4.2' => [
        'date' => '2026-08-28',
        'title' => 'Ön yüzde toplu konu moderasyonu',
        'summary' => ['Forum listesinde konular seçilerek toplu taşıma, silme, kilitleme, gizleme ve sabitleme'],
        'groups' => [
            'Yeni' => [
                'Forum konu listesinde yetkili kullanıcılar için toplu moderasyon: taşı, sil, kilitle/kilidi aç, gizle/göster, sabitle/sabitliği kaldır.',
                '"Bu forumdaki tüm konuları seç" ile binlerce konu parçalı olarak işlenir.',
            ],
            'Veritabanı' => [
                'Yeni tablo yok.',
            ],
        ],
    ],
    '1.4.1' => [
        'date' => '2026-08-23',
        'title' => 'Kullanıcı birleştirme, avatar onarımı ve içe aktarma düzeltmeleri',
        'summary' => ['Yönetimde iki kullanıcı hesabını birleştirme özelliği', 'Yeniden oluştur: avatar onarımı yüklenen avatarları geri bağlar', 'Veri aktarımı (XenForo/MyBB) adımları seçilerek çalıştırılabilir'],
        'groups' => [
            'Yeni' => [
                'Yönetim → Kullanıcılar: iki hesabı seçip "Birleştir" ile içerikleri tek hesapta toplayın (önizleme, çakışma raporu, eski kullanıcı adı yönlendirmesi).',
                'Veri aktarımı: adımlar tek tek veya seçilerek çalıştırılabilir ("Seçilenleri başlat").',
            ],
            'Düzeltme' => [
                'Yeniden oluştur → avatar onarımı yüklenmiş avatarları siliyordu; artık dosyası duran avatara dokunmuyor, boşalan kayıtları diskteki avatar dosyasından geri bağlıyor.',
                'Veri aktarımı: "Tümünü başlat" güvenlik doğrulaması hatasıyla durmuyor; eksik çeviriler tamamlandı.',
            ],
            'Veritabanı' => [
                'Yeni tablo: user_username_history (birleştirilen hesapların eski kullanıcı adları).',
            ],
        ],
    ],
    '1.4.0' => [
        'date' => '2026-08-18',
        'title' => 'Lisans sistemi kaldırıldı, İdea Panosu eklenti oldu, performans iyileştirmeleri',
        'summary' => ['Botble lisans sistemi çekirdekten kaldırıldı', 'İdea Panosu artık bir eklenti (Idelist)', 'Sunucu yavaşlığı için performans iyileştirmeleri'],
        'groups' => [
            'Yeni' => [
                'İdea Panosu çekirdekten çıkarıldı ve Yönetim → Araçlar → Eklentiler altında "Idelist" eklentisi oldu. İdea verisi olan forumlarda eklenti açık kalır, diğerlerinde kapalı gelir.',
            ],
            'İyileştirme' => [
                'Ayarlar her istekte tek tek değil, tek sorguda okunuyor; son IP/etkinlik yalnızca değişince yazılıyor.',
                'Tema dosyası, editör ve yükleme isteklerinde oturum kilidi hemen bırakılıyor.',
                'Canlı bildirim bağlantıları (SSE) gizli sekmede kapanıyor, sorgu sıklığı azaltıldı.',
                'Takip ping isteği başarısız olursa 1 saat ertelenir.',
            ],
            'Düzeltme' => [
                'Her istekte çalışan lisans doğrulaması kaldırıldı; lisans sunucusuna ulaşılamayan sitelerdeki yavaşlama giderildi.',
            ],
            'Veritabanı' => [
                'Yönetim ayarlarındaki eski lisans kayıtları silinir.',
                'Idelist eklentisi için durum işaretlenir; tablolara dokunulmaz.',
            ],
        ],
    ],
    '1.3.5' => [
        'date' => '2026-08-14',
        'title' => 'Başlık menüleri ve son olaylar kartı düzeltmeleri',
        'summary' => ['Başlıktaki bildirim ve kullanıcı menüsü renkleri, son olaylar kartı mobil taşması düzeltildi'],
        'groups' => [
            'Düzeltme' => [
                'Başlıktaki bildirim ve kullanıcı menüsünde, panelden seçilen tema renkleri yüzünden yazı ve arka plan aynı renge düşüyordu; düzeltildi.',
                'Son olaylar kartı mobilde taşıyordu; düzeltildi.',
            ],
            'Veritabanı' => [
                'Yeni tablo yok.',
            ],
        ],
    ],
    '1.3.4' => [
        'date' => '2026-08-08',
        'title' => 'Ön yüz acil düzeltmeler',
        'summary' => ['Sayfa donması, portal ana sayfası ve üst çubuk rozet hataları giderildi', 'Kırık avatar bağlantıları için yeniden oluşturma adımı'],
        'groups' => [
            'Düzeltme' => [
                'Editör betiği yüklenemediğinde sayfanın sürekli yeniden denemesi yüzünden oluşan yavaşlama ve donma giderildi.',
                'Toast UI editörü harici sunucu doğrulaması yüzünden yüklenemiyordu; düzeltildi.',
                'Üst çubukta ve mobil menüde bildirim/mesaj rozetleri konsola hata basıyordu; düzeltildi.',
                'Portal sayfasında bağlantı doğrulaması hata veriyordu; düzeltildi.',
                'Ön yüzde otomatik koyu mod kaldırıldı, tema her zaman açık.',
            ],
            'Yeni' => [
                'Yönetim → Yeniden oluştur: "Kırık avatar bağlantılarını baş harf avatarına sıfırla" adımı. Dosyası silinmiş avatarlar kullanıcı adının baş harfiyle gösterilir.',
            ],
            'Veritabanı' => [
                'Yeni tablo yok.',
            ],
        ],
    ],
    '1.3.3' => [
        'date' => '2026-08-03',
        'title' => 'Ön yüz erişilebilirlik, güvenlik ve performans düzeltmeleri',
        'summary' => ['Ön yüzde erişilebilirlik, koyu mod ve performans iyileştirmeleri', 'Ön yüz betiklerinde güvenlik düzeltmeleri'],
        'groups' => [
            'Yeni' => [
                'Ön yüz: sistem tercihine uyan koyu mod.',
                'Bildirimlerde her öğe için doğrudan bağlantı.',
            ],
            'İyileştirme' => [
                'Form etiketleri, hata bildirimleri, klavye ile menü gezinme, modal pencere rolleri ve ekran okuyucu metinleri.',
                'Tailwind yeniden derlendi, kontrast düzeltmeleri, kullanılmayan CSS ve eski şablonlar temizlendi.',
                'Editör ve bildirim betikleri ayrı dosyalara taşındı; Prism ve Toast UI yalnızca gereken sayfada, portal CSS yalnızca portalda yüklenir.',
                '404 sayfasındaki 4,5 MB animasyon küçük bir görselle değiştirildi.',
            ],
            'Düzeltme' => [
                'Ziyaretçi penceresi, etiket ve profil yorumlarında kaçışsız içerik gösterimi kapatıldı; tarayıcı uyarı kutuları yerine bildirim kullanılıyor.',
                'Portal bağlantılarında güvensiz şemalar (javascript:) engellendi.',
            ],
            'Veritabanı' => [
                'Yeni tablo yok.',
            ],
        ],
    ],
    '1.3.2' => [
        'date' => '2026-07-30',
        'title' => 'Ön yüz tema görsel düzeltmeleri',
        'summary' => ['Varsayılan temada görsel ve düzen iyileştirmeleri'],
        'groups' => [
            'İyileştirme' => [
                'MegaforBB Default teması: ana sayfa ve profil üstlüğü ile genel stil düzeltmeleri.',
            ],
            'Veritabanı' => [
                'Yeni tablo yok.',
            ],
        ],
    ],
    '1.3.1' => [
        'date' => '2026-07-24',
        'title' => 'Yönetim paneli erişilebilirlik, güvenlik ve ön yüz düzeltmeleri',
        'summary' => ['Yönetim panelinde onay pencereleri, mobil menü ve kontrast iyileştirmeleri', 'Ön yüzde kayıt, bildirim ve moderasyon düzeltmeleri'],
        'groups' => [
            'İyileştirme' => [
                'Yönetim paneli: tarayıcı onay kutuları yerine erişilebilir onay penceresi, mobil açılır menü, klavye odağı ve daha okunaklı renk kontrastları.',
                'Yönetim paneli: dış servis avatarları kaldırıldı, tablo başlıkları ve betik çıktıları güvenli hale getirildi.',
                'Ön yüz: kayıt formu, e-posta doğrulama, bildirim ve moderasyon bağlantılarında iyileştirmeler.',
            ],
            'Düzeltme' => [
                'Kullanıcı listesinde satır silme işleminin toplu işlem formunu göndermesi hatası giderildi.',
            ],
            'Veritabanı' => [
                'Yeni tablo yok.',
            ],
        ],
    ],
    '1.3.0' => [
        'date' => '2026-07-19',
        'title' => 'Hafifletilmiş çekirdek, yönetici bildirimi ve veritabanı güncelleme düzeltmesi',
        'summary' => ['Veri aktarımı ve Sistem sıfırlama eklenti oldu', 'Yeni sürümde yöneticilere site bildirimi', 'Yönetim paneli logosu panelden okunur', 'Veritabanı güncellemesi "Duplicate column" hatası düzeltildi'],
        'groups' => [
            'Yeni' => [
                'Yeni sürüm yayınlandığında Yönetici rolündeki üyelere site bildirimi gider (sürüm başına bir kez).',
                'Veri aktarımı ve Sistem sıfırlama araçları çekirdekten çıkarıldı, eklenti oldu. İhtiyaç olunca Yönetim → Araçlar → Eklentiler\'den etkinleştirin; işiniz bitince kapatın. Varsayılan olarak kapalıdır.',
            ],
            'İyileştirme' => [
                'Yönetim paneli sol üst logosu artık dış bir adresten değil, Sistem ayarlarındaki favicon/logo alanından gelir (yoksa pakete dahil varsayılan logo kullanılır).',
                'Veritabanı güncellemesi, yapısı zaten var olan (megaforbb.sql ile kurulmuş) veritabanlarında hata vermez; uygulanmış sayılan migrasyonlar atlanır.',
            ],
            'Düzeltme' => [
                '"Veritabanını güncelle" sırasında çıkan "Duplicate column name \'hidden_at\'" hatası giderildi (mesaj kutusu migrasyonları tekrar çalıştırılabilir yapıldı).',
            ],
            'Veritabanı' => [
                'Yeni tablo yok. Veri aktarımı ve Sistem sıfırlama eklentileri varsayılan kapalı olarak işaretlenir.',
            ],
        ],
    ],
    '1.2.0' => [
        'date' => '2026-07-15',
        'title' => 'Uzaktan tek tıkla güncelleme sistemi',
        'summary' => ['Yönetim panelinden tek tıkla güncelleme', 'Güncelleme öncesi otomatik yedek ve hata halinde geri alma', 'GitHub bağımlılığı kaldırıldı'],
        'groups' => [
            'Yeni' => [
                'Yönetim → Araçlar → Sistem güncelleme: yeni sürümü kontrol edin ve tek tıkla yükleyin. Paketler imzalı ve şifrelidir; sahte ya da bozuk paket yüklenmez.',
                'Küçük güncellemeler için yama paketi: yalnızca değişen dosyalar indirilir.',
                'Güncelleme sırasında forum kısa süre bakım modunda kalır; veritabanı ve değişen dosyalar yedeklenir, hata olursa otomatik geri alınır.',
            ],
            'İyileştirme' => [
                'Sürüm kontrolü artık GitHub yerine resmi güncelleme sunucusundan yapılır.',
            ],
            'Veritabanı' => [
                'Yeni tablo yok.',
            ],
        ],
    ],
    '1.1.3' => [
        'date' => '2026-03-16',
        'title' => 'İlk sürüm kaydı',
        'summary' => ['Uzaktan güncelleme sistemine geçiş öncesi temel sürüm'],
        'groups' => [],
    ],
];
