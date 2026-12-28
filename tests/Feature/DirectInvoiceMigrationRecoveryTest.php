<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class DirectInvoiceMigrationRecoveryTest extends TestCase
{
    public function test_resumes_exact_partial_mysql_migration_state_without_deleting_records(): void
    {
        // Minimal isolated dependency tables; simulate the committed prefix of
        // the old migration before the rejected payments CREATE.
        foreach (['direct_invoices', 'orders', 'payment_methods', 'order_payments'] as $name) {
            Schema::create($name, fn (Blueprint $table) => $table->id());
        }
        DB::table('orders')->insert(['id' => 42]);
        Schema::table('orders', function (Blueprint $table): void {
            $table->foreignId('direct_invoice_id')->nullable()->unique()
                ->constrained('direct_invoices')->restrictOnDelete();
        });
        Schema::create('direct_invoice_provider_holds', function (Blueprint $table): void {
            $table->id();
            $table->string('risk_key', 190)->unique();
            $table->string('provider_mode', 4);
            $table->string('provider_payment_id', 190)->nullable();
            $table->string('charge_id', 190)->nullable();
            $table->string('provider_object_id', 190)->nullable();
            $table->string('reason', 40);
            $table->timestamp('received_at');
            $table->index(['provider_mode', 'provider_payment_id'], 'direct_invoice_hold_intent_idx');
            $table->index(['provider_mode', 'charge_id'], 'direct_invoice_hold_charge_idx');
            $table->index(['provider_mode', 'provider_object_id'], 'direct_invoice_hold_object_idx');
            $table->index(['provider_mode', 'received_at'], 'direct_invoice_hold_date_idx');
        });
        DB::table('direct_invoice_provider_holds')->insert([
            'id' => 7, 'risk_key' => 'test-risk', 'provider_mode' => 'test',
            'reason' => 'dispute', 'received_at' => '2026-12-28 08:00:00',
        ]);
        $before = (array) DB::table('direct_invoice_provider_holds')->find(7);

        $migration = require database_path('migrations/2026_12_28_180100_add_direct_invoice_payment_ledger.php');
        $migration->up();

        $this->assertSame($before, (array) DB::table('direct_invoice_provider_holds')->find(7));
        $this->assertDatabaseHas('orders', ['id' => 42, 'direct_invoice_id' => null]);
        $this->assertTrue(Schema::hasTable('direct_invoice_payments'));
        foreach (['direct_invoice_id', 'payment_method_id', 'order_payment_id'] as $key) {
            $this->assertTrue(Schema::hasForeignKey('direct_invoice_payments', [$key]));
        }
        foreach (['order_payment_id', 'idempotency_key', 'provider_session_id', 'provider_payment_id'] as $key) {
            $this->assertTrue(Schema::hasIndex('direct_invoice_payments', [$key], 'unique'));
        }
        $columns = collect(Schema::getColumns('direct_invoice_payments'))->keyBy('name');
        foreach (['expires_at', 'terms_accepted_at'] as $field) {
            $this->assertFalse($columns[$field]['nullable']);
            $this->assertNull($columns[$field]['default']);
        }
    }
}
