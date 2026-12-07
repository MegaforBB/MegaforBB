<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\PermissionDefinition;

class AdminPermissionController extends AdminController
{
    public function __construct(\Forecor\Core\Application $app)
    {
        parent::__construct($app);
        $this->requireAdmin(); // rol/izin yönetimi yalnız Yönetici (S3)
    }

    private static function validKey(string $k): bool
    {
        return (bool) preg_match('/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+$/', $k) && strlen($k) <= 100;
    }

    private function changed(string $action, int $id, array $meta): void
    {
        \App\Services\Moderation\ModPermissionService::flush();
        $this->auditLog($action, 'permission', $id, null, null, $meta);
    }

    public function index(): string
    {
        $permissions = PermissionDefinition::orderBy('group')->orderBy('key')->get();
        return $this->view('permissions/index', [
            'pageTitle' => lang('admin.permissions.title'),
            'permissions' => $permissions,
            'user' => $this->app->auth()->user()
        ]);
    }

    public function create(): string
    {
        return $this->view('permissions/form', [
            'pageTitle' => lang('admin.permissions.add_title'),
            'permission' => new PermissionDefinition(),
            'user' => $this->app->auth()->user()
        ]);
    }

    public function store(): void
    {
        if (!core_csrf_valid('csrf', (string) ($_POST['_token'] ?? ''))) {
            $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/permissions'));
            return;
        }
        $key = trim((string) ($_POST['key'] ?? ''));
        if (!self::validKey($key) || PermissionDefinition::where('key', $key)->exists()) {
            $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/permissions'));
            return;
        }
        $created = PermissionDefinition::create([
            'key' => $key,
            'group' => $_POST['group'] ?? 'general',
            'description' => $_POST['description'] ?? '',
            'default_value' => isset($_POST['default_value']) ? 1 : 0,
        ]);
        $this->changed('permission_def_create', (int) $created->id, ['key' => $key]);

        $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/permissions'));
    }

    public function edit(string $id): string
    {
        $permission = PermissionDefinition::findOrFail((int)$id);
        return $this->view('permissions/form', [
            'pageTitle' => lang('admin.permissions.edit_title'),
            'permission' => $permission,
            'user' => $this->app->auth()->user()
        ]);
    }

    public function update(string $id): void
    {
        if (!core_csrf_valid('csrf', (string) ($_POST['_token'] ?? ''))) {
            $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/permissions'));
            return;
        }
        $permission = PermissionDefinition::findOrFail((int)$id);

        // Anahtar değiştirilemez: kodda sabit (hasPermission anahtarları); yalnız grup/açıklama/varsayılan.
        $permission->group = $_POST['group'] ?? $permission->group;
        $permission->description = $_POST['description'] ?? $permission->description;
        $permission->default_value = isset($_POST['default_value']) ? 1 : 0;

        $before = (int) $permission->getOriginal('default_value');
        $permission->save();
        $this->changed('permission_def_update', (int) $permission->id, ['key' => (string) $permission->key, 'default_before' => $before, 'default_after' => (int) $permission->default_value]);

        $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/permissions'));
    }

    public function delete(string $id): void
    {
        if (!core_csrf_valid('csrf', (string) ($_POST['_token'] ?? ''))) {
            $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/permissions'));
            return;
        }
        $permission = PermissionDefinition::findOrFail((int)$id);
        // Çekirdek anahtarlar (kodda kullanılan) silinemez.
        if (preg_match('/^(forum|mod|admin)\./', (string) $permission->key)) {
            $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/permissions'));
            return;
        }
        $permission->delete();
        $this->changed('permission_def_delete', (int) $id, ['key' => (string) $permission->key]);
        $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/permissions'));
    }
}
