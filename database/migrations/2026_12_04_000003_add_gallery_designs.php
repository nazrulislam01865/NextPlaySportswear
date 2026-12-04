<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('media_design_groups', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->string('slug')->unique();
            $table->text('description')->nullable(); $table->string('tags', 500)->nullable();
            $table->boolean('published')->default(false); $table->timestamps();
        });
        Schema::table('media_library_images', function (Blueprint $table) {
            $table->foreignId('design_group_id')->nullable()->constrained('media_design_groups')->nullOnDelete();
            $table->boolean('is_design')->default(false);
            $table->boolean('design_published')->default(false);
            $table->string('design_slug')->nullable()->unique();
            $table->string('design_tags', 500)->nullable();
            $table->string('design_thumbnail_path', 500)->nullable();
            $table->index(['is_design','design_published','id'], 'media_design_visibility_index');
        });
        Schema::table('products', fn (Blueprint $table) => $table->json('existing_designs')->nullable());
    }
    public function down(): void {
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('existing_designs'));
        Schema::table('media_library_images', function (Blueprint $table) {
            $table->dropForeign(['design_group_id']); $table->dropUnique(['design_slug']);
            $table->dropIndex('media_design_visibility_index');
            $table->dropColumn(['design_group_id','is_design','design_published','design_slug','design_tags','design_thumbnail_path']);
        });
        Schema::dropIfExists('media_design_groups');
    }
};
