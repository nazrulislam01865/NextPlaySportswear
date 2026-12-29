<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Nullable, additive fields preserve old drafts and issued financial history.
        // Repeat individual DDL steps safely if MySQL committed before an interrupted migration.
        $columns=[
            'postal_code'=>static fn(Blueprint $t)=>$t->string('postal_code',30)->nullable(),
            'state'=>static fn(Blueprint $t)=>$t->string('state',120)->nullable(),
            'city'=>static fn(Blueprint $t)=>$t->string('city',120)->nullable(),
            'is_remote_area'=>static fn(Blueprint $t)=>$t->boolean('is_remote_area')->nullable(),
        ];
        foreach ($columns as $name=>$definition) {
            if (!Schema::hasColumn('direct_invoices',$name)) Schema::table('direct_invoices',$definition);
        }
    }

    public function down(): void
    {
        $columns=['postal_code','state','city','is_remote_area'];
        foreach ($columns as $name) {
            if (Schema::hasColumn('direct_invoices',$name) && DB::table('direct_invoices')->whereNotNull($name)->exists()) {
                throw new \RuntimeException('Delivery postcode snapshots are in use. Restore a verified backup rather than deleting them.');
            }
        }
        foreach ($columns as $name) {
            if (Schema::hasColumn('direct_invoices',$name)) Schema::table('direct_invoices',static fn(Blueprint $t)=>$t->dropColumn($name));
        }
    }
};
