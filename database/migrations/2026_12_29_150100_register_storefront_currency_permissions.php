<?php

use App\Support\AdminRbac;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Arr;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        foreach (AdminRbac::permissions() as $permission) {
            if (!in_array($permission['key'], ['storefront_currencies.view','storefront_currencies.manage'], true)) continue;
            $id=DB::table('admin_permissions')->where('key',$permission['key'])->value('id');
            if (!$id) {
                $id=DB::table('admin_permissions')->insertGetId([
                    ...Arr::only($permission, ['key','module','action','label','description','route_name','sort_order']),
                    'created_at'=>$now,'updated_at'=>$now,
                ]);
            }
            foreach (DB::table('admin_roles')->select('id','slug')->get() as $role) {
                DB::table('admin_role_permissions')->insertOrIgnore([
                    'role_id'=>$role->id,'permission_id'=>$id,
                    'allowed'=>in_array($role->slug,['super_admin','admin'],true),
                    'created_at'=>$now,'updated_at'=>$now,
                ]);
            }
        }
    }

    public function down(): void
    {
        // Do not remove saved role decisions on rollback.
    }
};
