<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Database\Capsule\Manager as DB;

/**
 * İki kullanıcı hesabını birleştirir: ikincil (silinecek) hesabın tüm içeriği ana hesaba taşınır.
 *
 * Tablolar elle sayılmaz: information_schema'dan (a) users.id'ye FK olan sütunlar ve
 * (b) bilinen kullanıcı-sütunu adlarıyla eşleşen tamsayı sütunlar bulunur; eklenti tabloları kendiliğinden dahildir.
 * UNIQUE/PRIMARY çakışmasında ikincilin satırı silinir, kalanlar ana hesaba güncellenir.
 * Önizleme (dryRun) gerçek akışı transaction içinde çalıştırıp ROLLBACK eder (yalnızca InnoDB).
 */
class UserMergeService
{
    /** Kullanıcıya bağlı olduğu bilinen sütun adları (FK'si olmayan tablolar için). */
    private const USER_COLUMNS = [
        'user_id', 'author_id', 'owner_id', 'created_by', 'updated_by', 'sender_id', 'sender_user_id',
        'recipient_id', 'from_user_id', 'to_user_id', 'reporter_user_id', 'reviewed_by', 'replied_by_user_id',
        'deleted_by', 'edited_by', 'admin_id', 'moderator_id', 'viewer_user_id', 'profile_user_id',
        'blocked_user_id', 'follower_id', 'following_id', 'used_by', 'inviter_id',
    ];

    /** Taşınmaz: users satırının kendisi; oturumlar silinir; sayaç sütunları sonradan yeniden hesaplanır. */
    private const SKIP = ['users.*', 'sessions.*', 'forum_stats.*', 'forums.last_post_user_id', 'topics.last_post_user_id'];

    /** Birleşince kendine bağlanan satırlar silinir: [tablo, sütun1, sütun2]. */
    private const SELF_PAIRS = [
        ['user_follows', 'follower_id', 'following_id'],
        ['user_blocks', 'user_id', 'blocked_user_id'],
        ['user_reputations', 'from_user_id', 'to_user_id'],
        ['profile_views', 'profile_user_id', 'viewer_user_id'],
    ];

    private const FILL_FIELDS = [
        'avatar_path', 'cover_photo_path', 'signature', 'location', 'website', 'birthday', 'bio',
        'first_name', 'last_name', 'custom_title',
    ];

    /** Doğrulama hatası: dil anahtarı (admin.user_merge.err_*) ya da null. */
    public function validate(int $mainId, int $secId, int $actorId): ?string
    {
        if ($mainId <= 0 || $secId <= 0) {
            return 'err_missing';
        }
        if ($mainId === $secId) {
            return 'err_same';
        }
        if ($secId === $actorId) {
            return 'err_self';
        }
        $rows = DB::table('users')->whereIn('id', [$mainId, $secId])->get()->keyBy('id');
        if (!isset($rows[$mainId], $rows[$secId])) {
            return 'err_not_found';
        }
        // Yönetici (role_id=1) ikincil olarak ancak ana hesap da yöneticiyse silinebilir.
        if ((int) $rows[$secId]->role_id === 1 && (int) $rows[$mainId]->role_id !== 1) {
            return 'err_admin_secondary';
        }
        return null;
    }

    /** Taşınacak (tablo, sütun) çiftleri. @return list<array{0:string,1:string}> */
    public function discover(): array
    {
        $names = "'" . implode("','", self::USER_COLUMNS) . "'";
        $cols = DB::select("
            SELECT c.TABLE_NAME t, c.COLUMN_NAME c FROM information_schema.COLUMNS c
            JOIN information_schema.TABLES tb ON tb.TABLE_SCHEMA = c.TABLE_SCHEMA AND tb.TABLE_NAME = c.TABLE_NAME AND tb.TABLE_TYPE = 'BASE TABLE'
            WHERE c.TABLE_SCHEMA = DATABASE() AND c.DATA_TYPE IN ('int','bigint','smallint','mediumint')
              AND c.COLUMN_NAME IN ($names)
            UNION
            SELECT k.TABLE_NAME, k.COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE k
            WHERE k.TABLE_SCHEMA = DATABASE() AND k.REFERENCED_TABLE_NAME = 'users' AND k.REFERENCED_COLUMN_NAME = 'id'
        ");
        $out = [];
        foreach ($cols as $r) {
            $t = $r->t ?? $r->TABLE_NAME;
            $c = $r->c ?? $r->COLUMN_NAME;
            if (in_array("$t.*", self::SKIP, true) || in_array("$t.$c", self::SKIP, true)) {
                continue;
            }
            $out[] = [$t, $c];
        }
        usort($out, fn ($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
        return $out;
    }

    /** Kuru çalıştırma: hiçbir şey kalıcı yazılmaz. */
    public function preview(int $mainId, int $secId, int $actorId): array
    {
        return $this->run($mainId, $secId, $actorId, true);
    }

    public function merge(int $mainId, int $secId, int $actorId): array
    {
        return $this->run($mainId, $secId, $actorId, false);
    }

    /**
     * @return array{rows: list<array{table:string,column:string,total:int,moved:int,conflict:int}>, moved:int, conflict:int, old_username:string, new_username:string}
     */
    private function run(int $mainId, int $secId, int $actorId, bool $dry): array
    {
        if (($err = $this->validate($mainId, $secId, $actorId)) !== null) {
            throw new \InvalidArgumentException($err);
        }
        $pairs = $this->discover();
        $this->assertInnoDb(array_unique(array_merge(array_column($pairs, 0), ['users'])));

        DB::beginTransaction();
        try {
            $main = DB::table('users')->where('id', $mainId)->lockForUpdate()->first();
            $sec = DB::table('users')->where('id', $secId)->lockForUpdate()->first();

            // Yeniden hesaplanacak beğeni/oy kayıtları (çakışmada ikincilin satırı silinecek).
            $likePosts = $this->ids('post_likes', 'user_id', 'post_id', $secId);
            $votePosts = $this->ids('post_votes', 'user_id', 'post_id', $secId);
            $pollOpts = $this->ids('poll_votes', 'user_id', 'option_id', $secId);

            $rows = $this->deleteSelfPairs($mainId, $secId);
            $this->fillCustomFields($mainId, $secId);

            foreach ($pairs as [$t, $c]) {
                $r = $this->moveColumn($t, $c, $mainId, $secId);
                if ($r['total'] > 0) {
                    $rows[] = $r;
                }
            }
            array_push($rows, ...$this->deleteSelfPairs($mainId, $secId)); // taşıma sonrası (main,main) kalıntıları

            $this->mergeProfile($main, $sec);
            $this->recount($mainId, $secId, $likePosts, $votePosts, $pollOpts);
            $this->recordOldUsername($mainId, $sec);

            DB::table('sessions')->where('user_id', $secId)->delete();
            DB::table('users')->where('id', $secId)->delete();
            $this->refreshForumStats();

            $result = [
                'rows' => $rows,
                'moved' => array_sum(array_column($rows, 'moved')),
                'conflict' => array_sum(array_column($rows, 'conflict')),
                'old_username' => (string) $sec->username,
                'new_username' => (string) $main->username,
            ];
            if ($dry) {
                DB::rollBack();
                return $result;
            }
            DB::commit();
        } catch (\Throwable $e) {
            if (DB::connection()->transactionLevel() > 0) {
                DB::rollBack();
            }
            throw $e;
        }

        $this->clearCaches();
        SecurityLogger::log('user_merge', [
            'actor_id' => $actorId, 'main_id' => $mainId, 'main_username' => $result['new_username'],
            'secondary_id' => $secId, 'secondary_username' => $result['old_username'],
            'moved' => $result['moved'], 'conflicts' => $result['conflict'],
            'tables' => array_map(fn ($r) => "{$r['table']}.{$r['column']}={$r['moved']}/{$r['conflict']}", $result['rows']),
        ]);
        return $result;
    }

    /** Bir (tablo, sütun) için çakışanları sil, kalanları ana hesaba güncelle. */
    private function moveColumn(string $t, string $c, int $mainId, int $secId): array
    {
        $total = (int) DB::table($t)->where($c, $secId)->count();
        $deleted = 0;
        if ($total > 0) {
            foreach ($this->uniqueIndexesWith($t, $c) as $others) {
                $on = $others === []
                    ? '1=1'
                    : implode(' AND ', array_map(fn ($o) => "s.`$o` <=> m.`$o`", $others));
                $deleted += (int) DB::affectingStatement(
                    "DELETE s FROM `$t` s JOIN `$t` m ON m.`$c` = ? AND $on WHERE s.`$c` = ?",
                    [$mainId, $secId]
                );
            }
            DB::affectingStatement("UPDATE `$t` SET `$c` = ? WHERE `$c` = ?", [$mainId, $secId]);
        }
        return ['table' => $t, 'column' => $c, 'total' => $total, 'moved' => max(0, $total - $deleted), 'conflict' => $deleted];
    }

    /** $col'u içeren her UNIQUE/PRIMARY indeksi için, $col dışındaki sütunların listesi. */
    private function uniqueIndexesWith(string $t, string $col): array
    {
        $idx = [];
        foreach (DB::select(
            'SELECT INDEX_NAME i, COLUMN_NAME c FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND NON_UNIQUE = 0 ORDER BY INDEX_NAME, SEQ_IN_INDEX',
            [$t]
        ) as $r) {
            $idx[$r->i ?? $r->INDEX_NAME][] = $r->c ?? $r->COLUMN_NAME;
        }
        $out = [];
        foreach ($idx as $cols) {
            if (in_array($col, $cols, true)) {
                $out[] = array_values(array_diff($cols, [$col]));
            }
        }
        return $out;
    }

    /** @return list<array> silinen satırlar rapor satırı olarak */
    private function deleteSelfPairs(int $mainId, int $secId): array
    {
        $rows = [];
        foreach (self::SELF_PAIRS as [$t, $a, $b]) {
            if (!$this->hasCols($t, [$a, $b])) {
                continue;
            }
            $n = (int) DB::affectingStatement(
                "DELETE FROM `$t` WHERE (`$a` = ? AND `$b` = ?) OR (`$a` = ? AND `$b` = ?) OR (`$a` = `$b` AND `$a` IN (?, ?))",
                [$mainId, $secId, $secId, $mainId, $mainId, $secId]
            );
            if ($n > 0) {
                $rows[] = ['table' => $t, 'column' => "$a+$b (self)", 'total' => $n, 'moved' => 0, 'conflict' => $n];
            }
        }
        return $rows;
    }

    /** Ana hesapta boş özel profil alanlarını ikincilden doldur (çakışan satır zaten ana hesapta). */
    private function fillCustomFields(int $mainId, int $secId): void
    {
        if (!$this->hasCols('user_custom_fields', ['user_id', 'field_key', 'field_value'])) {
            return;
        }
        DB::affectingStatement(
            "UPDATE user_custom_fields m JOIN user_custom_fields s ON s.field_key = m.field_key AND s.user_id = ?
             SET m.field_value = s.field_value
             WHERE m.user_id = ? AND (m.field_value IS NULL OR m.field_value = '') AND s.field_value IS NOT NULL AND s.field_value <> ''",
            [$secId, $mainId]
        );
    }

    private function mergeProfile(object $main, object $sec): void
    {
        $upd = [];
        foreach (self::FILL_FIELDS as $f) {
            if (property_exists($main, $f) && ($main->$f === null || $main->$f === '') && !empty($sec->$f)) {
                $upd[$f] = $sec->$f;
            }
        }
        if (property_exists($main, 'created_at') && $sec->created_at && (!$main->created_at || $sec->created_at < $main->created_at)) {
            $upd['created_at'] = $sec->created_at;
        }
        if (property_exists($main, 'message_count')) {
            $upd['message_count'] = (int) $main->message_count + (int) $sec->message_count;
        }
        if (property_exists($main, 'last_activity_at') && $sec->last_activity_at && (!$main->last_activity_at || $sec->last_activity_at > $main->last_activity_at)) {
            $upd['last_activity_at'] = $sec->last_activity_at;
        }
        if ($upd !== []) {
            DB::table('users')->where('id', $main->id)->update($upd);
        }
    }

    /** Beğeni/oy/anket/itibar sayaçları ve son-yazan alanları. */
    private function recount(int $mainId, int $secId, array $likePosts, array $votePosts, array $pollOpts): void
    {
        if ($likePosts) {
            DB::affectingStatement('UPDATE posts p SET p.like_count = (SELECT COUNT(*) FROM post_likes pl WHERE pl.post_id = p.id) WHERE p.id IN (' . $this->in($likePosts) . ')', $likePosts);
        }
        if ($votePosts) {
            DB::affectingStatement('UPDATE posts p SET p.net_votes = COALESCE((SELECT SUM(pv.value) FROM post_votes pv WHERE pv.post_id = p.id), 0) WHERE p.id IN (' . $this->in($votePosts) . ')', $votePosts);
        }
        if ($pollOpts) {
            DB::affectingStatement('UPDATE poll_options po SET po.vote_count = (SELECT COUNT(*) FROM poll_votes pv WHERE pv.option_id = po.id) WHERE po.id IN (' . $this->in($pollOpts) . ')', $pollOpts);
        }
        if ($this->hasCols('user_reputations', ['to_user_id', 'value'])) {
            DB::affectingStatement(
                'UPDATE users u SET u.reputation_positive = (SELECT COUNT(*) FROM user_reputations r WHERE r.to_user_id = u.id AND r.value > 0),
                                    u.reputation_negative = (SELECT COUNT(*) FROM user_reputations r WHERE r.to_user_id = u.id AND r.value < 0)
                 WHERE u.id = ?',
                [$mainId]
            );
        }
        // Son yazan: posts.user_id zaten taşındı; konu/forum referanslarını ana hesaba çevir.
        DB::affectingStatement('UPDATE topics SET last_post_user_id = ? WHERE last_post_user_id = ?', [$mainId, $secId]);
        DB::affectingStatement('UPDATE forums SET last_post_user_id = ? WHERE last_post_user_id = ?', [$mainId, $secId]);
    }

    private function recordOldUsername(int $mainId, object $sec): void
    {
        if (!$this->hasCols('user_username_history', ['user_id', 'old_username'])) {
            return; // migrasyon çalışmadıysa yalnızca güvenlik logunda kalır
        }
        DB::affectingStatement(
            "INSERT INTO user_username_history (user_id, old_username, reason) VALUES (?, ?, 'merge')
             ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), reason = 'merge'",
            [$mainId, $sec->username]
        );
    }

    private function refreshForumStats(): void
    {
        if (!$this->hasCols('forum_stats', ['total_members', 'last_member_id', 'last_member_username'])) {
            return;
        }
        $last = DB::table('users')->where('is_banned', 0)->orderByDesc('created_at')->orderByDesc('id')->first(['id', 'username']);
        DB::table('forum_stats')->where('id', 1)->update([
            'total_members' => (int) DB::table('users')->where('is_banned', 0)->count(),
            'last_member_id' => $last->id ?? null,
            'last_member_username' => $last->username ?? null,
        ]);
    }

    private function clearCaches(): void
    {
        try {
            $cache = app()?->cache();
            $cache?->delete('forum_stats');
            $cache?->delete('home_categories');
            $cache?->clear();
        } catch (\Throwable $e) {
        }
    }

    /** Yan yana özet kartı için sayılar. */
    public function summary(int $userId): array
    {
        $count = function (string $t, string $where = '') use ($userId): int {
            try {
                return (int) DB::table($t)->where('user_id', $userId)->when($where !== '', fn ($q) => $q->whereRaw($where))->count();
            } catch (\Throwable $e) {
                return 0;
            }
        };
        return [
            'topics' => $count('topics', 'deleted_at IS NULL'),
            'posts' => $count('posts', 'deleted_at IS NULL'),
            'pms' => $count('private_messages'),
            'likes' => $count('post_likes'),
        ];
    }

    private function ids(string $t, string $userCol, string $col, int $userId): array
    {
        return $this->hasCols($t, [$userCol, $col])
            ? DB::table($t)->where($userCol, $userId)->pluck($col)->map(fn ($v) => (int) $v)->all()
            : [];
    }

    private function in(array $ids): string
    {
        return implode(',', array_fill(0, count($ids), '?'));
    }

    private function hasCols(string $t, array $cols): bool
    {
        $schema = DB::connection()->getSchemaBuilder();
        return $schema->hasTable($t) && $schema->hasColumns($t, $cols);
    }

    private function assertInnoDb(array $tables): void
    {
        $in = $this->in($tables);
        $bad = DB::select("SELECT TABLE_NAME n FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND ENGINE <> 'InnoDB' AND TABLE_NAME IN ($in)", array_values($tables));
        if ($bad) {
            throw new \RuntimeException(lang('admin.user_merge.err_non_innodb') . ' ' . implode(', ', array_map(fn ($r) => $r->n ?? $r->TABLE_NAME, $bad)));
        }
    }
}
