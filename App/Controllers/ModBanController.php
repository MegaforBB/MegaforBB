<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\User;
use App\Models\UserBan;
use App\Services\Moderation\BanService;
use App\Services\Moderation\ModPermissionService as Perm;

/**
 * Mod CP yasaklamalar. Verme mod.ban_user, düzenleme mod.edit_ban, kaldırma mod.edit_ban (XenForo deseni).
 * Yazım yalnız BanService üzerinden (users.is_banned türetilmiş bayraktır). Hedef canActOnUser ile korunur;
 * admin hesaplarına ve üst/eşit roldeki staff'a mod işlem yapamaz.
 */
class ModBanController extends BaseController
{
    private const PER_PAGE = 20;

    private function actor(): ?User
    {
        $u = $this->app->auth()->user();
        if (!$u) {
            $this->redirect(core_url('login'));
        }
        return Perm::canAccessCp($u) ? $u : null;
    }

    private function deny(int $code = 403): string
    {
        http_response_code($code);
        if ($code === 404) {
            return $this->layout('404', ['pageTitle' => '404'], false);
        }
        return $this->layout('403', ['pageTitle' => lang('error.forbidden'), 'message' => lang('error.no_permission')], false);
    }

    private function flash(string $type, string $msg): void
    {
        $this->app->session()->getFlashBag()->add($type, $msg);
    }

    private function csrfOr(string $backUrl): void
    {
        if (!core_csrf_valid('mod_ban', (string) ($_POST['_token'] ?? ''))) {
            $this->flash('mod_error', core__('mw.err_csrf'));
            $this->redirect($backUrl);
        }
    }

    /** GET /moderation/bans?only=active */
    public function index(): string
    {
        $u = $this->actor();
        if (!$u) {
            return $this->deny();
        }
        if (!Perm::can($u, 'mod.ban_user') && !Perm::can($u, 'mod.edit_ban')) {
            return $this->deny();
        }

        $only = (string) ($_GET['only'] ?? '');
        $q = UserBan::query()->with(['user:id,username', 'banner:id,username', 'lifter:id,username'])->orderByDesc('id');
        if ($only === 'active') {
            $q->active();
        }
        $total = (clone $q)->count();
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($pages, max(1, (int) ($_GET['page'] ?? 1)));
        $rows = $q->forPage($page, self::PER_PAGE)->get();

        $canEdit = Perm::can($u, 'mod.edit_ban');
        $bans = $rows->map(fn ($b) => (object) [
            'id' => (int) $b->id,
            'user' => $b->user->username ?? ('#' . $b->user_id),
            'user_id' => (int) $b->user_id,
            'reason' => $b->reason,
            'public_reason' => $b->public_reason,
            'banned_by' => $b->banner->username ?? null,
            'created_at' => $b->created_at ? $b->created_at->format('Y-m-d H:i') : '',
            'expires_at' => $b->expires_at ? $b->expires_at->format('Y-m-d H:i') : null,
            'lifted_at' => $b->lifted_at ? $b->lifted_at->format('Y-m-d H:i') : null,
            'lifted_by' => $b->lifter->username ?? null,
            'is_active' => $b->lifted_at === null && ($b->expires_at === null || $b->expires_at->isFuture()),
        ])->all();

        return $this->layout('moderation/bans', [
            'pageTitle' => core__('mw.title_bans'),
            'modNavActive' => 'bans',
            'bans' => $bans,
            'canEdit' => $canEdit,
            'canBan' => Perm::can($u, 'mod.ban_user'),
            'filterOnly' => $only,
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
        ], false);
    }

    /** GET /moderation/bans/new?user_id=&ban_id= — verme formu; ban_id verilirse düzenleme modu. */
    public function form(): string
    {
        $u = $this->actor();
        if (!$u) {
            return $this->deny();
        }
        if (!Perm::can($u, 'mod.ban_user') && !Perm::can($u, 'mod.edit_ban')) {
            return $this->deny();
        }

        $banId = (int) ($_GET['ban_id'] ?? 0);
        $ban = null;
        if ($banId > 0) {
            if (!Perm::can($u, 'mod.edit_ban')) {
                return $this->deny();
            }
            $ban = UserBan::with(['user:id,username', 'banner:id,username'])->find($banId);
            if (!$ban) {
                $this->flash('mod_error', core__('mw.err_not_found'));
                $this->redirect(core_url('moderation/bans'));
            }
            $target = User::find((int) $ban->user_id);
            if (!$target || !Perm::canActOnUser($u, $target)) {
                $this->flash('mod_error', core__('mw.err_cannot_act'));
                $this->redirect(core_url('moderation/bans'));
            }
            return $this->layout('moderation/ban_form', [
                'pageTitle' => core__('mw.title_ban_form'),
                'modNavActive' => 'bans',
                'ban' => (object) [
                    'id' => (int) $ban->id,
                    'user_id' => (int) $ban->user_id,
                    'username' => $ban->user->username ?? ('#' . $ban->user_id),
                    'reason' => $ban->reason,
                    'public_reason' => $ban->public_reason,
                    'expires_at' => $ban->expires_at ? $ban->expires_at->format('Y-m-d') : null,
                    'banned_by' => $ban->banner->username ?? null,
                    'is_active' => $ban->lifted_at === null && ($ban->expires_at === null || $ban->expires_at->isFuture()),
                ],
                'editMode' => true,
            ], false);
        }

        $targetId = (int) ($_GET['user_id'] ?? 0);
        $target = $targetId > 0 ? User::find($targetId) : null;
        if ($targetId > 0 && (!$target || !Perm::canActOnUser($u, $target))) {
            $this->flash('mod_error', $target ? core__('mw.err_cannot_act') : core__('mw.err_user'));
            $this->redirect(core_url('moderation/bans'));
        }
        if ($target && BanService::active((int) $target->id) !== null) {
            $this->flash('mod_error', core__('mw.err_already_banned'));
            $this->redirect(core_url('moderation/bans'));
        }

        return $this->layout('moderation/ban_form', [
            'pageTitle' => core__('mw.title_ban_form'),
            'modNavActive' => 'bans',
            'ban' => $target ? (object) ['id' => null, 'user_id' => (int) $target->id, 'username' => $target->username] : null,
            'editMode' => false,
        ], false);
    }

    /** POST /moderation/bans/issue */
    public function issue(): string
    {
        $u = $this->actor();
        if (!$u) {
            return $this->deny();
        }
        if (!Perm::can($u, 'mod.ban_user')) {
            return $this->deny();
        }
        $back = core_url('moderation/bans/new' . ((int) ($_POST['user_id'] ?? 0) > 0 ? '?user_id=' . (int) $_POST['user_id'] : ''));
        $this->csrfOr($back);

        $target = User::find((int) ($_POST['user_id'] ?? 0));
        if (!$target) {
            $this->flash('mod_error', core__('mw.err_user'));
            $this->redirect(core_url('moderation/bans'));
        }
        if (!Perm::canActOnUser($u, $target)) {
            $this->flash('mod_error', core__('mw.err_cannot_act'));
            $this->redirect(core_url('moderation/bans'));
        }
        $reason = trim((string) ($_POST['reason'] ?? ''));
        if ($reason === '') {
            $this->flash('mod_error', core__('mw.err_reason'));
            $this->redirect($back);
        }
        $expires = $this->parseExpiry((string) ($_POST['expires_at'] ?? ''));
        try {
            BanService::ban($target, $u, $reason, trim((string) ($_POST['public_reason'] ?? '')) ?: null, $expires);
        } catch (\DomainException $e) {
            $this->flash('mod_error', core__('mw.err_already_banned'));
            $this->redirect(core_url('moderation/bans'));
        }
        $this->flash('mod_ok', core__('mw.ok_banned'));
        $this->redirect(core_url('moderation/bans'));
        return '';
    }

    /** POST /moderation/bans/{id}/edit */
    public function update(string $id): string
    {
        $u = $this->actor();
        if (!$u) {
            return $this->deny();
        }
        $back = core_url('moderation/bans/new?ban_id=' . (int) $id);
        $this->csrfOr($back);
        if (!Perm::can($u, 'mod.edit_ban')) {
            return $this->deny();
        }
        $ban = UserBan::find((int) $id);
        if (!$ban) {
            $this->flash('mod_error', core__('mw.err_not_found'));
            $this->redirect(core_url('moderation/bans'));
        }
        $target = User::find((int) $ban->user_id);
        if (!$target || !Perm::canActOnUser($u, $target)) {
            $this->flash('mod_error', core__('mw.err_cannot_act'));
            $this->redirect(core_url('moderation/bans'));
        }
        if ($ban->lifted_at !== null) {
            $this->flash('mod_error', core__('mw.err_not_active'));
            $this->redirect(core_url('moderation/bans'));
        }
        $reason = trim((string) ($_POST['reason'] ?? ''));
        if ($reason === '') {
            $this->flash('mod_error', core__('mw.err_reason'));
            $this->redirect($back);
        }
        BanService::update($ban, $u, $reason, trim((string) ($_POST['public_reason'] ?? '')) ?: null, $this->parseExpiry((string) ($_POST['expires_at'] ?? '')));
        $this->flash('mod_ok', core__('mw.ok_ban_updated'));
        $this->redirect(core_url('moderation/bans'));
        return '';
    }

    /** POST /moderation/bans/{id}/lift */
    public function lift(string $id): string
    {
        $u = $this->actor();
        if (!$u) {
            return $this->deny();
        }
        $back = core_url('moderation/bans');
        $this->csrfOr($back);
        if (!Perm::can($u, 'mod.edit_ban')) {
            return $this->deny();
        }
        $ban = UserBan::find((int) $id);
        if (!$ban) {
            $this->flash('mod_error', core__('mw.err_not_found'));
            $this->redirect($back);
        }
        $target = User::find((int) $ban->user_id);
        if (!$target || !Perm::canActOnUser($u, $target)) {
            $this->flash('mod_error', core__('mw.err_cannot_act'));
            $this->redirect($back);
        }
        if ($ban->lifted_at !== null) {
            $this->flash('mod_error', core__('mw.err_not_active'));
            $this->redirect($back);
        }
        BanService::lift($ban, $u, trim((string) ($_POST['reason'] ?? '')) ?: null);
        $this->flash('mod_ok', core__('mw.ok_lifted'));
        $this->redirect($back);
        return '';
    }

    /** 'YYYY-MM-DD' veya '0'/'boş' (kalıcı) → DateTimeImmutable|null. */
    private function parseExpiry(string $value): ?\DateTimeImmutable
    {
        $value = trim($value);
        if ($value === '' || $value === '0') {
            return null;
        }
        $d = \DateTimeImmutable::createFromFormat('Y-m-d', $value);
        if (!$d) {
            return null;
        }
        return $d->setTime(23, 59, 59);
    }
}
