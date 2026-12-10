<?php

namespace App\Services;

use App\Models\Menu;
use App\Models\MenuPermission;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class MenuPermissionService
{
    private const CACHE_TTL = 3600;

    private const MENU_FIELDS = [
        'id',
        'menu_name',
        'parent_id',
        'order_no',
        'menu_level',
        'menu_behavior',
        'module_group',
        'menu_mode',
        'menu_icon',
        'url_link',
    ];

    private const PERMISSION_FIELDS = [
        'is_view',
        'is_add',
        'is_edit',
        'is_delete',
        'is_approve',
        'is_publish',
    ];

    public function menuTree(int $roleId, string $moduleGroup): Collection
    {
        $tree = Cache::memo()->remember(
            "menu_tree_{$roleId}_{$moduleGroup}",
            self::CACHE_TTL,
            fn() => $this->buildTree($roleId, $moduleGroup)
        );

        return collect($tree)->map(function (array $parent) {
            $parent['children'] = collect($parent['children'])->map(fn(array $child) => (object) $child);

            return (object) $parent;
        });
    }

    public function can(int $roleId, string $urlLink, string $permission): bool
    {
        return $this->permissions($roleId)[$urlLink]['is_'.$permission] ?? false;
    }

    public function permissionFor(int $roleId, string $urlLink): ?array
    {
        return $this->permissions($roleId)[$urlLink] ?? null;
    }

    public static function flushCache(?int $roleId = null): void
    {
        Cache::memo()->flush();
    }

    private function buildTree(int $roleId, string $moduleGroup): array
    {
        $viewableMenuIds = MenuPermission::query()
            ->where('role_id', $roleId)
            ->where('is_view', true)
            ->where('is_active', true)
            ->pluck('menu_id');

        $menus = Menu::query()
            ->where('module_group', $moduleGroup)
            ->where('is_active', true)
            ->where(function ($q) use ($viewableMenuIds) {
                $q->whereIn('id', $viewableMenuIds)
                    ->orWhere(fn($q2) => $q2->whereNull('parent_id')
                        ->where('menu_behavior', 'group')
                        ->whereHas('children', fn($q3) => $q3->whereIn('id', $viewableMenuIds)));
            })
            ->orderBy('order_no')
            ->get();

        $children = $menus->whereNotNull('parent_id')->groupBy('parent_id');

        return $menus->whereNull('parent_id')
            ->map(function (Menu $parent) use ($children) {
                $row = $parent->only(self::MENU_FIELDS);
                $row['children'] = ($children->get($parent->id) ?? collect())
                    ->sortBy('order_no')
                    ->map(fn(Menu $child) => $child->only(self::MENU_FIELDS))
                    ->values()
                    ->all();

                return $row;
            })
            ->values()
            ->all();
    }

    /**
     * Every permission of a role in one cache entry, read once per request.
     *
     * @return array<string, array<string, bool>> keyed by url_link
     */
    private function permissions(int $roleId): array
    {
        return Cache::memo()->remember(
            "menu_permissions_{$roleId}",
            self::CACHE_TTL,
            fn() => MenuPermission::query()
                ->with('menu:id,url_link')
                ->whereHas('menu', fn($q) => $q->whereNotNull('url_link')->where('is_active', true))
                ->where('role_id', $roleId)
                ->where('is_active', true)
                ->get()
                ->mapWithKeys(fn(MenuPermission $row) => [$row->menu->url_link => $row->only(self::PERMISSION_FIELDS)])
                ->all()
        );
    }
}
