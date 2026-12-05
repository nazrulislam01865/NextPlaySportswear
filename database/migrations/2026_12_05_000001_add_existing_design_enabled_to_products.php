<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->boolean('existing_design_enabled')->default(true));
    }
    public function down(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('existing_design_enabled'));
    }
};
