<?php

declare(strict_types=1);

namespace Modules\Articles\Controllers;

use App\Controllers\AdminController;
use App\Models\Category;
use App\Models\Forum;
use App\Models\Topic;
use Modules\Contrib\Models\Suggestion;

/** Makale yönetim özeti: son makaleler + makale kategorileri. İçerik düzenleme konu/moderasyon yığınını kullanır. */
class AdminArticleController extends AdminController
{
    public function index(): string
    {
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $per = 30;
        $filterForum = (int) ($_GET['forum_id'] ?? 0);
        $q = Topic::query()->where('type', 'article');
        if ($filterForum > 0) {
            $q->where('forum_id', $filterForum);
        }
        $total = (clone $q)->count();
        $items = $q->with(['user:id,username', 'forum:id,name,slug'])
            ->orderByDesc('id')->forPage($page, $per)
            ->get(['id', 'title', 'slug', 'user_id', 'forum_id', 'created_at', 'view_count']);

        return $this->view('@Articles/admin/index', [
            'pageTitle' => lang('admin.articles.title'),
            'items' => $items,
            'categories' => Category::articleCategories()->orderBy('sort_order')->get(['id', 'name', 'slug']),
            'articleForums' => ($ids = Category::articleCategories()->pluck('id')->all()) ? Forum::whereIn('category_id', $ids)->orderBy('name')->get(['id', 'name']) : [],
            's' => [
                'comments' => $this->getSetting('article_comments_enabled', '1') === '1',
                'forum' => (int) $this->getSetting('article_forum_id', '0'),
                'view' => $this->getSetting('articles_view_mode', 'list'),
            ],
            'pendingSuggestions' => Suggestion::where('target_type', 'article')->where('status', 'pending')->count(),
            'csrf' => core_csrf_field('admin_articles'),
            'flashOk' => $this->app->session()->getFlashBag()->get('articles_ok')[0] ?? null,
            'filterForum' => $filterForum,
            'bulkFlash' => $this->app->session()->getFlashBag()->get('articles_bulk')[0] ?? null,
            'page' => $page,
            'pages' => (int) ceil($total / $per),
            'total' => $total,
            'adminPath' => env('ADMIN_PATH', 'admin'),
        ]);
    }

    public function update(): void
    {
        $back = core_url(env('ADMIN_PATH', 'admin') . '/articles-admin');
        if (core_csrf_valid('admin_articles', (string) ($_POST['_token'] ?? ''))) {
            $this->setSetting('article_comments_enabled', ($_POST['article_comments_enabled'] ?? '') === '1' ? '1' : '0', 'portal');
            $this->setSetting('article_forum_id', (string) max(0, (int) ($_POST['article_forum_id'] ?? 0)), 'portal');
            $this->setSetting('articles_view_mode', ($_POST['articles_view_mode'] ?? '') === 'grid' ? 'grid' : 'list', 'portal');
            $this->app->session()->getFlashBag()->add('articles_ok', lang('admin.common.saved'));
        }
        $this->redirect($back);
    }

    /** Toplu işlem: taşı (yalnız makale forumları), sil, kilitle, kilidi aç. Yetki/log TopicBulkModerationService'te. */
    public function bulk(): void
    {
        $back = core_url(env('ADMIN_PATH', 'admin') . '/articles-admin');
        $user = $this->app->auth()->user();
        $action = (string) ($_POST['action'] ?? '');
        $ids = array_map('intval', is_array($_POST['ids'] ?? null) ? $_POST['ids'] : []);
        $flash = $this->app->session()->getFlashBag();
        if (!$user || !core_csrf_valid('admin_articles', (string) ($_POST['_token'] ?? '')) || !in_array($action, ['move', 'delete', 'lock', 'unlock'], true) || $ids === []) {
            $flash->add('articles_bulk', lang('admin.articles.bulk_invalid'));
            $this->redirect($back);
        }
        // Yalnız gerçekten makale olan konular (istemci id listesine güvenilmez)
        $ids = Topic::query()->where('type', 'article')->whereIn('id', $ids)->pluck('id')->all();
        try {
            (new \App\Services\TopicBulkModerationService($this->app))->apply($user, $action, $ids, $action === 'move' ? (int) ($_POST['target_forum_id'] ?? 0) : null);
            $flash->add('articles_bulk', lang('admin.articles.bulk_done', ['n' => count($ids)]));
        } catch (\Throwable $e) {
            $flash->add('articles_bulk', lang('admin.articles.bulk_invalid'));
        }
        $this->redirect($back);
    }
}
