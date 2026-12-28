<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // MySQL may commit the preceding DDL even if a later CREATE fails.
        // Resume the known partial migration without dropping order history.
        if (! Schema::hasColumn('orders', 'direct_invoice_id')) {
            Schema::table('orders', function (Blueprint $table): void {
                $table->foreignId('direct_invoice_id')->nullable()->unique()
                    ->constrained('direct_invoices')->restrictOnDelete();
            });
        } else {
            $foreignKeys = array_values(array_filter(Schema::getForeignKeys('orders'),
                fn (array $key): bool => $key['columns'] === ['direct_invoice_id']));
            if (! Schema::hasIndex('orders', ['direct_invoice_id'], 'unique')
                || count($foreignKeys) !== 1
                || $foreignKeys[0]['foreign_table'] !== 'direct_invoices'
                || $foreignKeys[0]['foreign_columns'] !== ['id']
                || ! in_array(strtolower($foreignKeys[0]['on_delete'] ?? ''), ['restrict', 'no action'], true)) {
                throw new RuntimeException('Existing direct invoice order link is incomplete; inspect its constraints before retrying.');
            }
        }

        // A signed refund/dispute can arrive before an invoice capture is
        // mirrored to an order. Keep a minimal provider risk identity.
        if (! Schema::hasTable('direct_invoice_provider_holds')) {
            Schema::create('direct_invoice_provider_holds', function (Blueprint $table): void {
                $table->id();
                $table->string('risk_key', 190)->unique();
                $table->string('provider_mode', 4);
                $table->string('provider_payment_id', 190)->nullable();
                $table->string('charge_id', 190)->nullable();
                $table->string('provider_object_id', 190)->nullable();
                $table->string('reason', 40);
                $table->dateTime('received_at');
                $table->index(['provider_mode', 'provider_payment_id'], 'direct_invoice_hold_intent_idx');
                $table->index(['provider_mode', 'charge_id'], 'direct_invoice_hold_charge_idx');
                $table->index(['provider_mode', 'provider_object_id'], 'direct_invoice_hold_object_idx');
                $table->index(['provider_mode', 'received_at'], 'direct_invoice_hold_date_idx');
            });
        } else {
            // The reported failure occurs after this table is fully created.
            // Do not overwrite a populated table or silently accept missing constraints.
            if (! Schema::hasColumns('direct_invoice_provider_holds', [
                'id', 'risk_key', 'provider_mode', 'provider_payment_id', 'charge_id',
                'provider_object_id', 'reason', 'received_at',
            ]) || ! Schema::hasIndex('direct_invoice_provider_holds', ['risk_key'], 'unique')
                || ! Schema::hasIndex('direct_invoice_provider_holds', ['provider_mode', 'provider_payment_id'])
                || ! Schema::hasIndex('direct_invoice_provider_holds', ['provider_mode', 'charge_id'])
                || ! Schema::hasIndex('direct_invoice_provider_holds', ['provider_mode', 'provider_object_id'])
                || ! Schema::hasIndex('direct_invoice_provider_holds', ['provider_mode', 'received_at'])) {
                throw new RuntimeException('Existing direct invoice provider holds table is incomplete; inspect its schema before retrying.');
            }
        }

        // A failed CREATE in the original migration leaves this table absent.
        // Refuse a different partial state instead of masking missing financial constraints.
        if (Schema::hasTable('direct_invoice_payments')) {
            throw new RuntimeException('Direct invoice payments already exists but the migration is pending; inspect the ledger before retrying.');
        }

        Schema::create('direct_invoice_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('direct_invoice_id')->constrained('direct_invoices')->restrictOnDelete();
            $table->foreignId('payment_method_id')->constrained('payment_methods')->restrictOnDelete();
            $table->foreignId('order_payment_id')->nullable()->unique()->constrained('order_payments')->restrictOnDelete();
            $table->string('idempotency_key', 100)->unique();
            $table->char('currency', 3);
            $table->unsignedBigInteger('amount_minor');
            $table->unsignedBigInteger('refunded_minor')->default(0);
            $table->string('status', 25)->default('pending');
            $table->string('provider_mode', 4);
            $table->string('provider_session_id', 190)->nullable()->unique();
            $table->string('provider_payment_id', 190)->nullable()->unique();
            $table->text('checkout_url')->nullable();
            // Required audit times are explicitly written by the service. DATETIME
            // avoids legacy MySQL implicit TIMESTAMP defaults without weakening them.
            $table->dateTime('expires_at');
            $table->dateTime('terms_accepted_at');
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('last_reconciled_at')->nullable();
            $table->boolean('review_required')->default(false);
            $table->string('review_reason', 80)->nullable();
            $table->timestamps();
            $table->index(['direct_invoice_id', 'status'], 'direct_invoice_payment_status_idx');
            $table->index(['status', 'last_reconciled_at'], 'direct_invoice_payment_reconcile_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('direct_invoice_payments');
        Schema::dropIfExists('direct_invoice_provider_holds');
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('direct_invoice_id');
        });
    }
};
