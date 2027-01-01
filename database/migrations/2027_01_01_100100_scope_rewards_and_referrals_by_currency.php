<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reward_program_settings', fn (Blueprint $t) => $t->json('regional_amounts')->nullable());
        Schema::table('users', fn (Blueprint $t) => $t->char('referred_currency', 3)->nullable());

        // Before this release only USD could activate, earn or spend rewards.
        // Keep unlinked legacy grants in that wallet; a linked order is stronger
        // evidence of denomination. Never copy a value into a second wallet.
        Schema::table('customer_referrals', function (Blueprint $t) {
            $t->char('currency', 3)->default('USD');
            $t->index(['referrer_id', 'currency', 'id'], 'referrals_owner_currency');
        });
        Schema::table('reward_transactions', function (Blueprint $t) {
            $t->char('currency', 3)->default('USD');
            $t->index(['user_id', 'currency', 'status'], 'reward_wallet_balance');
        });
        foreach (['customer_referrals', 'reward_transactions'] as $table) {
            DB::table($table)->whereNotNull('order_id')->update(['currency' => DB::raw(
                "COALESCE((SELECT orders.currency FROM orders WHERE orders.id = {$table}.order_id), 'USD')"
            )]);
        }
        DB::table('users')->whereNotNull('referred_by_user_id')->update(['referred_currency' => DB::raw(
            "COALESCE((SELECT customer_referrals.currency FROM customer_referrals WHERE customer_referrals.referred_user_id = users.id ORDER BY customer_referrals.id LIMIT 1), 'USD')"
        )]);
        Schema::table('customer_reward_profiles', function (Blueprint $t) {
            $t->char('currency', 3)->default('USD');
            $t->unique(['user_id', 'currency'], 'reward_profile_market_unique');
        });
        // The replacement index also covers the existing user foreign key.
        Schema::table('customer_reward_profiles', fn (Blueprint $t) => $t->dropUnique(['user_id']));
    }

    public function down(): void
    {
        // Old code would pool different currencies. Refuse a lossy rollback.
        foreach (['customer_referrals', 'reward_transactions', 'customer_reward_profiles'] as $table) {
            if (DB::table($table)->where('currency', '!=', 'USD')->exists()) {
                throw new RuntimeException('Cannot remove currency columns while regional reward data exists. Restore a coordinated pre-release backup instead.');
            }
        }
        if (DB::table('users')->where('referred_currency', '!=', 'USD')->exists()
            || DB::table('reward_program_settings')->whereNotNull('regional_amounts')->exists()) {
            throw new RuntimeException('Regional referral settings or claims exist; rollback would discard their denomination.');
        }
        Schema::table('customer_reward_profiles', fn (Blueprint $t) => $t->unique('user_id'));
        Schema::table('customer_reward_profiles', fn (Blueprint $t) => $t->dropUnique('reward_profile_market_unique'));
        Schema::table('customer_reward_profiles', fn (Blueprint $t) => $t->dropColumn('currency'));
        Schema::table('reward_transactions', fn (Blueprint $t) => $t->dropIndex('reward_wallet_balance'));
        Schema::table('reward_transactions', fn (Blueprint $t) => $t->dropColumn('currency'));
        Schema::table('customer_referrals', fn (Blueprint $t) => $t->dropIndex('referrals_owner_currency'));
        Schema::table('customer_referrals', fn (Blueprint $t) => $t->dropColumn('currency'));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('referred_currency'));
        Schema::table('reward_program_settings', fn (Blueprint $t) => $t->dropColumn('regional_amounts'));
    }
};
