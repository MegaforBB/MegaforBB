<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\Forum;
use App\Models\Post;
use App\Models\PostReport;
use App\Models\User;
use App\Services\Moderation\ModAuthException;
use App\Services\Moderation\ModLogService;
use App\Services\Moderation\ModPermissionService as Perm;
use App\Services\TopicService;
use Illuminate\Database\Capsule\Manager as DB;

/**
 * Mod CP şikayet kuyruğu. Liste/detay mod.view_reports, işlem mod.handle_reports (forum kapsamlı).
 * Forum her zaman rapordan -> mesajdan -> konudan sunucuda yeniden türetilir; istemciden gelen forum_id yalnız filtredir
 * ve kapsam dışıysa reddedilir.
 */
class ModReportController extends BaseController
{
    private const PER_PAGE = 25;
    private const BULK_CAP = 500;
    private const STATUSES = [PostReport::STATUS_REVIEWED, PostReport::STATUS_DISMISSED];

    /** Giriş + mod.access_cp. Misafir -> login yönlendirmesi; yetkisiz -> null (çağıran 403 döner). */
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

    /** CSRF başarısızsa flash + yönlendir (exit). */
    private function csrfOr(string $backUrl): void
    {
        if (!core_csrf_valid('mod_report', (string) ($_POST['_token'] ?? ''))) {
            $this->flash('mod_error', core__('common.invalid_csrf'));
            $this->redirect($backUrl);
        }
    }

    private function preview(?Post $p): string
    {
        if (!$p) {
            return '';
        }
        $plain = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) ($p->body_html ?: $p->body)), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        return mb_strlen($plain) > 200 ? mb_substr($plain, 0, 200) . '…' : $plain;
    }

    /** Raporun forumu: mesaj -> konu (silinmişler dahil); mesaj tamamen yoksa rapordaki forum_id. */
    private function reportForum(PostReport $r): ?Forum
    {
        $post = Post::withTrashed()->find((int) $r->post_id);
        $topic = $post ? \App\Models\Topic::withTrashed()->find((int) $post->topic_id) : null;
        return Forum::find($topic ? (int) $topic->forum_id : (int) $r->forum_id);
    }

    // ---------------------------------------------------------------- liste

    public function index(): string
    {
        $u = $this->actor();
        if (!$u) {
            return $this->deny();
        }
        $scope = Perm::forumIdsFor($u, 'mod.view_reports');
        if ($scope === []) {
            return $this->deny();
        }
        $handle = Perm::forumIdsFor($u, 'mod.handle_reports');

        $status = (string) ($_GET['status'] ?? PostReport::STATUS_PENDING);
        if (!in_array($status, [PostReport::STATUS_PENDING, PostReport::STATUS_REVIEWED, PostReport::STATUS_DISMISSED, 'all'], true)) {
            $status = PostReport::STATUS_PENDING;
        }
        $forumId = (int) ($_GET['forum_id'] ?? 0);
        if ($forumId > 0 && $scope !== '*' && !in_array($forumId, $scope, true)) {
            return $this->deny();
        }
        $assigned = in_array($_GET['assigned'] ?? '', ['me', 'none'], true) ? (string) $_GET['assigned'] : '';
        $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['from'] ?? '')) ? (string) $_GET['from'] : '';
        $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['to'] ?? '')) ? (string) $_GET['to'] : '';

        $q = PostReport::query();
        if ($scope !== '*') {
            $q->whereIn('forum_id', $scope);
        }
        if ($status !== 'all') {
            $q->where('status', $status);
        }
        if ($forumId > 0) {
            $q->where('forum_id', $forumId);
        }
        $postId = (int) ($_GET['post_id'] ?? 0);
        if ($postId > 0) {
            $q->where('post_id', $postId);
        }
        if ($assigned === 'me') {
            $q->where('assigned_to', (int) $u->id);
        } elseif ($assigned === 'none') {
            $q->whereNull('assigned_to');
        }
        if ($from !== '') {
            $q->where('created_at', '>=', $from . ' 00:00:00');
        }
        if ($to !== '') {
            $q->where('created_at', '<=', $to . ' 23:59:59');
        }

        $total = (clone $q)->count();
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($pages, max(1, (int) ($_GET['page'] ?? 1)));

        // Sabit sayıda sorgu: rapor + (post, post.user, post.topic, reporter, assignee eager) + forum adları.
        $rows = $q->with([
            'post' => fn ($x) => $x->withTrashed(),
            'post.user:id,username',
            'post.topic' => fn ($x) => $x->withTrashed(),
            'reporter:id,username',
            'assignee:id,username',
        ])->orderByDesc('created_at')->orderByDesc('id')->forPage($page, self::PER_PAGE)->get();

        $forumNames = Forum::query()->when($scope !== '*', fn ($x) => $x->whereIn('id', $scope))->pluck('name', 'id')->all();

        $reports = $rows->map(function ($r) use ($forumNames, $handle) {
            $p = $r->post;
            $t = $p ? $p->topic : null;
            $fid = (int) ($r->forum_id ?: ($t->forum_id ?? 0));
            return (object) [
                'id' => $r->id,
                'post_id' => $r->post_id,
                'reason' => $r->reason,
                'status' => $r->status,
                'created_at' => $r->created_at ? $r->created_at->format('Y-m-d H:i') : '',
                'reviewed_at' => $r->reviewed_at ? $r->reviewed_at->format('Y-m-d H:i') : '',
                'topic_id' => $t ? $t->id : null,
                'body_html' => $p ? $p->body_html : null,
                'body_preview' => $this->preview($p),
                'post_page' => 1,
                'post_author_id' => $p ? $p->user_id : null,
                'topic_title' => $t ? $t->title : null,
                'topic_slug' => $t ? $t->slug : null,
                'reporter_username' => $r->reporter ? $r->reporter->username : null,
                'post_author_username' => $p && $p->user ? $p->user->username : null,
                'forum_id' => $fid,
                'forum_name' => $forumNames[$fid] ?? '',
                'assigned_to' => $r->assigned_to,
                'assigned_username' => $r->assignee ? $r->assignee->username : null,
                'resolution_note' => $r->resolution_note,
                'post_deleted' => $p && $p->deleted_at !== null,
                'can_handle' => $handle === '*' || in_array($fid, $handle, true),
            ];
        })->all();

        $filters = ['status' => $status, 'forum_id' => $forumId ?: '', 'assigned' => $assigned, 'from' => $from, 'to' => $to];
        $qs = http_build_query(array_filter($filters, static fn ($v) => $v !== '' && $v !== 0));

        return $this->layout('moderation/reports', [
            'reports' => $reports,
            'stats' => $this->getStats(),
            'pageTitle' => lang('mod.page_title_reports'),
            'canEditPost' => $handle === '*' || $handle !== [],
            'modNavActive' => 'reports',
            'filters' => $filters,
            'forumOptions' => $forumNames,
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
            'qs' => $qs,
            'canHandleAny' => $handle === '*' || $handle !== [],
        ], false);
    }

    // ---------------------------------------------------------------- detay

    public function show(string $id): string
    {
        $u = $this->actor();
        if (!$u) {
            return $this->deny();
        }
        $r = PostReport::with(['reporter:id,username', 'assignee:id,username', 'reviewedByUser:id,username'])->find((int) $id);
        if (!$r) {
            return $this->deny(404);
        }
        try {
            $forum = Perm::assertCan($u, 'mod.view_reports', $this->reportForum($r), 'report_view');
        } catch (ModAuthException $e) {
            return $this->deny($e->getCode() === 404 ? 404 : 403);
        }
        $post = Post::withTrashed()->with(['user', 'topic' => fn ($x) => $x->withTrashed()])->find((int) $r->post_id);
        $others = PostReport::with('reporter:id,username')->where('post_id', (int) $r->post_id)->where('id', '!=', (int) $r->id)
            ->orderByDesc('created_at')->limit(50)->get();
        $caps = Perm::capsFor($u, $forum);
        $author = $post ? $post->user : null;

        return $this->layout('moderation/report_show', [
            'pageTitle' => lang('modq.report_title', ['id' => $r->id]),
            'report' => $r,
            'post' => $post,
            'topic' => $post ? $post->topic : null,
            'forum' => $forum,
            'others' => $others,
            'caps' => $caps,
            'author' => $author,
            'canActOnAuthor' => $author ? Perm::canActOnUser($u, $author) : false,
            'modNavActive' => 'reports',
        ], false);
    }

    // ---------------------------------------------------------------- tekil işlemler

    public function assign(string $id): string
    {
        $u = $this->actor();
        if (!$u) {
            return $this->deny();
        }
        $back = core_url('moderation/reports/' . (int) $id);
        $this->csrfOr($back);
        $r = PostReport::find((int) $id);
        if (!$r) {
            return $this->deny(404);
        }
        try {
            $forum = Perm::assertCan($u, 'mod.handle_reports', $this->reportForum($r), 'report_assign');
        } catch (ModAuthException $e) {
            return $this->deny($e->getCode() === 404 ? 404 : 403);
        }
        $to = (($_POST['to'] ?? 'me') === 'none') ? null : (int) $u->id;
        DB::connection()->transaction(function () use ($r, $to, $u, $forum) {
            PostReport::where('id', $r->id)->update(['assigned_to' => $to]);
            ModLogService::record($u, $to === null ? 'report_unassign' : 'report_assign', 'report', (int) $r->id, (int) $forum->id, null, null, null, ['post_id' => (int) $r->post_id]);
        });
        $this->flash('mod_ok', lang($to === null ? 'modq.unassigned_ok' : 'modq.assigned_ok'));
        $this->redirect($back);
        return '';
    }

    /** POST reports/{id}/resolve: status (reviewed|dismissed), note, post_action ('' | delete_post). */
    public function resolve(string $id): string
    {
        $status = (string) ($_POST['status'] ?? '');
        return $this->resolveStatus($id, $status);
    }

    /** Eski route'lar (reviewed/dismiss) ve resolve ortak gövdesi. */
    public function resolveStatus(string $id, string $status): string
    {
        $u = $this->actor();
        if (!$u) {
            return $this->deny();
        }
        $fromShow = isset($_POST['from_show']);
        $back = core_url($fromShow ? 'moderation/reports/' . (int) $id : 'moderation/reports');
        $this->csrfOr($back);
        if (!in_array($status, self::STATUSES, true)) {
            $this->flash('mod_error', lang('modq.bad_status'));
            $this->redirect($back);
        }
        $r = PostReport::find((int) $id);
        if (!$r) {
            return $this->deny(404);
        }
        try {
            $forum = Perm::assertCan($u, 'mod.handle_reports', $this->reportForum($r), 'report_resolve');
        } catch (ModAuthException $e) {
            return $this->deny($e->getCode() === 404 ? 404 : 403);
        }
        $note = mb_substr(trim(strip_tags((string) ($_POST['note'] ?? ''))), 0, 500) ?: null;
        $deletePost = (($_POST['post_action'] ?? '') === 'delete_post');
        $post = $deletePost ? Post::withTrashed()->find((int) $r->post_id) : null;
        if ($deletePost) {
            try {
                if (!$post) {
                    throw new \DomainException('gone');
                }
                Perm::assertCan($u, 'mod.delete_post', $post, 'report_delete_post');
            } catch (ModAuthException $e) {
                return $this->deny($e->getCode() === 404 ? 404 : 403);
            } catch (\DomainException $e) {
                $deletePost = false;
            }
        }
        $now = \now();
        try {
            DB::connection()->transaction(function () use ($r, $status, $note, $u, $forum, $deletePost, $post, $now) {
                if ($deletePost && $post && $post->deleted_at === null) {
                    (new TopicService())->deletePost($post, $u, $note); // kendi günlüğünü yazar (post_delete)
                }
                $upd = ['status' => $status, 'reviewed_at' => $now, 'reviewed_by' => (int) $u->id, 'resolution_note' => $note];
                $n = PostReport::where('id', $r->id)->where('status', PostReport::STATUS_PENDING)->update($upd);
                if ($n > 0) {
                    ModLogService::record($u, 'report_' . ($status === PostReport::STATUS_REVIEWED ? 'resolve' : 'dismiss'), 'report', (int) $r->id, (int) $forum->id, null, null, $note, ['post_id' => (int) $r->post_id, 'post_deleted' => $deletePost]);
                }
                if ($deletePost) { // silinen mesajın diğer bekleyen raporları da kapanır
                    PostReport::where('post_id', $r->post_id)->where('status', PostReport::STATUS_PENDING)->update($upd);
                }
            });
        } catch (\DomainException $e) {
            $this->flash('mod_error', lang('modq.delete_first_post'));
            $this->redirect($back);
        }
        $this->flash('mod_ok', lang($status === PostReport::STATUS_REVIEWED ? 'mod.report_reviewed' : 'mod.report_rejected'));
        $this->redirect($back);
        return '';
    }

    // ---------------------------------------------------------------- uyumluluk (eski web.php route'ları)

    /** POST /moderation/reports/{id}/reviewed (eski route). */
    public function reviewed(string $id): string
    {
        return $this->resolveStatus($id, PostReport::STATUS_REVIEWED);
    }

    /** POST /moderation/reports/{id}/dismiss (eski route). */
    public function dismiss(string $id): string
    {
        return $this->resolveStatus($id, PostReport::STATUS_DISMISSED);
    }

    /** POST /moderation/reports/bulk-reviewed (eski route). */
    public function bulkReviewed(): string
    {
        return $this->runBulk(PostReport::STATUS_REVIEWED);
    }

    /** POST /moderation/reports/bulk-dismiss (eski route). */
    public function bulkDismiss(): string
    {
        return $this->runBulk(PostReport::STATUS_DISMISSED);
    }

    // ---------------------------------------------------------------- toplu

    /** POST reports/bulk: bulk_action = reviewed|dismissed|assign_me, report_ids[] veya apply_all=1. */
    public function bulk(): string
    {
        $act = (string) ($_POST['bulk_action'] ?? '');
        if ($act === 'assign_me') {
            return $this->runBulk('assign_me');
        }
        return $this->runBulk($act);
    }

    /** Eski bulk-reviewed / bulk-dismiss route'ları. */
    public function bulkStatus(string $status): string
    {
        return $this->runBulk($status);
    }

    private function runBulk(string $action): string
    {
        $u = $this->actor();
        if (!$u) {
            return $this->deny();
        }
        $back = core_url('moderation/reports');
        $this->csrfOr($back);
        if (!in_array($action, [...self::STATUSES, 'assign_me'], true)) {
            $this->flash('mod_error', lang('modq.bad_status'));
            $this->redirect($back);
        }
        $scope = Perm::forumIdsFor($u, 'mod.handle_reports');
        if ($scope === []) {
            return $this->deny();
        }
        $applyAll = (string) ($_POST['apply_all'] ?? '') === '1';
        $ids = [];
        foreach ((array) ($_POST['report_ids'] ?? []) as $v) {
            if ((int) $v > 0) {
                $ids[(int) $v] = true;
            }
        }
        $ids = array_keys($ids);
        if (!$applyAll && $ids === []) {
            $this->flash('mod_error', lang('mod.bulk_nothing_selected'));
            $this->redirect($back);
        }
        // Forum, post -> konu zincirinden sunucuda türetilir (rapordaki forum_id yalnız mesaj hiç yoksa yedek).
        $fid = 'COALESCE(t.forum_id, r.forum_id)';
        $q = DB::table('post_reports as r')
            ->leftJoin('posts as p', 'p.id', '=', 'r.post_id')
            ->leftJoin('topics as t', 't.id', '=', 'p.topic_id')
            ->where('r.status', PostReport::STATUS_PENDING)
            ->selectRaw("r.id, r.post_id, $fid AS fid")
            ->orderBy('r.id')->limit(self::BULK_CAP);
        if (!$applyAll) {
            $q->whereIn('r.id', $ids);
        }
        if ($scope !== '*') {
            $q->whereRaw("$fid IN (" . implode(',', array_map('intval', $scope)) . ')');
        }
        $rows = $q->get();
        $now = \now();
        DB::connection()->transaction(function () use ($rows, $action, $u, $now) {
            foreach ($rows as $row) {
                if ($action === 'assign_me') {
                    PostReport::where('id', $row->id)->update(['assigned_to' => (int) $u->id]);
                    ModLogService::record($u, 'report_assign', 'report', (int) $row->id, (int) $row->fid, null, null, null, ['bulk' => true]);
                } else {
                    PostReport::where('id', $row->id)->where('status', PostReport::STATUS_PENDING)->update(['status' => $action, 'reviewed_at' => $now, 'reviewed_by' => (int) $u->id]);
                    ModLogService::record($u, 'report_' . ($action === PostReport::STATUS_REVIEWED ? 'resolve' : 'dismiss'), 'report', (int) $row->id, (int) $row->fid, null, null, null, ['bulk' => true, 'post_id' => (int) $row->post_id]);
                }
            }
        });
        $count = $rows->count();
        $skipped = $applyAll ? 0 : count($ids) - $count;
        if ($count === 0) {
            $this->flash('mod_ok', lang('mod.bulk_no_changes'));
        } else {
            $key = ['reviewed' => 'mod.bulk_reports_reviewed', 'dismissed' => 'mod.bulk_reports_dismissed', 'assign_me' => 'modq.bulk_assigned'][$action];
            $this->flash('mod_ok', lang($key, ['count' => $count]) . ($skipped > 0 ? ' ' . lang('modq.bulk_skipped', ['count' => $skipped]) : ''));
        }
        $this->redirect($back);
        return '';
    }
}
