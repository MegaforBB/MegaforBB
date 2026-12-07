<?php

declare(strict_types=1);

namespace App\Services;

use App\Services\Import\BBCodeConverter;

/**
 * Eski (XenForo / MyBB / vBulletin) BBCode içeriğini GÖRÜNTÜLEME sırasında HTML'e çevirir.
 * Yeni içerik BBCode ile yazılmaz; yalnızca içe aktarılmış eski mesajlar işlenir. Çıktı çağıran tarafından core_sanitize_html'den geçirilir.
 */
final class BBCodeLegacy
{
    private const TAGS = 'img|url|b|i|u|s|quote|code|php|html|icode|list|color|size|font|center|left|right|align|media|video|youtube|attach|spoiler|table|hr|indent|email|heading|user|sub|sup';

    public static function has(string $s): bool
    {
        return $s !== '' && strpos($s, '[') !== false
            && preg_match('/\[\/?(?:' . self::TAGS . ')(?=[\]\s=])/i', $s) === 1;
    }

    /** URL'yi güvenli hale getir: yalnızca http(s) veya / ile başlayan; aksi halde ''. */
    private static function cleanUrl(string $u): string
    {
        $u = trim(html_entity_decode(strip_tags($u), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $u = preg_replace('/\s+/', '', $u) ?? '';
        if (str_starts_with($u, '//')) {
            $u = 'https:' . $u;
        }
        return preg_match('#^(https?://|/)#i', $u) ? $u : '';
    }

    public static function toHtml(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);

        // [IMG], [IMG=300x200], [IMG width="300" alt="x"], [IMG align=left] ... → <img>
        $text = preg_replace_callback('/\[img(?:\s*=\s*[^\]]*|\s+[^\]]*)?\]\s*(.*?)\s*\[\/img\]/si', function ($m) {
            $url = self::cleanUrl($m[1]);
            if ($url === '') {
                return '';
            }
            $alt = '';
            if (preg_match('/alt\s*=\s*(["\'])(.*?)\1/i', $m[0], $a)) {
                $alt = htmlspecialchars($a[2], ENT_QUOTES);
            }
            return '<img src="' . htmlspecialchars($url, ENT_QUOTES) . '" alt="' . $alt . '" loading="lazy" class="img-fluid">';
        }, $text) ?? $text;

        // Alıntı biçimlerini tek biçime indir: MyBB [quote='ad' pid='1' dateline='..'], [quote=ad], XenForo 1 [QUOTE="ad;123;4"]
        $text = preg_replace_callback('/\[quote=(["\']?)([^\]"\']*?)\1(?:\s+(?:pid|dateline|tid)=[^\]]*)*\]/i', function ($m) {
            $name = trim(preg_split('/[;,]/', $m[2])[0] ?? '');
            return $name === '' ? '[QUOTE]' : '[QUOTE="' . str_replace('"', '', $name) . '"]';
        }, $text) ?? $text;
        $text = preg_replace('/\[quote\s+(?:pid|dateline|tid)=[^\]]*\]/i', '[QUOTE]', $text) ?? $text;

        // Kod / medya takma adları
        $text = preg_replace('/\[(php|html)\]/i', '[CODE]', $text) ?? $text;
        $text = preg_replace('/\[\/(php|html)\]/i', '[/CODE]', $text) ?? $text;
        $text = preg_replace('/\[(?:video=youtube|youtube)\]\s*(.*?)\s*\[\/(?:video|youtube)\]/si', '[MEDIA=youtube]$1[/MEDIA]', $text) ?? $text;
        $text = preg_replace('/\[font=[^\]]*\]|\[\/font\]/i', '', $text) ?? $text;
        $text = preg_replace('/\[indent(?:=\d+)?\]|\[\/indent\]/i', '', $text) ?? $text;
        $text = preg_replace('/\[(sub|sup)\](.*?)\[\/\1\]/si', '<$1>$2</$1>', $text) ?? $text;
        $text = preg_replace('/\[attach[^\]]*\].*?\[\/attach\]/si', '', $text) ?? $text; // eşleşecek yerel ek yok; ham etiket görünmesin

        $html = BBCodeConverter::convertMyCode($text);

        // Satır sonları: <pre> dışında <br>; blok etiketlerin yanındaki gereksiz <br> temizlenir.
        $parts = preg_split('/(<pre\b.*?<\/pre>)/si', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$html];
        foreach ($parts as $i => $p) {
            if ($i % 2 === 0) {
                $parts[$i] = nl2br($p, false);
            }
        }
        $html = implode('', $parts);
        $html = preg_replace('#(<br>\s*)+(</?(?:ul|ol|li|table|tr|td|th|blockquote|div|h[1-6]|hr|details|pre)\b)#i', '$2', $html) ?? $html;
        $html = preg_replace('#(</?(?:ul|ol|li|table|tr|blockquote|div|h[1-6]|details)>|<hr>)\s*<br>#i', '$1', $html) ?? $html;
        return $html;
    }
}
