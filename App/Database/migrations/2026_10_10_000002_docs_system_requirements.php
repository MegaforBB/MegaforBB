<?php

declare(strict_types=1);

/**
 * Dökümantasyon: "Sistem gereksinimleri" sayfasını tam içerikle yazar.
 * Yalnız sayfa hâlâ ilk (yazım hatalı) taslak metniyle duruyorsa güncellenir; yönetici elle düzenlediyse dokunulmaz.
 * Sayfa/bölüm yoksa (doküman modülü kullanılmıyorsa) sessizce atlanır. ASLA exception fırlatmaz.
 */
return [
    'up' => function (\PDO $pdo) {
        try {
            if ($pdo->query("SHOW TABLES LIKE 'doc_pages'")->fetchColumn() === false) {
                return;
            }
            $html = <<<'HTML'
<h2 id="genel-bakis">Genel bakış</h2>
<p>MegaforBB, herhangi bir hosting üzerinde sorunsuz çalışacak biçimde geliştirilmiştir. Ancak en iyi sonuç için <strong>CloudPanel</strong> kurulu bir bulut sunucu (VPS) önerilir; sistem CloudPanel için ayrıca optimize edilmiştir. Aşağıda hem sunucu hem de yazılım gereksinimlerini bulabilirsiniz.</p>

<h2 id="sunucu">Önerilen sunucu (CloudPanel)</h2>
<table>
<thead><tr><th>Bileşen</th><th>Minimum</th></tr></thead>
<tbody>
<tr><td>İşletim sistemi</td><td>Ubuntu 24.04 (Noble Numbat), Ubuntu 22.04 (Jammy Jellyfish), Debian 13 (Trixie), Debian 12 (Bookworm), Debian 11 (Bullseye)</td></tr>
<tr><td>Mimari</td><td>x86 veya ARM64</td></tr>
<tr><td>İşlemci</td><td>1 çekirdek veya üzeri</td></tr>
<tr><td>Bellek (RAM)</td><td>2 GB veya üzeri</td></tr>
<tr><td>Disk</td><td>10 GB veya üzeri (yüklemeler ve yedekler büyüdükçe artırın)</td></tr>
</tbody>
</table>
<p>Herhangi bir kontrol paneliyle (veya panelsiz) de kullanabilirsiniz; aşağıdaki yazılım gereksinimleri her ortam için geçerlidir.</p>

<h2 id="yazilim">Yazılım gereksinimleri</h2>
<table>
<thead><tr><th>Bileşen</th><th>Gereksinim</th></tr></thead>
<tbody>
<tr><td>PHP</td><td><strong>8.2 veya üzeri</strong> (8.3 önerilir). Çekirdek bileşenler (Symfony 7.4, Laravel 11 veritabanı katmanı) PHP 8.2 ister.</td></tr>
<tr><td>Veritabanı</td><td>MySQL 5.7+ veya MariaDB 10.3+ (utf8mb4)</td></tr>
<tr><td>Web sunucusu</td><td>Apache (mod_rewrite açık) veya Nginx. Web kökü <code>public/</code> dizini olmalıdır.</td></tr>
<tr><td>HTTPS</td><td>Önerilir. Sistem güncelleme paketleri yalnızca HTTPS üzerinden indirilir.</td></tr>
</tbody>
</table>

<h2 id="php-eklentileri">PHP eklentileri</h2>
<p><strong>Zorunlu:</strong></p>
<ul>
<li><code>pdo</code> ve <code>pdo_mysql</code></li>
<li><code>mbstring</code></li>
<li><code>json</code>, <code>ctype</code>, <code>fileinfo</code></li>
<li><code>openssl</code> ve <code>curl</code></li>
<li><code>gd</code> <em>veya</em> <code>imagick</code> (avatar, kapak ve görsel işleme)</li>
</ul>
<p><strong>Sistem güncelleme ve yedekleme için gerekli:</strong></p>
<ul>
<li><code>zip</code>: paketleri açmak ve yedek almak için</li>
<li><code>sodium</code>: güncelleme paketlerinin imzasını doğrulamak için</li>
</ul>
<p>Eksik bir eklenti varsa <em>Yönetim → Sistem güncelleme</em> sayfası, güncellemeden önce hangi gereksinimin karşılanmadığını size gösterir.</p>

<h2 id="istege-bagli">İsteğe bağlı (üretim için önerilir)</h2>
<ul>
<li><strong>Redis</strong>: önbellek ve oturumlar için (<code>CACHE_DRIVER=redis</code>)</li>
<li><strong>Meilisearch</strong>: gelişmiş tam metin arama</li>
<li><strong>Varnish</strong>: HTTP önbellek katmanı</li>
<li><strong>Zamanlanmış görev (cron)</strong>: <code>public/cron.php</code> dosyasını örneğin 5 dakikada bir çalıştırın (bildirimler, günlük güncelleme kontrolü ve RSS içe aktarma gibi işler için)</li>
</ul>

<h2 id="dizinler">Dizin izinleri ve güvenlik</h2>
<ul>
<li><code>Content/</code> (önbellek, günlükler, yedekler, özel dosyalar) ve <code>public/uploads/</code> dizinleri PHP kullanıcısı tarafından <strong>yazılabilir</strong> olmalıdır.</li>
<li><code>.env</code> dosyası yalnızca sunucuda bulunmalı, web üzerinden erişilememelidir.</li>
<li><code>App/</code>, <code>Forecor/</code>, <code>Inc/</code>, <code>Library/</code> ve <code>Content/storage</code> dizinleri web üzerinden erişime kapalı olmalıdır. Web kökü <code>public/</code> olarak ayarlandığında bu zaten sağlanır; Nginx kullanıyorsanız örnek yapılandırma dosyasındaki kuralları uygulayın.</li>
<li>Canlı sitede <code>APP_ENV=Production</code> kullanın; yerel ve test ortamlarında sayfalar otomatik olarak arama motorlarından gizlenir.</li>
</ul>

<h2 id="php-ayarlari">Önerilen php.ini ayarları</h2>
<ul>
<li><code>memory_limit</code>: en az 256M</li>
<li><code>upload_max_filesize</code> ve <code>post_max_size</code>: kullanıcıların yükleyeceği dosya boyutundan büyük olmalı (Vitrin gibi eklentilerde paket yükleme sınırı bunlarla sınırlıdır)</li>
<li><code>opcache</code>: üretimde açık tutun</li>
</ul>

<h2 id="kontrol-listesi">Kurulumdan önce kontrol listesi</h2>
<ol>
<li>PHP sürümü 8.2 veya üzeri mi?</li>
<li>Gerekli PHP eklentilerinin hepsi yüklü mü?</li>
<li>Boş bir MySQL/MariaDB veritabanı ve kullanıcısı hazır mı?</li>
<li>Web kökü <code>public/</code> dizinine ayarlı mı?</li>
<li><code>Content/</code> ve <code>public/uploads/</code> yazılabilir mi?</li>
<li>Siteniz için HTTPS sertifikası kurulu mu?</li>
</ol>
HTML;
            $sel = $pdo->prepare("SELECT p.id FROM doc_pages p JOIN doc_sections s ON s.id = p.section_id WHERE p.slug = 'sistem-gereksinimleri' AND s.slug = 'ba-larken' AND p.content LIKE '%gereksinimleir%' LIMIT 1");
            $sel->execute();
            $id = (int) $sel->fetchColumn();
            if ($id > 0) {
                $pdo->prepare('UPDATE doc_pages SET content = ?, updated_at = NOW() WHERE id = ?')->execute([$html, $id]);
            }
        } catch (\Throwable $e) {
            error_log('[docs requirements] ' . $e->getMessage());
        }
    },
    'down' => function (\PDO $pdo) {
        // Veri kaybını önlemek için kasıtlı olarak boş.
    },
];
