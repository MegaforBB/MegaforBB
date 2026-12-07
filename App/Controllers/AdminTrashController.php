<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\Post;
use App\Models\Topic;
use App\Services\Moderation\ModAuthException;
use App\Services\Moderation\ModLogService;
use App\Services\Moderation\ModPermissionService;

/**
 * Admin çöp kutusu: soft-delete edilmiş konu ve mesajları yönetir.
 * Topic and Post models use SoftDeletes trait; restore/forceDelete via Eloquent.
 */
class AdminTrashController extends AdminController
{
    public function index(): string
    {
        $user = $this->app->auth()->user();
        $scope = ModPermissionService::forumIdsFor($user, 'mod.view_deleted');
        if ($scope === []) {
            $this->forbidden();
        }

        $deletedTopics = [];
        $deletedPosts = [];

        try {
            $deletedTopics = Topic::onlyTrashed()
                ->when($scope !== '*', fn ($q) => $q->whereIn('forum_id', $scope))
                ->with('deletedByUser:id,username')
                ->orderByDesc('deleted_at')
                ->limit(100)
                ->get()
                ->all();
        } catch (\Throwable $e) {
        }

        try {
            $deletedPosts = Post::onlyTrashed()
                ->when($scope !== '*', fn ($q) => $q->whereIn('topic_id', Topic::withTrashed()->whereIn('forum_id', $scope)->select('id')))
                ->with(['topic:id,title', 'deletedByUser:id,username'])
                ->orderByDesc('deleted_at')
                ->limit(100)
                ->get()
                ->all();
        } catch (\Throwable $e) {
        }

        return $this->view('trash', [
            'topics' => $deletedTopics,
            'posts' => $deletedPosts,
            'pageTitle' => lang('admin.trash.title'),
        ]);
    }

    /** Forum kapsamı sunucuda konudan türetilir; yetki/bulunamama => 403. */
    private function assertScope($user, string $key, ?Topic $topic, string $action): void
    {
        try {
            ModPermissionService::assertCan($user, $key, $topic, $action);
        } catch (ModAuthException $e) {
            $this->forbidden();
        }
    }

    public function restore(string $type, string $id): string
    {
        $user = $this->app->auth()->user();
        $this->requireAnyPerm($type === 'post' ? 'mod.undelete_post' : 'mod.undelete_thread');

        if (!core_csrf_valid('trash_action', (string) ($_POST['_token'] ?? ''))) {
            $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/trash'));
            return '';
        }

        $idInt = (int) $id;

        if ($type === 'topic') {
            $topic = Topic::onlyTrashed()->find($idInt);
            if ($topic) {
                $this->assertScope($user, 'mod.undelete_thread', $topic, 'thread_restore');
                $topic->restore();
                $topic->update(['deleted_by' => null]);
                ModLogService::record($user, 'thread_restore', 'topic', (int) $topic->id, (int) $topic->forum_id, (int) $topic->id);
            }
        } elseif ($type === 'post') {
            $post = Post::onlyTrashed()->find($idInt);
            if ($post) {
                $this->assertScope($user, 'mod.undelete_post', Topic::withTrashed()->find((int) $post->topic_id), 'post_restore');
                $post->restore();
                $post->update(['deleted_by' => null]);
                ModLogService::record($user, 'post_restore', 'post', (int) $post->id, null, (int) $post->topic_id);
            }
        }

        $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/trash'));
        return '';
    }

    public function purge(string $type, string $id): string
    {
        $this->requireAdmin();
        $user = $this->app->auth()->user();

        if (!core_csrf_valid('trash_action', (string) ($_POST['_token'] ?? ''))) {
            $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/trash'));
            return '';
        }

        $idInt = (int) $id;

        if ($type === 'topic') {
            $topic = Topic::withTrashed()->find($idInt);
            if ($topic) {
                Post::where('topic_id', $idInt)->withTrashed()->forceDelete();
                $topic->forceDelete();
                ModLogService::record($user, 'thread_purge', 'topic', $idInt, (int) $topic->forum_id);
            }
        } elseif ($type === 'post') {
            $post = Post::withTrashed()->find($idInt);
            if ($post) {
                $post->forceDelete();
                ModLogService::record($user, 'post_purge', 'post', $idInt, null, (int) $post->topic_id);
            }
        }

        $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/trash'));
        return '';
    }

    /**
     * Çöpteki tüm soft-delete edilmiş konu ve mesajları kalıcı siler (sadece süper admin).
     */
    public function emptyTrash(): string
    {
        $this->requireAdmin();
        $user = $this->app->auth()->user();

        if (!core_csrf_valid('trash_empty', (string) ($_POST['_token'] ?? ''))) {
            $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/trash'));
            return '';
        }

        ModLogService::record($user, 'trash_empty', 'forum');
        try {
            $topicIds = Topic::onlyTrashed()->pluck('id')->all();
            foreach ($topicIds as $topicId) {
                Post::where('topic_id', $topicId)->withTrashed()->forceDelete();
                Topic::withTrashed()->where('id', $topicId)->forceDelete();
            }
            Post::onlyTrashed()->forceDelete();
        } catch (\Throwable $e) {
            // Log and continue or redirect with error
        }

        $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/trash'));
        return '';
    }
}
