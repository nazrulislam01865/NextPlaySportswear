<?php

namespace Tests\Feature\Admin;

use App\Models\DirectInvoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesManagementNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_sales_management_label_is_consistent_on_existing_module_routes(): void
    {
        $invoice = DirectInvoice::query()->create([
            'number' => 'NPS-PI-NAVQA', 'customer_name' => 'QA Buyer', 'customer_email' => 'buyer@example.test',
            'country' => 'GB', 'currency' => 'GBP', 'issue_date' => now(), 'status' => 'draft',
            'subtotal_minor' => 10000, 'total_minor' => 10000, 'required_minor' => 10000,
        ]);
        $email = $invoice->emails()->create([
            'recipient_name' => $invoice->customer_name, 'recipient_email' => $invoice->customer_email,
            'subject' => 'Invoice QA', 'status' => 'sent', 'sent_at' => now(),
        ]);
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]), 'admin');
        foreach ([
            route('admin.direct-invoices.index'), route('admin.direct-invoices.create'),
            route('admin.direct-invoices.edit', $invoice), route('admin.direct-invoices.show', $invoice),
            route('admin.direct-invoices.transactions'), route('admin.direct-invoice-emails.index'),
            route('admin.direct-invoice-emails.show', $email),
        ] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('<title>Sales Management | NextPlay Admin</title>', false)
                ->assertSee('aria-label="Sales Management"', false)
                ->assertDontSee('aria-label="Direct Sales"', false)
                ->assertSee(route('admin.orders.index', ['source' => 'direct_invoice']));
        }
        $this->assertSame('draft', $invoice->fresh()->status);
        $this->assertSame('sent', $email->fresh()->status);
    }
}
