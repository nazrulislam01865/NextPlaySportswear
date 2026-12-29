<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('invoice_currencies') && ! Schema::hasColumn('invoice_currencies', 'storefront_flag_path')) {
            Schema::table('invoice_currencies', function (Blueprint $table): void {
                // Optional uploaded flag image; the emoji in storefront_flag remains the fallback.
                $table->string('storefront_flag_path', 2048)->nullable()->after('storefront_flag');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('invoice_currencies') && Schema::hasColumn('invoice_currencies', 'storefront_flag_path')) {
            Schema::table('invoice_currencies', function (Blueprint $table): void {
                $table->dropColumn('storefront_flag_path');
            });
        }
    }
};
