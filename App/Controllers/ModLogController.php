<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\Forum;
use App\Models\ModerationLog;
use App\Models\User;
use App\Services\Moderation\ModPermissionService as MP;

/** Moderasyon günlüğü (salt okunur; silme/düzenleme yok). */
class ModLogController extends BaseController
{
    private const PER_PAGE = 30;

    public function index(): string
    {
        $user = $this->app->auth()->user();
        if (!$user) {
            $this->redirect(core_url('login'));
            return '';
        }
        if (!MP::canAccessCp($user) || !MP::can($user, 'mod.view_log')) {
            $this->app->session()->getFlashBag()->add('mod_error', lang('mod.no_access'));
            $this->redirect(core_url(''));
            return '';
        }

        $all = MP::can($user, 'mod.view_log_all');
        $scope = MP::forumIdsFor($user, 'mod.view_log');

        $q = ModerationLog::query();
        if (!$all) {
            $q->where('actor_id', (int) $user->id);
        }
        if ($scope !== '*') {
            // Kapsam dışı forum kayıtları görünmez (forumsuz kayıtlar: kullanıcı eylemleri vb. kalır).
            $q->where(fn ($w) => $w->whereNull('forum_id')->when($scope !== [], fn ($x) => $x->orWhereIn('forum_id', $scope)));
        }

        $f = [
            'action' => trim((string) ($_GET['action'] ?? '')),
            'mod' => trim((string) ($_GET['mod'] ?? '')),
            'target' => trim((string) ($_GET['target'] ?? '')),
            'forum' => (int) ($_GET['forum'] ?? 0),
            'from' => trim((string) ($_GET['from'] ?? '')),
            'to' => trim((string) ($_GET['to'] ?? '')),
        ];
        if ($f['action'] !== '') {
            $q->where('action', mb_substr($f['action'], 0, 48));
        }
        if ($all && $f['mod'] !== '') {
            $q->where('actor_id', (int) User::where('username', $f['mod'])->value('id'));
        }
        if ($f['target'] !== '') {
            $q->where('user_id', (int) User::where('username', $f['target'])->value('id'));
        }
        if ($f['forum'] > 0) {
            if ($scope !== '*' && !in_array($f['forum'], $scope, true)) {
                $q->whereRaw('1=0');
            } else {
                $q->where('forum_id', $f['forum']);
            }
        }
        foreach (['from' => ['>=', ' 00:00:00'], 'to' => ['<=', ' 23:59:59']] as $k => [$op, $suffix]) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $f[$k])) {
                $q->where('created_at', $op, $f[$k] . $suffix);
            } else {
                $f[$k] = '';
            }
        }

        $total = (clone $q)->count();
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($pages, max(1, (int) ($_GET['page'] ?? 1)));
        $rows = $q->with(['actor:id,username', 'affectedUser:id,username'])
            ->orderByDesc('id')->forPage($page, self::PER_PAGE)->get();

        $forumNames = Forum::query()->when($scope !== '*', fn ($x) => $x->whereIn('id', $scope))->pluck('name', 'id')->all();
        $actions = ModerationLog::query()->when(!$all, fn ($x) => $x->where('actor_id', (int) $user->id))
            ->distinct()->orderBy('action')->limit(200)->pluck('action')->all();

        $canIp = MP::can($user, 'mod.view_ip');
        $logs = $rows->map(fn ($r) => (object) [
            'id' => $r->id,
            'created_at' => $r->created_at,
            'action' => $r->action,
            'actor' => $r->actor?->username,
            'target_type' => $r->target_type,
            'target_id' => $r->target_id,
            'topic_id' => $r->topic_id,
            'forum' => $r->forum_id ? ($forumNames[$r->forum_id] ?? '#' . $r->forum_id) : null,
            'user' => $r->affectedUser?->username,
            'reason' => $r->reason,
            'ip' => $canIp ? $r->ipText() : null,
        ])->all();

        return $this->layout('moderation/log', [
            'pageTitle' => core__('modlog.title'),
            'modNavActive' => 'log',
            'logs' => $logs,
            'filters' => $f,
            'actions' => $actions,
            'forumOptions' => $forumNames,
            'canFilterMod' => $all,
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
            'query' => array_filter($f, fn ($v) => $v !== '' && $v !== 0),
        ], false);
    }
}
