<?php

declare(strict_types=1);

namespace Modules\Style\Services;

use App\Models\Setting;

/**
 * Stil özellikleri (XenForo "style properties" benzeri): temanın theme.json "properties" listesindeki CSS değişkenlerini
 * (renk, yarıçap, yazı tipi) şablon/CSS düzenlemeden panelden özelleştirir. Değerler tema başına saklanır
 * (settings 'theme_props_<slug>' = JSON {değişken: değer}); yalnızca varsayılandan farklı olanlar :root'a yazılır.
 * Doğrulama sıkıdır (renk/px/kısıtlı metin) — çıktı CSS'e güvenle gömülür.
 */
final class StylePropertiesService
{
    public static function key(string $theme): string
    {
        return 'theme_props_' . preg_replace('/[^A-Za-z0-9_-]/', '', $theme);
    }

    /** @return list<array{var:string,type:string,default:string,group:string,label:array<string,string>}> */
    public static function definitions(string $theme): array
    {
        $theme = preg_replace('/[^A-Za-z0-9_-]/', '', $theme) ?? '';
        $file = dirname(__DIR__, 3) . '/Template/frontend/' . $theme . '/theme.json';
        $d = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        $out = [];
        foreach (is_array($d) ? ($d['properties'] ?? []) : [] as $p) {
            if (is_array($p) && isset($p['var'], $p['default']) && preg_match('/^--[a-z0-9-]{2,40}$/', (string) $p['var'])) {
                $out[] = [
                    'var' => (string) $p['var'], 'type' => in_array($p['type'] ?? 'color', ['color', 'px', 'text'], true) ? (string) ($p['type'] ?? 'color') : 'color',
                    'default' => (string) $p['default'], 'group' => (string) ($p['group'] ?? 'general'),
                    'label' => is_array($p['label'] ?? null) ? $p['label'] : [],
                ];
            }
        }
        return $out;
    }

    /** Değeri türüne göre doğrula; geçersizse null. */
    public static function clean(string $type, string $v): ?string
    {
        $v = trim($v);
        return match ($type) {
            'color' => preg_match('/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$/', $v) ? strtolower($v) : null,
            'px' => preg_match('/^\d{1,3}(?:px)?$/', $v) ? (str_ends_with($v, 'px') ? $v : $v . 'px') : null,
            default => preg_match('/^[\w\s,."\'-]{1,120}$/u', $v) && !preg_match('/url|expression|import/i', $v) ? $v : null,
        };
    }

    /** @return array<string,string> kayıtlı (özel) değerler */
    public static function saved(string $theme): array
    {
        $raw = (string) Setting::getCached(self::key($theme), '');
        $d = $raw !== '' ? json_decode($raw, true) : null;
        return is_array($d) ? array_map('strval', $d) : [];
    }

    /** :root CSS'i; özel değer yoksa '' (tema dosyası okunmaz). */
    public static function css(string $theme): string
    {
        $saved = self::saved($theme);
        if ($saved === []) {
            return '';
        }
        $rules = '';
        foreach (self::definitions($theme) as $p) {
            $val = isset($saved[$p['var']]) ? self::clean($p['type'], $saved[$p['var']]) : null;
            if ($val !== null && strcasecmp($val, $p['default']) !== 0) {
                $rules .= $p['var'] . ':' . $val . ';';
            }
        }
        return $rules === '' ? '' : ':root{' . $rules . '}';
    }
}
