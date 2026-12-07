<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Forum;
use App\Models\ForumStats;
use App\Models\Post;
use App\Models\Topic;
use App\Models\TopicSubscription;
use App\Models\User;
use App\Services\Alerts\UserAlertService;
use App\Services\Moderation\ModLogService;
use App\Services\Moderation\ModPermissionService;
use Carbon\Carbon;
use Forecor\Core\Application;
use Illuminate\Database\Capsule\Manager as DB;

class TopicService
{
    protected ForumSyncService $forumSyncService;
    protected ?Application $app;

    public function __construct(ForumSyncService $forumSyncService = null, ?Application $app = null)
    {
        $this->forumSyncService = $forumSyncService ?? new ForumSyncService();
        $this->app = $app;
    }
    /**
     * Anti-Bump Kontrolü (Cotonti Özelliği)
     * Kullanıcı son mesajı atan kişiyse ve X dakika geçmediyse yeni mesaj atamaz (veya birleştirilir).
     *
     * @param int $userId Kullanıcı ID
     * @param int $topicId Konu ID
     * @param int $timelimitDakika Kaç dakika içinde? (Varsayılan 60 dk)
     * @return bool True ise bump yasak (hata dönülmeli veya birleştirilmeli), False ise sorun yok.
     */
    public function isDoublePost(int $userId, int $topicId, int $timelimitDakika = 60): bool
    {
        // Konunun son mesajını bul
        $lastPost = Post::where('topic_id', $topicId)
            ->orderBy('created_at', 'desc')
            ->first();

        if (!$lastPost) {
            return false;
        }

        // Son mesaj başkasınınsa sorun yok
        if ($lastPost->user_id !== $userId) {
            return false;
        }

        // Süre kontrolü
        $lastPostTime = Carbon::parse($lastPost->created_at);
        $diff = $lastPostTime->diffInMinutes(Carbon::now());

        if ($diff < $timelimitDakika) {
            return true;
        }

        return false;
    }

    // ---------------------------------------------------------------------
    // Moderasyon eylemleri. Her biri tek transaction: veri + sayaçlar (ForumSyncService) + ModLogService.
    // Yetki ÇAĞIRAN katmanda (ModPermissionService::assertCan) doğrulanır; burada yalnızca iş kuralı hataları fırlatılır (\DomainException).
    // ---------------------------------------------------------------------

    /** forum_stats toplamlarını işaretli delta ile ayarla. */
    private function adjustStats(int $topics, int $posts): void
    {
        if ($topics === 0 && $posts === 0) {
            return;
        }
        DB::table('forum_stats')->where('id', 1)->update([
            'total_topics' => DB::raw('GREATEST(0, CAST(total_topics AS SIGNED) + ' . $topics . ')'),
            'total_posts' => DB::raw('GREATEST(0, CAST(total_posts AS SIGNED) + ' . $posts . ')'),
        ]);
    }

    /** Konudaki sayılan (silinmemiş + onaylı) mesaj sayısı. */
    private function countedPosts(int $topicId): int
    {
        return (int) Post::where('topic_id', $topicId)->where('is_approved', 1)->count();
    }

    private function purgeCaches(): void
    {
        if ($this->app) {
            try {
                $this->app->cache()->delete('forum_stats');
                $this->app->cache()->delete('home_categories');
            } catch (\Throwable $e) {
            }
        }
    }

    private function dispatch(object $event, string $name): void
    {
        if ($this->app) {
            try {
                $this->app->event()->dispatch($event, $name);
            } catch (\Throwable $e) {
                // Eklenti hataları ana akışı bozmasın
            }
        }
    }

    /** Yeni içerik bu forumda ön moderasyona takılır mı? (forums.moderate_new_* + onay yetkisi + users.trust_score eşiği) */
    public static function requiresApproval(Forum $forum, User $user, bool $isTopic): bool
    {
        if (!(int) ($isTopic ? ($forum->moderate_new_topics ?? 0) : ($forum->moderate_new_posts ?? 0))) {
            return false;
        }
        if (ModPermissionService::can($user, $isTopic ? 'mod.approve_thread' : 'mod.approve_post', $forum)) {
            return false;
        }
        $threshold = (int) \App\Models\Setting::getValue('premod_trust_threshold', '0');
        return !($threshold > 0 && (int) ($user->trust_score ?? 0) >= $threshold);
    }

    /**
     * Konuyu ve bağlı mesajları soft-delete yapar, forum istatistiklerini günceller.
     *
     * @param bool $asMod true ise moderasyon günlüğüne yazılır (konu sahibi kendi konusunu silerse false)
     * @throws \Throwable
     */
    public function deleteTopic(Topic $topic, int $userId, bool $asMod = true, ?string $reason = null): bool
    {
        DB::connection()->beginTransaction();

        try {
            $topicId = (int) $topic->id;
            $counted = (int) ($topic->is_approved ?? 1) === 1 ? $this->countedPosts($topicId) : 0;
            $now = \now();

            Post::where('topic_id', $topicId)->update(['deleted_at' => $now, 'deleted_by' => $userId]);
            $topic->deleted_at = $now;
            $topic->deleted_by = $userId;
            $topic->save();

            $this->forumSyncService->syncForum((int) $topic->forum_id);
            if ((int) ($topic->is_approved ?? 1) === 1) {
                $this->adjustStats(-1, -$counted);
            }
            (new UserAlertService())->deleteForTopic($topicId);

            if ($asMod) {
                ModLogService::record($userId, 'thread_delete', 'topic', $topicId, (int) $topic->forum_id, $topicId, (int) $topic->user_id, $reason, ['posts' => $counted]);
            }

            DB::connection()->commit();
            $this->purgeCaches();
            return true;
        } catch (\Throwable $e) {
            DB::connection()->rollBack();
            throw $e;
        }
    }

    /** Silinmiş konuyu (ve onunla birlikte silinen mesajları) geri alır. */
    public function restoreTopic(Topic $topic, User $actor, ?string $reason = null): bool
    {
        if ($topic->deleted_at === null) {
            return false;
        }
        DB::connection()->transaction(function () use ($topic, $actor, $reason) {
            $at = Carbon::parse($topic->deleted_at);
            // Yalnızca konuyla birlikte (±5 sn) silinen mesajlar; önceden tek tek silinenler geri gelmez
            Post::onlyTrashed()->where('topic_id', $topic->id)
                ->whereBetween('deleted_at', [$at->copy()->subSeconds(5), $at->copy()->addSeconds(5)])
                ->update(['deleted_at' => null, 'deleted_by' => null]);
            $topic->forceFill(['deleted_by' => null]);
            $topic->restore();

            $this->forumSyncService->syncTopic((int) $topic->id);
            $this->forumSyncService->syncForum((int) $topic->forum_id);
            if ((int) ($topic->is_approved ?? 1) === 1) {
                $this->adjustStats(1, $this->countedPosts((int) $topic->id));
            }
            ModLogService::record($actor, 'thread_restore', 'topic', (int) $topic->id, (int) $topic->forum_id, (int) $topic->id, (int) $topic->user_id, $reason);
        });
        $this->purgeCaches();
        return true;
    }

    /** Konuyu ve tüm mesajlarını kalıcı siler (geri alınamaz). */
    public function hardDeleteTopic(Topic $topic, User $actor, ?string $reason = null): bool
    {
        DB::connection()->transaction(function () use ($topic, $actor, $reason) {
            $wasLive = $topic->deleted_at === null;
            $counted = $wasLive && (int) ($topic->is_approved ?? 1) === 1 ? $this->countedPosts((int) $topic->id) : 0;
            $postIds = Post::withTrashed()->where('topic_id', $topic->id)->pluck('id')->all();
            if ($postIds) {
                foreach (['post_likes', 'post_reports', 'post_edits'] as $tbl) {
                    try {
                        DB::table($tbl)->whereIn('post_id', $postIds)->delete();
                    } catch (\Throwable $e) {
                    }
                }
            }
            Post::withTrashed()->where('topic_id', $topic->id)->forceDelete();
            $topic->forceDelete();
            ModLogService::record($actor, 'thread_hard_delete', 'topic', (int) $topic->id, (int) $topic->forum_id, (int) $topic->id, (int) $topic->user_id, $reason, ['title' => mb_substr((string) $topic->title, 0, 120), 'posts' => count($postIds)]);
            if ($wasLive) {
                $this->forumSyncService->syncForum((int) $topic->forum_id);
                $this->adjustStats(-1 * ((int) ($topic->is_approved ?? 1) === 1 ? 1 : 0), -$counted);
            }
            (new UserAlertService())->deleteForTopic((int) $topic->id);
        });
        $this->purgeCaches();
        return true;
    }

    /** Konu onayı (ön moderasyon kuyruğundan). Sayaçlar ve (bastırılmış) TopicCreated olayı burada işlenir. */
    public function approveTopic(Topic $topic, User $actor, ?string $reason = null): bool
    {
        if ((int) ($topic->is_approved ?? 1) === 1) {
            return false;
        }
        DB::connection()->transaction(function () use ($topic, $actor, $reason) {
            Topic::where('id', $topic->id)->update(['is_approved' => 1, 'approved_by' => (int) $actor->id, 'approved_at' => \now()]);
            $topic->is_approved = 1;
            $this->forumSyncService->syncTopic((int) $topic->id);
            $this->forumSyncService->syncForum((int) $topic->forum_id);
            $this->adjustStats(1, $this->countedPosts((int) $topic->id));
            ModLogService::record($actor, 'thread_approve', 'topic', (int) $topic->id, (int) $topic->forum_id, (int) $topic->id, (int) $topic->user_id, $reason);
        });
        $this->purgeCaches();
        $fresh = Topic::with('forum')->find($topic->id);
        if ($fresh) {
            $this->dispatch(new \App\Events\TopicCreated($fresh), \App\Events\TopicCreated::NAME);
        }
        return true;
    }

    public function unapproveTopic(Topic $topic, User $actor, ?string $reason = null): bool
    {
        if ((int) ($topic->is_approved ?? 1) !== 1) {
            return false;
        }
        DB::connection()->transaction(function () use ($topic, $actor, $reason) {
            $counted = $this->countedPosts((int) $topic->id);
            Topic::where('id', $topic->id)->update(['is_approved' => 0, 'approved_by' => null, 'approved_at' => null]);
            $topic->is_approved = 0;
            $this->forumSyncService->syncForum((int) $topic->forum_id);
            $this->adjustStats(-1, -$counted);
            ModLogService::record($actor, 'thread_unapprove', 'topic', (int) $topic->id, (int) $topic->forum_id, (int) $topic->id, (int) $topic->user_id, $reason);
        });
        $this->purgeCaches();
        return true;
    }

    /**
     * İki konuyu birleştirir. Kaynak konunun mesajları hedef konuya aktarılır, sayaçlar ForumSyncService ile yeniden hesaplanır.
     * Yetki (her iki konuda mod.merge_thread) çağıranda doğrulanmış olmalı.
     */
    public function mergeTopics(int $sourceTopicId, int $targetTopicId, ?User $actor = null, ?string $reason = null): bool
    {
        $sourceTopic = Topic::find($sourceTopicId);
        $targetTopic = Topic::find($targetTopicId);

        if (!$sourceTopic || !$targetTopic || $sourceTopicId === $targetTopicId) {
            return false;
        }

        DB::connection()->transaction(function () use ($sourceTopicId, $targetTopicId, $sourceTopic, $targetTopic, $actor, $reason) {
            $moved = Post::where('topic_id', $sourceTopicId)->count();
            $sourceCounted = (int) ($sourceTopic->is_approved ?? 1) === 1 ? $this->countedPosts($sourceTopicId) : 0;
            Post::where('topic_id', $sourceTopicId)->update(['topic_id' => $targetTopicId, 'is_first_post' => 0]);
            Topic::where('id', $sourceTopicId)->update(['deleted_by' => $actor ? (int) $actor->id : null]);
            Topic::where('id', $sourceTopicId)->delete();

            // En eski mesaj konunun ilk mesajıdır (ForumSyncService::syncTopic ile aynı sıralama)
            $first = Post::where('topic_id', $targetTopicId)->orderBy('created_at')->orderBy('id')->first(['id']);
            Post::where('topic_id', $targetTopicId)->update(['is_first_post' => 0]);
            if ($first) {
                Post::where('id', $first->id)->update(['is_first_post' => 1]);
            }

            $this->forumSyncService->syncTopic($targetTopicId);
            $this->forumSyncService->syncForum((int) $sourceTopic->forum_id);
            if ((int) $sourceTopic->forum_id !== (int) $targetTopic->forum_id) {
                $this->forumSyncService->syncForum((int) $targetTopic->forum_id);
            }
            if ((int) ($sourceTopic->is_approved ?? 1) === 1) {
                $this->adjustStats(-1, 0);
            }
            (new UserAlertService())->deleteThreadLevelAlerts((int) $sourceTopicId);

            if ($actor) {
                ModLogService::record($actor, 'thread_merge', 'topic', $sourceTopicId, (int) $sourceTopic->forum_id, $targetTopicId, (int) $sourceTopic->user_id, $reason,
                    ['into_topic' => $targetTopicId, 'into_forum' => (int) $targetTopic->forum_id, 'posts' => $moved, 'counted' => $sourceCounted, 'title' => mb_substr((string) $sourceTopic->title, 0, 120)]);
            }
        });
        $this->purgeCaches();

        return true;
    }

    /**
     * Konuyu başka bir foruma taşır. Sayaçlar iki forum için de ForumSyncService ile yeniden hesaplanır.
     * Yetki (kaynak ve hedef forumda mod.move_thread) çağıranda doğrulanmış olmalı.
     */
    public function moveTopic(int $topicId, int $newForumId, ?User $actor = null, ?string $reason = null): bool
    {
        $topic = Topic::find($topicId);

        if (!$topic || $topic->forum_id == $newForumId || !Forum::where('id', $newForumId)->exists()) {
            return false;
        }

        $oldForumId = (int) $topic->forum_id;
        DB::connection()->transaction(function () use ($topic, $newForumId, $oldForumId, $actor, $reason) {
            $topic->update(['forum_id' => $newForumId]);
            $this->forumSyncService->syncForum($oldForumId);
            $this->forumSyncService->syncForum($newForumId);
            if ($actor) {
                ModLogService::record($actor, 'thread_move', 'topic', (int) $topic->id, $oldForumId, (int) $topic->id, (int) $topic->user_id, $reason, ['from_forum' => $oldForumId, 'to_forum' => $newForumId]);
            }
        });
        $this->purgeCaches();

        return true;
    }

    /**
     * Seçilen mesajları yeni bir konuya böler. İlk mesaj bölünemez. Yetki: kaynak forumda ve hedef forumda mod.split_thread (çağıranda).
     *
     * @param int[] $postIds
     * @throws \DomainException 'title' | 'first_post' | 'no_posts' | 'all_posts'
     */
    public function splitTopic(Topic $source, array $postIds, string $title, Forum $target, User $actor, ?string $reason = null): Topic
    {
        $title = mb_substr(trim(strip_tags($title)), 0, 255);
        if ($title === '') {
            throw new \DomainException('title');
        }
        $posts = Post::where('topic_id', $source->id)->whereIn('id', array_map('intval', $postIds))->orderBy('created_at')->orderBy('id')->get();
        if ($posts->isEmpty()) {
            throw new \DomainException('no_posts');
        }
        if ($posts->contains(fn ($p) => (bool) $p->is_first_post)) {
            throw new \DomainException('first_post');
        }
        $ids = $posts->pluck('id')->map(fn ($v) => (int) $v)->all();
        $firstNew = $posts->first();
        $sef = new \App\Services\TopicUrlService();
        $new = new Topic();

        DB::connection()->transaction(function () use ($source, $ids, $title, $target, $actor, $reason, $firstNew, $sef, $new) {
            $new->forceFill([
                'forum_id' => (int) $target->id,
                'user_id' => (int) $firstNew->user_id,
                'title' => $title,
                'slug' => 'topic-' . time(),
                'type' => 'topic',
                'is_private' => 0,
                'status' => Topic::STATUS_PUBLISHED,
                'is_approved' => 1,
                'last_post_at' => $firstNew->created_at,
                'created_at' => $firstNew->created_at,
            ])->save();
            $new->slug = $sef->generateSlugFromTitle($title, (int) $new->id);
            if ($sef->getMode() === \App\Services\TopicUrlService::MODE_RANDOM) {
                $new->url_key = $sef->generateUniqueUrlKey();
            }
            $new->save();

            Post::whereIn('id', $ids)->update(['topic_id' => (int) $new->id, 'is_first_post' => 0]);
            Post::where('id', $firstNew->id)->update(['is_first_post' => 1]);

            $this->forumSyncService->syncTopic((int) $source->id);
            $this->forumSyncService->syncTopic((int) $new->id);
            $this->forumSyncService->syncForum((int) $source->forum_id);
            if ((int) $target->id !== (int) $source->forum_id) {
                $this->forumSyncService->syncForum((int) $target->id);
            }
            $this->adjustStats(1, 0);
            ModLogService::record($actor, 'thread_split', 'topic', (int) $source->id, (int) $source->forum_id, (int) $new->id, (int) $source->user_id, $reason,
                ['new_topic' => (int) $new->id, 'to_forum' => (int) $target->id, 'post_ids' => array_slice($ids, 0, 100), 'count' => count($ids)]);
        });
        $this->purgeCaches();

        return $new;
    }

    /**
     * Mesajları soft-delete (ilk mesaj hariç; konu silinmeli). Sayaçlar ve konu son-mesaj bilgisi yeniden hesaplanır.
     * @param Post[]|\Illuminate\Support\Collection $posts aynı konuya ait olmak zorunda değil
     * @return int silinen mesaj sayısı
     * @throws \DomainException 'first_post'
     */
    public function deletePosts($posts, User $actor, ?string $reason = null, bool $asMod = true): int
    {
        $posts = collect($posts)->filter(fn ($p) => $p->deleted_at === null)->values();
        if ($posts->contains(fn ($p) => (bool) $p->is_first_post)) {
            throw new \DomainException('first_post');
        }
        if ($posts->isEmpty()) {
            return 0;
        }
        $topicIds = [];
        $now = \now();
        DB::connection()->transaction(function () use ($posts, $actor, $reason, $asMod, $now, &$topicIds) {
            $alerts = new UserAlertService();
            foreach ($posts as $post) {
                Post::where('id', $post->id)->update(['deleted_at' => $now, 'deleted_by' => (int) $actor->id]);
                $topicIds[(int) $post->topic_id][] = $post;
                $alerts->deleteForContent('post', (int) $post->id);
            }
            foreach ($topicIds as $tid => $list) {
                $topic = Topic::find($tid);
                if (!$topic) {
                    continue;
                }
                $this->forumSyncService->syncTopic($tid);
                $this->forumSyncService->syncForum((int) $topic->forum_id);
                if ((int) ($topic->is_approved ?? 1) === 1) {
                    $this->adjustStats(0, -count(array_filter($list, fn ($p) => (int) ($p->is_approved ?? 1) === 1)));
                }
                if ($asMod) {
                    foreach ($list as $p) {
                        ModLogService::record($actor, 'post_delete', 'post', (int) $p->id, (int) $topic->forum_id, $tid, (int) $p->user_id, $reason);
                    }
                }
            }
        });
        $this->purgeCaches();
        foreach ($posts as $p) {
            $p->deleted_at = $now;
            $this->dispatch(new \App\Events\PostDeleted($p, (int) $actor->id), \App\Events\PostDeleted::NAME);
        }
        return $posts->count();
    }

    public function deletePost(Post $post, User $actor, ?string $reason = null): bool
    {
        return $this->deletePosts([$post], $actor, $reason) === 1;
    }

    /** @throws \DomainException 'topic_deleted' */
    public function restorePost(Post $post, User $actor, ?string $reason = null): bool
    {
        if ($post->deleted_at === null) {
            return false;
        }
        $topic = Topic::find($post->topic_id);
        if (!$topic) {
            throw new \DomainException('topic_deleted');
        }
        DB::connection()->transaction(function () use ($post, $topic, $actor, $reason) {
            Post::onlyTrashed()->where('id', $post->id)->update(['deleted_at' => null, 'deleted_by' => null]);
            $this->forumSyncService->syncTopic((int) $topic->id);
            $this->forumSyncService->syncForum((int) $topic->forum_id);
            if ((int) ($topic->is_approved ?? 1) === 1 && (int) ($post->is_approved ?? 1) === 1) {
                $this->adjustStats(0, 1);
            }
            ModLogService::record($actor, 'post_restore', 'post', (int) $post->id, (int) $topic->forum_id, (int) $topic->id, (int) $post->user_id, $reason);
        });
        $this->purgeCaches();
        return true;
    }

    /** Mesajı kalıcı siler (silinmiş olsun olmasın). İlk mesaj silinemez. @throws \DomainException 'first_post' */
    public function hardDeletePost(Post $post, User $actor, ?string $reason = null): bool
    {
        if ($post->is_first_post) {
            throw new \DomainException('first_post');
        }
        $topic = Topic::withTrashed()->find($post->topic_id);
        DB::connection()->transaction(function () use ($post, $topic, $actor, $reason) {
            $wasLive = $post->deleted_at === null;
            foreach (['post_likes', 'post_reports', 'post_edits'] as $tbl) {
                try {
                    DB::table($tbl)->where('post_id', $post->id)->delete();
                } catch (\Throwable $e) {
                }
            }
            ModLogService::record($actor, 'post_hard_delete', 'post', (int) $post->id, $topic ? (int) $topic->forum_id : null, (int) $post->topic_id, (int) $post->user_id, $reason,
                ['excerpt' => mb_substr(trim(strip_tags((string) $post->body)), 0, 200)]);
            $post->forceDelete();
            if ($topic && $topic->deleted_at === null) {
                $this->forumSyncService->syncTopic((int) $topic->id);
                $this->forumSyncService->syncForum((int) $topic->forum_id);
                if ($wasLive && (int) ($topic->is_approved ?? 1) === 1 && (int) ($post->is_approved ?? 1) === 1) {
                    $this->adjustStats(0, -1);
                }
            }
            (new UserAlertService())->deleteForContent('post', (int) $post->id);
        });
        $this->purgeCaches();
        return true;
    }

    /** Mesaj onayı: sayaçlar, (bastırılmış) PostCreated olayı ve bildirimler burada işlenir. */
    public function approvePost(Post $post, User $actor, ?string $reason = null): bool
    {
        if ((int) ($post->is_approved ?? 1) === 1 || $post->deleted_at !== null) {
            return false;
        }
        $topic = Topic::find($post->topic_id);
        if (!$topic) {
            return false;
        }
        DB::connection()->transaction(function () use ($post, $topic, $actor, $reason) {
            Post::where('id', $post->id)->update(['is_approved' => 1, 'approved_by' => (int) $actor->id, 'approved_at' => \now()]);
            $this->forumSyncService->syncTopic((int) $topic->id);
            $this->forumSyncService->syncForum((int) $topic->forum_id);
            if ((int) ($topic->is_approved ?? 1) === 1) {
                $this->adjustStats(0, 1);
            }
            ModLogService::record($actor, 'post_approve', 'post', (int) $post->id, (int) $topic->forum_id, (int) $topic->id, (int) $post->user_id, $reason);
        });
        $this->purgeCaches();
        $fresh = Post::find($post->id);
        $author = $fresh ? \App\Models\User::find($fresh->user_id) : null;
        if ($fresh && $author) {
            $this->dispatch(new \App\Events\PostCreated($fresh), \App\Events\PostCreated::NAME);
            $this->handleReplyNotifications($fresh, $topic, $author);
        }
        return true;
    }

    /** @throws \DomainException 'first_post' */
    public function unapprovePost(Post $post, User $actor, ?string $reason = null): bool
    {
        if ($post->is_first_post) {
            throw new \DomainException('first_post');
        }
        if ((int) ($post->is_approved ?? 1) !== 1 || $post->deleted_at !== null) {
            return false;
        }
        $topic = Topic::find($post->topic_id);
        if (!$topic) {
            return false;
        }
        DB::connection()->transaction(function () use ($post, $topic, $actor, $reason) {
            Post::where('id', $post->id)->update(['is_approved' => 0, 'approved_by' => null, 'approved_at' => null]);
            $this->forumSyncService->syncTopic((int) $topic->id);
            $this->forumSyncService->syncForum((int) $topic->forum_id);
            if ((int) ($topic->is_approved ?? 1) === 1) {
                $this->adjustStats(0, -1);
            }
            ModLogService::record($actor, 'post_unapprove', 'post', (int) $post->id, (int) $topic->forum_id, (int) $topic->id, (int) $post->user_id, $reason);
        });
        $this->purgeCaches();
        return true;
    }

    /**
     * Aynı konudaki mesajları ilk seçilende birleştirir (diğerleri soft-delete). @param int[] $mergeIds keepId hariç
     * @throws \DomainException 'first_post'
     */
    public function mergePosts(Topic $topic, int $keepId, array $mergeIds, User $actor, ?string $reason = null): bool
    {
        $keep = Post::where('topic_id', $topic->id)->where('id', $keepId)->first();
        $others = Post::where('topic_id', $topic->id)->whereIn('id', $mergeIds)->orderBy('id')->get();
        if (!$keep || $others->isEmpty()) {
            return false;
        }
        if ($others->contains(fn ($p) => (bool) $p->is_first_post)) {
            throw new \DomainException('first_post');
        }
        $body = $keep->body;
        $html = $keep->body_html;
        foreach ($others as $o) {
            $body .= "\n\n" . $o->body;
            $html .= '<p class="merge-sep"></p>' . ($o->body_html ?? '');
        }
        DB::connection()->transaction(function () use ($keep, $others, $body, $html, $topic, $actor, $reason) {
            $keep->body = $body;
            $keep->body_html = $html;
            $keep->updated_at = \now();
            $keep->save();
            $n = $this->deletePosts($others, $actor, null, false);
            ModLogService::record($actor, 'posts_merge', 'post', (int) $keep->id, (int) $topic->forum_id, (int) $topic->id, (int) $keep->user_id, $reason,
                ['merged_ids' => $others->pluck('id')->all(), 'count' => $n]);
        });
        return true;
    }


    /**
     * Konuya yeni bir cevap ekler. Puan/Sayaç/Abonelik operasyonlarını gerçekleştirir.
     *
     * @param Topic $topic
     * @param \App\Models\User $user
     * @param string $body
     * @param string $bodyHtml
     * @param int|null $replyToId
     * @return Post
     * @throws \Throwable
     */
    public function replyTopic(Topic $topic, \App\Models\User $user, string $body, string $bodyHtml, ?int $replyToId = null, bool $requiresApproval = false): Post
    {
        $post = null;
        $topicId = (int) $topic->id;
        $forumId = (int) $topic->forum_id;
        $userId = (int) $user->id;

        DB::transaction(function () use ($body, $bodyHtml, $topicId, $forumId, $userId, &$post, $replyToId, $requiresApproval) {
            $now = \now();
            $post = clone Post::create([
                'topic_id' => $topicId,
                'user_id' => $userId,
                'body' => $body,
                'body_html' => $bodyHtml,
                'is_first_post' => false,
                'like_count' => 0,
                'net_votes' => 0,
                'reply_to_id' => $replyToId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if (function_exists('sef_service') && sef_service()->getMode() === 'random') {
                $post->url_key = clone sef_service()->generateUniqueUrlKeyForTable('posts', 'url_key');
                $post->save();
            }

            if ($requiresApproval) {
                // Ön moderasyon: onaylanana dek sayaç/son mesaj/olay/bildirim yok (bkz. approvePost)
                DB::table('posts')->where('id', $post->id)->update(['is_approved' => 0]);
                $post->is_approved = 0;
                return;
            }

            Topic::where('id', $topicId)->increment('reply_count', 1);
            Topic::where('id', $topicId)->update([
                'last_post_at' => $now,
                'last_post_id' => $post->id,
                'last_post_user_id' => $userId,
                'updated_at' => $now,
            ]);

            Forum::where('id', $forumId)->increment('post_count', 1);
            Forum::where('id', $forumId)->update([
                'last_post_at' => $now,
                'last_post_id' => $post->id,
                'last_post_user_id' => $userId,
            ]);

            if (DB::table('forum_stats')->where('id', 1)->exists()) {
                DB::table('forum_stats')->where('id', 1)->increment('total_posts', 1);
            }
        });

        if ($requiresApproval) {
            return $post;
        }

        if ($this->app) {
            $this->app->cache()->delete('forum_stats');
            $this->app->cache()->delete('home_categories');

            // Event ve Hook tetiklemeleri
            try {
                $this->app->event()->dispatch(new \App\Events\PostCreated($post), \App\Events\PostCreated::NAME);
                $this->app->hooks()->doAction('after_post_create', $post, $topic, $user);
            } catch (\Throwable $e) {
                // Eklenti hataları ana akışı bozmasın
            }
        }

        $this->handleReplyNotifications($post, $topic, $user);

        return $post;
    }

    /**
     * Mesaj sonrası abonelere ve konu sahibine e-posta gönderimi ve abone ekleme
     */
    protected function handleReplyNotifications(Post $post, Topic $topic, \App\Models\User $replyUser): void
    {
        $topicOwnerId = (int)$topic->user_id;
        $topicTitle = $topic->title ?? '';
        $replyUrl = function_exists('topic_url_path_by_id') && function_exists('core_url')
            ? core_url('topic/' . topic_url_path_by_id((int)$topic->id)) . '#post-' . $post->id
            : '';
        $replyAuthorId = (int)$replyUser->id;

        // Konu sahibine yanıt bildirimi (follow_created_email kapalıysa gönderme; kayıt yoksa UI varsayılanlarıyla uyumlu davran)
        if ($topicOwnerId && $topicOwnerId !== $replyAuthorId) {
            if ($this->topicOwnerWantsCreatedReplyEmail($topicOwnerId)) {
                $this->sendTopicReplyEmail($topicOwnerId, $topicTitle, $replyUser->username, $replyUrl);
            }
        }

        try {
            if ($this->getUserPreference($replyAuthorId, 'follow_interacted_content') === '1') {
                TopicSubscription::firstOrCreate(
                    ['user_id' => $replyAuthorId, 'topic_id' => $topic->id],
                    ['created_at' => \now()]
                );
            }
        } catch (\Throwable $e) {
        }

        try {
            $subscriberIds = TopicSubscription::where('topic_id', $topic->id)
                ->where('user_id', '!=', $replyAuthorId)
                ->where('user_id', '!=', $topicOwnerId)
                ->pluck('user_id')
                ->map(fn ($id) => (int)$id)
                ->toArray();
            $this->sendSubscriberReplyEmails($subscriberIds, (int)$topic->id, $topicTitle, $replyUser->username, $replyUrl);
        } catch (\Throwable $e) {
        }
    }

    private function getUserPreference(int $userId, string $key): string
    {
        try {
            $v = \App\Models\UserPreference::where('user_id', $userId)->where('preference_key', $key)->value('value');
            return $v !== null ? (string) $v : '';
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * Konu sahibine "konusuna yanıt" e-postası: açıkça e-postayı kapattıysa gönderilmez;
     * tercih hiç kaydedilmemişse veya oluşturduğu içeriği takip açıksa gönderilir (profil şablonu varsayılanlarıyla uyumlu).
     */
    private function topicOwnerWantsCreatedReplyEmail(int $topicOwnerId): bool
    {
        $emailPref = $this->getUserPreference($topicOwnerId, 'follow_created_email');
        if ($emailPref === '0') {
            return false;
        }
        if ($emailPref === '1') {
            return true;
        }
        $contentPref = $this->getUserPreference($topicOwnerId, 'follow_created_content');

        return $contentPref === '' || $contentPref === '1';
    }

    private function sendTopicReplyEmail(int $toUserId, string $topicTitle, string $fromUsername, string $topicUrl): void
    {
        if (!$this->app) {
            return;
        }
        try {
            $topicUrl = $this->toAbsoluteUrl($topicUrl);
            $u = \App\Models\User::where('id', $toUserId)->whereNotNull('email')->where('email', '!=', '')->first();
            if (!$u) {
                return;
            }
            $mailer = new \App\Services\MailService($this->app);
            $subject = function_exists('lang') ? lang('topic.email_reply_subject', ['title' => mb_substr($topicTitle, 0, 60)]) : 'Yeni Yanıt';
            $bodyHtml = '<p>' . (function_exists('lang') ? lang('topic.email_hello', ['name' => htmlspecialchars($u->username)]) : 'Merhaba ' . htmlspecialchars($u->username)) . '</p>';
            $bodyHtml .= '<p><strong>' . htmlspecialchars($fromUsername) . '</strong> ' . (function_exists('lang') ? lang('topic.email_reply_intro') : 'konunuza yeni bir mesaj yazdı.') . '</p>';
            $bodyHtml .= '<p><a href="' . htmlspecialchars($topicUrl) . '">' . htmlspecialchars($topicTitle) . '</a></p>';
            $mailer->send($u->email, $subject, $bodyHtml, strip_tags($bodyHtml));
        } catch (\Throwable $e) {
        }
    }

    private function sendSubscriberReplyEmails(array $subscriberIds, int $topicId, string $topicTitle, string $fromUsername, string $topicUrl): void
    {
        if (empty($subscriberIds) || !$this->app) {
            return;
        }
        $topicUrl = $this->toAbsoluteUrl($topicUrl);
        $users = \App\Models\User::whereIn('id', array_map('intval', $subscriberIds))->whereNotNull('email')->where('email', '!=', '')->get();
        $mailer = new \App\Services\MailService($this->app);
        foreach ($users as $u) {
            try {
                if ($this->getUserPreference((int) $u->id, 'follow_interacted_email') !== '1') {
                    continue;
                }
                $subject = function_exists('lang') ? lang('topic.email_new_reply_subject', ['title' => mb_substr($topicTitle, 0, 60)]) : 'Yeni Yanıt (Abonelik)';
                $bodyHtml = '<p>' . (function_exists('lang') ? lang('topic.email_hello', ['name' => htmlspecialchars($u->username)]) : 'Merhaba ' . htmlspecialchars($u->username)) . '</p>';
                $bodyHtml .= '<p><strong>' . htmlspecialchars($fromUsername) . '</strong> ' . (function_exists('lang') ? lang('topic.email_subscriber_intro') : 'abone olduğunuz konuya mesaj yazdı.') . '</p>';
                $bodyHtml .= '<p><a href="' . htmlspecialchars($topicUrl) . '">' . htmlspecialchars($topicTitle) . '</a></p>';
                $mailer->send($u->email, $subject, $bodyHtml, strip_tags($bodyHtml));
            } catch (\Throwable $e) {
            }
        }
    }

    private function toAbsoluteUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return function_exists('full_site_url') ? full_site_url('') : '/';
        }
        if (str_starts_with($url, 'http://') || str_starts_with($url, 'https://')) {
            return $url;
        }
        return function_exists('full_site_url') ? full_site_url(ltrim($url, '/')) : '/' . ltrim($url, '/');
    }

    /**
     * Yeni bir konu/makale oluşturur ve DB üzerindeki ek yükleri (poll, tags, viewers vs.) kapsar.
     */
    public function createTopic(
        \App\Models\Forum $forum,
        \App\Models\User $user,
        string $title,
        string $body,
        string $topicType,
        bool $isQuestion,
        bool $isPrivate,
        bool $isScheduled,
        ?string $scheduledAt,
        int $prefixId,
        array $attachmentIds,
        array $tagIds,
        array $viewerIds,
        array $pollData,
        bool $requiresApproval = false
    ): Topic {
        $dbType = $topicType === 'article' ? 'article' : ($topicType === 'auction' ? 'auction' : ($isQuestion ? 'question' : 'topic'));
        $pId = $prefixId > 0 ? $prefixId : null;
        $sefService = new \App\Services\TopicUrlService();
        $topicSlug = $sefService->generateSlugFromTitle($title, 0);

        if ($topicSlug === '' || $topicSlug === '-0') {
            $topicSlug = 'topic-' . time();
        }

        $topic = new Topic();

        DB::connection()->beginTransaction();
        try {
            $topic->forum_id = $forum->id;
            $topic->user_id = $user->id;
            $topic->prefix_id = $pId;
            $topic->title = $title;
            $topic->slug = $topicSlug;
            $topic->is_private = $isPrivate ? 1 : 0;
            $topic->last_post_at = \now();

            if ($isScheduled) {
                $topic->scheduled_publish_at = $scheduledAt;
                $topic->status = Topic::STATUS_SCHEDULED;
            }

            $topic->forceFill(['type' => $dbType, 'is_approved' => $requiresApproval ? 0 : 1])->save();

            $topicId = $topic->id;
            $topic->slug = $sefService->generateSlugFromTitle($title, $topicId);

            if ($sefService->getMode() === \App\Services\TopicUrlService::MODE_RANDOM) {
                $topic->url_key = $sefService->generateUniqueUrlKey();
            }
            $topic->save();

            $bodyHtml = function_exists('core_body_to_html') ? core_body_to_html($body) : $body;
            $bodyHtml = function_exists('core_process_mentions') ? core_process_mentions($bodyHtml) : $bodyHtml;
            $bodyHtml = function_exists('core_process_post_refs') ? core_process_post_refs($bodyHtml, $topicId) : $bodyHtml;

            $post = clone new \App\Models\Post();
            $post->forceFill([
                'topic_id' => $topicId,
                'user_id' => $user->id,
                'body' => $body,
                'body_html' => $bodyHtml,
                'is_first_post' => 1
            ])->save();

            $firstPostId = $post->id;

            $topic->forceFill([
                'first_post_id' => $firstPostId,
                'last_post_id' => $firstPostId,
                'last_post_user_id' => $user->id,
                'last_post_at' => \now()
            ])->save();

            if (!$isScheduled && !$requiresApproval) {
                $forum->increment('topic_count');
                $forum->increment('post_count');
                $forum->forceFill([
                    'last_post_id' => $firstPostId,
                    'last_post_user_id' => $user->id,
                    'last_post_at' => \now()
                ])->save();

                DB::table('forum_stats')->where('id', 1)->update([
                    'total_topics' => DB::raw('total_topics + 1'),
                    'total_posts' => DB::raw('total_posts + 1')
                ]);
            }

            if (!empty($attachmentIds)) {
                DB::table('attachments')
                    ->whereIn('id', $attachmentIds)
                    ->where('user_id', $user->id)
                    ->where(function ($q) {
                        $q->whereNull('post_id')->orWhere('post_id', 0);
                    })
                    ->update(['post_id' => $firstPostId]);
            }

            // Ankete Dair (Poll)
            if (!empty($pollData['question']) && !empty($pollData['options']) && count($pollData['options']) >= 2) {
                $poll = \App\Models\Poll::create([
                    'topic_id' => $topicId,
                    'question' => mb_substr($pollData['question'], 0, 500),
                    'max_votes' => $pollData['max_votes'],
                    'allow_change_vote' => $pollData['allow_change_vote'],
                    'closes_at' => $pollData['closes_at'],
                    'created_at' => \now(),
                ]);
                $optionsData = [];
                foreach ($pollData['options'] as $i => $text) {
                    $optionsData[] = [
                        'option_text' => mb_substr($text, 0, 500),
                        'vote_count' => 0,
                        'sort_order' => $i,
                    ];
                }
                $poll->options()->createMany($optionsData);
            }

            // Etiketler (Tags)
            if (!empty($tagIds)) {
                $validIds = \App\Models\Tag::whereIn('id', $tagIds)->pluck('id')->toArray();
                if (!empty($validIds)) {
                    $pvt = [];
                    foreach ($validIds as $tid) {
                        $pvt[] = ['topic_id' => $topicId, 'tag_id' => (int) $tid];
                    }
                    DB::table('topic_tags')->insertOrIgnore($pvt);
                    \App\Models\Tag::whereIn('id', $validIds)->increment('use_count');
                }
            }

            // Private Viewers
            if ($isPrivate && !empty($viewerIds)) {
                $validViewers = \App\Models\User::whereIn('id', $viewerIds)->where('is_banned', 0)->pluck('id')->all();
                $topicUrl = function_exists('topic_url_path_by_id') && function_exists('core_url')
                            ? core_url('topic/' . topic_url_path_by_id($topicId))
                            : (function_exists('core_url') ? core_url('topic/' . $topicId) : '/topic/' . $topicId);
                $topicTitle = $topic->title ?? '';
                $fromUsername = $user->username ?? '';
                foreach ($validViewers as $vid) {
                    DB::table('topic_private_viewers')->insertOrIgnore([
                        'topic_id' => $topicId,
                        'user_id' => $vid,
                        'created_at' => \now(),
                    ]);
                    (new UserAlertService())->insert($vid, 'private_topic_added', [
                        'url' => $topicUrl,
                        'from_user_id' => (int) $user->id,
                        'from_username' => $fromUsername,
                        'topic_id' => $topicId,
                        'topic_title' => $topicTitle,
                    ]);
                }
            }

            // Otomatik Takip Etme Özelliği
            try {
                $pref = DB::table('user_preferences')
                    ->where('user_id', $user->id)
                    ->where('preference_key', 'follow_created_content')
                    ->first();
                if ($pref && ($pref->value ?? '') === '1') {
                    DB::table('topic_subscriptions')
                        ->insertOrIgnore(['user_id' => $user->id, 'topic_id' => $topicId, 'created_at' => \now()]);
                }
            } catch (\Throwable $e) {
            }

            DB::connection()->commit();

            // Events ve Cache Temizliği
            if ($this->app && !$isScheduled && !$requiresApproval) {
                try {
                    $this->app->event()->dispatch(new \App\Events\TopicCreated($topic), \App\Events\TopicCreated::NAME);
                    $this->app->hooks()->doAction('after_topic_create', $topic, $forum);
                } catch (\Throwable $e) {
                }
                $this->app->cache()->delete('forum_stats');
                $this->app->cache()->delete('home_categories');
            }

            return $topic;

        } catch (\Throwable $e) {
            DB::connection()->rollBack();
            throw $e;
        }
    }
}
