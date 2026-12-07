<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('product_artwork_template')) {
            Schema::create('product_artwork_template', function (Blueprint $table): void {
                $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
                $table->foreignId('personalization_template_id')->constrained('personalization_templates')->cascadeOnDelete();
                $table->unsignedInteger('sort_order')->default(0);
                $table->primary(['product_id', 'personalization_template_id']);
                $table->index(['personalization_template_id', 'product_id'], 'product_artwork_template_idx');
            });
        }
        DB::table('products')->whereNotNull('artwork_template_id')->orderBy('id')->chunkById(500, function ($products): void {
            DB::table('product_artwork_template')->insertOrIgnore($products->map(fn ($product) => [
                'product_id' => $product->id, 'personalization_template_id' => $product->artwork_template_id, 'sort_order' => 0,
            ])->all());
        });
    }
    public function down(): void
    {
        // The first assignment is also retained in the legacy product FK.
        Schema::dropIfExists('product_artwork_template');
    }
};
