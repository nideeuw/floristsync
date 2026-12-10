<?php

use App\Services\MenuPermissionService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Adds the menu to a database that is already seeded, so the seeder does not have to run again.
 * A new database gets the same menu from RolesMenusSeeder.
 */
return new class extends Migration
{
    private const URL = 'admin.cancellation-requests';

    public function up(): void
    {
        $groupId = DB::table('menus')
            ->where('module_group', 'ADMIN_PANEL')
            ->where('menu_name', 'Business')
            ->whereNull('parent_id')
            ->value('id');
        $ownerId = DB::table('roles')->where('role_name', 'owner')->value('id');

        if (! $groupId || ! $ownerId || DB::table('menus')->where('url_link', self::URL)->exists()) {
            return;
        }

        $stamps = ['is_active' => true, 'created_on' => now(), 'modified_on' => now()];

        $menuId = DB::table('menus')->insertGetId([
            'menu_name' => 'Cancellation Requests',
            'parent_id' => $groupId,
            'order_no' => 6,
            'menu_level' => 2,
            'menu_behavior' => 'link',
            'module_group' => 'ADMIN_PANEL',
            'menu_mode' => 'sidebar',
            'menu_icon' => 'circle-x',
            'url_link' => self::URL,
        ] + $stamps);

        DB::table('menu_permissions')->insert([
            'menu_id' => $menuId,
            'role_id' => $ownerId,
            'is_view' => true,
            'is_approve' => true,
        ] + $stamps);

        MenuPermissionService::flushCache();
    }

    public function down(): void
    {
        // menu_permissions rows go with the menu (cascade).
        DB::table('menus')->where('url_link', self::URL)->delete();

        MenuPermissionService::flushCache();
    }
};
