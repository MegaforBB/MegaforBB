<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\Role;
use App\Models\User;
use App\Services\Moderation\ModLogService;
use App\Services\Moderation\ModPermissionService;

class AdminUserController extends AdminController
{
    public function index(): string
    {
        $q = trim((string) ($_GET['q'] ?? ''));
        $roleId = (int) ($_GET['role'] ?? 0);
        $status = (string) ($_GET['status'] ?? '');
        $perPage = (int) ($_GET['per'] ?? 50);
        if (!in_array($perPage, [25, 50, 100, 200], true)) {
            $perPage = 50;
        }

        $query = User::with('role');
        if ($q !== '') {
            $like = '%' . addcslashes(mb_substr($q, 0, 100), '\\%_') . '%';
            $query->where(fn ($w) => $w->where('username', 'like', $like)->orWhere('email', 'like', $like));
        }
        if ($roleId > 0) {
            $query->where('role_id', $roleId);
        }
        if ($status === 'banned') {
            $query->where('is_banned', 1);
        } elseif ($status === 'active') {
            $query->where('is_banned', 0);
        } else {
            $status = '';
        }

        $total = (clone $query)->count();
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, (int) ($_GET['page'] ?? 1)), $pages);
        $users = $query->orderBy('id', 'desc')->forPage($page, $perPage)->get();

        return $this->view('users/index', [
            'pageTitle' => admin__('menu.users'),
            'users' => $users,
            'user' => $this->app->auth()->user(),
            'roles' => Role::orderBy('sort_order')->get(['id', 'name']),
            'f' => ['q' => $q, 'role' => $roleId, 'status' => $status, 'per' => $perPage],
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
        ]);
    }

    /** Yönetici her hesaba; diğerleri yalnız canActOnUser (kendine/admin'e/üst-eşit staff'a hayır) ile işlem yapar. */
    private function guardTarget(User $target): void
    {
        $actor = $this->app->auth()->user();
        if (ModPermissionService::isAdmin($actor)) {
            return;
        }
        if (!ModPermissionService::canActOnUser($actor, $target)) {
            ModLogService::denied($actor, 'user_edit', 'user', (int) $target->id);
            $this->forbidden();
        }
    }

    public function create(): string
    {
        $this->requireAdmin();
        $roles = Role::orderBy('sort_order')->get();
        $schema = \Illuminate\Database\Capsule\Manager::connection()->getSchemaBuilder();
        $hasInviteColumns = $schema->hasColumn('users', 'available_invites');
        $userError = $this->app->session()->getFlashBag()->get('user_error');
        $userError = is_array($userError) ? ($userError[0] ?? '') : $userError;
        return $this->view('users/form', [
            'pageTitle' => admin__('common.add') . ' ' . admin__('menu.users'),
            'editUser' => new User(),
            'roles' => $roles,
            'user' => $this->app->auth()->user(),
            'hasInviteColumns' => $hasInviteColumns,
            'user_error' => $userError,
            'hasProfileFields' => $this->hasProfileColumns($schema),
        ]);
    }

    private const CSRF_TOKEN = 'csrf';

    public function store(): void
    {
        $this->requireAdmin(); // rol/e-posta/parola atama yalnız Yönetici
        if (!core_csrf_valid(self::CSRF_TOKEN, (string) ($_POST['_token'] ?? ''))) {
            $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/users'));
            return;
        }
        $username = trim((string) ($_POST['username'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $role_id = (int)($_POST['role_id'] ?? 2);
        $role_id = $this->allowedRoleId($role_id);

        $formatErr = \App\Services\AuthService::validateUsernameFormat($username);
        if ($formatErr !== null) {
            $this->app->session()->getFlashBag()->add('user_error', $formatErr);
            $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/users/create'));
            return;
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->app->session()->getFlashBag()->add('user_error', lang('auth.valid_email'));
            $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/users/create'));
            return;
        }
        if (User::where('email', $email)->exists()) {
            $this->app->session()->getFlashBag()->add('user_error', lang('admin.users.email_taken'));
            $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/users/create'));
            return;
        }

        $data = [
            'username' => $username,
            'email' => $email,
            'role_id' => $role_id,
            'is_banned' => isset($_POST['is_banned']) ? 1 : 0,
            'is_verified' => isset($_POST['is_verified']) ? 1 : 0,
            'locale' => $_POST['locale'] ?? 'tr',
            'location' => $_POST['location'] ?? null,
            'website' => $_POST['website'] ?? null,
            'bio' => $_POST['bio'] ?? null,
            'custom_title' => $_POST['custom_title'] ?? null,
            'warning_points' => 0, // salt-okunur: yalnız uyarı sistemi yazar
            'reward_points' => (int)($_POST['reward_points'] ?? 0),
        ];
        $schema = \Illuminate\Database\Capsule\Manager::connection()->getSchemaBuilder();
        if ($schema->hasColumn('users', 'available_invites')) {
            $data['available_invites'] = max(0, (int)($_POST['available_invites'] ?? 0));
        }
        if ($schema->hasColumn('users', 'first_name')) {
            $data['first_name'] = trim((string)($_POST['first_name'] ?? '')) ?: null;
        }
        if ($schema->hasColumn('users', 'last_name')) {
            $data['last_name'] = trim((string)($_POST['last_name'] ?? '')) ?: null;
        }
        if ($schema->hasColumn('users', 'show_name')) {
            $data['show_name'] = isset($_POST['show_name']) && $_POST['show_name'] === '1' ? 1 : 0;
        }
        if ($schema->hasColumn('users', 'birthday')) {
            $b = trim((string)($_POST['birthday'] ?? ''));
            $data['birthday'] = ($b !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $b)) ? $b : null;
        }
        if ($schema->hasColumn('users', 'avatar_path')) {
            $data['avatar_path'] = trim((string)($_POST['avatar_path'] ?? '')) ?: null;
        }
        if ($schema->hasColumn('users', 'cover_photo_path')) {
            $data['cover_photo_path'] = trim((string)($_POST['cover_photo_path'] ?? '')) ?: null;
        }
        if ($schema->hasColumn('users', 'signature')) {
            $sig = trim((string)($_POST['signature'] ?? ''));
            $data['signature'] = $sig !== '' ? \core_sanitize_signature($sig) : null;
        }

        if (!empty($password)) {
            $data['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
        }

        $created = User::create($data);
        $this->auditLog('user_create', 'user', (int) $created->id, null, (int) $created->id, ['role_id' => $role_id]);

        $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/users'));
    }

    public function edit(string $id): string
    {
        $editUser = User::with('usedInvitation.inviter')->findOrFail((int)$id);
        $this->guardTarget($editUser);
        $roles = Role::orderBy('sort_order')->get();
        $schema = \Illuminate\Database\Capsule\Manager::connection()->getSchemaBuilder();
        $hasInviteColumns = $schema->hasColumn('users', 'available_invites');
        $userError = $this->app->session()->getFlashBag()->get('user_error');
        $userError = is_array($userError) ? ($userError[0] ?? '') : $userError;
        return $this->view('users/form', [
            'pageTitle' => admin__('common.edit') . ' ' . admin__('menu.users'),
            'editUser' => $editUser,
            'roles' => $roles,
            'user' => $this->app->auth()->user(),
            'actorIsAdmin' => ModPermissionService::isAdmin($this->app->auth()->user()),
            'hasInviteColumns' => $hasInviteColumns,
            'user_error' => $userError,
            'hasProfileFields' => $this->hasProfileColumns($schema),
        ]);
    }

    private function hasProfileColumns(\Illuminate\Database\Schema\Builder $schema): bool
    {
        return $schema->hasColumn('users', 'first_name')
            || $schema->hasColumn('users', 'last_name')
            || $schema->hasColumn('users', 'avatar_path')
            || $schema->hasColumn('users', 'cover_photo_path')
            || $schema->hasColumn('users', 'signature')
            || $schema->hasColumn('users', 'show_name')
            || $schema->hasColumn('users', 'birthday');
    }

    public function update(string $id): void
    {
        if (!core_csrf_valid(self::CSRF_TOKEN, (string) ($_POST['_token'] ?? ''))) {
            $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/users'));
            return;
        }
        $editUser = User::findOrFail((int)$id);
        $this->guardTarget($editUser); // S2: hedef rol/kimlik kontrolü
        $actor = $this->app->auth()->user();
        $isAdmin = ModPermissionService::isAdmin($actor);
        $before = ['role_id' => (int) $editUser->role_id, 'email' => (string) $editUser->email];
        $wasBanned = (int)($editUser->is_banned ?? 0);
        $requestedRoleId = (int)($_POST['role_id'] ?? $editUser->role_id);
        $newUsername = trim((string) ($_POST['username'] ?? $editUser->username));
        $formatErr = \App\Services\AuthService::validateUsernameFormat($newUsername);
        if ($formatErr !== null) {
            $this->app->session()->getFlashBag()->add('user_error', $formatErr);
            $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/users/edit/' . $id));
            return;
        }
        $usernameTaken = User::where('username', $newUsername)->where('id', '!=', $editUser->id)->exists();
        if ($usernameTaken) {
            $this->app->session()->getFlashBag()->add('user_error', lang('admin.users.username_taken'));
            $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/users/edit/' . $id));
            return;
        }
        $editUser->username = $newUsername;
        $newEmail = trim((string) ($_POST['email'] ?? $editUser->email));
        if (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
            $this->app->session()->getFlashBag()->add('user_error', lang('auth.valid_email'));
            $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/users/edit/' . $id));
            return;
        }
        $emailTaken = User::where('email', $newEmail)->where('id', '!=', $editUser->id)->exists();
        if ($emailTaken) {
            $this->app->session()->getFlashBag()->add('user_error', lang('admin.users.email_taken'));
            $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/users/edit/' . $id));
            return;
        }
        // E-posta / rol / parola: yalnız Yönetici. Yönetici kendi rolünü düşüremez (kilitlenme).
        if ($isAdmin) {
            $editUser->email = $newEmail;
            $editUser->role_id = ((int) $editUser->id === (int) $actor->id) ? (int) $editUser->role_id : $this->allowedRoleId($requestedRoleId);
        }
        $editUser->is_banned = isset($_POST['is_banned']) ? 1 : 0;
        $editUser->is_verified = isset($_POST['is_verified']) ? 1 : 0;

        $editUser->locale = $_POST['locale'] ?? 'tr';
        $editUser->location = $_POST['location'] ?? null;
        $editUser->website = $_POST['website'] ?? null;
        $editUser->bio = $_POST['bio'] ?? null;

        $editUser->custom_title = $_POST['custom_title'] ?? null;
        // warning_points salt-okunur (uyarı sistemi yazar)
        $editUser->reward_points = (int)($_POST['reward_points'] ?? 0);

        $schema = \Illuminate\Database\Capsule\Manager::connection()->getSchemaBuilder();
        if ($schema->hasColumn('users', 'available_invites')) {
            $editUser->available_invites = max(0, (int)($_POST['available_invites'] ?? $editUser->available_invites ?? 0));
        }
        if ($schema->hasColumn('users', 'first_name')) {
            $editUser->first_name = trim((string)($_POST['first_name'] ?? '')) ?: null;
        }
        if ($schema->hasColumn('users', 'last_name')) {
            $editUser->last_name = trim((string)($_POST['last_name'] ?? '')) ?: null;
        }
        if ($schema->hasColumn('users', 'show_name')) {
            $editUser->show_name = isset($_POST['show_name']) && $_POST['show_name'] === '1' ? 1 : 0;
        }
        if ($schema->hasColumn('users', 'birthday')) {
            $b = trim((string)($_POST['birthday'] ?? ''));
            $editUser->birthday = ($b !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $b)) ? $b : null;
        }
        if ($schema->hasColumn('users', 'avatar_path')) {
            $editUser->avatar_path = trim((string)($_POST['avatar_path'] ?? '')) ?: null;
        }
        if ($schema->hasColumn('users', 'cover_photo_path')) {
            $editUser->cover_photo_path = trim((string)($_POST['cover_photo_path'] ?? '')) ?: null;
        }
        if ($schema->hasColumn('users', 'signature')) {
            $sig = trim((string)($_POST['signature'] ?? ''));
            $editUser->signature = $sig !== '' ? \core_sanitize_signature($sig) : null;
        }

        $password = $_POST['password'] ?? '';
        $pwChanged = $isAdmin && !empty($password);
        if ($pwChanged) {
            $editUser->password_hash = password_hash($password, PASSWORD_DEFAULT);
        }

        $editUser->save();
        if ($isAdmin && ($pwChanged || $before['role_id'] !== (int) $editUser->role_id || $before['email'] !== (string) $editUser->email)) {
            $this->auditLog('user_sensitive_edit', 'user', (int) $editUser->id, null, (int) $editUser->id, [
                'role_before' => $before['role_id'], 'role_after' => (int) $editUser->role_id,
                'email_changed' => $before['email'] !== (string) $editUser->email, 'password_changed' => $pwChanged,
            ]);
        }

        if ((int)$editUser->is_banned === 1 && $wasBanned === 0) {
            $adminUsername = $this->app->auth()->user()->username ?? 'Admin';
            \App\Services\WebhookService::notifyUserBanned([$editUser->id], $adminUsername);
        }

        $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/users'));
    }

    /** Kullanıcı birleştirme sayfası (GET: ?a=&b= id ya da kullanıcı adı). */
    public function mergeForm(): string
    {
        return $this->mergeView((string) ($_GET['a'] ?? ''), (string) ($_GET['b'] ?? ''), (string) ($_GET['keep'] ?? 'a'));
    }

    /** POST: mode=preview (yazma yok) veya mode=merge (onay kutusu zorunlu). */
    public function mergeRun(): string
    {
        $a = (string) ($_POST['a'] ?? '');
        $b = (string) ($_POST['b'] ?? '');
        $keep = ($_POST['keep'] ?? 'a') === 'b' ? 'b' : 'a';
        if (!core_csrf_valid(self::CSRF_TOKEN, (string) ($_POST['_token'] ?? ''))) {
            return $this->mergeView($a, $b, $keep, ['error' => admin__('user_merge.err_csrf')]);
        }
        if ((int) ($this->app->auth()->user()->role_id ?? 0) !== 1) {
            return $this->mergeView($a, $b, $keep, ['error' => admin__('user_merge.err_forbidden')]);
        }
        $mode = ($_POST['mode'] ?? 'preview') === 'merge' ? 'merge' : 'preview';
        [$ua, $ub] = [$this->findMergeUser($a), $this->findMergeUser($b)];
        $main = $keep === 'a' ? $ua : $ub;
        $sec = $keep === 'a' ? $ub : $ua;
        if (!$main || !$sec) {
            return $this->mergeView($a, $b, $keep, ['error' => admin__('user_merge.err_not_found')]);
        }
        $actor = $this->app->auth()->user();
        $svc = new \App\Services\UserMergeService();
        $extra = [];
        try {
            if ($mode === 'merge' && empty($_POST['confirm'])) {
                $extra['error'] = admin__('user_merge.err_confirm');
            } elseif ($mode === 'merge') {
                $extra['result'] = $svc->merge((int) $main->id, (int) $sec->id, (int) $actor->id);
                return $this->mergeView((string) $main->id, '', 'a', $extra);
            } else {
                $extra['preview'] = $svc->preview((int) $main->id, (int) $sec->id, (int) $actor->id);
            }
        } catch (\InvalidArgumentException $e) {
            $extra['error'] = admin__('user_merge.' . $e->getMessage());
        } catch (\Throwable $e) {
            $extra['error'] = admin__('user_merge.err_failed') . (core_config('app.debug', false) ? ' [' . $e->getMessage() . ']' : '');
        }
        return $this->mergeView($a, $b, $keep, $extra);
    }

    /** id ya da kullanıcı adı ile kullanıcı bul. */
    private function findMergeUser(string $q): ?User
    {
        $q = trim($q);
        if ($q === '') {
            return null;
        }
        return ctype_digit($q) ? User::with('role')->find((int) $q) : User::with('role')->where('username', $q)->first();
    }

    private function mergeView(string $a, string $b, string $keep, array $extra = []): string
    {
        $actor = $this->app->auth()->user();
        $isFull = (int) ($actor->role_id ?? 0) === 1;
        $users = ['a' => $isFull ? $this->findMergeUser($a) : null, 'b' => $isFull ? $this->findMergeUser($b) : null];
        $svc = new \App\Services\UserMergeService();
        $cards = [];
        foreach ($users as $k => $u) {
            $cards[$k] = $u ? ['u' => $u, 's' => $svc->summary((int) $u->id)] : null;
        }
        $mainU = $users[$keep === 'b' ? 'b' : 'a'];
        $secU = $users[$keep === 'b' ? 'a' : 'b'];
        $warn = [];
        if ($mainU && $secU) {
            if ($secU->role && $secU->role->is_staff && (int) $secU->role_id !== 1) {
                $warn[] = admin__('user_merge.warn_staff_secondary');
            }
            if ((int) $secU->role_id === 1) {
                $warn[] = admin__('user_merge.warn_admin_secondary');
            }
        }
        return $this->view('users/merge', array_merge([
            'pageTitle' => admin__('user_merge.title'),
            'isFullAdmin' => $isFull,
            'a' => $a, 'b' => $b, 'keep' => $keep,
            'cards' => $cards, 'warnings' => $warn,
            'error' => null, 'preview' => null, 'result' => null,
        ], $extra));
    }

    /** Sadece kendi yetkisi dahilindeki role_id atanabilir (admin=1 kendisi değilse role_id=1 atayamaz). */
    private function allowedRoleId(int $requested): int
    {
        $current = (int) ($this->app->auth()->user()->role_id ?? 0);
        if ($current === 1) {
            return Role::whereKey($requested)->exists() ? $requested : 3;
        }
        if ($requested === 1) {
            return 2;
        }
        return $requested;
    }

    public function delete(string $id): void
    {
        if (!core_csrf_valid(self::CSRF_TOKEN, (string) ($_POST['_token'] ?? ''))) {
            $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/users'));
            return;
        }
        $editUser = User::findOrFail((int)$id);
        $this->guardTarget($editUser);

        // Prevent deleting oneself
        if ($editUser->id === $this->app->auth()->user()->id) {
            $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/users')); // Maybe add error flash later
            return;
        }

        $editUser->delete();
        $this->auditLog('user_delete', 'user', (int) $id, null, (int) $id);
        $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/users'));
    }

    public function bulk(): void
    {
        if (!core_csrf_valid(self::CSRF_TOKEN, (string) ($_POST['_token'] ?? ''))) {
            $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/users'));
            return;
        }
        $action = (string) ($_POST['action'] ?? '');
        $userIds = $_POST['user_ids'] ?? [];

        if (empty($userIds) || !is_array($userIds)) {
            $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/users'));
            return;
        }

        // Sanitize IDs
        $userIds = array_map('intval', $userIds);
        $currentUserId = $this->app->auth()->user()->id;

        // Prevent self-action on bulk delete or ban
        $filteredIds = array_filter($userIds, fn ($id) => $id !== $currentUserId);

        // Yönetici dışı: yalnız canActOnUser'a uyan hedefler (admin/üst-eşit staff/kendisi elenir); dışa aktarma (e-posta) yalnız Yönetici.
        $actor = $this->app->auth()->user();
        if (!ModPermissionService::isAdmin($actor)) {
            if ($action === 'export') {
                $this->forbidden();
            }
            $allowed = [];
            foreach (User::with('role')->whereIn('id', $userIds)->get() as $t) {
                if (ModPermissionService::canActOnUser($actor, $t)) {
                    $allowed[] = (int) $t->id;
                }
            }
            $userIds = $allowed;
            $filteredIds = $allowed;
        }
        if ($action === 'delete' || $action === 'ban' || $action === 'unban') {
            $this->auditLog('user_bulk_' . $action, 'user', null, null, null, ['ids' => array_values($userIds)]);
        }

        switch ($action) {
            case 'delete':
                if (!empty($filteredIds)) {
                    User::whereIn('id', $filteredIds)->delete();
                }
                break;
            case 'ban':
                if (!empty($filteredIds)) {
                    User::whereIn('id', $filteredIds)->update(['is_banned' => 1]);
                    $adminUsername = $this->app->auth()->user()->username ?? 'Admin';
                    \App\Services\WebhookService::notifyUserBanned($filteredIds, $adminUsername);
                }
                break;
            case 'unban':
                User::whereIn('id', $userIds)->update(['is_banned' => 0]);
                break;
            case 'export':
                $users = User::whereIn('id', $userIds)->get();
                header('Content-Type: text/csv; charset=utf-8');
                header('Content-Disposition: attachment; filename=users_export_' . date('Y-m-d') . '.csv');
                $output = fopen('php://output', 'w');
                // CSV Header
                fputcsv($output, ['ID', 'Username', 'Email', 'Role ID', 'Is Verified', 'Is Banned', 'Warning Points', 'Reward Points', 'Registered At']);
                foreach ($users as $u) {
                    fputcsv($output, [
                        $u->id,
                        $u->username,
                        $u->email,
                        $u->role_id,
                        $u->is_verified,
                        $u->is_banned,
                        $u->warning_points,
                        $u->reward_points,
                        $u->created_at ? $u->created_at->format('Y-m-d H:i:s') : ''
                    ]);
                }
                fclose($output);
                exit;
        }

        $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/users'));
    }
}
