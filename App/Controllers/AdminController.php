<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Config\AdminNav;
use App\Config\AdminOptions;
use App\Models\Category;
use App\Models\ContactMessage;
use Modules\Docs\Models\DocPage;
use App\Models\Forum;
use App\Models\Post;
use App\Models\PostLike;
use App\Models\PostReport;
use App\Models\Topic;
use App\Models\User;
use App\Models\UserCustomField;
use App\Models\UserReputation;
use App\Services\SecurityLogUserLookup;
use Forecor\Core\Application;
use Illuminate\Database\Capsule\Manager as DB;

class AdminController extends BaseController
{
    public function __construct(Application $app)
    {
        parent::__construct($app);

        // Security Check
        $this->ensureAdminAccess();
    }

    private function ensureAdminAccess(): void
    {
        $user = $this->app->auth()->user();

        if (!$user) {
            $this->redirect(core_url('login'));
        }

        // Kapı: is_staff DEĞİL, admin.access_panel izni (role_id=1 her zaman girer -> kilitlenme olmaz).
        if (!\App\Services\Moderation\ModPermissionService::can($user, 'admin.access_panel')) {
            $this->forbidden();
        }

        // Admin 2FA: soru-cevap ile ek doğrulama. Muafiyet URL'ye değil denetleyiciye bağlı (sorgu dizesiyle atlatılamaz);
        // 2FA ayar sayfaları AdminTwoFaController içinde kendileri requireTwoFaVerified() çağırır.
        if (!$this instanceof AdminTwoFaController) {
            $this->requireTwoFaVerified();
        }
    }

    /** Admin 2FA tanımlıysa ve bu oturumda doğrulanmamışsa 2FA formuna yönlendirir. */
    protected function requireTwoFaVerified(): void
    {
        $user = $this->app->auth()->user();
        if (!$user || ($user->admin_twofa_question ?? '') === '') {
            return;
        }
        $verifiedId = (int) \Forecor\Core\SessionManager::get()->get('admin_2fa_verified_user_id', 0);
        if ($verifiedId !== (int) $user->id) {
            $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/twofa'));
            exit;
        }
    }

    protected function forbidden(): never
    {
        http_response_code(403);
        echo "403 Forbidden - Access Denied";
        exit;
    }

    /** Yalnız Yönetici (role_id=1). Rol/izin/hassas kullanıcı işlemleri için. */
    protected function requireAdmin(): void
    {
        if (!\App\Services\Moderation\ModPermissionService::isAdmin($this->app->auth()->user())) {
            $this->forbidden();
        }
    }

    /** Yönetici veya verilen izinlerden en az birine sahip (global kapsam). */
    protected function requireAnyPerm(string ...$keys): void
    {
        $u = $this->app->auth()->user();
        foreach ($keys as $k) {
            if (\App\Services\Moderation\ModPermissionService::can($u, $k)) {
                return;
            }
        }
        $this->forbidden();
    }

    /** Denetim günlüğü; tablo yoksa/hata olursa asıl işlemi bozmaz. */
    protected function auditLog(string $action, ?string $targetType = null, ?int $targetId = null, ?int $forumId = null, ?int $userId = null, array $meta = []): void
    {
        try {
            \App\Services\Moderation\ModLogService::record($this->app->auth()->user(), $action, $targetType, $targetId, $forumId, null, $userId, null, $meta);
        } catch (\Throwable $e) {
        }
    }

    /**
     * Returns admin menu groups and active page info (for Twig and PHP views).
     */
    protected function getAdminNavData(): array
    {
        $adminPath = env('ADMIN_PATH', 'admin');
        $requestUri = $_SERVER['REQUEST_URI'] ?? '/' . $adminPath;

        $hooks = $this->app->hooks();
        $tabs = AdminNav::withPlugins(
            AdminNav::tabs($adminPath),
            $hooks ? static fn (array $g): array => (array) $hooks->applyFilters('admin.menu', $g) : null
        );
        $tabs = AdminNav::prepare($tabs, $this->app->auth()->user(), $adminPath);
        $active = AdminNav::resolve($tabs, $requestUri, $adminPath);
        $item = $active['item'];

        [$optTabs, $optGroup] = $this->optionsShell($item, $requestUri, $adminPath);

        return [
            'adminNavGroups' => $tabs,
            'adminActiveGroup' => $active['tab'],
            'adminActiveChildUrl' => $item['url'] ?? '',
            'adminHasSubnav' => $active['tab'] !== 'home',
            'adminOptionsTabs' => $optTabs,
            'adminOptionsGroup' => $optGroup,
            'adminBreadcrumb' => AdminNav::breadcrumb($tabs, $active),
        ];
    }

    /**
     * Seçenekler kabuğu: aktif öğe bir seçenek grubuysa grubun sekme çubuğu.
     * AdminOptions yoksa (WP-B gelmeden) null döner.
     *
     * @return array{0:?list<array{label:string,url:string,active:bool}>,1:?array{id:string,label:string,desc:string}}
     */
    private function optionsShell(?array $item, string $requestUri, string $adminPath): array
    {
        if ($item === null || !str_starts_with((string) ($item['id'] ?? ''), 'opt.') || !class_exists(AdminOptions::class)) {
            return [null, null];
        }
        $id = substr($item['id'], 4);
        try {
            $g = AdminOptions::groups()[$id] ?? null;
        } catch (\Throwable) {
            return [null, null];
        }
        if (!is_array($g)) {
            return [null, null];
        }
        $rows = [];
        foreach (($g['tabs'] ?? []) as $t) {
            $path = (string) ($t['path'] ?? $t[2] ?? '');
            $match = array_map(static fn ($m) => AdminNav::full((string) $m, $adminPath), (array) ($t['match'] ?? $t[3] ?? [$path]));
            $rows[] = [
                'label' => lang((string) ($t['label_key'] ?? $t[1] ?? '')),
                'url' => core_url(ltrim(AdminNav::full($path, $adminPath), '/')),
                'match' => $match,
            ];
        }
        // aktif sekme: tek öğeli sahte sekme dizisiyle aynı çözücü (yol sınırı + ?tab=)
        $act = null;
        foreach ($rows as $n => $r) {
            $probe = AdminNav::resolve([['id' => 't', 'match' => [], 'children' => [['id' => 'x', 'url' => '', 'match' => $r['match']]]]], $requestUri, $adminPath);
            if ($probe['item'] !== null && ($act === null || strlen((string) $r['match'][0]) > strlen((string) $rows[$act]['match'][0]))) {
                $act = $n;
            }
        }
        $out = [];
        foreach ($rows as $n => $r) {
            $out[] = ['label' => $r['label'], 'url' => $r['url'], 'active' => $n === ($act ?? 0)];
        }
        return [$out, ['id' => $id, 'label' => $item['label'], 'desc' => isset($g['desc_key']) ? lang((string) $g['desc_key']) : '']];
    }

    protected function view(string $view, array $data = []): string
    {
        $basePath = $this->app->getBasePath();
        $adminPath = env('ADMIN_PATH', 'admin');
        $viewPath = str_replace('admin/', '', $view);
        $twigTemplate = $viewPath . '.html.twig';
        $twigPath = $basePath . DIRECTORY_SEPARATOR . 'Inc' . DIRECTORY_SEPARATOR . 'Template' . DIRECTORY_SEPARATOR . 'admin' . DIRECTORY_SEPARATOR . 'default' . DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $viewPath) . '.html.twig';

        $data['pageTitle'] = $data['pageTitle'] ?? lang('admin.common.admin_panel');
        $data['locale'] = $data['locale'] ?? $this->locale();
        $data['user'] = $data['user'] ?? $this->app->auth()->user();
        $data['adminPath'] = $adminPath;
        $data['app'] = $this->app;
        $data['attackModeOn'] = $this->app->getSettingRaw('security_attack_mode', '0') === '1';
        $data = array_merge($data, $this->getAdminNavData());
        // Panel logosu: Sistem ayarlarındaki favicon, yoksa forum logosu, yoksa paketle gelen varsayılan.
        $data['admin_logo_url'] = (string) ($this->getSetting('forum_favicon_url', '') ?: $this->getSetting('forum_logo_url', ''));
        $data['admin_site_name'] = (string) $this->getSetting('seo_site_name', '');
        $data['version_upgrade_available'] = \App\Services\VersionCheckService::isUpgradeAvailable();
        $data['version_latest_remote'] = \App\Services\VersionCheckService::getLatestRemoteVersion();
        $data['version_current'] = \App\Version::VERSION;
        $data['version_file_status'] = \App\Services\VersionCheckService::getFileVerificationStatus();
        $data['version_integrity_problem'] = \App\Services\VersionCheckService::hasIntegrityProblems();
        $data['version_integrity_message'] = \App\Services\VersionCheckService::getIntegrityMessage();

        // Eklenti şablonu: "@Eklenti/yol" (Twig namespace; PluginLoader::getPluginViewPaths)
        if (str_starts_with($view, '@')) {
            return $this->app->twig('admin')->render($view . '.html.twig', $data);
        }

        if (is_file($twigPath)) {
            return $this->app->twig('admin')->render($twigTemplate, $data);
        }

        // Admin paneli tamamen Twig kullanır; PHP fallback kaldırıldı.
        http_response_code(500);
        return '<!-- Admin view not found (Twig only): ' . htmlspecialchars($viewPath . '.html.twig') . ' -->';
    }

    public function index(): string
    {
        $today = date('Y-m-d');
        $stats = [];

        try {
            $stats['totalUsers'] = (int) User::count();
        } catch (\Throwable $e) {
            $stats['totalUsers'] = 0;
        }
        try {
            $stats['totalTopics'] = (int) DB::table('topics')->whereNull('deleted_at')->count();
        } catch (\Throwable $e) {
            $stats['totalTopics'] = 0;
        }
        try {
            $stats['totalPosts'] = (int) DB::table('posts as p')
                ->join('topics as t', 't.id', '=', 'p.topic_id')
                ->whereNull('p.deleted_at')
                ->whereNull('t.deleted_at')
                ->count();
        } catch (\Throwable $e) {
            $stats['totalPosts'] = 0;
        }
        try {
            $stats['pendingReports'] = (int) PostReport::where('status', 'pending')->count();
        } catch (\Throwable $e) {
            $stats['pendingReports'] = 0;
        }
        try {
            $stats['bannedUsers'] = (int) User::where('is_banned', 1)->count();
        } catch (\Throwable $e) {
            $stats['bannedUsers'] = 0;
        }
        try {
            $stats['totalCategories'] = (int) Category::count();
        } catch (\Throwable $e) {
            $stats['totalCategories'] = 0;
        }
        try {
            $stats['totalForums'] = (int) Forum::count();
        } catch (\Throwable $e) {
            $stats['totalForums'] = 0;
        }
        try {
            $stats['totalLikes'] = (int) PostLike::count();
        } catch (\Throwable $e) {
            $stats['totalLikes'] = 0;
        }
        try {
            $stats['totalViews'] = (int) DB::table('topics')->whereNull('deleted_at')->sum('view_count');
        } catch (\Throwable $e) {
            $stats['totalViews'] = 0;
        }
        try {
            $stats['totalCustomFields'] = (int) UserCustomField::count();
        } catch (\Throwable $e) {
            $stats['totalCustomFields'] = 0;
        }
        try {
            $stats['totalArticles'] = (int) DB::table('topics')->whereNull('deleted_at')->where('type', 'article')->count();
        } catch (\Throwable $e) {
            $stats['totalArticles'] = 0;
        }
        try {
            $stats['totalReplies'] = (int) DB::table('topics')->whereNull('deleted_at')->sum('reply_count');
        } catch (\Throwable $e) {
            $stats['totalReplies'] = 0;
        }
        try {
            $stats['totalRep'] = (int) UserReputation::count();
        } catch (\Throwable $e) {
            $stats['totalRep'] = 0;
        }
        try {
            $stats['positiveRep'] = (int) UserReputation::where('value', 1)->count();
        } catch (\Throwable $e) {
            $stats['positiveRep'] = 0;
        }
        try {
            $stats['negativeRep'] = (int) UserReputation::where('value', -1)->count();
        } catch (\Throwable $e) {
            $stats['negativeRep'] = 0;
        }
        try {
            $stats['unreadContactCount'] = (int) ContactMessage::where('is_read', 0)->count();
        } catch (\Throwable $e) {
            $stats['unreadContactCount'] = 0;
        }

        try {
            $stats['todayUsers'] = (int) User::whereDate('created_at', $today)->count();
        } catch (\Throwable $e) {
            $stats['todayUsers'] = 0;
        }
        try {
            $stats['todayTopics'] = (int) DB::table('topics')
                ->whereNull('deleted_at')
                ->whereDate('created_at', $today)
                ->count();
        } catch (\Throwable $e) {
            $stats['todayTopics'] = 0;
        }
        try {
            $stats['todayPosts'] = (int) DB::table('posts as p')
                ->join('topics as t', 't.id', '=', 'p.topic_id')
                ->whereNull('p.deleted_at')
                ->whereNull('t.deleted_at')
                ->whereDate('p.created_at', $today)
                ->count();
        } catch (\Throwable $e) {
            $stats['todayPosts'] = 0;
        }

        $threshold = time() - 900;
        try {
            $stats['onlineUsers'] = (int) (DB::table('sessions')->whereNotNull('user_id')->where('last_activity', '>', $threshold)->selectRaw('COUNT(DISTINCT user_id) as cnt')->value('cnt') ?? 0);
        } catch (\Throwable $e) {
            $stats['onlineUsers'] = 0;
        }

        $recentUsers = [];
        try {
            $recentUsers = User::with('role')->orderByDesc('created_at')->limit(5)->get()->map(fn ($u) => (object)['id' => $u->id, 'username' => $u->username, 'email' => $u->email, 'avatar_path' => $u->avatar_path, 'created_at' => $u->created_at?->format('Y-m-d H:i:s'), 'is_banned' => $u->is_banned, 'is_verified' => $u->is_verified, 'role_name' => $u->role?->name, 'role_color' => $u->role?->color])->all();
        } catch (\Throwable $e) {
        }

        $recentTopics = [];
        try {
            $recentTopics = Topic::visibleToUserWithPrivacy($this->app->auth()->user()->id ?? null, true)->with(['user', 'forum'])->orderByDesc('created_at')->limit(5)->get()->map(fn ($t) => (object)['id' => $t->id, 'title' => $t->title, 'slug' => $t->slug, 'reply_count' => $t->reply_count, 'view_count' => $t->view_count, 'created_at' => $t->created_at?->format('Y-m-d H:i:s'), 'username' => $t->user?->username, 'forum_name' => $t->forum?->name])->all();
        } catch (\Throwable $e) {
        }

        $recentArticles = [];
        try {
            $recentArticles = Topic::visibleToUserWithPrivacy($this->app->auth()->user()->id ?? null, true)->whereRaw("COALESCE(type, 'topic') = 'article'")->with(['user', 'forum'])->orderByDesc('created_at')->limit(5)->get()->map(fn ($t) => (object)['id' => $t->id, 'title' => $t->title, 'slug' => $t->slug, 'reply_count' => $t->reply_count, 'created_at' => $t->created_at?->format('Y-m-d H:i:s'), 'username' => $t->user?->username, 'forum_name' => $t->forum?->name])->all();
        } catch (\Throwable $e) {
        }

        $recentDocPages = [];
        try {
            $recentDocPages = DocPage::with('section')->orderByDesc('id')->limit(5)->get()->map(fn ($p) => (object)['id' => $p->id, 'title' => $p->title, 'slug' => $p->slug, 'section_name' => $p->section?->title ?? '—', 'section_id' => $p->section_id])->all();
        } catch (\Throwable $e) {
        }

        $recentPosts = [];
        try {
            $recentPosts = Post::with(['topic', 'user'])->orderByDesc('created_at')->limit(10)->get()->map(function ($p) {
                $topicId = (int) ($p->topic_id ?? 0);
                $url = $topicId > 0 ? core_url('topic/' . topic_url_path_by_id($topicId) . '#post-' . (int) $p->id) : '#';
                return (object)[
                    'id' => $p->id,
                    'topic_id' => $topicId,
                    'topic_title' => $p->topic?->title ?? '—',
                    'topic_url' => $url,
                    'username' => $p->user?->username ?? '—',
                    'body_excerpt' => mb_substr(strip_tags((string) ($p->body_html ?? $p->body ?? '')), 0, 80) . (mb_strlen(strip_tags((string) ($p->body_html ?? $p->body ?? ''))) > 80 ? '…' : ''),
                    'created_at' => $p->created_at?->format('Y-m-d H:i:s'),
                ];
            })->all();
        } catch (\Throwable $e) {
        }

        $recentReps = [];
        try {
            $recentReps = UserReputation::with(['fromUser:id,username', 'toUser:id,username'])
                ->orderByDesc('created_at')
                ->limit(3)
                ->get()
                ->map(fn ($r) => (object) [
                    'value' => $r->value,
                    'comment' => $r->comment,
                    'created_at' => $r->created_at?->format('Y-m-d H:i:s'),
                    'from_username' => $r->fromUser->username ?? null,
                    'to_username' => $r->toUser->username ?? null,
                ])
                ->all();
        } catch (\Throwable $e) {
        }

        $recentContactMessages = [];
        try {
            $recentContactMessages = ContactMessage::orderByDesc('created_at')->limit(5)->get(['id', 'name', 'email', 'subject', 'is_read', 'created_at'])->all();
        } catch (\Throwable $e) {
        }

        $trafficLogEntries = [];
        $trafficLogRetentionMinutes = 20;
        try {
            $trafficLogRetentionMinutes = (int) $this->app->getSetting('analytics_log_retention_minutes', '20');
            $trafficLogRetentionMinutes = in_array($trafficLogRetentionMinutes, [10, 20, 30, 60], true) ? $trafficLogRetentionMinutes : 20;
            $trafficLogEntries = \App\Services\AnalyticsLogger::readLastMinutes(30, $trafficLogRetentionMinutes);
        } catch (\Throwable $e) {
        }
        $securityLogEntries = [];
        try {
            $retentionDays = (int) $this->app->getSetting('security_log_retention_days', '7');
            $securityLogEntries = \App\Services\SecurityLogger::read(15, $retentionDays > 0 ? $retentionDays : 7);
        } catch (\Throwable $e) {
        }

        $systemInfo = ['php' => PHP_VERSION, 'db' => 'MySQL'];
        try {
            $v = DB::selectOne('SELECT VERSION() as v');
            $systemInfo['db'] = 'MySQL ' . ($v->v ?? '');
        } catch (\Throwable $e) {
        }

        $systemInfo['dbSize'] = 0;
        try {
            $row = DB::selectOne("SELECT SUM(data_length + index_length) as total FROM information_schema.tables WHERE table_schema = DATABASE()");
            $systemInfo['dbSize'] = $row ? (int) ($row->total ?? 0) : 0;
        } catch (\Throwable $e) {
        }

        $systemInfo['uploadSize'] = 0;
        $uploadRoot = trim(str_replace('\\', '/', (string) \App\Models\Setting::getValue('storage_local_path', 'uploads')), '/');
        $uploadRoot = $uploadRoot !== '' && preg_match('#\.\.#', $uploadRoot) === 0 ? $uploadRoot : 'uploads';
        $uploadDir = $this->app->getBasePath() . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $uploadRoot);
        if (is_dir($uploadDir)) {
            try {
                $sz = 0;
                $iter = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($uploadDir, \FilesystemIterator::SKIP_DOTS));
                foreach ($iter as $f) {
                    if ($f->isFile()) {
                        $sz += $f->getSize();
                    }
                }
                $systemInfo['uploadSize'] = $sz;
            } catch (\Throwable $e) {
            }
        }

        $mergeIps = array_merge(
            SecurityLogUserLookup::collectIpsFromAnalyticsEntries($trafficLogEntries),
            SecurityLogUserLookup::collectIpsFromAuditEntries($securityLogEntries)
        );
        $ipLabels = SecurityLogUserLookup::labelsForIps($mergeIps);

        $logLines = [];
        foreach ($trafficLogEntries as $e) {
            $logLines[] = ['ts' => (int) ($e['ts'] ?? 0), 'msg' => \App\Services\AnalyticsLogger::formatMessage($e, $ipLabels)];
        }
        if (empty($logLines) && !empty($securityLogEntries)) {
            foreach (array_slice($securityLogEntries, 0, 15) as $e) {
                $msg = date('H:i:s', (int) ($e['ts'] ?? 0)) . ' — ' . \App\Services\SecurityLogger::eventLabel($e['event'] ?? '') . ' (IP: ' . ($e['ip'] ?? '?') . ')';
                $ip = trim((string) ($e['ip'] ?? $e['client_ip'] ?? ''));
                if ($ip !== '' && isset($ipLabels[$ip])) {
                    $msg .= ' — ' . lang('analytics.ip_resolved_users', ['users' => $ipLabels[$ip]]);
                }
                $logLines[] = [
                    'ts' => (int) ($e['ts'] ?? 0),
                    'msg' => $msg,
                ];
            }
        }
        usort($logLines, fn ($a, $b) => $b['ts'] - $a['ts']);
        $logLines = array_slice($logLines, 0, 25);

        return $this->view('index', [
            'pageTitle' => admin__('menu.dashboard'),
            'user' => $this->app->auth()->user(),
            'stats' => $stats,
            'recentUsers' => $recentUsers,
            'recentTopics' => $recentTopics,
            'recentArticles' => $recentArticles,
            'recentDocPages' => $recentDocPages,
            'recentPosts' => $recentPosts,
            'recentReps' => $recentReps,
            'recentContactMessages' => $recentContactMessages,
            'trafficLogEntries' => $trafficLogEntries,
            'trafficLogRetentionMinutes' => $trafficLogRetentionMinutes,
            'securityLogEntries' => $securityLogEntries,
            'systemInfo' => $systemInfo,
            'logLines' => $logLines,
            'pendingTasks' => $this->pendingTasks($stats),
        ]);
    }

    /**
     * Ana Sayfa "bekleyen işler": yalnız sayacı > 0 olan satırlar. Her kaynak hata verirse 0 sayılır.
     *
     * @return list<array{key:string,label:string,count:int,url:string,tone:string}>
     */
    private function pendingTasks(array $stats): array
    {
        $ap = (string) env('ADMIN_PATH', 'admin');
        $count = static function (callable $fn): int {
            try {
                return max(0, (int) $fn());
            } catch (\Throwable) {
                return 0;
            }
        };
        $rows = [
            ['reports', (int) ($stats['pendingReports'] ?? 0), 'topic-settings', 'warning'],
            ['contact', (int) ($stats['unreadContactCount'] ?? 0), 'contact', 'info'],
            ['approval', $count(fn () => $this->getSetting('registration_requires_approval') === '1'
                ? User::whereNull('approved_at')->count() : 0), 'users?filter=pending', 'warning'],
            ['update', $count(fn () => \App\Services\VersionCheckService::isUpgradeAvailable() ? 1 : 0), 'update', 'info'],
            ['integrity', $count(fn () => \App\Services\VersionCheckService::hasIntegrityProblems() ? 1 : 0), 'file-verification', 'danger'],
            ['maintenance', $count(fn () => $this->getSetting('maintenance_mode') === '1' ? 1 : 0), 'settings/general', 'warning'],
            ['attack', $count(fn () => $this->app->getSettingRaw('security_attack_mode', '0') === '1' ? 1 : 0), 'security', 'danger'],
        ];
        $out = [];
        foreach ($rows as [$key, $n, $path, $tone]) {
            if ($n > 0) {
                $out[] = ['key' => $key, 'label' => lang('admin.nav.pending.' . $key), 'count' => $n, 'url' => core_url($ap . '/' . $path), 'tone' => $tone];
            }
        }
        return $out;
    }
}
