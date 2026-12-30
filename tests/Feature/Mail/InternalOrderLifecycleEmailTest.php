<?php

namespace Tests\Feature\Mail;

use App\Contracts\EmailService;
use App\Mail\TransactionalEmail;
use App\Models\Order;
use App\Models\User;
use App\Services\Email\CentralEmailService;
use App\Services\Email\ConfirmationForwarder;
use App\Services\Email\ForwardingSettings;
use App\Services\Email\MailDeliveryConfiguration;
use App\Services\Email\StaffOrderNotifications;
use App\Services\Email\TransactionalEmailManager;
use Illuminate\Contracts\Mail\Factory as MailFactory;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Mockery;
use RuntimeException;
use Tests\TestCase;

final class InternalOrderLifecycleEmailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('local');
        config([
            'transactional_email.delivery.mode' => 'sync',
            'transactional_email.mailer' => 'smtp',
            'transactional_email.recipients.orders' => 'team@example.test',
        ]);
    }

    public function test_order_team_and_separate_automatic_forwards_use_reference_01_with_safe_order_data(): void
    {
        $order = $this->order();
        app(ForwardingSettings::class)->save('TEAM@example.test first@example.test second@example.test', 'Review the roster.');
        app(TransactionalEmailManager::class)->orderPlaced($order);
        StaffOrderNotifications::afterCommit($order);

        Mail::assertSent(TransactionalEmail::class, 4); // Customer, team, and two independent forwards.
        $team = Mail::sent(TransactionalEmail::class, fn ($mail) => $mail->emailMessage->key === 'order.internal-placed')->sole();
        $this->assertTrue($team->hasTo('team@example.test'));
        $this->assertTrue($team->hasReplyTo($order->customer_email));
        $this->assertSame('New order for review: '.$order->order_number.' | NextPlay Sportswear', $team->envelope()->subject);
        $this->assertSame('emails.admin.order-lifecycle.text', $team->content()->text);
        $html = $team->render();
        $offset = 0;
        foreach (['New order received', 'Pending payment', 'Open order in admin', 'Review before confirmation',
            'Customer information', 'Shipping address', 'Billing address', 'Product &amp; customization',
            'Training jersey &lt;script&gt;', 'Second line', 'Artwork &amp; attachments', 'Supporting documents',
            'Shipping &amp; fulfilment', 'Payment &amp; order value', 'Required team actions',
            'Internal order notification'] as $text) {
            $position = strpos($html, $text, $offset);
            $this->assertNotFalse($position, $text);
            $offset = $position + strlen($text);
        }
        $this->assertStringContainsString('£12.00', $html);
        $this->assertStringContainsString('£15.00', $html);
        $this->assertStringContainsString('reconcile to the order total', $html);
        $this->assertStringNotContainsString('customer-artwork/private', $html);
        $this->assertStringNotContainsString('/account/', $html);
        $this->assertStringContainsString(route('admin.orders.artwork.show', [$order, $order->items()->first(), 0]).'?download=1', $html);

        foreach (['first@example.test', 'second@example.test'] as $recipient) {
            $forward = Mail::sent(TransactionalEmail::class, fn ($mail) => $mail->hasTo($recipient))->sole();
            $this->assertCount(1, $forward->to);
            $this->assertStringContainsString('Review the roster.', $forward->render());
            $this->assertCount(3, $forward->attachments());
        }
        $this->assertDatabaseCount('staff_order_mail_deliveries', 3);
    }

    public function test_paid_team_and_forward_dispatch_independently_from_customer_and_revalidate_after_commit(): void
    {
        $order = $this->order();
        $order->update(['customer_email' => '', 'currency' => 'USD']);
        $payment = $order->payments()->create([
            'idempotency_key' => 'staff-payment-fixture',
            'gateway' => 'stripe', 'provider' => 'stripe', 'provider_payment_id' => 'pi_fixture_receipt',
            'status' => 'paid', 'currency' => 'USD', 'amount' => 115, 'paid_at' => now(),
        ]);
        app(ForwardingSettings::class)->save('team@example.test forward@example.test', '');

        StaffOrderNotifications::afterCommit($order, $payment->id);
        Mail::assertNothingSent();
        $order->update(['payment_status' => 'paid', 'status' => 'on_hold', 'paid_at' => now()]);
        StaffOrderNotifications::afterCommit($order, $payment->id);
        Mail::assertNothingSent();
        $order->update(['status' => 'design_review']);
        DB::beginTransaction();
        try {
            StaffOrderNotifications::afterCommit($order, $payment->id);
            Mail::assertNothingSent();
        } finally {
            DB::rollBack();
        }
        Mail::assertNothingSent();

        StaffOrderNotifications::afterCommit($order, $payment->id);
        StaffOrderNotifications::afterCommit($order, $payment->id);
        Mail::assertSent(TransactionalEmail::class, 2);
        $team = Mail::sent(TransactionalEmail::class, fn ($mail) => $mail->emailMessage->key === 'payment.internal-received')->sole();
        $html = $team->render();
        foreach (['Paid in full', '$115.00', '$0.00', 'Stripe', 'pi_fixture_receipt', 'Next action',
            'Check before artwork preparation', 'Hold production'] as $field) {
            $this->assertStringContainsString($field, $html);
        }
        $this->assertNull(data_get($payment->fresh()->metadata, 'customer_receipt_delivered_at'));
        $this->assertDatabaseCount('staff_order_mail_deliveries', 2);

        $forward = Mail::sent(TransactionalEmail::class, fn ($mail) => $mail->hasTo('forward@example.test'))->sole();
        $this->assertCount(2, $forward->attachments());
    }

    public function test_manual_forward_can_be_resent_and_rejects_the_customer_as_recipient(): void
    {
        $order = $this->order();
        $forwarder = app(ConfirmationForwarder::class);
        $forwarder->order($order, 'team@example.test', 'Manual note');
        $forwarder->order($order, 'team@example.test', 'Manual resend');
        Mail::assertSent(TransactionalEmail::class, 2);
        $this->assertDatabaseCount('staff_order_mail_deliveries', 0);

        $this->expectException(RuntimeException::class);
        $forwarder->order($order, $order->customer_email, '');
    }

    public function test_automatic_forward_retry_only_retries_the_failed_recipient(): void
    {
        $order = $this->order();
        $attempts = [];
        $mailer = Mockery::mock(Mailer::class);
        $mailer->shouldReceive('send')->andReturnUsing(function (TransactionalEmail $mail) use (&$attempts): void {
            $address = $mail->to[0]['address'];
            $attempts[$address] = ($attempts[$address] ?? 0) + 1;
            if ($address === 'first@example.test' && $attempts[$address] === 1) {
                throw new RuntimeException('Synthetic transport unavailable');
            }
        });
        $factory = Mockery::mock(MailFactory::class);
        $factory->shouldReceive('mailer')->with('smtp')->andReturn($mailer);
        $this->app->instance(EmailService::class, new CentralEmailService($factory, app(MailDeliveryConfiguration::class)));

        app(ForwardingSettings::class)->save('first@example.test second@example.test', '');
        $forwarder = app(ConfirmationForwarder::class);
        $forwarder->order($order, 'first@example.test second@example.test', '', automatic: true);
        $this->assertDatabaseCount('staff_order_mail_deliveries', 1);
        $forwarder->order($order, 'first@example.test second@example.test', '', automatic: true);
        $this->assertSame(['first@example.test' => 2, 'second@example.test' => 1], $attempts);
        $this->assertDatabaseCount('staff_order_mail_deliveries', 2);
    }

    public function test_automatic_e2a_size_fallback_preserves_review_and_manual_oversize_stops_before_sending(): void
    {
        config([
            'transactional_email.mailer' => 'e2a',
            'mail.mailers.e2a.api_key' => 'test-only-e2a-api-key',
            'mail.mailers.e2a.sender' => config('mail.from.address'),
            'mail.mailers.e2a.api_url' => 'https://api.e2a.dev/v1',
        ]);
        $order = $this->order();
        $item = $order->items()->firstOrFail();
        $path = 'customer-artwork/private/large.pdf';
        Storage::disk('local')->put($path, str_repeat('x', 9 * 1024 * 1024));
        $item->update(['customization' => ['artwork_files' => [[
            'path' => $path, 'original_name' => 'large.pdf', 'mime_type' => 'application/pdf',
        ]]]]);

        app(ForwardingSettings::class)->save('first@example.test', '');
        $forwarder = app(ConfirmationForwarder::class);
        $forwarder->order($order, 'first@example.test', 'Keep this note.', automatic: true);
        $mail = Mail::sent(TransactionalEmail::class)->sole();
        $this->assertSame([], $mail->attachments());
        $this->assertStringContainsString('Attachment limits exceeded', $mail->render());
        $this->assertStringContainsString('Keep this note.', $mail->render());
        $this->assertStringContainsString(route('admin.orders.show', $order), $mail->render());

        $this->expectExceptionMessage('E2A allows up to 10 attachments');
        $forwarder->order($order, 'second@example.test', '');
    }

    public function test_staff_order_and_attachment_links_enforce_admin_access_and_order_ownership(): void
    {
        $order = $this->order();
        $item = $order->items()->firstOrFail();
        $other = $order->replicate();
        $other->order_number = 'NP-OTHER-STAFF-FIXTURE';
        $other->save();

        $this->get(route('admin.orders.show', $order))->assertRedirect(route('admin.login'));
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($admin, 'admin')->get(route('admin.orders.show', $order))->assertOk();
        $this->get(route('admin.orders.artwork.show', [$other, $item, 0]))->assertNotFound();
        $this->get(route('admin.orders.artwork.show', [$order, $item, 0, 'download' => 1]))->assertDownload('team-design.png');
        $this->assertSame('pending_payment', $order->fresh()->status);
    }

    private function order(): Order
    {
        $order = Order::create([
            'order_number' => 'NP-STAFF-FIXTURE',
            'status' => 'pending_payment', 'payment_status' => 'pending', 'fulfillment_status' => 'unfulfilled', 'currency' => 'GBP',
            'customer_name' => 'Avery Example', 'customer_email' => 'buyer@example.test', 'customer_phone' => '+44 0000 000000',
            'subtotal' => 100, 'shipping_total' => 15, 'rural_surcharge_total' => 3, 'grand_total' => 115, 'total_quantity' => 5, 'placed_at' => now(),
            'shipping_method' => ['title' => 'Standard shipping', 'base_price' => 12, 'totals_separated' => true],
            'payment_method' => ['label' => 'Card', 'provider' => 'stripe'],
            'shipping_address' => ['address' => ['first_name' => 'Avery', 'address_line_1' => '1 Example Lane']],
            'billing_address' => ['same_as_shipping' => true],
        ]);
        $path = 'customer-artwork/private/fixture.png';
        Storage::disk('local')->put($path, 'synthetic file contents');
        $order->items()->create([
            'product_name' => 'Training jersey <script>', 'sku' => 'QA-TRAIN', 'quantity' => 4, 'unit_price' => 20, 'line_total' => 80,
            'customization' => ['artwork_files' => [['path' => $path, 'original_name' => 'team-design.png', 'mime_type' => 'image/png']]],
        ]);
        $order->items()->create(['product_name' => 'Second line', 'quantity' => 1, 'unit_price' => 20, 'line_total' => 20]);

        return $order;
    }
}
