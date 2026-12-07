<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Post;
use App\Models\Topic;
use App\Models\TopicPrivateViewer;
use App\Models\User;
use App\Services\Moderation\ModPermissionService as Perm;

/**
 * Konu/gönderi görünürlüğünün TEK kuralı (TopicController::show ile aynı). Konu sayfası dışında
 * içerik döndüren/yazan her yol (ek indirme, yanıt yazma, hover/live uçları) bunu çağırmalı.
 */
final class TopicAccess
{
    public static function canView(?User $user, Topic $topic, ?Post $post = null): bool
    {
        $forum = $topic->forum;
        $uid = $user ? (int) $user->id : 0;
        $status = (string) ($topic->status ?? '');

        if ($status === Topic::STATUS_CANCELLED) {
            return false;
        }
        if ($status === Topic::STATUS_SCHEDULED && (!$uid || (int) $topic->user_id !== $uid)) {
            return false;
        }
        if ($topic->deleted_at !== null && !Perm::can($user, 'mod.view_deleted', $forum)) {
            return false;
        }
        $moderated = Perm::can($user, 'mod.view_moderated', $forum);
        if ((int) ($topic->is_approved ?? 1) !== 1 && !$moderated && (!$uid || (int) $topic->user_id !== $uid)) {
            return false;
        }
        if ((int) ($topic->is_private ?? 0) === 1 && !$moderated && (!$uid || (int) $topic->user_id !== $uid)
            && !($uid > 0 && TopicPrivateViewer::where('topic_id', $topic->id)->where('user_id', $uid)->exists())) {
            return false;
        }
        if ($user && !$user->hasPermission('forum.view', $forum)) {
            return false;
        }
        if ($post !== null) {
            if ($post->deleted_at !== null && !Perm::can($user, 'mod.view_deleted', $forum)) {
                return false;
            }
            if ((int) ($post->is_approved ?? 1) !== 1 && !$moderated && (!$uid || (int) $post->user_id !== $uid)) {
                return false;
            }
        }
        return true;
    }
}
