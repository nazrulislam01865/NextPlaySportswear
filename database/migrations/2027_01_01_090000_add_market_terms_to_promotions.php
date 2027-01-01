<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['coupons', 'sale_campaigns'] as $table) {
            if (! Schema::hasColumn($table, 'market_terms')) {
                Schema::table($table, fn (Blueprint $t) => $t->json('market_terms')->nullable());
            }
        }
        // Leave historical redemptions untouched; their linked order remains authoritative.
        if (! Schema::hasColumn('coupon_redemptions', 'currency')) {
            Schema::table('coupon_redemptions', fn (Blueprint $t) => $t->char('currency', 3)->nullable());
        }
    }

    public function down(): void
    {
        // No partial rollback: check all three columns before dropping any of them.
        foreach (['coupons', 'sale_campaigns'] as $table) {
            if (DB::table($table)->whereNotNull('market_terms')->exists()) {
                throw new RuntimeException('Cannot remove regional promotion values. Keep the additive migration and use a compatible application version.');
            }
        }
        if (DB::table('coupon_redemptions')->whereNotNull('currency')->exists()) {
            throw new RuntimeException('Cannot discard the currency of a recorded coupon redemption.');
        }
        foreach (['coupons', 'sale_campaigns'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn('market_terms'));
        }
        Schema::table('coupon_redemptions', fn (Blueprint $t) => $t->dropColumn('currency'));
    }
};
