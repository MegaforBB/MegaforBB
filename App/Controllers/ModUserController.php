<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\Post;
use App\Models\User;
use App\Models\UserBan;
use App\Models\UserModNote;
use App\Models\UserWarning;
use App\Services\Moderation\ModLogService;
use App\Services\Moderation\ModPermissionService as MP;

/** Moderatör kullanıcı arama, profil özeti ve iç notlar. */
class ModUserController extends BaseController
{
    private function guard(): ?User
    {
        $user = $this->app->auth()->user();
        if (!$user) {
            $this->redirect(core_url('login'));
            return null;
        }
        if (!MP::canAccessCp($user) || !MP::can($user, 'mod.user_notes')) {
            $this->flash('mod_error', lang('mod.no_access'));
            $this->redirect(core_url(''));
            return null;
        }
        return $user;
    }

    private function flash(string $type, string $msg): void
    {
        $this->app->session()->getFlashBag()->add($type, $msg);
    }

    public function search(): string
    {
        $user = $this->guard();
        if ($user === null) {
            return '';
        }
        $q = trim(mb_substr((string) ($_GET['q'] ?? ''), 0, 64));
        $canIp = MP::can($user, 'mod.view_ip');
        $users = [];
        if ($q !== '') {
            $esc = addcslashes($q, '\\%_');
            $users = User::query()->select(['id', 'username', 'role_id', 'is_banned', 'warning_points', 'created_at', 'last_ip'])
                ->where(function ($w) use ($q, $esc, $canIp) {
                    $w->where('username', 'like', $esc . '%');
                    if (ctype_digit($q)) {
                        $w->orWhere('id', (int) $q);
                    }
                    if ($canIp) {
                        $w->orWhere('last_ip', $q);
                    }
                })
                ->orderBy('username')->limit(50)->get()->map(fn ($u) => (object) [
                    'id' => $u->id, 'username' => $u->username, 'is_banned' => (bool) $u->is_banned,
                    'warning_points' => (int) $u->warning_points, 'created_at' => $u->created_at,
                    'ip' => $canIp ? $u->last_ip : null,
                ])->all();
        }
        return $this->layout('moderation/users', [
            'pageTitle' => core__('modusers.title'),
            'modNavActive' => 'users',
            'q' => $q,
            'users' => $users,
            'modError' => $this->app->session()->getFlashBag()->get('mod_error'),
        ], false);
    }

    public function show(string $id): string
    {
        $user = $this->guard();
        if ($user === null) {
            return '';
        }
        $target = User::find((int) $id);
        if (!$target) {
            $this->flash('mod_error', core__('modusers.not_found'));
            $this->redirect(core_url('moderation/users'));
            return '';
        }
        $tid = (int) $target->id;
        $seeAll = MP::can($user, 'mod.view_log_all');

        $notes = UserModNote::with('author:id,username')->where('user_id', $tid)->orderByDesc('id')->limit(100)->get()
            ->map(fn ($n) => (object) [
                'id' => $n->id, 'note' => $n->note, 'author' => $n->author?->username, 'created_at' => $n->created_at,
                'can_delete' => $seeAll || (int) $n->author_id === (int) $user->id,
            ])->all();

        return $this->layout('moderation/user_show', [
            'pageTitle' => core__('modusers.profile_title', ['name' => $target->username]),
            'modNavActive' => 'users',
            't' => (object) [
                'id' => $tid, 'username' => $target->username, 'is_banned' => (bool) $target->is_banned,
                'warning_points' => (int) $target->warning_points, 'created_at' => $target->created_at,
                'last_activity_at' => $target->last_activity_at,
                'ip' => MP::can($user, 'mod.view_ip') ? $target->last_ip : null,
            ],
            'stats' => [
                'posts' => Post::where('user_id', $tid)->count(),
                'warnings' => UserWarning::where('user_id', $tid)->count(),
                'warnings_active' => UserWarning::where('user_id', $tid)->active()->count(),
                'bans' => UserBan::where('user_id', $tid)->count(),
                'bans_active' => UserBan::where('user_id', $tid)->active()->count(),
                'notes' => count($notes),
            ],
            'notes' => $notes,
            'canAct' => MP::canActOnUser($user, $target),
            'modError' => $this->app->session()->getFlashBag()->get('mod_error'),
            'modOk' => $this->app->session()->getFlashBag()->get('mod_ok'),
        ], false);
    }

    public function addNote(string $id): string
    {
        $user = $this->guard();
        if ($user === null) {
            return '';
        }
        $target = User::find((int) $id);
        $note = trim(mb_substr(strip_tags((string) ($_POST['note'] ?? '')), 0, 2000));
        if (!core_csrf_valid('mod_user_note', (string) ($_POST['_token'] ?? ''))) {
            $this->flash('mod_error', core__('common.invalid_csrf'));
        } elseif (!$target || !MP::canActOnUser($user, $target)) {
            $this->flash('mod_error', core__('modusers.forbidden'));
        } elseif ($note === '') {
            $this->flash('mod_error', core__('modusers.note_empty'));
        } else {
            $row = UserModNote::create(['user_id' => (int) $target->id, 'author_id' => (int) $user->id, 'note' => $note]);
            ModLogService::record($user, 'user_note_add', 'user', (int) $target->id, null, null, (int) $target->id, null, ['note_id' => (int) $row->id]);
            $this->flash('mod_ok', core__('modusers.note_added'));
        }
        $this->redirect(core_url('moderation/users/' . (int) $id));
        return '';
    }

    public function deleteNote(string $id, string $note_id): string
    {
        $user = $this->guard();
        if ($user === null) {
            return '';
        }
        // user_id eşleşmesi zorunlu: başka kullanıcının notu bu URL ile silinemez (IDOR).
        $note = UserModNote::where('id', (int) $note_id)->where('user_id', (int) $id)->first();
        if (!core_csrf_valid('mod_user_note', (string) ($_POST['_token'] ?? ''))) {
            $this->flash('mod_error', core__('common.invalid_csrf'));
        } elseif (!$note || !((int) $note->author_id === (int) $user->id || MP::can($user, 'mod.view_log_all'))) {
            $this->flash('mod_error', core__('modusers.forbidden'));
        } else {
            $note->delete();
            ModLogService::record($user, 'user_note_delete', 'user', (int) $id, null, null, (int) $id, null, ['note_id' => (int) $note_id]);
            $this->flash('mod_ok', core__('modusers.note_deleted'));
        }
        $this->redirect(core_url('moderation/users/' . (int) $id));
        return '';
    }
}
