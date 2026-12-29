<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Invoice currencies are no longer managed separately: the storefront Currencies
 * master drives which currencies are available for direct invoices. Retire the
 * now-unused invoice_currencies.* permissions and their role assignments.
 */
return new class extends Migration
{
    private const KEYS = ['invoice_currencies.view', 'invoice_currencies.manage'];

    public function up(): void
    {
        $ids = DB::table('admin_permissions')->whereIn('key', self::KEYS)->pluck('id')->all();
        if ($ids) {
            DB::table('admin_role_permissions')->whereIn('permission_id', $ids)->delete();
            DB::table('admin_permissions')->whereIn('id', $ids)->delete();
        }
    }

    public function down(): void
    {
        $now = now();
        $defs = [
            ['key' => 'invoice_currencies.view', 'module' => 'Commerce', 'action' => 'View', 'label' => 'View Invoice Currencies', 'description' => 'View supported direct invoice currency master data.', 'route_name' => 'admin.invoice-currencies.index', 'sort_order' => 104],
            ['key' => 'invoice_currencies.manage', 'module' => 'Commerce', 'action' => 'Manage', 'label' => 'Manage Invoice Currencies', 'description' => 'Activate or deactivate and sort invoice currency options; no payment gateway changes.', 'route_name' => 'admin.invoice-currencies.update', 'sort_order' => 105],
        ];
        foreach ($defs as $permission) {
            $id = DB::table('admin_permissions')->where('key', $permission['key'])->value('id');
            if (! $id) {
                $id = DB::table('admin_permissions')->insertGetId([...$permission, 'created_at' => $now, 'updated_at' => $now]);
            }
            foreach (DB::table('admin_roles')->select('id', 'slug')->get() as $role) {
                DB::table('admin_role_permissions')->insertOrIgnore([
                    'role_id' => $role->id, 'permission_id' => $id,
                    'allowed' => in_array($role->slug, ['super_admin', 'admin'], true),
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }
};
