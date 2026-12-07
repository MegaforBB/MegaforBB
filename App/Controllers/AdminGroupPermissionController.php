<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\GroupPermission;
use App\Models\PermissionDefinition;
use App\Models\Role;
use App\Services\Moderation\ModLogService;
use App\Services\Moderation\ModPermissionService;
use Illuminate\Database\Capsule\Manager as DB;

class AdminGroupPermissionController extends AdminController
{
    public function __construct(\Forecor\Core\Application $app)
    {
        parent::__construct($app);
        $this->requireAdmin(); // rol/izin yönetimi yalnız Yönetici (S3)
    }

    /** İzin anahtarı => açıklama (dil dosyası yüklenmezse veya DB boşsa kullanılır) */
    private const PERMISSION_DESCRIPTIONS = [
        'forum.view' => 'Forumu ve konuları görüntüleyebilir.',
        'forum.create_thread' => 'Yeni konu açabilir.',
        'forum.create_post' => 'Konulara yanıt yazabilir.',
        'forum.edit_own_post' => 'Kendi mesajlarını düzenleyebilir.',
        'forum.delete_own_post' => 'Kendi mesajlarını silebilir.',
        'mod.edit_post' => 'Başkalarının mesajlarını düzenleyebilir.',
        'mod.delete_post' => 'Başkalarının mesajlarını silebilir.',
        'mod.delete_thread' => 'Konuları silebilir.',
        'mod.lock_thread' => 'Konuları kilitleyebilir / açabilir.',
        'mod.move_thread' => 'Konuları başka foruma taşıyabilir.',
        'mod.stick_thread' => 'Konuları sabitleyebilir.',
        'admin.manage_users' => 'Kullanıcıları yönetebilir, yasaklayabilir.',
        'admin.manage_roles' => 'Grup ve rolleri yönetebilir.',
        'admin.manage_forums' => 'Kategori ve forumları yönetebilir.',
        'admin.manage_settings' => 'Genel sistem ayarlarını değiştirebilir.',
    ];

    public function index(): string
    {
        $roles = Role::orderBy('sort_order')->get();
        return $this->view('group_permissions/index', [
            'pageTitle' => lang('admin.group_permissions.page_title'),
            'roles' => $roles,
            'user' => $this->app->auth()->user()
        ]);
    }

    public function edit(string $id): string
    {
        $role = Role::findOrFail((int)$id);

        $definitions = PermissionDefinition::orderBy('group')->orderBy('key')->get();
        $currentPermissions = GroupPermission::where('role_id', $role->id)
            ->get()
            ->keyBy('permission_id');

        $groupedDefinitions = [];
        $permissionDescriptions = [];
        // mod.* / admin.* / forum.* öneke göre gruplanır (DB 'group' alanı tutarsız olabilir); sıra: forum, mod, admin, diğer.
        $groupLabels = [];
        foreach ($definitions as $def) {
            $p = explode('.', (string) $def->key, 2)[0];
            $gk = in_array($p, ['forum', 'mod', 'admin'], true) ? $p : (string) $def->group;
            $groupedDefinitions[$gk][] = $def;
            $groupLabels[$gk] = in_array($p, ['forum', 'mod', 'admin'], true) ? admin__('perm_group.' . $p) : ucfirst($gk);
            $key = (string) $def->key;
            $desc = lang('permissions.' . $key);
            $langKey = 'permissions.' . $key;
            if ($desc !== $langKey && $desc !== '') {
                $permissionDescriptions[$def->id] = $desc;
            } elseif (trim((string)($def->description ?? '')) !== '') {
                $permissionDescriptions[$def->id] = trim((string) $def->description);
            } else {
                $permissionDescriptions[$def->id] = self::PERMISSION_DESCRIPTIONS[$key] ?? $key;
            }
        }

        uksort($groupedDefinitions, static fn ($a, $b) => (array_search($a, ['forum', 'mod', 'admin']) === false ? 9 : array_search($a, ['forum', 'mod', 'admin'])) <=> (array_search($b, ['forum', 'mod', 'admin']) === false ? 9 : array_search($b, ['forum', 'mod', 'admin'])));

        return $this->view('group_permissions/form', [
            'groupLabels' => $groupLabels,
            'pageTitle' => lang('admin.group_permissions.edit_title', ['name' => $role->name]),
            'role' => $role,
            'definitions' => $definitions,
            'groupedDefinitions' => $groupedDefinitions,
            'currentPermissions' => $currentPermissions,
            'permissionDescriptions' => $permissionDescriptions,
        ]);
    }

    public function update(string $id): void
    {
        if (!core_csrf_valid('csrf', (string) ($_POST['_token'] ?? ''))) {
            $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/group-permissions'));
            return;
        }
        $role = Role::findOrFail((int)$id);
        // Yönetici rolü zaten tam yetkili (override); yazmanın anlamı yok. (Yönetici dışı kimse buraya giremez: ctor requireAdmin.)
        if ((int) $role->id === 1) {
            $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/group-permissions'));
            return;
        }

        $permissionsInput = (array) ($_POST['permissions'] ?? []);
        $defs = PermissionDefinition::pluck('key', 'id')->all(); // id => key
        $old = GroupPermission::where('role_id', $role->id)->pluck('value', 'permission_id')->all();

        $insertData = [];
        $new = [];
        foreach ($permissionsInput as $permissionId => $value) {
            if (!isset($defs[(int) $permissionId])) {
                continue;
            }
            $v = (int) ((int) $value === 1);
            $new[(int) $permissionId] = $v;
            $insertData[] = ['role_id' => $role->id, 'permission_id' => (int) $permissionId, 'value' => $v];
        }

        $diff = [];
        foreach ($new + $old as $pid => $_) {
            $a = isset($old[$pid]) ? (int) $old[$pid] : null;
            $b = $new[$pid] ?? null;
            if ($a !== $b) {
                $diff[$defs[$pid] ?? (string) $pid] = [$a, $b];
            }
        }

        DB::connection()->transaction(function () use ($role, $insertData, $diff) {
            GroupPermission::where('role_id', $role->id)->delete();
            if (!empty($insertData)) {
                GroupPermission::insert($insertData);
            }
            if ($diff) {
                ModLogService::record($this->app->auth()->user(), 'permission_changed', 'role', (int) $role->id, null, null, null, null, ['changes' => $diff]);
            }
        });
        ModPermissionService::flush();

        $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/group-permissions'));
    }
}
