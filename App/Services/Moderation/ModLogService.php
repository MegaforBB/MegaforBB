<?php

declare(strict_types=1);

namespace App\Services\Moderation;

use App\Models\ModerationLog;
use App\Models\User;
use App\Services\SecurityService;

/**
 * Moderasyon günlüğü (append-only). Kayıt, çağıranın açık DB transaction'ına katılır
 * (aynı bağlantı) — eylemle birlikte commit/rollback olur. UI/servis UPDATE/DELETE yapmaz.
 */
final class ModLogService
{
    /**
     * @param User|int|null $actor  Eylemi yapan (User veya id; null = sistem/cron)
     * @param string        $action örn. 'thread_lock', 'post_delete', 'warn_issue', 'ban_issue', 'lock_denied'
     * @param string|null   $targetType 'topic'|'post'|'user'|'report'|'forum'|'permission'...
     * @param array         $meta   JSON'a yazılır (eski/yeni değer vb.)
     * @return int kayıt id'si
     */
    public static function record(
        User|int|null $actor,
        string $action,
        ?string $targetType = null,
        ?int $targetId = null,
        ?int $forumId = null,
        ?int $topicId = null,
        ?int $userId = null,
        ?string $reason = null,
        array $meta = []
    ): int {
        $actorId = $actor instanceof User ? (int) $actor->id : ($actor !== null ? (int) $actor : null);
        $roleId = $actor instanceof User ? (int) $actor->role_id : null;
        if ($reason !== null) {
            $reason = mb_substr(trim(strip_tags($reason)), 0, 500) ?: null;
        }
        $ip = null;
        if (PHP_SAPI !== 'cli') {
            $bin = @inet_pton(SecurityService::clientIp());
            $ip = $bin === false ? null : $bin;
        }
        $row = ModerationLog::create([
            'actor_id' => $actorId,
            'actor_role_id' => $roleId,
            'action' => mb_substr($action, 0, 48),
            'target_type' => $targetType !== null ? mb_substr($targetType, 0, 24) : null,
            'target_id' => $targetId,
            'forum_id' => $forumId,
            'topic_id' => $topicId,
            'user_id' => $userId,
            'reason' => $reason,
            'meta' => $meta ?: null,
            'ip' => $ip,
        ]);
        return (int) $row->id;
    }

    /** Reddedilen girişim: `<action>_denied`. Asla fırlatmaz (403 yanıtını maskelememek için). */
    public static function denied(User|int|null $actor, string $action, ?string $targetType = null, ?int $targetId = null, ?int $forumId = null, ?int $topicId = null, array $meta = []): void
    {
        try {
            self::record($actor, $action . '_denied', $targetType, $targetId, $forumId, $topicId, null, null, $meta);
        } catch (\Throwable $e) {
        }
    }
}
