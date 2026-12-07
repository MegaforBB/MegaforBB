<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Notification;
use App\Models\PostReport;
use App\Models\User;
use App\Models\UserBlock;
use Illuminate\Database\Capsule\Manager as DB;

/**
 * Layout için ortak veri: istatistikler, engellenen kullanıcılar, duyurular, reklamlar.
 * Tüm PDO kullanımı Eloquent/Query Builder ile değiştirildi.
 */
class LayoutDataService
{
    public function __construct(
        protected \Forecor\Core\Application $app
    ) {
    }

    /** Çevrimiçi üyeler için pencere (dk). */
    private const ONLINE_MEMBER_MINUTES = 15;
    /** Çevrimiçi/istatistik sonuçları bu kadar saniye önbellekte tutulur: sayfa başına DB sorgusu ve log taraması yok. */
    private const ONLINE_TTL = 60;
    private const STATS_TTL = 120;

    /** Önbellekten oku; yoksa hesapla ve yaz. Önbellek hatası sayfayı bozmaz (hesaplanır). */
    private function remember(string $key, int $ttl, callable $compute): array
    {
        try {
            $hit = $this->app->cache()->get($key);
            if (is_array($hit)) {
                return $hit;
            }
        } catch (\Throwable $e) {
        }
        $val = $compute();
        try {
            $this->app->cache()->set($key, $val, $ttl);
        } catch (\Throwable $e) {
        }
        return $val;
    }

    /**
     * Giriş yapabilen (yasaklı/kapatılmış/askıda değil; doğrulama zorunluysa doğrulanmış) üyeler.
     * AuthService::login ile aynı koşul: "üye sayısı" = gerçekten giriş yapabilenler.
     */
    private function activeMembers()
    {
        $q = User::where('is_banned', 0)
            ->whereNull('closed_at')
            ->where(function ($w) {
                $w->whereNull('is_suspended')->orWhere('is_suspended', 0);
            });
        if ((string) $this->app->getSetting('registration_require_email_verification', '0') === '1') {
            $q->whereNotNull('email_verified_at');
        }
        return $q;
    }

    /** En son kayıt olandan eskiye. id sırası kayıt sırası değildir (aktarılan/birleştirilen hesaplar). */
    private function newestMembers()
    {
        return $this->activeMembers()->orderByDesc('created_at')->orderByDesc('id');
    }

    /** Ziyaretçi/bot penceresi: log her ziyaretçiyi saklama süresi başına BİR kez yazar; pencere bundan kısa olursa sayı yanıp söner. */
    private function presenceMinutes(): int
    {
        return max(15, min(60, (int) $this->app->getSetting('analytics_log_retention_minutes', '20')));
    }

    /** Rekoru yalnız aşıldığında yazar (nadir). Botlar rekora girmez. */
    private function bumpOnlineRecord(int $total): array
    {
        $record = 0;
        $date = null;
        try {
            $row = DB::table('forum_stats')->where('id', 1)->first();
            if ($row !== null && property_exists($row, 'record_online_users')) {
                $record = (int) $row->record_online_users;
                $date = $row->record_online_date ?? null;
                if ($total > $record) {
                    $now = now()->format('Y-m-d H:i:s');
                    DB::table('forum_stats')->where('id', 1)->update(['record_online_users' => $total, 'record_online_date' => $now]);
                    $record = $total;
                    $date = $now;
                }
            }
        } catch (\Throwable $e) {
        }
        return [$record, $date];
    }

    /**
     * Çevrimiçi: TEK tanım — total_online = üye + ziyaretçi. Botlar ayrı (bots_count) ve toplama/rekora girmez.
     * Sonuç ONLINE_TTL saniye önbelleklenir; sayfa başına maliyet tek önbellek okumasıdır.
     */
    public function getOnlineStats(): object
    {
        $d = $this->remember('layout_online_v2', self::ONLINE_TTL, function (): array {
            $threshold = date('Y-m-d H:i:s', strtotime('-' . self::ONLINE_MEMBER_MINUTES . ' minutes'));
            $membersCount = 0;
            $members = [];
            try {
                $membersCount = (int) User::where('last_activity_at', '>=', $threshold)->count();
                $members = User::where('last_activity_at', '>=', $threshold)
                    ->orderBy('username')
                    ->limit(50)
                    ->get(['id', 'username'])
                    ->map(fn ($u) => ['id' => (int) $u->id, 'username' => (string) $u->username])
                    ->all();
            } catch (\Throwable $e) {
            }
            $guestsCount = 0;
            $botsCount = 0;
            if (class_exists(AnalyticsLogger::class) && AnalyticsLogger::isEnabled()) {
                $p = AnalyticsLogger::onlinePresence($this->presenceMinutes());
                $guestsCount = $p['guests'];
                $botsCount = $p['bots'];
            }
            $total = $membersCount + $guestsCount;
            [$record, $recordDate] = $this->bumpOnlineRecord($total);
            return [
                'members' => $members,
                'members_count' => $membersCount,
                'guests_count' => $guestsCount,
                'bots_count' => $botsCount,
                'total_online' => $total,
                'record_online_users' => $record,
                'record_online_date' => $recordDate,
            ];
        });
        $d['members'] = array_map(static fn ($m) => (object) $m, $d['members'] ?? []);
        return (object) $d;
    }

    /** Çevrimiçi sayfası: toplam sayılar (COUNT) + sadece örnek listeler (sabit limit). 50k/25k çevrimiçi olsa bile sayfa aynı kalır. */
    private const ONLINE_PAGE_SAMPLE_MEMBERS = 24;
    private const ONLINE_PAGE_SAMPLE_GUESTS = 24;
    private const ONLINE_PAGE_SAMPLE_BOTS = 20;

    public function getOnlinePageData(int $onlineMinutes = 15, bool $isAdmin = false): object
    {
        $threshold = date('Y-m-d H:i:s', strtotime("-{$onlineMinutes} minutes"));
        $totalMembersCount = 0;
        $membersSample = [];
        $memberDetails = [];
        $memberColumns = ['id', 'username', 'avatar_path'];
        if ($isAdmin) {
            $memberColumns[] = 'last_activity_at';
            $memberColumns[] = 'last_ip';
        }
        try {
            $totalMembersCount = (int) User::where('last_activity_at', '>=', $threshold)->count();
            $membersQuery = User::where('last_activity_at', '>=', $threshold)
                ->orderByDesc('last_activity_at');
            if (!$isAdmin) {
                $membersQuery->limit(self::ONLINE_PAGE_SAMPLE_MEMBERS);
            }
            $memberRows = $membersQuery->get($memberColumns)
                ->map(fn ($u) => [
                    'id' => $u->id,
                    'username' => $u->username,
                    'avatar_path' => $u->avatar_path,
                    'last_activity_at' => $isAdmin ? $u->last_activity_at?->format('d.m.Y H:i:s') : '',
                    'last_ip' => $isAdmin ? (string) ($u->last_ip ?? '') : '',
                ])
                ->all();
            $membersSample = $isAdmin
                ? array_slice($memberRows, 0, self::ONLINE_PAGE_SAMPLE_MEMBERS)
                : $memberRows;
            $memberDetails = $isAdmin ? $memberRows : [];
        } catch (\Throwable $e) {
        }
        if ($isAdmin && $memberDetails !== []) {
            $activities = AnalyticsLogger::getOnlineMemberActivities(
                $this->app->cache(),
                array_map(static fn ($member): int => (int) $member['id'], $memberDetails),
                $onlineMinutes * 60
            );
            foreach ($memberDetails as &$member) {
                $activity = $activities[(int) $member['id']] ?? [];
                $member['current_page'] = $activity['page'] ?? '';
                $member['current_method'] = $activity['method'] ?? '';
                $member['current_route'] = $activity['route'] ?? '';
                $member['current_ip'] = ($activity['ip'] ?? '') !== ''
                    ? $activity['ip']
                    : $member['last_ip'];
                $member['current_user_agent'] = $activity['user_agent'] ?? '';
                $member['current_activity_at'] = isset($activity['updated_at'])
                    ? date('d.m.Y H:i:s', (int) $activity['updated_at'])
                    : '';
            }
            unset($member);
        }
        $totalGuestsCount = 0;
        $totalBotsCount = 0;
        $guestsSample = [];
        $botsSample = [];
        if (class_exists(AnalyticsLogger::class) && AnalyticsLogger::isEnabled()) {
            $p = AnalyticsLogger::onlinePresence($this->presenceMinutes());
            $totalGuestsCount = $p['guests'];
            $totalBotsCount = $p['bots'];
            $rawGuests = AnalyticsLogger::getRecentGuestsList($this->presenceMinutes(), self::ONLINE_PAGE_SAMPLE_GUESTS);
            $rawBots = AnalyticsLogger::getRecentBotsList($this->presenceMinutes(), self::ONLINE_PAGE_SAMPLE_BOTS);
            foreach ($rawGuests as $g) {
                $g['last_seen_formatted'] = date('H:i', (int) ($g['last_seen'] ?? 0));
                $guestsSample[] = $g;
            }
            foreach ($rawBots as $b) {
                $b['last_seen_formatted'] = date('H:i', (int) ($b['last_seen'] ?? 0));
                $botsSample[] = $b;
            }
        }
        $totalOnline = $totalMembersCount + $totalGuestsCount; // botlar toplama girmez (footer ile aynı tanım)

        [$recordOnlineUsers, $recordOnlineDate] = $this->bumpOnlineRecord($totalOnline);

        return (object) [
            'members' => $membersSample,
            'member_details' => $memberDetails,
            'members_count' => $totalMembersCount,
            'guests_list' => $guestsSample,
            'guests_count' => $totalGuestsCount,
            'bots_list' => $botsSample,
            'bots_count' => $totalBotsCount,
            'total_online' => $totalOnline,
            'record_online_users' => $recordOnlineUsers,
            'record_online_date' => $recordOnlineDate,
            'sample_size_members' => self::ONLINE_PAGE_SAMPLE_MEMBERS,
            'sample_size_guests' => self::ONLINE_PAGE_SAMPLE_GUESTS,
            'sample_size_bots' => self::ONLINE_PAGE_SAMPLE_BOTS,
        ];
    }

    /**
     * Footer/kenar çubuğu istatistikleri. 'forum_stats' önbellek anahtarında (HomeController ile ORTAK, stdClass) STATS_TTL saniye
     * tutulur; konu/mesaj/üye değişince mevcut her yerde silinen aynı anahtar sayesinde anında tazelenir. Eskiden her sayfada
     * 2 COUNT/ORDER sorgusu vardı.
     */
    public function getStats(): object
    {
        try {
            $hit = $this->app->cache()->get('forum_stats');
            if ($hit instanceof \stdClass && isset($hit->total_members)) {
                return $hit;
            }
        } catch (\Throwable $e) {
        }
        $d = (function (): array {
            $default = ['total_topics' => 0, 'total_posts' => 0, 'total_members' => 0, 'last_member_username' => null];
            try {
                $row = DB::table('forum_stats')->where('id', 1)->first();
                if (!$row) {
                    return $this->repairAndGetStats();
                }
                $totalTopics = (int) ($row->total_topics ?? 0);
                $totalPosts = (int) ($row->total_posts ?? 0);
                $totalMembers = (int) $this->activeMembers()->count();
                if ($totalTopics === 0 && $totalPosts === 0 && $totalMembers > 0) {
                    return $this->repairAndGetStats();
                }
                return [
                    'total_topics' => $totalTopics,
                    'total_posts' => $totalPosts,
                    'total_members' => $totalMembers,
                    'last_member_username' => $this->newestMembers()->value('username'),
                ];
            } catch (\Throwable $e) {
                return $default;
            }
        })();
        $obj = (object) $d;
        try {
            $this->app->cache()->set('forum_stats', $obj, self::STATS_TTL);
        } catch (\Throwable $e) {
        }
        return $obj;
    }

    /**
     * forum_stats id=1: konu/mesaj ve (footer ile uyumlu) banlı olmayan üye sayısı; silinmiş konudaki mesajlar hariç.
     * Önbelleği temizler (forum_stats, home_categories).
     *
     * @return array{total_topics:int,total_posts:int,total_members:int,last_member_username:?string}
     */
    public function recalculateForumStatsTotals(): array
    {
        $totalTopics = (int) DB::table('topics')->whereNull('deleted_at')->count();
        $totalPosts = (int) DB::table('posts as p')
            ->join('topics as t', 't.id', '=', 'p.topic_id')
            ->whereNull('p.deleted_at')
            ->whereNull('t.deleted_at')
            ->count();
        $totalMembers = (int) $this->activeMembers()->count();
        $lastMember = $this->newestMembers()->first(['id', 'username']);
        DB::table('forum_stats')->updateOrInsert(
            ['id' => 1],
            [
                'total_topics' => $totalTopics,
                'total_posts' => $totalPosts,
                'total_members' => $totalMembers,
                'last_member_id' => $lastMember->id ?? null,
                'last_member_username' => $lastMember->username ?? null,
                'updated_at' => now(),
            ]
        );
        try {
            $this->app->cache()->delete('forum_stats');
        } catch (\Throwable $e) {
        }
        try {
            $this->app->cache()->delete('home_categories');
        } catch (\Throwable $e) {
        }

        return [
            'total_topics' => $totalTopics,
            'total_posts' => $totalPosts,
            'total_members' => $totalMembers,
            'last_member_username' => $lastMember->username ?? null,
        ];
    }

    /**
     * forum_stats satırı yok veya sıfır (bozuk) ise gerçek sayılardan hesaplayıp tabloyu günceller ve döner.
     * Böylece cron çalışmasa veya cache/DB sıfırlanmış olsa bile footer istatistikleri kendini toparlar.
     */
    private function repairAndGetStats(): array
    {
        try {
            return $this->recalculateForumStatsTotals();
        } catch (\Throwable $e) {
            return ['total_topics' => 0, 'total_posts' => 0, 'total_members' => 0, 'last_member_username' => null];
        }
    }

    /** Engelleyen + engellenen taraftaki kullanıcı id listesi. */
    public function getBlockedUserIds(int $userId): array
    {
        try {
            $mine = UserBlock::where('user_id', $userId)->pluck('blocked_user_id')->map(fn ($id) => (int) $id)->all();
            $theirs = UserBlock::where('blocked_user_id', $userId)->pluck('user_id')->map(fn ($id) => (int) $id)->all();
            return array_values(array_unique(array_merge($mine, $theirs)));
        } catch (\Throwable $e) {
            return [];
        }
    }

    public function countUnreadNotifications(int $userId, array $blockedUserIds): int
    {
        try {
            $q = Notification::query()
                ->where('user_id', $userId)
                ->whereNull('read_at')
                ->where('type', '!=', 'message');
            if (!empty($blockedUserIds)) {
                $blocked = array_values(array_unique(array_map(static fn ($id): int => (int) $id, $blockedUserIds)));
                $blocked = array_values(array_filter($blocked, static fn (int $id): bool => $id > 0));
                if ($blocked !== []) {
                    $driver = (string) DB::connection()->getDriverName();
                    if ($driver === 'mysql' || $driver === 'mariadb') {
                        $ph = implode(',', array_fill(0, count($blocked), '?'));
                        $expr = 'COALESCE(notifications.sender_user_id, IF(JSON_VALID(notifications.`data`), CAST(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(notifications.`data`, \'$.from_user_id\')), \'\') AS UNSIGNED), NULL), 0)';
                        $q->whereRaw("({$expr} = 0 OR {$expr} NOT IN ({$ph}))", $blocked);
                    } else {
                        $q->where(function ($w) use ($blocked): void {
                            $w->whereNull('sender_user_id')->orWhereNotIn('sender_user_id', $blocked);
                        });
                    }
                }
            }
            return (int) $q->count();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    public function countUnreadConversations(int $userId, array $blockedUserIds): int
    {
        try {
            $conversationIds = DB::table('conversation_user')
                ->where('user_id', $userId)
                ->whereNull('hidden_at')
                ->pluck('conversation_id');
            if ($conversationIds->isEmpty()) {
                return 0;
            }
            $convSvc = new \App\Services\ConversationService();
            $total = 0;
            foreach ($conversationIds as $cid) {
                $otherId = (int) DB::table('conversation_user')->where('conversation_id', $cid)->where('user_id', '!=', $userId)->value('user_id');
                if (!empty($blockedUserIds) && in_array($otherId, $blockedUserIds, true)) {
                    continue;
                }
                $total += $convSvc->countUnreadVisible((int) $cid, $userId);
            }
            return $total;
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /** Bekleyen şikayet sayısı. $user verilirse yalnızca mod.view_reports kapsamındaki forumlar (kapsamsız kayıtlar yalnız admin); null = global (eski davranış). */
    public function countPendingReports(?User $user = null): int
    {
        try {
            $q = PostReport::where('status', PostReport::STATUS_PENDING);
            if ($user !== null) {
                $scope = \App\Services\Moderation\ModPermissionService::forumIdsFor($user, 'mod.view_reports');
                if ($scope !== '*') {
                    if ($scope === []) {
                        return 0;
                    }
                    $q->whereIn('forum_id', $scope);
                }
            }
            return (int) $q->count();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /** Onay bekleyen üye sayısı (approved_at boş). $user verilirse mod.approve_user (global) şart; yoksa 0. */
    public function countPendingApprovals(?User $user = null): int
    {
        try {
            if ($user !== null && !\App\Services\Moderation\ModPermissionService::can($user, 'mod.approve_user')) {
                return 0;
            }
            return (int) User::whereNull('approved_at')->where('role_id', 3)->where('is_banned', 0)->count();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /** Onay bekleyen içerik (is_approved=0 konu + mesaj), yalnızca approve_thread/approve_post kapsamındaki forumlarda. */
    public function countPendingContent(User $user): int
    {
        try {
            $total = 0;
            foreach (['topics' => 'mod.approve_thread', 'posts' => 'mod.approve_post'] as $table => $key) {
                $scope = \App\Services\Moderation\ModPermissionService::forumIdsFor($user, $key);
                if ($scope === []) {
                    continue;
                }
                $q = DB::table($table)->where($table . '.is_approved', 0)->whereNull($table . '.deleted_at');
                if ($table === 'posts') {
                    $q->join('topics', 'topics.id', '=', 'posts.topic_id');
                    if ($scope !== '*') {
                        $q->whereIn('topics.forum_id', $scope);
                    }
                } elseif ($scope !== '*') {
                    $q->whereIn('forum_id', $scope);
                }
                $total += (int) $q->count();
            }
            return $total;
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /** Aktif duyurular (header + forum_section); kullanıcı kapatmış olanları hariç tutar. */
    public function loadActiveAnnouncements(int $userId = 0): array
    {
        try {
            $all = \App\Models\Announcement::getCachedActive();
        } catch (\Throwable $e) {
            return ['header' => [], 'forum_section' => []];
        }
        $dismissed = [];
        $cookieName = 'dismissed_announcements';
        if (isset($_COOKIE[$cookieName]) && $_COOKIE[$cookieName] !== '') {
            $dismissed = array_map('intval', explode(',', $_COOKIE[$cookieName]));
        }

        if ($userId > 0 && !empty($all)) {
            try {
                $ids = array_map(fn ($a) => (int) $a->id, $all);
                $dbDismissed = \App\Models\AnnouncementDismissal::where('user_id', $userId)
                    ->whereIn('announcement_id', $ids)
                    ->pluck('announcement_id')
                    ->map(fn ($id) => (int) $id)
                    ->all();
                $dismissed = array_values(array_unique(array_merge($dismissed, $dbDismissed)));
            } catch (\Throwable $e) {
            }
        }
        $header = [];
        $forumSection = [];
        foreach ($all as $a) {
            if (in_array((int) $a->id, $dismissed, true) && !empty($a->is_dismissible)) {
                continue;
            }
            $loc = $a->display_location ?? 'both';
            if ($loc === 'header' || $loc === 'both') {
                $header[] = $a;
            }
            if ($loc === 'forum_section' || $loc === 'both') {
                $forumSection[] = $a;
            }
        }
        return ['header' => $header, 'forum_section' => $forumSection];
    }

    /** Reklamları pozisyona göre yükle (position_key => [html, ...]); önbellek 5 dk. */
    public function loadAdsByPosition(): array
    {
        try {
            return \App\Models\Ad::getCachedByPosition();
        } catch (\Throwable $e) {
            return [];
        }
    }
}
