<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\Update\Channel;
use App\Services\Update\UpdateService;

/**
 * Admin Araçlar: Sistem güncelleme (tek tıkla uzaktan güncelleme). Motor: App\Services\Update\UpdateService.
 */
class AdminUpdateController extends AdminController
{
    private const CSRF_TOKEN = 'admin_update';

    public function index(): string
    {
        $adminPath = env('ADMIN_PATH', 'admin');
        $changelog = (array) (require __DIR__ . '/../changelog.php');
        uksort($changelog, static fn ($a, $b) => version_compare((string) $b, (string) $a));
        $flash = $this->app->session()->getFlashBag();

        return $this->view('update/index', [
            'pageTitle' => lang('admin.update.title'),
            'adminPath' => $adminPath,
            'csrfToken' => core_csrf_token(self::CSRF_TOKEN),
            'version' => UpdateService::currentVersion(),
            'available' => UpdateService::available(),
            'checks' => UpdateService::preflight(),
            'history' => array_slice(UpdateService::history(), 0, 10),
            'state' => UpdateService::state(),
            'running' => UpdateService::isRunning(),
            'pendingMigrations' => UpdateService::migrateStatus()['pending'],
            'channelOn' => Channel::enabled(),
            'channel' => Channel::enabled() ? Channel::state() : [],
            'changelog' => array_slice($changelog, 0, 5, true),
            'flashOk' => $flash->get('update_ok')[0] ?? null,
            'flashError' => $flash->get('update_error')[0] ?? null,
        ]);
    }

    /** @return array<string,array> yeni → eski */
    private static function releases(): array
    {
        $c = (array) (require __DIR__ . '/../changelog.php');
        uksort($c, static fn ($a, $b) => version_compare((string) $b, (string) $a));
        return $c;
    }

    /** Sürüm notları: tüm sürümlerin listesi. */
    public function releases_list(): string
    {
        return $this->view('update/releases', [
            'pageTitle' => lang('admin.update.changelog'),
            'adminPath' => env('ADMIN_PATH', 'admin'),
            'releases' => self::releases(),
        ]);
    }

    /** Sürüm notları: tek sürüm sayfası (sürüm yalnızca changelog anahtarlarından doğrulanır). */
    public function release(string $version): string
    {
        $all = self::releases();
        if (!isset($all[$version])) {
            http_response_code(404);
            return $this->view('update/releases', ['pageTitle' => lang('admin.update.changelog'), 'adminPath' => env('ADMIN_PATH', 'admin'), 'releases' => $all]);
        }
        $keys = array_keys($all);
        $i = array_search($version, $keys, true);
        return $this->view('update/release', [
            'pageTitle' => 'v' . $version,
            'adminPath' => env('ADMIN_PATH', 'admin'),
            'version' => $version,
            'rel' => $all[$version],
            'newer' => $keys[$i - 1] ?? null,
            'older' => $keys[$i + 1] ?? null,
            'installed' => UpdateService::currentVersion(),
        ]);
    }

    private function requireCsrf(): void
    {
        if (!core_csrf_valid(self::CSRF_TOKEN, (string) ($_POST['_token'] ?? ''))) {
            $this->json(['ok' => false, 'error' => lang('admin.rebuild.csrf_invalid')], 400);
            exit;
        }
    }

    /** POST: sunucuya sor (düz form gönderimi, JavaScript gerektirmez). */
    public function check(): void
    {
        if (!core_csrf_valid(self::CSRF_TOKEN, (string) ($_POST['_token'] ?? ''))) {
            $this->app->session()->getFlashBag()->add('update_error', lang('admin.rebuild.csrf_invalid'));
            $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/update'));
        }
        $a = UpdateService::check(); // en fazla ~15 sn (bağlantı zaman aşımı)
        $flash = $this->app->session()->getFlashBag();
        if ($a['error'] !== null) {
            $flash->add('update_error', lang('admin.update.check_failed') . ' ' . $a['error']);
        } else {
            $flash->add('update_ok', $a['newer'] ? lang('admin.update.found', ['version' => (string) $a['latest']]) : lang('admin.update.up_to_date', ['version' => $a['current']]));
        }
        $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/update'));
    }

    /** POST: güncellemeyi arka planda başlatır; yanıt hemen döner, iş bağlantı kapandıktan sonra sürer. */
    public function start(): void
    {
        $this->runDetached(false);
    }

    /** POST: özel kanal güncellemesi (yalnız UPDATE_CHANNEL_KEY olan site; tek seferlik bırakma). */
    public function channelStart(): void
    {
        $this->runDetached(false, true);
    }

    /** POST: yalnızca veritabanı güncellemesi (bekleyen migrasyonlar; önce yedek, hata olursa geri yükleme). */
    public function migrate(): void
    {
        $this->runDetached(true);
    }

    private function runDetached(bool $dbOnly, bool $channel = false): void
    {
        $this->requireCsrf();
        if ($channel && !Channel::enabled()) {
            $this->json(['ok' => false, 'error' => lang('admin.update.channel_no_key')], 409);
            exit;
        }
        $uid = (int) ($this->app->auth()->user()->id ?? 0);
        session_write_close(); // durum yoklamaları oturum kilidine takılmasın

        try {
            $lock = UpdateService::begin($uid, !$dbOnly);
        } catch (\Throwable $e) {
            $this->json(['ok' => false, 'error' => $e->getMessage()], 409);
            exit;
        }

        ignore_user_abort(true);
        $body = (string) json_encode(['ok' => true]);
        header('Content-Type: application/json');
        header('Content-Length: ' . strlen($body));
        header('Connection: close');
        echo $body;
        while (ob_get_level() > 0) {
            ob_end_flush();
        }
        flush();
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }

        if ($channel) {
            UpdateService::executeChannel($lock);
        } else {
            $dbOnly ? UpdateService::executeMigrate($lock) : UpdateService::execute($lock);
        }
        exit;
    }

    /** GET: ilerleme durumu (bakım sırasında yalnızca yöneticiye açık: UpdateService::gate). */
    public function status(): void
    {
        session_write_close();
        $st = UpdateService::state();
        $this->json([
            'ok' => true,
            'status' => $st['status'],
            'phase' => $st['phase'],
            'progress' => $st['progress'],
            'message' => $st['message'],
            'log' => $st['log'],
            'version' => UpdateService::currentVersion(),
        ]);
    }
}
