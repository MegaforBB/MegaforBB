<?php

declare(strict_types=1);

namespace App\Traits;

use App\Models\Category;
use App\Models\ContentPermission;
use App\Models\Forum;
use App\Models\GroupPermission;
use App\Models\PermissionDefinition;
use Illuminate\Database\Eloquent\Model;

/**
 * Trait HasPermissions
 *
 * Implements WoltLab-style layered ACL:
 * 1. Admin Override (Role ID 1)
 * 2. Content-specific permission with inheritance (Forum → parent Forum(s) → Category)
 * 3. Global Group Permission
 * 4. Permission Default Value
 */
trait HasPermissions
{
    /** @var array<string, array{id:int,default:bool}>|null izin anahtarı => tanım (istek içi önbellek) */
    private static ?array $permDefCache = null;
    /** @var array<int, array<int, bool>> role_id => [permission_id => value] */
    private static array $permGroupCache = [];
    /** @var array<string, array<int, bool>> "userId:roleId:class:id" => [permission_id => value] (kullanıcıya özel satır önceliklidir) */
    private static array $permContentCache = [];
    /** @var array<string, Model[]> "class:id" => kalıtım zinciri */
    private static array $permChainCache = [];

    /** İzin önbelleklerini boşalt (izin/rol değişikliği sonrası aynı istekte ve testlerde). */
    public static function flushPermissionCache(): void
    {
        self::$permDefCache = null;
        self::$permGroupCache = [];
        self::$permContentCache = [];
        self::$permChainCache = [];
    }

    /**
     * Check if user has permission.
     *
     * @param string $permissionKey The unique key of the permission (e.g. 'can_view_forum')
     * @param Model|null $content Optional content object (e.g. Forum instance)
     * @return bool
     */
    public function hasPermission(string $permissionKey, ?Model $content = null): bool
    {
        // 1. Super Admin Role (ID: 1) always has full access
        if ($this->role_id === 1) {
            return true;
        }

        if (self::$permDefCache === null) {
            self::$permDefCache = [];
            foreach (PermissionDefinition::query()->get(['id', 'key', 'default_value']) as $d) {
                self::$permDefCache[(string) $d->key] = ['id' => (int) $d->id, 'default' => (bool) $d->default_value];
            }
        }
        $definition = self::$permDefCache[$permissionKey] ?? null;
        if ($definition === null) {
            // Tanımsız izin: güvenli taraf = reddet.
            return false;
        }
        $permissionId = $definition['id'];

        // 2. Content-specific: check inheritance chain (Forum → parent Forum(s) → Category)
        if ($content !== null) {
            foreach ($this->getPermissionInheritanceChain($content) as $node) {
                $val = $this->contentPermissionMap($node)[$permissionId] ?? null;
                if ($val !== null) {
                    return $val;
                }
            }
        }

        // 3. Global Group Permission
        $roleId = (int) $this->role_id;
        if (!isset(self::$permGroupCache[$roleId])) {
            self::$permGroupCache[$roleId] = [];
            foreach (GroupPermission::query()->where('role_id', $roleId)->get(['permission_id', 'value']) as $g) {
                self::$permGroupCache[$roleId][(int) $g->permission_id] = (bool) $g->value;
            }
        }
        if (isset(self::$permGroupCache[$roleId][$permissionId])) {
            return self::$permGroupCache[$roleId][$permissionId];
        }

        // 4. Default Value from Definition
        return $definition['default'];
    }

    /**
     * Permission inheritance chain: most specific first (Forum, parent Forum(s), Category).
     *
     * @return Model[]
     */
    private function getPermissionInheritanceChain(Model $content): array
    {
        $ck = get_class($content) . ':' . $content->getKey();
        if (isset(self::$permChainCache[$ck])) {
            return self::$permChainCache[$ck];
        }
        $chain = [$content];

        if ($content instanceof Forum) {
            $seen = [(int) $content->getKey() => true];
            $node = $content;
            $categoryId = (int) ($content->category_id ?? 0);
            for ($depth = 0; $depth < 10; $depth++) {
                $parentId = (int) ($node->parent_id ?? 0);
                if ($parentId <= 0 || isset($seen[$parentId])) {
                    break;
                }
                $seen[$parentId] = true;
                $parent = $node->relationLoaded('parent') ? $node->parent : Forum::find($parentId);
                if (!$parent instanceof Forum) {
                    break;
                }
                $chain[] = $parent;
                $node = $parent;
                if ($categoryId <= 0) {
                    $categoryId = (int) ($parent->category_id ?? 0);
                }
            }
            if ($categoryId > 0) {
                $category = ($content->relationLoaded('category') && (int) $content->category_id === $categoryId)
                    ? $content->category
                    : Category::find($categoryId);
                if ($category instanceof Category) {
                    $chain[] = $category;
                }
            }
        }

        return self::$permChainCache[$ck] = $chain;
    }

    /**
     * Bu düğüm üzerinde kullanıcıya/role ait tüm içerik izinleri: permission_id => value (kullanıcı satırı rol satırından önce).
     *
     * @return array<int, bool>
     */
    private function contentPermissionMap(Model $content): array
    {
        $class = get_class($content);
        $id = $content->getKey();
        $key = $this->id . ':' . $this->role_id . ':' . $class . ':' . $id;
        if (isset(self::$permContentCache[$key])) {
            return self::$permContentCache[$key];
        }
        $rows = ContentPermission::query()
            ->where('content_type', $class)
            ->where('content_id', $id)
            ->where(function ($query) {
                $query->where('user_id', $this->id)
                    ->orWhere('role_id', $this->role_id);
            })
            ->get(['permission_id', 'user_id', 'value']);
        $map = [];
        foreach ($rows->sortBy(fn ($r) => $r->user_id === null ? 1 : 0) as $r) {
            $pid = (int) $r->permission_id;
            if (!array_key_exists($pid, $map)) {
                $map[$pid] = (bool) $r->value;
            }
        }
        return self::$permContentCache[$key] = $map;
    }
}
