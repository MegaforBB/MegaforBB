<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\ModerationLog;
use App\Models\User;
use App\Models\UserBan;
use App\Models\UserWarning;
use App\Services\Moderation\ModPermissionService as P;

/** Mod CP panosu (GET /moderation). Yalnızca mod.access_cp. */
class ModDashboardController extends BaseController
{
    /**
     * Mod CP alt-menüsünde hangi öğeler görünür (global rol izni). Diğer Mod CP controller'ları layout() verisine
     * `modNav` olarak ekleyebilir; verilmezse base.html.twig modCaps'e düşer.
     * @return array<string,bool>
     */
    /** Menü haritası tek kaynaktan gelir (ModPermissionService); ön yüz personel çubuğu da aynısını kullanır. */
    public static function navFor(?User $u): array
    {
        return P::navFor($u);
    }

    public function index(): string
    {
        $user = $this->app->auth()->user();
        if (!$user) {
            $this->redirect(core_url('login'));
            return '';
        }
        if (!$this->canAccessModCp($user)) {
            $this->app->session()->getFlashBag()->add('mod_error', lang('mod.no_access'));
            $this->redirect(core_url(''));
            return '';
        }
        $nav = self::navFor($user);

        $log = collect();
        if ($nav['log']) {
            $q = ModerationLog::query()->with(['actor:id,username', 'affectedUser:id,username'])->orderByDesc('id')->limit(10);
            if (!P::can($user, 'mod.view_log_all')) {
                $scope = P::forumIdsFor($user, 'mod.view_log');
                $q->where(function ($w) use ($user, $scope) {
                    $w->where('actor_id', (int) $user->id);
                    if (is_array($scope) && $scope !== []) {
                        $w->orWhereIn('forum_id', $scope);
                    }
                });
            }
            $log = $this->safe(fn () => $q->get());
        }

        $warnings = collect();
        if ($nav['warnings']) {
            $q = UserWarning::query()->with(['user:id,username', 'issuer:id,username'])->orderByDesc('id')->limit(5);
            $scope = P::forumIdsFor($user, 'mod.warn');
            if ($scope !== '*') {
                $q->where(function ($w) use ($user, $scope) {
                    $w->where('issued_by', (int) $user->id);
                    if ($scope !== []) {
                        $w->orWhereIn('forum_id', $scope);
                    }
                });
            }
            $warnings = $this->safe(fn () => $q->get());
        }

        $bans = $nav['bans'] ? $this->safe(fn () => UserBan::query()->active()->with(['user:id,username', 'banner:id,username'])->orderByDesc('id')->limit(5)->get()) : collect();

        return $this->layout('moderation/dashboard', [
            'pageTitle' => lang('modcp.dash.title'),
            'modNavActive' => 'dashboard',
            'modNav' => $nav,
            'modLog' => $log,
            'modWarnings' => $warnings,
            'modBans' => $bans,
        ]);
    }

    /** Tablo/migrasyon yoksa panoyu düşürme. */
    private function safe(callable $fn)
    {
        try {
            return $fn();
        } catch (\Throwable $e) {
            return collect();
        }
    }
}
