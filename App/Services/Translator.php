<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Language;
use App\Models\LanguageLine;

/**
 * Tek çeviri çözümleyici. Katman sırası (düşükten yükseğe, yüksek kazanır):
 *   Inc/Lang/<loc>.php  <  Inc/Lang/<loc>.d/*.php (alfabetik)  <  eklenti (Inc/Plugin/<x>/lang/<loc>.php + 'translator.lines' filtresi)
 *   <  DB language_lines (yönetici özelleştirmesi / override)
 * Eksik anahtar zinciri: istenen dil -> fallback (default_locale) -> en -> tr -> anahtarın kendisi.
 * Geliştirme modunda (APP_DEBUG=true veya I18N_LOG=1) eksik anahtarlar Content/storage/logs/i18n-missing.log'a yazılır.
 */
class Translator
{
    protected string $locale = 'tr';
    protected string $fallbackLocale = 'tr';
    /** @var array<string, array<string, string>> dosya + eklenti katmanı (varsayılan çeviriler) */
    protected array $defaults = [];
    /** @var array<string, array<string, string>> DB override katmanı */
    protected array $overrides = [];
    /** @var array<string, array<string, string>> birleşik (defaults + overrides) */
    protected array $lines = [];
    protected array $loadedLocales = [];
    protected string $basePath;
    /** @var \Forecor\Core\Application|null */
    protected $app = null;
    /** @var string[]|null */
    protected ?array $supported = null;
    protected array $missingLogged = [];

    public function __construct(string $basePath, $app = null)
    {
        $this->basePath = rtrim($basePath, DIRECTORY_SEPARATOR);
        $this->app = $app;
    }

    // ---- locale yönetimi -------------------------------------------------

    public function setLocale(string $locale): void
    {
        $this->locale = $locale;
        $this->load($locale);
    }

    public function getLocale(): string
    {
        return $this->locale;
    }

    public function setFallbackLocale(string $locale): void
    {
        $this->fallbackLocale = $locale;
        $this->load($locale);
    }

    public function getFallbackLocale(): string
    {
        return $this->fallbackLocale;
    }

    protected function langDir(): string
    {
        return $this->basePath . DIRECTORY_SEPARATOR . 'Inc' . DIRECTORY_SEPARATOR . 'Lang';
    }

    /** Dosya paketi olan diller (Inc/Lang/<xx>.php). */
    public function fileLocales(): array
    {
        $out = [];
        foreach (glob($this->langDir() . DIRECTORY_SEPARATOR . '*.php') ?: [] as $f) {
            $code = pathinfo($f, PATHINFO_FILENAME);
            if (preg_match('/^[a-z]{2,5}$/', $code)) {
                $out[] = $code;
            }
        }
        return $out;
    }

    /** Beyaz liste: dosya paketi olan diller + DB'de aktif diller. İstek başına bir kez hesaplanır. */
    public function supportedLocales(): array
    {
        if ($this->supported === null) {
            $codes = $this->fileLocales();
            try {
                if (class_exists(Language::class)) {
                    foreach (Language::where('is_active', true)->pluck('code') as $c) {
                        $codes[] = (string) $c;
                    }
                }
            } catch (\Throwable $e) {
                // DB hazır değil
            }
            $this->supported = array_values(array_unique(array_filter($codes, fn ($c) => preg_match('/^[a-z]{2,5}$/', $c) === 1)));
        }
        return $this->supported;
    }

    public function isSupported(?string $locale): bool
    {
        return is_string($locale) && preg_match('/^[a-z]{2,5}$/', $locale) === 1 && in_array($locale, $this->supportedLocales(), true);
    }

    // ---- yükleme -------------------------------------------------------------

    public function load(string $locale): void
    {
        if (isset($this->loadedLocales[$locale])) {
            return;
        }
        // Güvenlik: dosya yolunda kullanılacağı için biçim doğrulaması
        if (preg_match('/^[a-z]{2,5}$/', $locale) !== 1) {
            $this->defaults[$locale] = $this->overrides[$locale] = $this->lines[$locale] = [];
            $this->loadedLocales[$locale] = true;
            return;
        }

        $this->defaults[$locale] = $this->loadFileLayer($locale);

        $dbLines = [];
        try {
            if (class_exists(LanguageLine::class)) {
                $dbLines = LanguageLine::getTranslationsForLocale($locale);
            }
        } catch (\Throwable $e) {
            // DB henüz hazır değilse sessizce devam et
        }
        $this->overrides[$locale] = $dbLines;
        $this->lines[$locale] = array_merge($this->defaults[$locale], $dbLines);
        $this->loadedLocales[$locale] = true;
    }

    /** base < .d < eklenti. DB'siz "varsayılan" çeviriler. */
    protected function loadFileLayer(string $locale): array
    {
        $langDir = $this->langDir();
        $file = $langDir . DIRECTORY_SEPARATOR . $locale . '.php';
        $lines = is_file($file) ? (array) require $file : [];
        foreach (glob($langDir . DIRECTORY_SEPARATOR . $locale . '.d' . DIRECTORY_SEPARATOR . '*.php') ?: [] as $part) {
            $lines = array_merge($lines, (array) require $part);
        }
        return array_merge($lines, $this->pluginLines($locale));
    }

    /** Eklenti çevirileri: dil dizinleri taranır + 'translator.lines' filtresi (dile kör eklentiler elenir). */
    protected function pluginLines(string $locale): array
    {
        $out = [];
        foreach (glob($this->basePath . DIRECTORY_SEPARATOR . 'Inc' . DIRECTORY_SEPARATOR . 'Plugin' . DIRECTORY_SEPARATOR . '*' . DIRECTORY_SEPARATOR . 'lang' . DIRECTORY_SEPARATOR . $locale . '.php') ?: [] as $f) {
            $out = array_merge($out, (array) require $f);
        }

        if ($this->app !== null && method_exists($this->app, 'hooks')) {
            $hooks = $this->app->hooks();
            $viaHook = (array) $hooks->applyFilters('translator.lines', [], $locale);
            // Bazı eklentiler tanımadıkları her dil için tr dosyasını döndürür; tr ile aynıysa bu dilin çevirisi değildir -> at.
            if (!in_array($locale, ['tr', 'en'], true) && $viaHook !== []) {
                $tr = (array) $hooks->applyFilters('translator.lines', [], 'tr');
                $viaHook = array_diff_key($viaHook, array_filter($tr, fn ($v, $k) => ($viaHook[$k] ?? null) === $v, ARRAY_FILTER_USE_BOTH));
            }
            $out = array_merge($out, $viaHook);
        }
        return $out;
    }

    /** Önbelleği (DB override dahil) yeniden yükletir; admin kaydından sonra kullanılır. */
    public function reload(string $locale): void
    {
        unset($this->loadedLocales[$locale]);
        $this->load($locale);
    }

    // ---- çözümleme -------------------------------------------------------------

    /** @return string[] istenen dil + yedek zinciri (tekil). */
    protected function chain(string $locale): array
    {
        return array_values(array_unique([$locale, $this->fallbackLocale, 'en', 'tr']));
    }

    /** Anahtar yoksa null (log yok). Yer tutucular uygulanmış döner. */
    public function tryGet(string $key, array $replace = [], ?string $locale = null): ?string
    {
        $locale = $locale ?? $this->locale;
        foreach ($this->chain($locale) as $loc) {
            $this->load($loc);
            $line = $this->lines[$loc][$key] ?? null;
            if ($line !== null) {
                return $this->interpolate((string) $line, $replace);
            }
        }
        return null;
    }

    public function get(string $key, array $replace = [], ?string $locale = null): string
    {
        $found = $this->tryGet($key, $replace, $locale);
        if ($found !== null) {
            return $found;
        }
        $this->logMissing($key, $locale ?? $this->locale);
        return $this->interpolate($key, $replace);
    }

    protected function interpolate(string $line, array $replace): string
    {
        if ($replace === []) {
            return $line;
        }
        $map = [];
        foreach ($replace as $k => $v) {
            $map[':' . $k] = (string) $v;
        }
        return strtr($line, $map); // strtr: en uzun eşleşme önce (:user / :username güvenli)
    }

    protected function logMissing(string $key, string $locale): void
    {
        $id = $locale . '|' . $key;
        if (isset($this->missingLogged[$id])) {
            return;
        }
        $this->missingLogged[$id] = true;
        try {
            $flag = filter_var((string) (function_exists('env') ? (env('I18N_LOG', env('APP_DEBUG', '')) ?? '') : ''), FILTER_VALIDATE_BOOLEAN);
        } catch (\Throwable $e) {
            $flag = false;
        }
        if (!$flag) {
            return;
        }
        $dir = $this->basePath . DIRECTORY_SEPARATOR . 'Content' . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs';
        if (is_dir($dir)) {
            @file_put_contents($dir . DIRECTORY_SEPARATOR . 'i18n-missing.log', date('c') . "\t" . $locale . "\t" . $key . "\t" . ($_SERVER['REQUEST_URI'] ?? 'cli') . "\n", FILE_APPEND | LOCK_EX);
        }
    }

    public function has(string $key, ?string $locale = null): bool
    {
        $locale = $locale ?? $this->locale;
        $this->load($locale);
        return isset($this->lines[$locale][$key]);
    }

    /** Birleşik (varsayılan + override) satırlar. @return array<string, string> */
    public function all(?string $locale = null): array
    {
        $locale = $locale ?? $this->locale;
        $this->load($locale);
        return $this->lines[$locale] ?? [];
    }

    /** Yalnızca dosya/eklenti (DB'siz) varsayılanlar. */
    public function defaults(?string $locale = null): array
    {
        $locale = $locale ?? $this->locale;
        $this->load($locale);
        return $this->defaults[$locale] ?? [];
    }

    /** Yalnızca DB override satırları. */
    public function overrides(?string $locale = null): array
    {
        $locale = $locale ?? $this->locale;
        $this->load($locale);
        return $this->overrides[$locale] ?? [];
    }

    /**
     * @return array<string, string>
     */
    public function allForGroup(string $group, ?string $locale = null): array
    {
        $prefix = $group . '.';
        $result = [];
        foreach ($this->all($locale) as $k => $v) {
            if (strpos($k, $prefix) === 0) {
                $result[$k] = $v;
            }
        }
        return $result;
    }
}
