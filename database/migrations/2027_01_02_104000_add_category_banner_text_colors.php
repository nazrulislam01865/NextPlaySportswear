<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table): void {
            $table->string('banner_heading_color', 7)->nullable();
            $table->string('banner_description_color', 7)->nullable();
            $table->string('banner_breadcrumb_color', 7)->nullable();
            $table->string('banner_mobile_shade', 3)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table): void {
            $table->dropColumn(['banner_heading_color', 'banner_description_color', 'banner_breadcrumb_color', 'banner_mobile_shade']);
        });
    }
};
