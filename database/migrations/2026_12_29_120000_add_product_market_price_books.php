<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // No rewrite of legacy catalogue prices and no updates to carts or financial history.
        // Recheck each constraint: MySQL may commit table creation before subsequent DDL.
        if (!Schema::hasColumn('products', 'market_default_currency')) {
            Schema::table('products', static function (Blueprint $table): void {
                $table->char('market_default_currency', 3)->nullable();
            });
        }
        if (!Schema::hasTable('product_market_prices')) {
            Schema::create('product_market_prices', static function (Blueprint $table): void {
                $table->id();
                $table->foreignId('product_id')->constrained()->cascadeOnDelete();
                $table->char('currency', 3);
                $table->boolean('enabled')->default(false);
                $table->boolean('ready')->default(false);
                $table->decimal('base_price', 12, 2)->nullable();
                $table->decimal('compare_at_price', 12, 2)->nullable();
                $table->decimal('listing_price', 12, 2)->nullable();
                $table->unsignedInteger('minimum_quantity')->nullable();
                $table->json('data')->nullable();
                $table->timestamps();
                $table->unique(['product_id', 'currency']);
                $table->index(['currency', 'enabled', 'ready', 'listing_price'], 'market_public_listing');
                $table->index(['currency', 'enabled', 'ready', 'minimum_quantity'], 'market_public_moq');
            });
        }

        $table = 'product_market_prices';
        if (!Schema::hasColumns($table, ['id', 'product_id', 'currency', 'enabled', 'ready', 'base_price',
            'compare_at_price', 'listing_price', 'minimum_quantity', 'data', 'created_at', 'updated_at'])) {
            throw new \RuntimeException('The existing product_market_prices table is incomplete. Back up the database and repair its missing columns before retrying migrate. The existing rows have not been removed.');
        }

        $indexes = [
            'product_market_prices_product_id_currency_unique' => [['product_id', 'currency'], true],
            'market_public_listing' => [['currency', 'enabled', 'ready', 'listing_price'], false],
            'market_public_moq' => [['currency', 'enabled', 'ready', 'minimum_quantity'], false],
        ];
        if (!Schema::hasIndex($table, ['id'], 'primary')) {
            throw new \RuntimeException('product_market_prices is missing its primary key. Back up the database and repair the primary key before retrying migrate.');
        }
        foreach ($indexes as $name => [$columns, $unique]) {
            $existing = collect(Schema::getIndexes($table))->firstWhere('name', $name);
            if ($existing) {
                if ($existing['columns'] !== $columns || (bool)$existing['unique'] !== $unique) {
                    throw new \RuntimeException("Unexpected definition for product_market_prices index {$name}. Back up the database, correct the index and retry migrate.");
                }
                continue;
            }
            if ($unique && DB::table($table)->select('product_id', 'currency')->groupBy('product_id', 'currency')->havingRaw('COUNT(*) > 1')->exists()) {
                throw new \RuntimeException('Duplicate product/currency price books exist. Back up the database and reconcile the duplicate rows before retrying migrate. No duplicate rows were deleted.');
            }
            Schema::table($table, static function (Blueprint $blueprint) use ($columns, $name, $unique): void {
                if ($unique) $blueprint->unique($columns, $name);
                else $blueprint->index($columns, $name);
            });
        }
        // Require the actual ownership constraint, not simply a same-named index.
        $keys = Schema::getForeignKeys($table);
        $matches = array_filter($keys, static fn ($key) => $key['columns'] === ['product_id']);
        $correct = static fn ($key) => $key['columns'] === ['product_id']
            && $key['foreign_table'] === DB::connection()->getTablePrefix().'products'
            && $key['foreign_columns'] === ['id']
            && strtolower((string)$key['on_delete']) === 'cascade';
        if (!array_filter($matches, $correct)) {
            if ($matches || array_filter($keys, static fn ($key) => $key['name'] === 'product_market_prices_product_id_foreign')) {
                throw new \RuntimeException('Unexpected product_market_prices ownership constraint. Back up the database and correct the product foreign key before retrying migrate.');
            }
            if (DB::table($table)->whereNotIn('product_id', DB::table('products')->select('id'))->exists()) {
                throw new \RuntimeException('Orphan product price books exist. Back up the database and reconcile the orphan records before retrying migrate. No rows were deleted.');
            }
            Schema::table($table, static fn (Blueprint $blueprint) => $blueprint->foreign('product_id')->references('id')->on('products')->cascadeOnDelete());
            if (!array_filter(Schema::getForeignKeys($table), $correct)) {
                throw new \RuntimeException('Could not establish product_market_prices ownership constraint. Back up the database, add the product foreign key with ON DELETE CASCADE and retry migrate.');
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_market_prices');
        if (Schema::hasColumn('products', 'market_default_currency')) {
            Schema::table('products', static fn (Blueprint $table) => $table->dropColumn('market_default_currency'));
        }
    }
};
