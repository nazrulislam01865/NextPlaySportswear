<?php

use App\Support\AdminRbac;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('invoice_currencies')) {
            Schema::create('invoice_currencies', function (Blueprint $table): void {
                $table->char('code', 3)->primary();
                $table->string('name', 80);
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }
        // MariaDB/MySQL DDL may commit before subsequent seed/RBAC inserts.
        // Resume a compatible partial migration; fail closed for unknown schema.
        if (! Schema::hasColumns('invoice_currencies', ['code','name','is_active','sort_order','created_at','updated_at'])
            || !collect(Schema::getIndexes('invoice_currencies'))->contains(fn ($index) => ($index['primary'] ?? false) && $index['columns'] === ['code'])) {
            throw new \RuntimeException('Existing invoice_currencies table does not match the expected schema. Review database before retrying this migration.');
        }
        $now = now();
        DB::table('invoice_currencies')->insertOrIgnore([
            ['code'=>'USD', 'name'=>'US Dollar', 'is_active'=>true, 'sort_order'=>10, 'created_at'=>$now, 'updated_at'=>$now],
            ['code'=>'GBP', 'name'=>'British Pound', 'is_active'=>true, 'sort_order'=>20, 'created_at'=>$now, 'updated_at'=>$now],
            ['code'=>'AUD', 'name'=>'Australian Dollar', 'is_active'=>true, 'sort_order'=>30, 'created_at'=>$now, 'updated_at'=>$now],
            ['code'=>'EUR', 'name'=>'Euro', 'is_active'=>true, 'sort_order'=>40, 'created_at'=>$now, 'updated_at'=>$now],
        ]);
        // Currency master data gets its own permissions. Existing payment
        // methods remain read-only; never overwrite any existing role decision.
        foreach (AdminRbac::permissions() as $permission) {
            if (!in_array($permission['key'],['invoice_currencies.view','invoice_currencies.manage'],true)) continue;
            $id = DB::table('admin_permissions')->where('key',$permission['key'])->value('id');
            if (!$id) {
                $id = DB::table('admin_permissions')->insertGetId([
                    ...\Illuminate\Support\Arr::only($permission,['key','module','action','label','description','route_name','sort_order']),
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
        // No invoices are linked by FK: historical currency codes stay intact.
        Schema::dropIfExists('invoice_currencies');
    }
};
