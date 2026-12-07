<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\MenuPermission;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Tests\Support\InteractsWithSeededRoles;
use Tests\TestCase;

class MenuPermissionPerRouteTest extends TestCase
{
    use InteractsWithSeededRoles;
    use RefreshDatabase;

    /** Permission a route asks for when menu.perm has no explicit second parameter. */
    private const METHOD_PERMISSION = [
        'GET'    => 'view',
        'POST'   => 'add',
        'PUT'    => 'edit',
        'PATCH'  => 'edit',
        'DELETE' => 'delete',
    ];

    private const PERMISSIONS = ['view', 'add', 'edit', 'delete', 'approve', 'publish'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRolesAndMenus();
    }

    public function test_every_menu_perm_route_can_be_reached_by_at_least_one_role(): void
    {
        $checked = 0;
        $failures = [];

        foreach (Route::getRoutes() as $route) {
            $rules = $this->menuPermRules($route);

            if ($rules === []) {
                continue;
            }

            $roleNames = $this->areaRoleNames($route);

            foreach ($rules as [$urlLink, $explicit]) {
                foreach ($this->requiredPermissions($route, $explicit) as $method => $permission) {
                    $checked++;

                    $problem = $this->problemFor($urlLink, $permission, $roleNames);

                    if ($problem !== null) {
                        $failures[] = sprintf(
                            '%s /%s [%s] needs "%s": %s',
                            $method,
                            ltrim($route->uri(), '/'),
                            $route->getName() ?? 'unnamed',
                            $permission,
                            $problem
                        );
                    }
                }
            }
        }

        $this->assertGreaterThan(0, $checked, 'No route with menu.perm was found.');
        $this->assertSame(
            [],
            $failures,
            "Routes that no role can reach:\n".implode("\n", $failures)
        );
    }

    /**
     * @return array<int, array{0: string, 1: ?string}> [url_link, explicit permission]
     */
    private function menuPermRules(RoutingRoute $route): array
    {
        $rules = [];

        foreach ($route->gatherMiddleware() as $middleware) {
            if (! is_string($middleware) || ! str_starts_with($middleware, 'menu.perm:')) {
                continue;
            }

            $parts = explode(',', substr($middleware, strlen('menu.perm:')), 2);
            $urlLink = trim($parts[0]);
            $explicit = isset($parts[1]) && trim($parts[1]) !== '' ? trim($parts[1]) : null;

            if ($urlLink !== '') {
                $rules[] = [$urlLink, $explicit];
            }
        }

        return $rules;
    }

    /**
     * Roles the area middleware (role:a,b,c) lets in. No role middleware means every role.
     *
     * @return array<int, string>
     */
    private function areaRoleNames(RoutingRoute $route): array
    {
        $names = null;

        foreach ($route->gatherMiddleware() as $middleware) {
            if (! is_string($middleware) || ! str_starts_with($middleware, 'role:')) {
                continue;
            }

            $allowed = array_map('trim', explode(',', substr($middleware, strlen('role:'))));
            $names = $names === null ? $allowed : array_values(array_intersect($names, $allowed));
        }

        return $names ?? Role::query()->pluck('role_name')->all();
    }

    /**
     * @return array<string, string> HTTP method => permission
     */
    private function requiredPermissions(RoutingRoute $route, ?string $explicit): array
    {
        $required = [];

        foreach ($route->methods() as $method) {
            if (! isset(self::METHOD_PERMISSION[$method])) {
                continue;
            }

            $required[$method] = $explicit ?? self::METHOD_PERMISSION[$method];
        }

        return $required;
    }

    private function problemFor(string $urlLink, string $permission, array $roleNames): ?string
    {
        if (! in_array($permission, self::PERMISSIONS, true)) {
            return "unknown permission \"{$permission}\"";
        }

        $menu = Menu::query()
            ->where('url_link', $urlLink)
            ->where('is_active', true)
            ->first();

        if (! $menu) {
            return "no active menu with url_link \"{$urlLink}\"";
        }

        $roleIds = Role::query()->whereIn('role_name', $roleNames)->pluck('id');

        $reach = MenuPermission::query()
            ->where('menu_id', $menu->id)
            ->whereIn('role_id', $roleIds)
            ->where('is_active', true)
            ->where('is_view', true);

        if (! (clone $reach)->exists()) {
            return "no allowed role can reach menu \"{$urlLink}\"";
        }

        if (! (clone $reach)->where('is_'.$permission, true)->exists()) {
            return "menu \"{$urlLink}\" is reachable but no allowed role has \"{$permission}\"";
        }

        return null;
    }
}
