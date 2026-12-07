<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\Forum;
use App\Models\Post;
use App\Models\Topic;
use App\Models\User;
use App\Services\Moderation\ModAuthException;
use App\Services\Moderation\ModPermissionService as Perm;
use App\Services\TopicService;
use Illuminate\Database\Capsule\Manager as DB;

/**
 * Mod CP içerik onay kuyruğu (ön moderasyon). Liste mod.view_moderated; onay mod.approve_thread/mod.approve_post;
 * reddet = yumuşak silme (mod.delete_thread/mod.delete_post). Tüm sorgular forum kapsamıyla süzülür; kapsam boşsa
 * sorgu hiç atılmaz. Forum her zaman sunucuda konudan/mesajdan türetilir.
 */
class ModQueueController extends BaseController
{
    private const PER_PAGE = 20;
    private const BULK_CAP = 500;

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
        if (!core_csrf_valid('mod_queue', (string) ($_POST['_token'] ?? ''))) {
            $this->flash('mod_error', core__('common.invalid_csrf'));
            $this->redirect($backUrl);
        }
    }

    /**
     * Kuyruk kapsam forumları: view_moderated + approve_thread + approve_post birleşimi.
     * @return array<int>|'*'
     */
    private function queueScope(User $u): array|string
    {
        $parts = [
            Perm::forumIdsFor($u, 'mod.view_moderated'),
            Perm::forumIdsFor($u, 'mod.approve_thread'),
            Perm::forumIdsFor($u, 'mod.approve_post'),
        ];
        if (in_array('*', $parts, true)) {
            return '*';
        }
        $ids = [];
        foreach ($parts as $p) {
            foreach ($p as $id) {
                $ids[(int) $id] = true;
            }
        }
        return array_keys($ids);
    }

    public function index(): string
    {
        $u = $this->actor();
        if (!$u) {
            return $this->deny();
        }
        $scope = $this->queueScope($u);
        if ($scope === []) {
            return $this->deny();
        }

        $tab = (string) ($_GET['tab'] ?? 'topics');
        if (!in_array($tab, ['topics', 'posts'], true)) {
            $tab = 'topics';
        }
        $forumId = (int) ($_GET['forum_id'] ?? 0);
        if ($forumId > 0 && $scope !== '*' && !in_array($forumId, $scope, true)) {
            return $this->deny();
        }

        $canApproveTopic = Perm::can($u, 'mod.approve_thread');
        $canApprovePost = Perm::can($u, 'mod.approve_post');
        $canDeleteTopic = Perm::can($u, 'mod.delete_thread');
        $canDeletePost = Perm::can($u, 'mod.delete_post');

        $q = null;
        if ($tab === 'topics') {
            $q = Topic::query()->where('is_approved', 0)->whereNull('deleted_at');
            if ($scope !== '*') {
                $q->whereIn('forum_id', $scope);
            }
        } else {
            // Mesajların forum_id'si yok; kapsam konu tablosu üzerinden uygulanır.
            // NOT: DB::table kullanılır — Eloquent Post modelinin SoftDeletes global scope'u alias'lı
            // sorguda 'posts.deleted_at' yazdığı için 'Unknown column' hatası üretir.
            $q = DB::table('posts as p')
                ->join('topics as t', 't.id', '=', 'p.topic_id')
                ->leftJoin('users as u', 'u.id', '=', 'p.user_id')
                ->where('p.is_approved', 0)->whereNull('p.deleted_at')->whereNull('t.deleted_at')
                ->select('p.id', 'p.topic_id', 'p.user_id', 'p.body', 'p.body_html', 'p.created_at',
                    't.forum_id as scope_forum_id', 't.title as topic_title', 'u.username as author_name');
            if ($scope !== '*') {
                $q->whereIn('t.forum_id', $scope);
            }
        }
        if ($forumId > 0) {
            $q->where($tab === 'topics' ? 'forum_id' : 't.forum_id', $forumId);
        }

        $total = (clone $q)->count();
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($pages, max(1, (int) ($_GET['page'] ?? 1)));

        $withUser = fn ($x) => $x->select(['id', 'username']);
        if ($tab === 'topics') {
            $rows = $q->with(['user' => $withUser, 'forum:id,name'])->orderByDesc('id')->forPage($page, self::PER_PAGE)->get();
        } else {
            $rows = $q->orderByDesc('p.id')->forPage($page, self::PER_PAGE)->get();
            $forumNames = Forum::query()->when($scope !== '*', fn ($x) => $x->whereIn('id', $scope))->pluck('name', 'id')->all();
        }

        $forumNames = $forumNames ?? [];
        $items = $rows->map(function ($r) use ($tab, $forumNames) {
            $fid = $tab === 'topics' ? (int) $r->forum_id : (int) ($r->scope_forum_id ?? 0);
            $body = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) ($r->body_html ?: $r->body)), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
            $createdAt = $tab === 'topics'
                ? ($r->created_at ? $r->created_at->format('Y-m-d H:i') : '')
                : (string) ($r->created_at ?? '');
            return (object) [
                'id' => (int) $r->id,
                'forum_id' => $fid,
                'forum_name' => $tab === 'topics' ? ($r->forum->name ?? ('#' . $fid)) : ($forumNames[$fid] ?? ('#' . $fid)),
                'title' => $tab === 'topics' ? $r->title : ($r->topic_title ?? ''),
                'topic_id' => $tab === 'topics' ? (int) $r->id : (int) $r->topic_id,
                'author' => $tab === 'topics' ? ($r->user->username ?? null) : ($r->author_name ?? null),
                'author_id' => $r->user_id,
                'created_at' => $createdAt,
                'preview' => mb_strlen($body) > 200 ? mb_substr($body, 0, 200) . '…' : $body,
            ];
        })->all();

        $forumOptions = Forum::query()->when($scope !== '*', fn ($x) => $x->whereIn('id', $scope))->orderBy('name')->pluck('name', 'id')->all();

        return $this->layout('moderation/queue', [
            'pageTitle' => core__('modq.queue_title'),
            'modNavActive' => 'queue',
            'tab' => $tab,
            'items' => $items,
            'forumOptions' => $forumOptions,
            'filters' => ['tab' => $tab, 'forum_id' => $forumId ?: ''],
            'query' => array_filter(['tab' => $tab, 'forum_id' => $forumId ?: ''], fn ($v) => $v !== ''),
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
            'canApproveTopic' => $canApproveTopic,
            'canApprovePost' => $canApprovePost,
            'canDeleteTopic' => $canDeleteTopic,
            'canDeletePost' => $canDeletePost,
        ], false);
    }

    public function approve(string $type, string $id): string
    {
        $u = $this->actor();
        if (!$u) {
            return $this->deny();
        }
        $back = core_url('moderation/queue' . ($type === 'post' ? '?tab=posts' : ''));
        $this->csrfOr($back);
        $svc = new TopicService();
        try {
            if ($type === 'topic') {
                $t = Topic::query()->where('id', (int) $id)->whereNull('deleted_at')->first();
                Perm::assertCan($u, 'mod.approve_thread', $t, 'thread_approve');
                $svc->approveTopic($t, $u);
            } else {
                $p = Post::query()->where('id', (int) $id)->whereNull('deleted_at')->first();
                Perm::assertCan($u, 'mod.approve_post', $p, 'post_approve');
                $svc->approvePost($p, $u);
            }
        } catch (ModAuthException $e) {
            return $this->deny($e->getCode() === 404 ? 404 : 403);
        }
        $this->flash('mod_ok', core__('modq.ok_approved_one'));
        $this->redirect($back);
        return '';
    }

    /** Reddet = yumuşak silme (çöp kutusundan geri alınabilir). */
    public function reject(string $type, string $id): string
    {
        $u = $this->actor();
        if (!$u) {
            return $this->deny();
        }
        $back = core_url('moderation/queue' . ($type === 'post' ? '?tab=posts' : ''));
        $this->csrfOr($back);
        $svc = new TopicService();
        try {
            if ($type === 'topic') {
                $t = Topic::query()->where('id', (int) $id)->whereNull('deleted_at')->first();
                Perm::assertCan($u, 'mod.delete_thread', $t, 'thread_delete');
                $svc->deleteTopic($t, (int) $u->id, true);
            } else {
                $p = Post::query()->where('id', (int) $id)->whereNull('deleted_at')->first();
                Perm::assertCan($u, 'mod.delete_post', $p, 'post_delete');
                $svc->deletePost($p, $u);
            }
        } catch (ModAuthException $e) {
            return $this->deny($e->getCode() === 404 ? 404 : 403);
        } catch (\DomainException $e) {
            // ilk mesaj vb. silinemez — genel mesajla dön
        }
        $this->flash('mod_ok', core__('modq.ok_rejected_one'));
        $this->redirect($back);
        return '';
    }

    /** POST /moderation/queue/bulk — bulk_action (approve|reject), type (topic|post), ids[], apply_all. */
    public function bulk(): string
    {
        $u = $this->actor();
        if (!$u) {
            return $this->deny();
        }
        $action = (string) ($_POST['bulk_action'] ?? '');
        $type = (string) ($_POST['type'] ?? 'topic');
        if (!in_array($action, ['approve', 'reject'], true) || !in_array($type, ['topic', 'post'], true)) {
            $this->flash('mod_error', lang('modq.bad_status'));
            $this->redirect(core_url('moderation/queue'));
        }
        $back = core_url('moderation/queue' . ($type === 'post' ? '?tab=posts' : ''));
        $this->csrfOr($back);

        $scope = $this->queueScope($u);
        if ($scope === []) {
            return $this->deny();
        }
        $applyAll = (string) ($_POST['apply_all'] ?? '') === '1';
        $ids = [];
        foreach ((array) ($_POST['ids'] ?? []) as $v) {
            if ((int) $v > 0) {
                $ids[(int) $v] = true;
            }
        }
        $ids = array_keys($ids);
        if (!$applyAll && $ids === []) {
            $this->flash('mod_error', core__('modq.nothing_selected'));
            $this->redirect($back);
        }

        $permKey = $action === 'approve'
            ? ($type === 'topic' ? 'mod.approve_thread' : 'mod.approve_post')
            : ($type === 'topic' ? 'mod.delete_thread' : 'mod.delete_post');
        if (!Perm::can($u, $permKey)) {
            return $this->deny();
        }

        if ($type === 'topic') {
            $q = Topic::query()->where('is_approved', 0)->whereNull('deleted_at')->orderBy('id')->limit(self::BULK_CAP);
        } else {
            // DB::table (SoftDeletes alias çakışması için bkz. index).
            $q = DB::table('posts as p')
                ->join('topics as t', 't.id', '=', 'p.topic_id')
                ->where('p.is_approved', 0)->whereNull('p.deleted_at')
                ->select('p.id')->orderBy('p.id')->limit(self::BULK_CAP);
        }
        if (!$applyAll) {
            $q->whereIn($type === 'topic' ? 'id' : 'p.id', $ids);
        }
        if ($scope !== '*') {
            $q->whereIn($type === 'topic' ? 'forum_id' : 't.forum_id', $scope);
        }
        $targets = $type === 'topic' ? $q->get() : Post::withTrashed()->whereIn('id', $q->pluck('p.id')->all())->get();

        $done = 0;
        $svc = new TopicService();
        DB::connection()->beginTransaction();
        try {
            foreach ($targets as $t) {
                $ok = $action === 'approve'
                    ? ($type === 'topic' ? $svc->approveTopic($t, $u) : $svc->approvePost($t, $u))
                    : ($type === 'topic' ? $svc->deleteTopic($t, (int) $u->id, true) : $svc->deletePost($t, $u));
                if ($ok) {
                    $done++;
                }
            }
            DB::connection()->commit();
        } catch (\Throwable $e) {
            DB::connection()->rollBack();
            throw $e;
        }

        $skipped = (!$applyAll ? count($ids) : 0) - $done;
        if ($done === 0) {
            $this->flash('mod_ok', core__('modq.nothing_selected'));
        } else {
            $key = $action === 'approve' ? 'modq.ok_approved' : 'modq.ok_rejected';
            $msg = lang($key, ['count' => $done]);
            if ($skipped > 0) {
                $msg .= ' ' . lang('modq.bulk_skipped', ['count' => $skipped]);
            }
            $this->flash('mod_ok', $msg);
        }
        $this->redirect($back);
        return '';
    }
}
