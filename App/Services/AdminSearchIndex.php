<?php

declare(strict_types=1);

namespace App\Services;

use App\Config\AdminOptions;

/**
 * Yönetim paneli arama indeksi (Seçenekler kaydı + menü sayfaları).
 *
 * - Seçenek indeksi dile göre dosyada önbelleklenir (Content/storage/cache/admin_search_{dil}_{sürüm}.json);
 *   sayfa (menü) girdileri istek başına, yetki süzülmüş nav'dan gelir (önbelleklenmez).
 * - Ayar DEĞERLERİ hiçbir zaman okunmaz; secret ayarların açıklaması da indekse girmez (yalnız etiket + anahtar kelime).
 * - Eşleşme: Türkçe katlanmış metinde, boşlukla ayrılmış tüm sözcükler (AND). Sıralama: etiket öneki 4 > etiket 3 > +anahtar kelime 2 > +açıklama 1.
 */
final class AdminSearchIndex
{
    public const LIMIT = 20;

    /** Türkçe katlama: İ ı I -> i, ş ğ ü ö ç -> s g u o c, küçük harf. (JS'teki fold ile birebir aynı.) */
    public static function fold(string $s): string
    {
        $s = strtr($s, ['İ' => 'i', 'I' => 'i', 'ı' => 'i', 'Ş' => 's', 'ş' => 's', 'Ğ' => 'g', 'ğ' => 'g', 'Ü' => 'u', 'ü' => 'u', 'Ö' => 'o', 'ö' => 'o', 'Ç' => 'c', 'ç' => 'c']);
        return mb_strtolower($s);
    }

    /**
     * Seçenek girdileri. $t = fn(string $key): string (bulunamazsa anahtarın kendisini döndürür).
     *
     * @return list<array{key:string,title:string,desc:string,group:string,also:list<string>,path:string,t:string,d:string,k:string}>
     */
    public static function build(callable $t): array
    {
        $tr = static function (string $key) use ($t): string {
            $v = (string) $t($key);
            return $v === $key ? '' : $v;
        };
        $groups = AdminOptions::groups();
        $pages = AdminOptions::otherPages();
        $meta = AdminOptions::meta();
        $out = [];
        foreach (AdminOptions::settings() as $key => $loc) {
            $path = AdminOptions::pagePath($key);
            if ($path === null) {
                continue;
            }
            $gid = explode('/', $loc, 2)[0];
            $group = isset($pages[$loc]) ? $tr($pages[$loc]['label_key']) : $tr($groups[$gid]['label_key'] ?? '');
            $title = $tr('admin.opt.' . $key) ?: ucfirst(str_replace('_', ' ', $key));
            $secret = ($meta[$key]['type'] ?? '') === 'secret';
            $desc = $secret ? '' : $tr('admin.opt.' . $key . '.desc');
            $kw = $tr('admin.opt.' . $key . '.kw');
            $also = [];
            foreach ($meta[$key]['also'] ?? [] as $g) {
                $also[] = $tr($groups[$g]['label_key'] ?? '') ?: $g;
            }
            $out[] = [
                'key' => $key, 'title' => $title, 'desc' => $desc, 'group' => $group, 'also' => $also, 'path' => $path,
                't' => self::fold($title), 'd' => self::fold($desc), 'k' => self::fold(str_replace(',', ' ', $kw) . ' ' . str_replace('_', ' ', $key)),
            ];
        }
        return $out;
    }

    /** Dile göre önbellekli seçenek indeksi. */
    public static function options(string $locale, callable $t, ?string $cacheDir = null): array
    {
        $locale = preg_match('/^[a-z]{2,5}$/', $locale) === 1 ? $locale : 'tr';
        $root = dirname(__DIR__, 2);
        $dir = $cacheDir ?? $root . '/Content/storage/cache';
        $ver = class_exists(\App\Version::class) ? \App\Version::VERSION : '0';
        $file = $dir . '/admin_search_' . $locale . '_' . $ver . '.json';
        // Kaynak dosyalar değişince (düzenleme/güncelleme) önbellek kendiliğinden geçersiz olur.
        $stamp = (string) (@filemtime($root . '/App/Config/AdminOptions.php') . '|' . @filemtime($root . '/Inc/Lang/' . $locale . '.d/acp-options.php') . '|' . @filemtime($root . '/Inc/Lang/' . $locale . '.d/acp-nav.php'));
        $raw = is_file($file) ? @file_get_contents($file) : false;
        $c = is_string($raw) ? json_decode($raw, true) : null;
        if (is_array($c) && ($c['stamp'] ?? null) === $stamp && is_array($c['items'] ?? null)) {
            return $c['items'];
        }
        $items = self::build($t);
        if (is_dir($dir) || @mkdir($dir, 0775, true)) {
            foreach (glob($dir . '/admin_search_' . $locale . '_*.json') ?: [] as $old) {
                @unlink($old);
            }
            @file_put_contents($file, json_encode(['stamp' => $stamp, 'items' => $items], JSON_UNESCAPED_UNICODE), LOCK_EX);
        }
        return $items;
    }

    /**
     * Nav sekmelerinden sayfa girdileri.
     *
     * @return list<array{title:string,url:string,group:string,t:string}>
     */
    public static function pages(array $tabs): array
    {
        $out = [];
        foreach ($tabs as $tab) {
            $g = (string) ($tab['label'] ?? '');
            if (empty($tab['children'])) {
                if (($tab['url'] ?? '') !== '' && $g !== '') {
                    $out[] = ['title' => $g, 'url' => (string) $tab['url'], 'group' => '', 't' => self::fold($g)];
                }
                continue;
            }
            foreach ($tab['children'] as $c) {
                $label = (string) ($c['label'] ?? '');
                if (!empty($c['separator']) || isset($c['heading']) || $label === '' || ($c['url'] ?? '') === '') {
                    continue;
                }
                $out[] = ['title' => $label, 'url' => (string) $c['url'], 'group' => $g, 't' => self::fold($label . ' ' . $g)];
            }
        }
        return $out;
    }

    /**
     * @param list<array> $options build()/options() çıktısı
     * @param list<array> $pages   pages() çıktısı
     * @return array{options:list<array>,menu:list<array>} ham girdiler (sıralı; toplam LIMIT'e kadar)
     */
    public static function search(array $options, array $pages, string $q, int $limit = self::LIMIT): array
    {
        $q = trim(self::fold($q));
        $words = $q === '' ? [] : preg_split('/\s+/', $q);
        $all = static function (string $hay) use ($words): bool {
            foreach ($words as $w) {
                if (!str_contains($hay, $w)) {
                    return false;
                }
            }
            return true;
        };
        $score = static function (string $t, string $k, string $d) use ($q, $all): int {
            if (str_starts_with($t, $q)) {
                return 4;
            }
            return $all($t) ? 3 : ($all($t . ' ' . $k) ? 2 : ($all($t . ' ' . $k . ' ' . $d) ? 1 : 0));
        };
        $rank = static function (array $rows): array {
            usort($rows, static fn ($a, $b) => $b[0] <=> $a[0]); // PHP 8 usort kararlı: eşit puanda kayıt sırası
            return array_map(static fn ($r) => $r[1], $rows);
        };
        if ($words === []) {
            return ['options' => [], 'menu' => []];
        }
        $o = [];
        foreach ($options as $e) {
            if (($s = $score($e['t'], $e['k'], $e['d'])) > 0) {
                $o[] = [$s, $e];
            }
        }
        $m = [];
        foreach ($pages as $e) {
            if (($s = $score($e['t'], '', '')) > 0) {
                $m[] = [$s, $e];
            }
        }
        $o = array_slice($rank($o), 0, $limit);
        $m = array_slice($rank($m), 0, max(0, $limit - count($o)));
        return ['options' => $o, 'menu' => $m];
    }
}
