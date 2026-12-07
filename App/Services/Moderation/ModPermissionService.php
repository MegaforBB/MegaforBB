<?php

declare(strict_types=1);

namespace App\Services\Moderation;

use App\Models\Forum;
use App\Models\Post;
use App\Models\Topic;
use App\Models\User;

/**
 * Moderasyon yetkisi için TEK geçit. Forum kapsamı: User::hasPermission (Forum -> üst forum -> Kategori -> rol; istek içi önbellekli).
 * Admin (role_id 1) her şeyi yapar. İstemciden gelen forum_id'ye asla güvenilmez: forum her zaman Topic/Post'tan sunucuda türetilir.
 */
final class ModPermissionService
{
    /** @var array<string, array<int>> */
    private static array $scopeCache = [];
    /** @var array<int, Forum>|null */
    private static ?array $forums = null;

    /** eylem adı (modCaps anahtarı) => izin anahtarı */
    public const CAPS = [
        'lock' => 'mod.lock_thread', 'sticky' => 'mod.stick_thread', 'move' => 'mod.move_thread',
        'merge' => 'mod.merge_thread', 'merge_post' => 'mod.merge_post', 'split' => 'mod.split_thread',
        'delete' => 'mod.delete_thread', 'hard_delete' => 'mod.hard_delete_thread', 'undelete' => 'mod.undelete_thread',
        'hide' => 'mod.hide_thread', 'edit_thread' => 'mod.edit_thread', 'convert' => 'mod.convert_thread',
        'manage_meta' => 'mod.manage_thread_meta', 'approve' => 'mod.approve_thread', 'reply_locked' => 'mod.reply_locked',
        'edit_post' => 'mod.edit_post', 'delete_post' => 'mod.delete_post', 'hard_delete_post' => 'mod.hard_delete_post',
        'undelete_post' => 'mod.undelete_post', 'approve_post' => 'mod.approve_post', 'edit_bypass_timeout' => 'mod.edit_bypass_timeout',
        'change_author' => 'mod.change_author', 'manage_attachments' => 'mod.manage_attachments', 'view_edit_history' => 'mod.view_edit_history',
        'view_deleted' => 'mod.view_deleted', 'view_moderated' => 'mod.view_moderated', 'view_ip' => 'mod.view_ip',
        'warn' => 'mod.warn', 'ban' => 'mod.ban_user', 'view_reports' => 'mod.view_reports', 'handle_reports' => 'mod.handle_reports',
        'user_notes' => 'mod.user_notes', 'bypass_flood' => 'mod.bypass_flood',
    ];

    public static function isAdmin(?User $u): bool
    {
        return $u !== null && (int) $u->role_id === 1;
    }

    /** Forum kapsamında (null = yalnızca global rol izni) yetki var mı? */
    public static function can(?User $u, string $key, ?Forum $forum = null): bool
    {
        if ($u === null) {
            return false;
        }
        return self::isAdmin($u) || $u->hasPermission($key, $forum);
    }

    /** Moderatör CP'ye giriş (global). */
    public static function canAccessCp(?User $u): bool
    {
        return self::can($u, 'mod.access_cp');
    }

    /** Yönetim paneline (admin) girebilir mi (admin.access_panel; role_id=1 her zaman). */
    public static function canAccessPanel(?User $u): bool
    {
        return self::can($u, 'admin.access_panel');
    }

    /**
     * Mod CP menü öğesi => görünürlük. TEK kaynak: hem Mod CP şeridi hem ön yüz personel çubuğu bunu kullanır.
     * 'dashboard' her zaman açıktır (giriş zaten canAccessCp ile korunur); diğerleri ilgili izne bağlıdır.
     *
     * @return array<string,bool>
     */
    public static function navFor(?User $u): array
    {
        return [
            'dashboard' => true,
            'reports' => self::can($u, 'mod.view_reports'),
            'queue' => self::can($u, 'mod.view_moderated') || self::can($u, 'mod.approve_thread') || self::can($u, 'mod.approve_post'),
            'approvals' => self::can($u, 'mod.approve_user'),
            'log' => self::can($u, 'mod.view_log'),
            'warnings' => self::can($u, 'mod.warn') || self::can($u, 'mod.manage_warnings'),
            'bans' => self::can($u, 'mod.ban_user') || self::can($u, 'mod.edit_ban'),
            'suggestions' => self::can($u, 'mod.edit_post'),
            'users' => self::can($u, 'mod.user_notes') || self::can($u, 'mod.view_ip') || self::can($u, 'mod.warn') || self::can($u, 'mod.ban_user'),
        ];
    }

    /**
     * Anahtara sahip olunan forum id'leri. Admin => '*' (kısıtsız). Boş dizi => hiçbir yer; SQL atılmamalı.
     * Liste/kuyruk/sayaç sorgularında `whereIn('forum_id', ...)`; '*' ise filtre yok.
     *
     * @return array<int>|'*'
     */
    public static function forumIdsFor(?User $u, string $key): array|string
    {
        if ($u === null) {
            return [];
        }
        if (self::isAdmin($u)) {
            return '*';
        }
        $ck = $u->id . '|' . $key;
        if (!isset(self::$scopeCache[$ck])) {
            self::$forums ??= Forum::query()->get(['id', 'category_id', 'parent_id'])->keyBy('id')->all();
            $ids = [];
            foreach (self::$forums as $f) {
                if ($u->hasPermission($key, $f)) {
                    $ids[] = (int) $f->id;
                }
            }
            self::$scopeCache[$ck] = $ids;
        }
        return self::$scopeCache[$ck];
    }

    /** Konu/mesaj/forum nesnesinden forumu sunucuda türet. */
    public static function resolveForum(Forum|Topic|Post|null $subject): ?Forum
    {
        if ($subject instanceof Post) {
            $subject = $subject->topic ?? Topic::find($subject->topic_id);
        }
        if ($subject instanceof Topic) {
            return Forum::find((int) $subject->forum_id);
        }
        return $subject;
    }

    /**
     * Forum kapsamlı yetki zorunlu kıl. Dönüş: çözülen Forum (hedef forum bulunamazsa 404, yetki yoksa 403 + `<action>_denied` günlüğü).
     * @throws ModAuthException code 403|404
     */
    public static function assertCan(?User $u, string $key, Forum|Topic|Post|null $subject, ?string $logAction = null): Forum
    {
        $forum = self::resolveForum($subject);
        if (!$forum instanceof Forum) {
            throw new ModAuthException('not_found', 404);
        }
        if (!self::can($u, $key, $forum)) {
            ModLogService::denied(
                $u,
                $logAction ?? str_replace('.', '_', $key),
                $subject instanceof Post ? 'post' : ($subject instanceof Topic ? 'topic' : 'forum'),
                $subject instanceof Forum ? (int) $subject->id : (int) ($subject->id ?? 0),
                (int) $forum->id,
                $subject instanceof Topic ? (int) $subject->id : ($subject instanceof Post ? (int) $subject->topic_id : null)
            );
            throw new ModAuthException('forbidden', 403);
        }
        return $forum;
    }

    /**
     * Aktör hedef kullanıcıya moderasyon eylemi (uyarı/ban/not/düzenleme) uygulayabilir mi?
     * Kendine hayır; yönetici hesabına hayır; staff hedefte rol sırası (roles.sort_order, küçük = üst) aktörden üstse/eşitse hayır.
     */
    public static function canActOnUser(?User $actor, ?User $target): bool
    {
        if ($actor === null || $target === null || (int) $actor->id === (int) $target->id) {
            return false;
        }
        if ((int) $target->role_id === 1) {
            return false;
        }
        $tRole = $target->role;
        if ($tRole && !empty($tRole->is_staff)) {
            $aRole = $actor->role;
            $aRank = $aRole ? (int) $aRole->sort_order : PHP_INT_MAX;
            return self::isAdmin($actor) || (int) $tRole->sort_order > $aRank;
        }
        return true;
    }

    /**
     * Şablonlar için yetenek haritası (forum kapsamlı). 'any' = en az biri true.
     * @return array<string,bool>
     */
    public static function capsFor(?User $u, ?Forum $forum = null): array
    {
        $caps = [];
        foreach (self::CAPS as $name => $key) {
            $caps[$name] = self::can($u, $key, $forum);
        }
        $caps['any'] = in_array(true, $caps, true);
        return $caps;
    }

    /** Test/uzun süreli süreçler için önbellek sıfırla. */
    public static function flush(): void
    {
        self::$scopeCache = [];
        self::$forums = null;
        User::flushPermissionCache();
    }
}
