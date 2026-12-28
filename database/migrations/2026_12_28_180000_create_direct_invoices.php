<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('direct_invoices', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->unique();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('customer_name');
            $table->string('customer_email');
            $table->string('company')->nullable();
            $table->string('customer_phone', 60)->nullable();
            $table->char('country', 2);
            $table->string('reference', 160)->nullable();
            $table->text('billing_address')->nullable();
            $table->text('shipping_address')->nullable();
            $table->char('currency', 3);
            $table->date('issue_date');
            $table->date('due_date')->nullable();
            $table->string('status', 24)->default('draft')->index();
            foreach (['subtotal_minor', 'shipping_minor', 'remote_fee_minor', 'discount_minor', 'tax_minor', 'total_minor', 'required_minor'] as $field) {
                $table->unsignedBigInteger($field)->default(0);
            }
            $table->unsignedInteger('tax_basis_points')->default(0);
            $table->unsignedTinyInteger('deposit_percent')->default(100);
            $table->text('terms')->nullable();
            $table->timestamp('issued_at')->nullable()->index();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('token_hash', 64)->nullable()->unique();
            $table->text('token_cipher')->nullable();
            $table->timestamp('token_expires_at')->nullable();
            $table->string('pdf_path')->nullable();
            $table->string('pdf_sha256', 64)->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
            $table->index(['currency', 'status']);
        });
        Schema::create('direct_invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('direct_invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source_type', 16);
            $table->string('item_type', 16);
            $table->string('sku', 160)->nullable();
            $table->string('name');
            $table->string('category')->nullable();
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('unit_price_minor');
            $table->unsignedBigInteger('line_total_minor');
            $table->json('specifications');
            $table->json('product_snapshot')->nullable();
            $table->json('attachment')->nullable();
            $table->unsignedInteger('position');
            $table->timestamps();
            $table->index(['direct_invoice_id', 'position']);
        });
        Schema::create('direct_invoice_emails', function (Blueprint $table) {
            $table->id();
            $table->foreignId('direct_invoice_id')->constrained()->restrictOnDelete();
            $table->foreignId('queued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('recipient_name');
            $table->string('recipient_email');
            $table->string('subject');
            $table->string('status', 24)->default('queued')->index();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('direct_invoice_emails');
        Schema::dropIfExists('direct_invoice_items');
        Schema::dropIfExists('direct_invoices');
    }
};
