<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contact_messages', function (Blueprint $table): void {
            // Intentionally nullable: anonymous and historical submissions stay staff-only.
            $table->foreignId('customer_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->index(['customer_user_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::table('contact_messages', function (Blueprint $table): void {
            $table->dropIndex(['customer_user_id', 'id']);
            $table->dropConstrainedForeignId('customer_user_id');
        });
    }
};
