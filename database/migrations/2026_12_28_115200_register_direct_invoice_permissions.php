<?php

use App\Support\AdminRbac;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('admin_roles') || ! Schema::hasTable('admin_permissions') || ! Schema::hasTable('admin_role_permissions')) {
            return;
        }

        $now = now();
        // Register only the two new permissions. Never reset existing grants or role activity.
        foreach (AdminRbac::permissions() as $permission) {
            if (! in_array($permission['key'], ['direct_invoices.view', 'direct_invoices.manage'], true)) {
                continue;
            }
            $id = DB::table('admin_permissions')->where('key', $permission['key'])->value('id');
            if (! $id) {
                $id = DB::table('admin_permissions')->insertGetId([
                    'key' => $permission['key'],
                    'module' => $permission['module'],
                    'action' => $permission['action'],
                    'label' => $permission['label'],
                    'description' => $permission['description'],
                    'route_name' => $permission['route_name'],
                    'sort_order' => $permission['sort_order'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
            foreach (DB::table('admin_roles')->select('id', 'slug')->get() as $role) {
                DB::table('admin_role_permissions')->insertOrIgnore([
                    'role_id' => $role->id,
                    'permission_id' => $id,
                    'allowed' => in_array($role->slug, ['super_admin', 'admin'], true),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        // Retain assignments and audit history when rolling back application code.
    }
};
