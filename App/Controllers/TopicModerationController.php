<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\Forum;
use App\Models\Post;
use App\Models\Topic;
use App\Models\User;
use App\Services\Moderation\ModAuthException;
use App\Services\Moderation\ModPermissionService as Perm;
use App\Services\TopicBulkModerationService;
use App\Services\TopicService;
use Illuminate\Database\Capsule\Manager as DB;

/**
 * Tekil konu/mesaj moderasyon uçları (sunucu tarafı; UI WP3'te modCaps ile bağlanır).
 * Yetki: ModPermissionService TEK geçit; forum her zaman nesneden sunucuda türetilir (ID'den gelen forum_id yok).
 * Her eylem TopicService üzerinden yapılır (sayaç sync + olaylar + moderation_logs aynı transaction'da).
 */
class TopicModerationController extends BaseController
{
    private const INLINE_CAP = 100;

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
        if (!core_csrf_valid('mod_inline', (string) ($_POST['_token'] ?? ''))) {
            $this->flash('mod_error', core__('common.invalid_csrf'));
            $this->redirect($backUrl);
        }
    }

    private function topicUrl(Topic|int|null $topic): string
    {
        return core_url('topic/' . topic_url_path_by_id($topic instanceof Topic ? (int) $topic->id : (int) $topic));
    }

    // ------------------------------------------------------------- JSON toplu (inline)

    /**
     * POST /moderation/inline — gövde: action, ids[], _token. JSON döner: {ok, done, skipped}.
     * action: post_delete|post_restore|post_approve|post_unapprove|topic_delete|topic_restore|topic_approve|topic_unapprove
     */
    public function inline(): void
    {
        // NOT: ApiResponse::send() exit etmez; her hata yanıtından sonra return ZORUNLU.
        // (Aksi halde yürütme devam eder ve yetkisiz istek yine işlenir.)
        $u = $this->app->auth()->user();
        if (!$u || !Perm::canAccessCp($u)) {
            $this->json(['ok' => false, 'error' => 'forbidden'], 403);
            return;
        }
        if (!core_csrf_valid('mod_inline', (string) ($_POST['_token'] ?? ''))) {
            $this->json(['ok' => false, 'error' => 'csrf'], 419);
            return;
        }

        $map = [
            'post_delete' => ['post', 'mod.delete_post', 'delete'],
            'post_restore' => ['post', 'mod.undelete_post', 'restore'],
            'post_approve' => ['post', 'mod.approve_post', 'approve'],
            'post_unapprove' => ['post', 'mod.approve_post', 'unapprove'],
            'topic_delete' => ['topic', 'mod.delete_thread', 'delete'],
            'topic_restore' => ['topic', 'mod.undelete_thread', 'restore'],
            'topic_approve' => ['topic', 'mod.approve_thread', 'approve'],
            'topic_unapprove' => ['topic', 'mod.approve_thread', 'unapprove'],
        ];
        $action = (string) ($_POST['action'] ?? '');
        if (!isset($map[$action])) {
            $this->json(['ok' => false, 'error' => 'unknown_action'], 400);
            return;
        }
        [$type, $permKey, $op] = $map[$action];
        if (Perm::forumIdsFor($u, $permKey) === []) { // hiçbir forumda yetki yok; kapsam her id için assertCan ile
            \App\Services\Moderation\ModLogService::denied($u, $action);
            $this->json(['ok' => false, 'error' => 'forbidden'], 403);
            return;
        }

        $ids = [];
        foreach ((array) ($_POST['ids'] ?? []) as $v) {
            if ((int) $v > 0) {
                $ids[(int) $v] = true;
            }
        }
        $ids = array_slice(array_keys($ids), 0, self::INLINE_CAP);

        $svc = new TopicService();
        $done = 0;
        $skipped = 0;
        $reason = trim((string) ($_POST['reason'] ?? '')) ?: null;
        foreach ($ids as $id) {
            try {
                $subject = $type === 'post' ? Post::withTrashed()->find($id) : Topic::withTrashed()->find($id);
                if (!$subject) {
                    $skipped++;
                    continue;
                }
                Perm::assertCan($u, $permKey, $subject, $action);
                $ok = match ($op) {
                    'delete' => $type === 'post' ? $svc->deletePost($subject, $u, $reason) : $svc->deleteTopic($subject, (int) $u->id, true, $reason),
                    'restore' => $type === 'post' ? $svc->restorePost($subject, $u, $reason) : $svc->restoreTopic($subject, $u, $reason),
                    'approve' => $type === 'post' ? $svc->approvePost($subject, $u, $reason) : $svc->approveTopic($subject, $u, $reason),
                    'unapprove' => $type === 'post' ? $svc->unapprovePost($subject, $u, $reason) : $svc->unapproveTopic($subject, $u, $reason),
                };
                $ok ? $done++ : $skipped++;
            } catch (ModAuthException $e) {
                $skipped++;
            } catch (\DomainException $e) {
                $skipped++;
            }
        }
        $this->json(['ok' => true, 'done' => $done, 'skipped' => $skipped]);
    }

    // ------------------------------------------------------------- mesaj eylemleri

    /** POST /post/{id}/delete */
    public function deletePost(string $id): string
    {
        return $this->runPostAction((int) $id, 'mod.delete_post', 'delete', 'mod.delete_post');
    }

    /** POST /post/{id}/restore */
    public function restorePost(string $id): string
    {
        return $this->runPostAction((int) $id, 'mod.undelete_post', 'restore', 'mod.undelete_post');
    }

    /** POST /post/{id}/hard-delete — gerekçe zorunlu. */
    public function hardDeletePost(string $id): string
    {
        return $this->runPostAction((int) $id, 'mod.hard_delete_post', 'hard_delete', 'mod.hard_delete_post', true);
    }

    /** POST /post/{id}/approve */
    public function approvePost(string $id): string
    {
        return $this->runPostAction((int) $id, 'mod.approve_post', 'approve', 'mod.approve_post');
    }

    /** POST /post/{id}/unapprove */
    public function unapprovePost(string $id): string
    {
        return $this->runPostAction((int) $id, 'mod.approve_post', 'unapprove', 'mod.approve_post');
    }

    private function runPostAction(int $id, string $permKey, string $op, string $logAction, bool $reasonRequired = false): string
    {
        $u = $this->actor();
        if (!$u) {
            return $this->deny();
        }
        $post = Post::withTrashed()->find($id);
        $back = $post ? $this->topicUrl((int) $post->topic_id) . '#post-' . $id : core_url('');
        $this->csrfOr($back);
        $reason = trim((string) ($_POST['reason'] ?? ''));
        if ($reasonRequired && $reason === '') {
            $this->flash('mod_error', lang('error.reason_required'));
            $this->redirect($back);
        }
        try {
            Perm::assertCan($u, $permKey, $post, $logAction);
        } catch (ModAuthException $e) {
            return $this->deny($e->getCode() === 404 ? 404 : 403);
        }
        $svc = new TopicService();
        try {
            match ($op) {
                'delete' => $svc->deletePost($post, $u, $reason ?: null),
                'restore' => $svc->restorePost($post, $u, $reason ?: null),
                'hard_delete' => $svc->hardDeletePost($post, $u, $reason ?: null),
                'approve' => $svc->approvePost($post, $u, $reason ?: null),
                'unapprove' => $svc->unapprovePost($post, $u, $reason ?: null),
            };
            $this->flash('mod_ok', lang('mod.action_done'));
        } catch (\DomainException $e) {
            $this->flash('mod_error', lang('modq.delete_first_post'));
        }
        $this->redirect($back);
        return '';
    }

    // ------------------------------------------------------------- konu eylemleri

    /** POST /topic/{id}/approve */
    public function approveTopic(string $id): string
    {
        return $this->runTopicAction((int) $id, 'mod.approve_thread', 'approve', 'mod.approve_thread');
    }

    /** POST /topic/{id}/unapprove */
    public function unapproveTopic(string $id): string
    {
        return $this->runTopicAction((int) $id, 'mod.approve_thread', 'unapprove', 'mod.approve_thread');
    }

    /** POST /topic/{id}/restore */
    public function restoreTopic(string $id): string
    {
        return $this->runTopicAction((int) $id, 'mod.undelete_thread', 'restore', 'mod.undelete_thread');
    }

    /** POST /topic/{id}/hard-delete — gerekçe zorunlu. */
    public function hardDeleteTopic(string $id): string
    {
        return $this->runTopicAction((int) $id, 'mod.hard_delete_thread', 'hard_delete', 'mod.hard_delete_thread', true);
    }

    private function runTopicAction(int $id, string $permKey, string $op, string $logAction, bool $reasonRequired = false): string
    {
        $u = $this->actor();
        if (!$u) {
            return $this->deny();
        }
        $topic = Topic::withTrashed()->find($id);
        $back = $topic ? $this->topicUrl($topic) : core_url('');
        $this->csrfOr($back);
        $reason = trim((string) ($_POST['reason'] ?? ''));
        if ($reasonRequired && $reason === '') {
            $this->flash('mod_error', lang('error.reason_required'));
            $this->redirect($back);
        }
        try {
            Perm::assertCan($u, $permKey, $topic, $logAction);
        } catch (ModAuthException $e) {
            return $this->deny($e->getCode() === 404 ? 404 : 403);
        }
        if ($op === 'hard_delete' && $reason === '') {
            $this->flash('mod_error', lang('error.reason_required'));
            $this->redirect($back);
        }
        $svc = new TopicService();
        try {
            match ($op) {
                'approve' => $svc->approveTopic($topic, $u, $reason ?: null),
                'unapprove' => $svc->unapproveTopic($topic, $u, $reason ?: null),
                'restore' => $svc->restoreTopic($topic, $u, $reason ?: null),
                'hard_delete' => $svc->hardDeleteTopic($topic, $u, $reason),
            };
            $this->flash('mod_ok', lang('mod.action_done'));
        } catch (\DomainException $e) {
            $this->flash('mod_error', lang('error.internal_error'));
        }
        // Kalıcı silmede konu gitti; liste veya anasayfaya dön.
        $this->redirect($op === 'hard_delete' ? core_url('') : $back);
        return '';
    }

    // ------------------------------------------------------------- konu bölme

    /** GET /topic/{id}/split?posts=1,2,3 — bölme formu. */
    public function splitForm(string $id): string
    {
        $u = $this->actor();
        if (!$u) {
            return $this->deny();
        }
        $topic = Topic::query()->where('id', (int) $id)->whereNull('deleted_at')->first();
        if (!$topic) {
            return $this->deny(404);
        }
        try {
            Perm::assertCan($u, 'mod.split_thread', $topic, 'thread_split');
        } catch (ModAuthException $e) {
            return $this->deny($e->getCode() === 404 ? 404 : 403);
        }

        $requested = [];
        foreach (explode(',', (string) ($_GET['posts'] ?? '')) as $v) {
            if ((int) $v > 0) {
                $requested[(int) $v] = true;
            }
        }
        $posts = Post::query()->where('topic_id', (int) $topic->id)->whereNull('deleted_at')
            ->orderBy('id')->get(['id', 'user_id', 'body', 'body_html', 'is_first_post'])
            ->map(fn ($p) => (object) [
                'id' => (int) $p->id,
                'author' => $p->user->username ?? null,
                'preview' => mb_substr(trim(strip_tags((string) ($p->body_html ?: $p->body))), 0, 120),
                'is_first' => (bool) $p->is_first_post,
                'checked' => isset($requested[(int) $p->id]) && !$p->is_first_post,
            ])->all();

        // moveTargets statik değil; hedef forum listesi bölme yetkisi olan forumlardan gelir.
        $targets = (new TopicBulkModerationService($this->app))->moveTargets($u, 'mod.split_thread');

        return $this->layout('moderation/split', [
            'pageTitle' => lang('mod.split_title'),
            'topic' => $topic,
            'posts' => $posts,
            'targetForums' => $targets,
            'backUrl' => $this->topicUrl($topic),
        ], false);
    }

    /** POST /topic/{id}/split — post_ids[], title, target_forum_id. Kaynak+Hedef forumda yetki zorunlu. */
    public function split(string $id): string
    {
        $u = $this->actor();
        if (!$u) {
            return $this->deny();
        }
        $topic = Topic::query()->where('id', (int) $id)->whereNull('deleted_at')->first();
        $back = $topic ? $this->topicUrl($topic) : core_url('');
        $this->csrfOr($back);
        if (!$topic) {
            return $this->deny(404);
        }
        try {
            Perm::assertCan($u, 'mod.split_thread', $topic, 'thread_split');
        } catch (ModAuthException $e) {
            return $this->deny($e->getCode() === 404 ? 404 : 403);
        }

        $postIds = [];
        foreach ((array) ($_POST['post_ids'] ?? []) as $v) {
            if ((int) $v > 0) {
                $postIds[(int) $v] = true;
            }
        }
        $postIds = array_keys($postIds);
        $title = trim((string) ($_POST['title'] ?? ''));
        $targetId = (int) ($_POST['target_forum_id'] ?? 0);
        $target = Forum::find($targetId);

        if ($postIds === [] || $title === '' || !$target) {
            $this->flash('mod_error', lang('mod.split_invalid'));
            $this->redirect(core_url('topic/' . (int) $topic->id . '/split?posts=' . implode(',', $postIds)));
        }
        try {
            Perm::assertCan($u, 'mod.split_thread', $target, 'thread_split');
        } catch (ModAuthException $e) {
            return $this->deny($e->getCode() === 404 ? 404 : 403);
        }

        // Seçilen mesajlar gerçekten bu konuda mı (sunucuda doğrula; ilk mesaj hariç)?
        $valid = Post::query()->where('topic_id', (int) $topic->id)->whereNull('deleted_at')->where('is_first_post', 0)
            ->whereIn('id', $postIds)->pluck('id')->all();
        if ($valid === []) {
            $this->flash('mod_error', lang('mod.split_invalid'));
            $this->redirect(core_url('topic/' . (int) $topic->id . '/split'));
        }

        $svc = new TopicService();
        try {
            $new = $svc->splitTopic($topic, $valid, $title, $target, $u);
            $this->flash('mod_ok', lang('mod.split_done'));
            $this->redirect($this->topicUrl($new));
        } catch (\DomainException $e) {
            $this->flash('mod_error', lang('mod.split_invalid'));
            $this->redirect($this->topicUrl($topic));
        }
        return '';
    }
}
