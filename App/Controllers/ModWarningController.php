<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\Post;
use App\Models\User;
use App\Models\UserWarning;
use App\Services\Moderation\ModPermissionService as Perm;
use App\Services\Moderation\WarningService;

/**
 * Mod CP uyarılar. Verme mod.warn, iptal mod.manage_warnings. Uyarı yazımı yalnız WarningService üzerinden
 * (users.warning_points türetilmiş toplamdır). Hedef kullanıcı canActOnUser ile korunur (kendi/staff/admin hariç).
 */
class ModWarningController extends BaseController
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
        if (!core_csrf_valid('mod_warn', (string) ($_POST['_token'] ?? ''))) {
            $this->flash('mod_error', core__('mw.err_csrf'));
            $this->redirect($backUrl);
        }
    }

    /** GET /moderation/warnings?user_id=&only=active — liste. */
    public function index(): string
    {
        $u = $this->actor();
        if (!$u) {
            return $this->deny();
        }
        if (!Perm::can($u, 'mod.warn') && !Perm::can($u, 'mod.manage_warnings')) {
            return $this->deny();
        }

        $userId = (int) ($_GET['user_id'] ?? 0);
        $only = (string) ($_GET['only'] ?? '');
        $q = UserWarning::query()->with(['user:id,username', 'issuer:id,username', 'post:id,topic_id'])->orderByDesc('id');
        if ($userId > 0) {
            $q->where('user_id', $userId);
        }
        if ($only === 'active') {
            $q->active();
        }
        $total = (clone $q)->count();
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($pages, max(1, (int) ($_GET['page'] ?? 1)));
        $rows = $q->forPage($page, self::PER_PAGE)->get();

        $canRevoke = Perm::can($u, 'mod.manage_warnings');
        $warnings = $rows->map(fn ($w) => (object) [
            'id' => (int) $w->id,
            'user' => $w->user->username ?? ('#' . $w->user_id),
            'user_id' => (int) $w->user_id,
            'points' => (int) $w->points,
            'title' => $w->title,
            'note' => $w->note,
            'issuer' => $w->issuer->username ?? null,
            'created_at' => $w->created_at ? $w->created_at->format('Y-m-d H:i') : '',
            'expires_at' => $w->expires_at ? $w->expires_at->format('Y-m-d H:i') : null,
            'revoked' => $w->revoked_at !== null,
            'expired' => $w->expires_at !== null && $w->revoked_at === null && $w->expires_at->isPast(),
            'post_url' => $w->post_id && $w->topic_id ? core_url('topic/' . $w->topic_id) . '#post-' . $w->post_id : null,
            'is_active' => $w->revoked_at === null && ($w->expires_at === null || $w->expires_at->isFuture()),
        ])->all();

        $target = $userId > 0 ? User::find($userId) : null;

        return $this->layout('moderation/warnings', [
            'pageTitle' => $target ? core__('mw.title_user', ['user' => $target->username]) : core__('mw.title_warnings'),
            'modNavActive' => 'warnings',
            'warnings' => $warnings,
            'canRevoke' => $canRevoke,
            'canWarn' => Perm::can($u, 'mod.warn'),
            'filterUserId' => $userId,
            'filterOnly' => $only,
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
        ], false);
    }

    /** GET /moderation/warnings/new?user_id=&post_id= — form (ban formu ile aynı desen). */
    public function form(): string
    {
        $u = $this->actor();
        if (!$u) {
            return $this->deny();
        }
        if (!Perm::can($u, 'mod.warn')) {
            return $this->deny();
        }
        $targetId = (int) ($_GET['user_id'] ?? 0);
        $postId = (int) ($_GET['post_id'] ?? 0);
        $target = $targetId > 0 ? User::find($targetId) : null;
        if ($targetId > 0 && (!$target || !Perm::canActOnUser($u, $target))) {
            $this->flash('mod_error', core__('mw.err_cannot_act'));
            $this->redirect(core_url('moderation/warnings'));
        }
        $post = null;
        if ($postId > 0) {
            $p = Post::withTrashed()->find($postId);
            if ($p && Perm::can($u, 'mod.warn', Perm::resolveForum($p))) {
                $post = (object) [
                    'id' => (int) $p->id,
                    'author' => $p->user->username ?? ('#' . $p->user_id),
                    'topic_id' => (int) $p->topic_id,
                    'preview' => mb_substr(trim(strip_tags((string) ($p->body_html ?: $p->body))), 0, 200),
                ];
                if (!$target && $p->user && Perm::canActOnUser($u, $p->user)) {
                    $target = $p->user;
                }
            }
        }

        return $this->layout('moderation/warn_form', [
            'pageTitle' => core__('mw.title_warn_form'),
            'modNavActive' => 'warnings',
            'target' => $target ? (object) ['id' => (int) $target->id, 'username' => $target->username] : null,
            'targetError' => $targetId > 0 && !$target ? core__('mw.err_user') : null,
            'post' => $post,
        ], false);
    }

    /** GET /moderation/warnings/user/{id} — kullanıcının uyarı geçmişi (index'e yönlendirme). */
    public function user(string $id): string
    {
        $u = $this->actor();
        if (!$u) {
            return $this->deny();
        }
        $this->redirect(core_url('moderation/warnings?user_id=' . (int) $id));
        return '';
    }

    /** POST /moderation/warnings/issue */
    public function issue(): string
    {
        $u = $this->actor();
        if (!$u) {
            return $this->deny();
        }
        if (!Perm::can($u, 'mod.warn')) {
            return $this->deny();
        }
        $back = core_url('moderation/warnings/new?user_id=' . (int) ($_POST['user_id'] ?? 0));
        $this->csrfOr($back);

        // user_id boşsa kullanıcı adından sunucuda çöz (form tek alan da gönderebilir).
        $targetId = (int) ($_POST['user_id'] ?? 0);
        if ($targetId === 0 && trim((string) ($_POST['username'] ?? '')) !== '') {
            $targetId = (int) User::query()->where('username', trim((string) $_POST['username']))->value('id');
        }
        $target = User::find($targetId);
        if (!$target) {
            $this->flash('mod_error', core__('mw.err_user'));
            $this->redirect(core_url('moderation/warnings'));
        }
        if (!Perm::canActOnUser($u, $target)) {
            $this->flash('mod_error', core__('mw.err_cannot_act'));
            $this->redirect(core_url('moderation/warnings'));
        }

        $points = (int) ($_POST['points'] ?? 0);
        $title = trim((string) ($_POST['title'] ?? ''));
        if ($points < 1 || $points > 100) {
            $this->flash('mod_error', core__('mw.err_points'));
            $this->redirect($back);
        }
        if ($title === '' || mb_strlen($title) > 160) {
            $this->flash('mod_error', core__('mw.err_title'));
            $this->redirect($back);
        }

        // Kaynak mesaj: id verilmişse sunucuda doğrulanır, uyarının forum kapsamı bu mesajdan gelir.
        $post = null;
        $postId = (int) ($_POST['post_id'] ?? 0);
        if ($postId > 0) {
            $p = Post::withTrashed()->find($postId);
            if ($p && $p->user_id && (int) $p->user_id === (int) $target->id) {
                Perm::assertCan($u, 'mod.warn', $p, 'warn_issue');
                $post = $p;
            }
        } else {
            // Kapsam: uyarı verebilen herhangi bir forum (global izin de kabul).
            $scope = Perm::forumIdsFor($u, 'mod.warn');
            if ($scope === []) {
                return $this->deny();
            }
        }

        $days = max(0, min(365, (int) ($_POST['days'] ?? 0)));
        $note = trim((string) ($_POST['note'] ?? ''));
        try {
            WarningService::issue($target, $u, $points, $title, $note !== '' ? $note : null, $days, $post);
        } catch (\Throwable $e) {
            $this->flash('mod_error', core__('mw.err_forbidden'));
            $this->redirect($back);
        }
        $this->flash('mod_ok', core__('mw.ok_warned'));
        $this->redirect(core_url('moderation/warnings?user_id=' . (int) $target->id));
        return '';
    }

    /** POST /post/{id}/warn — mesaj menüsünden hızlı uyarı (formu gösterir). */
    public function issueForPost(string $id): string
    {
        $u = $this->actor();
        if (!$u) {
            return $this->deny();
        }
        $this->redirect(core_url('moderation/warnings/new?post_id=' . (int) $id));
        return '';
    }

    /** POST /moderation/warnings/{id}/revoke */
    public function revoke(string $id): string
    {
        $u = $this->actor();
        if (!$u) {
            return $this->deny();
        }
        $back = core_url('moderation/warnings');
        $this->csrfOr($back);
        if (!Perm::can($u, 'mod.manage_warnings')) {
            return $this->deny();
        }
        $w = UserWarning::find((int) $id);
        if (!$w) {
            $this->flash('mod_error', core__('mw.err_not_found'));
            $this->redirect($back);
        }
        $target = User::find((int) $w->user_id);
        if (!$target || !Perm::canActOnUser($u, $target)) {
            $this->flash('mod_error', core__('mw.err_cannot_act'));
            $this->redirect($back);
        }
        if ($w->revoked_at !== null) {
            $this->flash('mod_error', core__('mw.err_not_active'));
            $this->redirect($back);
        }
        WarningService::revoke($w, $u, trim((string) ($_POST['reason'] ?? '')) ?: null);
        $this->flash('mod_ok', core__('mw.ok_revoked'));
        $this->redirect($back);
        return '';
    }
}
