<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\Language;
use App\Models\LanguageLine;
use Forecor\Core\Application;
use Illuminate\Database\Capsule\Manager as DB;

class AdminLanguageController extends AdminController
{
    public function __construct(Application $app)
    {
        parent::__construct($app);
    }

    /** Dil listesi — DB + lang/ klasöründeki dosyaları birleştirerek gösterir */
    public function index(): string
    {
        // 1) DB'den oku (tablo yoksa boş array)
        $dbLanguages = [];
        $dbHasTable = false;
        try {
            $dbLanguages = Language::orderBy('name')->get()->keyBy('code')->toArray();
            $dbHasTable = true;
        } catch (\Throwable $e) {
        }

        // 2) lang/ klasöründeki .php dosyalarını tara
        $langDir = $this->app->getBasePath() . DIRECTORY_SEPARATOR . 'Inc' . DIRECTORY_SEPARATOR . 'Lang';
        $fileLocales = [];
        if (is_dir($langDir)) {
            foreach (scandir($langDir) as $file) {
                if ($file === '.' || $file === '..' || !str_ends_with($file, '.php') || is_dir($langDir . DIRECTORY_SEPARATOR . $file)) {
                    continue;
                }
                $code = pathinfo($file, PATHINFO_FILENAME);
                if (preg_match('/^[a-z]{2,5}$/', $code)) {
                    $fileLocales[$code] = true;
                }
            }
        }

        // Known language names (fallback when not in DB)
        $knownNames = [
            'tr' => ['name' => 'Turkish', 'native' => lang('admin.languages.native_tr')],
            'en' => ['name' => 'English', 'native' => 'English'],
            'de' => ['name' => 'German', 'native' => 'Deutsch'],
            'fr' => ['name' => 'French', 'native' => 'Français'],
            'es' => ['name' => 'Spanish', 'native' => 'Español'],
            'ar' => ['name' => 'Arabic', 'native' => 'العربية'],
            'ru' => ['name' => 'Russian', 'native' => 'Русский'],
            'ja' => ['name' => 'Japanese', 'native' => '日本語'],
            'zh' => ['name' => 'Chinese', 'native' => '中文'],
            'ko' => ['name' => 'Korean', 'native' => '한국어'],
            'pt' => ['name' => 'Portuguese', 'native' => 'Português'],
            'it' => ['name' => 'Italian', 'native' => 'Italiano'],
            'nl' => ['name' => 'Dutch', 'native' => 'Nederlands'],
            'pl' => ['name' => 'Polish', 'native' => 'Polski'],
            'sv' => ['name' => 'Swedish', 'native' => 'Svenska'],
        ];

        // 3) Merge: use DB record if present, else derive from file
        $languages = [];
        $allCodes = array_unique(array_merge(array_keys($dbLanguages), array_keys($fileLocales)));
        sort($allCodes);

        $defaultLocale = (string) $this->app->getSetting('default_locale', core_config('app.locale', 'tr'));
        if ($defaultLocale === '' || !preg_match('/^[a-z]{2,5}$/', $defaultLocale)) {
            $defaultLocale = 'tr';
        }

        foreach ($allCodes as $code) {
            if (isset($dbLanguages[$code])) {
                $row = $dbLanguages[$code];
                $row['is_default'] = ($code === $defaultLocale);
                $languages[] = $row;
            } else {
                // Dosyadan keşfedildi, DB'de yok
                $known = $knownNames[$code] ?? null;
                $languages[] = [
                    'id'          => 0,
                    'code'        => $code,
                    'name'        => $known['name'] ?? strtoupper($code),
                    'native_name' => $known['native'] ?? strtoupper($code),
                    'is_active'   => true,
                    'is_default'  => ($code === $defaultLocale),
                    'direction'   => ($code === 'ar' || $code === 'he' || $code === 'fa') ? 'rtl' : 'ltr',
                    'source'      => 'file',
                ];
            }
        }

        // Count keys per language
        $translator = $this->app->translator();
        foreach ($languages as &$lang) {
            $all = $translator->all($lang['code']);
            $lang['key_count'] = count($all);
        }
        unset($lang);

        return $this->view('languages/index', [
            'pageTitle'  => lang('admin.languages.title'),
            'languages'  => $languages,
            'dbReady'    => $dbHasTable,
        ]);
    }

    /** New language form */
    public function create(): string
    {
        $existingLanguages = [];
        try {
            $existingLanguages = Language::orderBy('name')->get(['code', 'name'])->toArray();
        } catch (\Throwable $e) {
        }

        return $this->view('languages/create', [
            'pageTitle'          => lang('admin.languages.add_new'),
            'existingLanguages'  => $existingLanguages,
        ]);
    }

    /** Store new language */
    public function store(): string
    {
        if (!core_csrf_valid('csrf', $_POST['_token'] ?? '')) {
            return $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/languages'));
        }

        $code       = strtolower(trim($_POST['code'] ?? ''));
        $name       = trim($_POST['name'] ?? '');
        $nativeName = trim($_POST['native_name'] ?? '');
        $direction  = ($_POST['direction'] ?? 'ltr') === 'rtl' ? 'rtl' : 'ltr';

        if ($code === '' || $name === '' || !preg_match('/^[a-z]{2,5}$/', $code) || Language::where('code', $code)->exists()) {
            \Forecor\Core\SessionManager::get()->getFlashBag()->set('error', lang('admin.common.error'));
            return $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/languages/create'));
        }

        try {
            DB::beginTransaction();

            $lang = Language::create([
                'code'        => $code,
                'name'        => $name,
                'native_name' => $nativeName ?: $name,
                'direction'   => $direction,
                'is_active'   => true,
                'is_default'  => false,
            ]);

            DB::commit();

            \Forecor\Core\SessionManager::get()->getFlashBag()->set('success', lang('admin.languages.created'));
        } catch (\Throwable $e) {
            DB::rollBack();
            \Forecor\Core\SessionManager::get()->getFlashBag()->set('error', lang('admin.common.error'));
        }

        return $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/languages'));
    }

    /** Çeviri düzenleme: sunucu tarafı arama + filtre + sayfalama. Düzenlemeler DB override olarak saklanır (dosyalara yazılmaz). */
    public function edit(string $code): string
    {
        $adminPath = env('ADMIN_PATH', 'admin');
        $t = $this->app->translator();
        if (!$t->isSupported($code)) {
            return $this->redirect(core_url($adminPath . '/languages'));
        }
        $language = null;
        try {
            $language = Language::where('code', $code)->first();
        } catch (\Throwable $e) {
        }
        if (!$language) {
            $language = (object) [
                'code' => $code, 'name' => strtoupper($code), 'native_name' => strtoupper($code),
                'direction' => 'ltr', 'is_active' => true, 'is_default' => false,
            ];
        }

        $ref = $code === 'en' ? 'tr' : 'en';
        $q = trim((string) ($_GET['q'] ?? ''));
        $filter = (string) ($_GET['filter'] ?? 'all');
        if (!in_array($filter, ['all', 'untranslated', 'custom', 'admin', 'front'], true)) {
            $filter = 'all';
        }
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $per = 100;

        $defaults = $t->defaults($code);
        $overrides = $t->overrides($code);
        $effective = $t->all($code);
        $refLines = $t->all($ref);
        $keys = array_keys($refLines + $effective);
        sort($keys);

        $rows = [];
        $untranslatedTotal = 0;
        foreach ($keys as $key) {
            $value = $effective[$key] ?? '';
            $source = $refLines[$key] ?? '';
            $untranslated = !isset($effective[$key])
                || ($code !== $ref && isset($refLines[$key]) && $value === $source && preg_match('/\p{L}{3}/u', $value) === 1);
            $untranslatedTotal += $untranslated ? 1 : 0;
            $custom = array_key_exists($key, $overrides);
            $isAdmin = str_starts_with($key, 'admin.');
            if (($filter === 'untranslated' && !$untranslated) || ($filter === 'custom' && !$custom)
                || ($filter === 'admin' && !$isAdmin) || ($filter === 'front' && $isAdmin)) {
                continue;
            }
            if ($q !== '' && mb_stripos($key, $q) === false && mb_stripos($value, $q) === false && mb_stripos($source, $q) === false) {
                continue;
            }
            $rows[] = [
                'key' => $key, 'source' => $source, 'value' => $value, 'default' => $defaults[$key] ?? '',
                'custom' => $custom, 'untranslated' => $untranslated,
            ];
        }
        $total = count($rows);
        $pages = max(1, (int) ceil($total / $per));
        $page = min($page, $pages);

        return $this->view('languages/edit', [
            'pageTitle'         => lang('admin.languages.edit_translations') . ' — ' . ($language->native_name ?? $code),
            'language'          => $language,
            'translationRows'   => array_slice($rows, ($page - 1) * $per, $per),
            'refCode'           => $ref,
            'q'                 => $q,
            'filter'            => $filter,
            'page'              => $page,
            'pages'             => $pages,
            'total'             => $total,
            'allCount'          => count($keys),
            'customCount'       => count($overrides),
            'untranslatedCount' => $untranslatedTotal,
        ]);
    }

    /**
     * Çevirileri kaydet. Yalnızca DB override yazılır; değer dosya varsayılanına eşitse (veya boşsa) override silinir
     * ("varsayılana dön"). Böylece sürümle gelen çeviri düzeltmeleri özelleştirilmemiş metinlere ulaşmaya devam eder.
     */
    public function update(string $code): string
    {
        $adminPath = env('ADMIN_PATH', 'admin');
        if (!core_csrf_valid('csrf', $_POST['_token'] ?? '')) {
            return $this->redirect(core_url($adminPath . '/languages'));
        }
        $t = $this->app->translator();
        $flashBag = \Forecor\Core\SessionManager::get()->getFlashBag();
        if (!$t->isSupported($code)) {
            $flashBag->set('error', lang('admin.languages.no_language_for_code', ['code' => $code]));
            return $this->redirect(core_url($adminPath . '/languages'));
        }

        $translations = is_array($_POST['translations'] ?? null) ? $_POST['translations'] : [];
        $ret = [];
        foreach (['q', 'filter', 'page'] as $p) {
            if (isset($_POST['ret_' . $p]) && $_POST['ret_' . $p] !== '') {
                $ret[$p] = (string) $_POST['ret_' . $p];
            }
        }
        $redirectUrl = core_url($adminPath . '/languages/edit/' . $code) . ($ret ? '?' . http_build_query($ret) : '');

        try {
            $this->saveOverrides($code, $translations);
            $flashBag->set('success', lang('admin.languages.saved'));
        } catch (\Throwable $e) {
            $flashBag->set('error', lang('admin.common.error'));
        }
        return $this->redirect($redirectUrl);
    }

    /** @param array<string, mixed> $translations anahtar => değer; varsayılana eşit/boş = override sil */
    protected function saveOverrides(string $code, array $translations): void
    {
        $defaults = $this->app->translator()->defaults($code);
        DB::beginTransaction();
        try {
            foreach ($translations as $fullKey => $value) {
                $fullKey = (string) $fullKey;
                if (!preg_match('/^[A-Za-z0-9_.\-]{1,190}$/', $fullKey) || !is_string($value)) {
                    continue;
                }
                $parts = explode('.', $fullKey, 2);
                if (count($parts) < 2) {
                    continue;
                }
                $where = ['locale' => $code, 'group' => $parts[0], 'key' => $parts[1]];
                if ($value === '' || $value === ($defaults[$fullKey] ?? null)) {
                    LanguageLine::where($where)->delete();
                } else {
                    LanguageLine::updateOrCreate($where, ['value' => $value]);
                }
            }
            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
    }
    /** Dil sil */
    public function destroy(string $code): string
    {
        if (!core_csrf_valid('csrf', $_POST['_token'] ?? '')) {
            return $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/languages'));
        }

        try {
            $language = Language::where('code', $code)->first();
            if (!$language) {
                return $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/languages'));
            }

            $defaultLocale = (string) $this->app->getSetting('default_locale', core_config('app.locale', 'tr'));
            if ($code === $defaultLocale || $language->is_default) {
                \Forecor\Core\SessionManager::get()->getFlashBag()->set('error', lang('admin.languages.cannot_delete_default'));
                return $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/languages'));
            }

            DB::beginTransaction();
            LanguageLine::where('locale', $code)->delete();
            $language->delete();
            DB::commit();

            \Forecor\Core\SessionManager::get()->getFlashBag()->set('success', lang('admin.languages.deleted'));
        } catch (\Throwable $e) {
            DB::rollBack();
            \Forecor\Core\SessionManager::get()->getFlashBag()->set('error', lang('admin.common.error'));
        }

        return $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/languages'));
    }

    /** Varsayılan dil yap — sadece veritabanı (settings) tablosuna yazar. */
    public function setDefault(string $code): string
    {
        $adminPath = env('ADMIN_PATH', 'admin');
        $redirectUrl = core_url($adminPath . '/languages');
        $flashBag = \Forecor\Core\SessionManager::get()->getFlashBag();

        if (!core_csrf_valid('csrf', (string) ($_POST['_token'] ?? ''))) {
            $flashBag->set('error', lang('admin.sys_settings.invalid_request'));
            return $this->redirect($redirectUrl);
        }

        $code = trim($code);
        if ($code === '' || !preg_match('/^[a-z]{2,5}$/', $code)) {
            $flashBag->set('error', lang('admin.common.error') . ' (invalid code)');
            return $this->redirect($redirectUrl);
        }

        if (!$this->app->translator()->isSupported($code)) {
            $flashBag->set('error', lang('admin.languages.no_language_for_code', ['code' => $code]));
            return $this->redirect($redirectUrl);
        }

        try {
            \App\Models\Setting::setValue('default_locale', $code, 'system');
            \Forecor\Core\Application::clearSettingCache('default_locale');

            try {
                Language::query()->update(['is_default' => false]);
                Language::where('code', $code)->update(['is_default' => true]);
            } catch (\Throwable $e) {
            }

            $flashBag->set('success', lang('admin.languages.default_changed'));
        } catch (\Throwable $e) {
            $detail = $e->getMessage();
            if ($detail === '') {
                $detail = get_class($e) . ' @ ' . $e->getFile() . ':' . $e->getLine();
            } else {
                $detail .= ' (' . $e->getFile() . ':' . $e->getLine() . ')';
            }
            $flashBag->set('error', lang('admin.common.error') . ' — ' . $detail);
        }

        return $this->redirect($redirectUrl);
    }

    /** Dışa aktar (PHP dosyası indir) */
    public function export(string $code): string
    {
        $translator = $this->app->translator();
        $lines = $translator->all($code);
        ksort($lines);

        $content = "<?php\n\nreturn [\n";
        foreach ($lines as $key => $value) {
            $escapedValue = str_replace("'", "\\'", $value);
            $content .= "    '{$key}' => '{$escapedValue}',\n";
        }
        $content .= "];\n";

        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $code . '.php"');
        header('Content-Length: ' . strlen($content));
        echo $content;
        exit;
    }

    /** İçe aktar (PHP dosyası yükle) */
    public function import(): string
    {
        if (!core_csrf_valid('csrf', $_POST['_token'] ?? '')) {
            return $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/languages'));
        }

        $targetCode = trim($_POST['target_locale'] ?? '');
        if (!$this->app->translator()->isSupported($targetCode)) {
            \Forecor\Core\SessionManager::get()->getFlashBag()->set('error', lang('admin.common.error'));
            return $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/languages'));
        }

        if (!isset($_FILES['lang_file']) || $_FILES['lang_file']['error'] !== UPLOAD_ERR_OK) {
            $msg = (isset($_FILES['lang_file']['error']) && (int) $_FILES['lang_file']['error'] === UPLOAD_ERR_NO_FILE)
                ? lang('admin.languages.no_file_selected')
                : lang('admin.common.error');
            \Forecor\Core\SessionManager::get()->getFlashBag()->set('error', $msg);
            return $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/languages'));
        }

        $tmpPath = $_FILES['lang_file']['tmp_name'];
        $lines = [];
        try {
            $lines = require $tmpPath;
        } catch (\Throwable $e) {
            \Forecor\Core\SessionManager::get()->getFlashBag()->set('error', lang('admin.common.error'));
            return $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/languages'));
        }

        if (!is_array($lines)) {
            \Forecor\Core\SessionManager::get()->getFlashBag()->set('error', lang('admin.common.error'));
            return $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/languages'));
        }

        try {
            $this->saveOverrides($targetCode, array_map(fn ($v) => (string) $v, $lines));
            \Forecor\Core\SessionManager::get()->getFlashBag()->set('success', lang('admin.languages.imported'));
        } catch (\Throwable $e) {
            \Forecor\Core\SessionManager::get()->getFlashBag()->set('error', lang('admin.common.error'));
        }

        return $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/languages'));
    }
}
