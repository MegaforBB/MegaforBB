<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Forum;
use App\Models\Topic;
use App\Models\User;
use App\Services\Moderation\ModLogService;
use App\Services\Moderation\ModPermissionService;
use Forecor\Core\Application;
use Illuminate\Database\Capsule\Manager as DB;

/**
 * Toplu konu moderasyonu (forum listesi + POST /moderation/inline).
 * Yetki: ModPermissionService (forum kapsamlı mod.* izinleri; admin kısa devre). Forum her zaman konudan sunucuda türetilir;
 * kapsam dışı konular sessizce atlanır (skipped) ve `bulk_<eylem>_denied` olarak günlüğe yazılır.
 * Her konu için ModLogService kaydı (batch SQL eylemlerinde aynı transaction içinde).
 */
class TopicBulkModerationService
{
    /** eylem => gereken izin anahtarı. Gizle/Göster = is_private (personel ve sahibi görür). */
    public const ACTIONS = [
        'move' => 'mod.move_thread',
        'delete' => 'mod.delete_thread',
        'lock' => 'mod.lock_thread',
        'unlock' => 'mod.lock_thread',
        'hide' => 'mod.hide_thread',
        'show' => 'mod.hide_thread',
        'sticky' => 'mod.stick_thread',
        'unsticky' => 'mod.stick_thread',
        'restore' => 'mod.undelete_thread',
        'hard_delete' => 'mod.hard_delete_thread',
        'approve' => 'mod.approve_thread',
        'unapprove' => 'mod.approve_thread',
        'merge' => 'mod.merge_thread',
    ];

    /** Forum listesi araç çubuğunda gösterilen (eski) eylemler; yeni olanlar yalnız /moderation/inline üzerinden. */
    public const LIST_ACTIONS = ['move', 'delete', 'lock', 'unlock', 'hide', 'show', 'sticky', 'unsticky'];

    public const MAX_IDS = 500;
    public const MAX_CHUNK = 200;

    private ?Application $app;

    public function __construct(?Application $app = null)
    {
        $this->app = $app;
    }

    /** Kullanıcının bu forumda yapabildiği eylemler ($all=false: yalnız forum listesi eylemleri). */
    public function allowedActions(?User $user, Forum $forum, bool $all = false): array
    {
        if (!$user) {
            return [];
        }
        $out = [];
        foreach (self::ACTIONS as $action => $perm) {
            if (($all || in_array($action, self::LIST_ACTIONS, true)) && ModPermissionService::can($user, $perm, $forum)) {
                $out[] = $action;
            }
        }
        return $out;
    }

    /** Hedef forum seçici için ($perm iznine sahip olunan) forumlar. */
    /** Makale kategorisine (is_article_category) bağlı forum id'leri. İstek içi önbellekli. @return array<int,true> */
    public static function articleForumIds(): array
    {
        static $ids = null;
        if ($ids === null) {
            $ids = [];
            $catIds = \App\Models\Category::articleCategories()->pluck('id')->all();
            if ($catIds !== []) {
                foreach (Forum::whereIn('category_id', $catIds)->pluck('id') as $id) {
                    $ids[(int) $id] = true;
                }
            }
        }
        return $ids;
    }

    /** Konu türü ile hedef forum uyumlu mu? Makale yalnız makale forumuna, diğer konular makale olmayan forumlara taşınır. */
    public static function typeFitsForum(string $topicType, int $forumId): bool
    {
        return ($topicType === 'article') === isset(self::articleForumIds()[$forumId]);
    }

    /** @param bool|null $articles true = yalnız makale forumları, false = makale olmayanlar, null = hepsi */
    public function moveTargets(User $user, string $perm = 'mod.move_thread', ?bool $articles = null): array
    {
        $out = [];
        $art = self::articleForumIds();
        foreach (Forum::orderBy('name')->get(['id', 'name', 'category_id', 'parent_id']) as $f) {
            if ($articles !== null && $articles !== isset($art[(int) $f->id])) {
                continue;
            }
            if (ModPermissionService::can($user, $perm, $f)) {
                $out[] = ['id' => (int) $f->id, 'name' => (string) $f->name];
            }
        }
        return $out;
    }

    /** Parçalı mod için sunucu tarafı filtre (yalnızca bu forumun kendi konuları). */
    private function filterQuery(int $forumId, array $filter)
    {
        $q = Topic::query()->where('forum_id', $forumId)->whereNull('deleted_at');
        $allowed = ['24h' => 86400, '3d' => 259200, '7d' => 604800, '1m' => 2592000];
        $period = (string) ($filter['period'] ?? '');
        if (isset($allowed[$period])) {
            $q->where('created_at', '>=', date('Y-m-d H:i:s', time() - $allowed[$period]));
        }
        return $q;
    }

    public function countByFilter(int $forumId, array $filter): int
    {
        return (int) $this->filterQuery($forumId, $filter)->count();
    }

    /** id > cursor, artan id sırasıyla en fazla $limit konu id'si (taşıma/silme kümeyi değiştirse de atlama olmaz). */
    public function idsByFilter(int $forumId, array $filter, int $cursor, int $limit): array
    {
        return $this->filterQuery($forumId, $filter)->where('id', '>', $cursor)
            ->orderBy('id')->limit(max(1, min($limit, self::MAX_CHUNK)))
            ->pluck('id')->map(fn ($v) => (int) $v)->all();
    }

    /**
     * @return array{done:int,skipped:int}
     * @throws \InvalidArgumentException geçersiz eylem
     * @throws \DomainException 'target' hedef forum/konu geçersiz veya yetkisiz
     */
    public function apply(User $user, string $action, array $topicIds, ?int $targetForumId = null, ?int $targetTopicId = null, ?string $reason = null): array
    {
        if (!isset(self::ACTIONS[$action])) {
            throw new \InvalidArgumentException(lang('topic.invalid_action'));
        }
        $topicIds = array_slice(array_values(array_unique(array_filter(array_map('intval', $topicIds)))), 0, self::MAX_IDS);
        $perm = self::ACTIONS[$action];

        $target = null;
        if ($action === 'move') {
            $target = $targetForumId ? Forum::find($targetForumId) : null;
            if (!$target || !ModPermissionService::can($user, $perm, $target)) {
                throw new \DomainException('target');
            }
        }
        $targetTopic = null;
        if ($action === 'merge') {
            $targetTopic = $targetTopicId ? Topic::find($targetTopicId) : null;
            $tf = $targetTopic ? Forum::find((int) $targetTopic->forum_id) : null;
            if (!$targetTopic || !$tf || !ModPermissionService::can($user, $perm, $tf)) {
                throw new \DomainException('target');
            }
        }

        $withTrashed = in_array($action, ['restore', 'hard_delete'], true);
        $q = $withTrashed ? Topic::withTrashed() : Topic::query();
        if ($action === 'restore') {
            $q->whereNotNull('deleted_at');
        }
        $topics = $q->whereIn('id', $topicIds)->get();
        if ($action === 'move') {
            foreach ($topics as $t) {
                if (!self::typeFitsForum((string) ($t->type ?? 'topic'), (int) $target->id)) {
                    throw new \DomainException('target'); // makale <-> forum karışmasın
                }
            }
        }

        $forumPerm = [];
        $byForum = [];
        $forumOf = [];
        $denied = [];
        foreach ($topics as $t) {
            $fid = (int) $t->forum_id;
            if (!isset($forumPerm[$fid])) {
                $f = Forum::find($fid);
                $forumPerm[$fid] = $f && $user->hasPermission('forum.view', $f) && ModPermissionService::can($user, $perm, $f);
            }
            if (!$forumPerm[$fid]) {
                $denied[$fid] = true;
                continue;
            }
            if (($target && $fid === (int) $target->id) || ($targetTopic && (int) $t->id === (int) $targetTopic->id)) {
                continue;
            }
            $byForum[$fid][] = (int) $t->id;
            $forumOf[(int) $t->id] = $fid;
        }
        foreach (array_keys($denied) as $fid) {
            ModLogService::denied($user, 'bulk_' . $action, 'forum', $fid, $fid);
        }
        $ids = $byForum ? array_merge(...array_values($byForum)) : [];
        $done = count($ids);
        $now = \now();

        if ($done > 0) {
            if (in_array($action, ['lock', 'unlock', 'sticky', 'unsticky', 'hide', 'show', 'move'], true)) {
                DB::connection()->transaction(function () use ($action, $ids, $byForum, $forumOf, $target, $user, $now, $reason) {
                    switch ($action) {
                        case 'lock':
                        case 'unlock':
                            Topic::whereIn('id', $ids)->update(['is_locked' => $action === 'lock' ? 1 : 0, 'updated_at' => $now]);
                            break;
                        case 'sticky':
                        case 'unsticky':
                            Topic::whereIn('id', $ids)->update(['is_sticky' => $action === 'sticky' ? 1 : 0, 'updated_at' => $now]);
                            break;
                        case 'hide':
                        case 'show':
                            Topic::whereIn('id', $ids)->update(['is_private' => $action === 'hide' ? 1 : 0, 'updated_at' => $now]);
                            break;
                        case 'move':
                            Topic::whereIn('id', $ids)->update(['forum_id' => (int) $target->id, 'updated_at' => $now]);
                            break;
                    }
                    if (in_array($action, ['move', 'hide', 'show'], true)) {
                        $sync = new ForumSyncService();
                        $forums = array_keys($byForum);
                        if ($target) {
                            $forums[] = (int) $target->id;
                        }
                        foreach (array_unique($forums) as $fid) {
                            $sync->syncForum((int) $fid);
                        }
                    }
                    foreach ($ids as $tid) {
                        ModLogService::record($user, 'thread_' . $action, 'topic', $tid, $forumOf[$tid], $tid, null, $reason,
                            ['bulk' => true] + ($target ? ['from_forum' => $forumOf[$tid], 'to_forum' => (int) $target->id] : []));
                    }
                });
            } else {
                $svc = new TopicService(null, $this->app);
                $byId = $topics->keyBy('id');
                $done = 0;
                foreach ($ids as $tid) {
                    $t = $byId[$tid] ?? null;
                    if (!$t) {
                        continue;
                    }
                    try {
                        $ok = match ($action) {
                            'delete' => $svc->deleteTopic($t, (int) $user->id, true, $reason),
                            'restore' => $svc->restoreTopic($t, $user, $reason),
                            'hard_delete' => $svc->hardDeleteTopic($t, $user, $reason),
                            'approve' => $svc->approveTopic($t, $user, $reason),
                            'unapprove' => $svc->unapproveTopic($t, $user, $reason),
                            'merge' => $svc->mergeTopics((int) $t->id, (int) $targetTopic->id, $user, $reason),
                        };
                        if ($ok) {
                            $done++;
                        }
                    } catch (\Throwable $e) {
                        error_log('Topic bulk ' . $action . ' #' . $tid . ': ' . $e->getMessage());
                    }
                }
            }
        }

        return ['done' => $done, 'skipped' => count($topicIds) - $done];
    }
}
