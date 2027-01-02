<?php

namespace Tests\Feature\Mail;

use App\Data\EmailMessage;
use App\Mail\TransactionalEmail;
use App\Models\EmailGlobalBranding;
use App\Models\EmailTemplate;
use App\Models\StorefrontBrandingSetting;
use App\Services\Email\EmailCustomizationEngine;
use App\Support\StorefrontBranding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class EmailHeaderBrandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'https://store.example.test', 'filesystems.disks.public.url' => '/media']);
        StorefrontBranding::flushCache();
        Storage::fake('public');
    }

    protected function tearDown(): void
    {
        StorefrontBranding::flushCache();
        parent::tearDown();
    }

    public function test_bundled_storefront_wordmark_is_first_image_across_customer_staff_forwarded_and_generic_messages(): void
    {
        $this->assertFileExists(public_path('images/checkout-wordmark.png'));

        foreach (['customer.registration-code', 'template.custom', 'customer.welcome', 'customer.password-reset',
            'customer.password-changed', 'order.customer-placed', 'contact.internal-alert', 'admin.confirmation-forward'] as $key) {
            $this->assertHeader($this->message($key), 'https://store.example.test/images/checkout-wordmark.png');
        }
    }

    public function test_running_worker_sees_the_header_upload_changed_by_another_process(): void
    {
        $this->storeLogo('branding/first.png');
        $this->storeLogo('branding/updated logo.png');
        $settings = StorefrontBrandingSetting::create(['logo_path' => 'branding/first.png']);
        $this->assertHeader($this->message('customer.welcome'), 'https://store.example.test/media/branding/first.png');

        $settings->update(['logo_path' => 'branding/updated logo.png']);
        Cache::forget('storefront.branding.assets.v3'); // Admin process invalidates shared cache, not this worker's static.
        $this->assertHeader($this->message('customer.registration-code'), 'https://store.example.test/media/branding/updated%20logo.png');

        $settings->update(['logo_path' => null]);
        Cache::forget('storefront.branding.assets.v3');
        $this->assertHeader($this->message('customer.welcome'), 'https://store.example.test/images/checkout-wordmark.png');
    }

    public function test_customized_template_respects_published_email_logo_and_configured_public_media_origin(): void
    {
        config(['filesystems.disks.public.url' => 'https://assets.example.test/public']);
        foreach (['branding/site.png', 'email/merchant logo.png', 'email/new.png'] as $path) {
            $this->storeLogo($path);
        }
        StorefrontBrandingSetting::create(['logo_path' => 'branding/site.png']);
        $branding = EmailGlobalBranding::current();
        $branding->update(['logo_path' => 'email/merchant logo.png', 'is_published' => true]);
        $template = new EmailTemplate(['key' => 'merchant', 'subject' => 'Update', 'heading' => 'Update']);

        $queued = app(EmailCustomizationEngine::class)->buildEmailMessage($template, $branding, [], 'recipient@example.test');
        $this->assertHeader($queued, 'https://assets.example.test/public/email/merchant%20logo.png');
        $branding->update(['logo_path' => 'email/new.png']);
        $this->assertHeader($queued, 'https://assets.example.test/public/email/new.png');
        $branding->update(['logo_path' => 'email/missing.png']);
        $this->assertHeader($queued, 'https://assets.example.test/public/branding/site.png');
        $branding->update(['logo_path' => 'email/legacy.svg']);
        $this->assertHeader($queued, 'https://assets.example.test/public/branding/site.png');
        $branding->update(['logo_path' => 'email/new.png', 'is_published' => false]);
        $this->assertHeader($queued, 'https://assets.example.test/public/branding/site.png');
    }

    public function test_missing_or_invalid_storefront_logo_falls_back_to_real_bundled_wordmark(): void
    {
        $settings = StorefrontBrandingSetting::create(['logo_path' => 'branding/missing.png']);
        $message = $this->message('customer.welcome');
        $expected = 'https://store.example.test/images/checkout-wordmark.png';

        $this->assertHeader($message, $expected);
        foreach (['branding/logo.svg', 'branding/logo.exe', 'branding/../logo.png'] as $path) {
            $settings->update(['logo_path' => $path]);
            StorefrontBranding::flushCache();
            $this->assertHeader($message, $expected);
        }

        $this->storeLogo('branding/old.png');
        $settings->update(['logo_path' => 'branding/old.png']);
        StorefrontBranding::flushCache();
        $this->assertHeader($message, 'https://store.example.test/media/branding/old.png');

        Storage::disk('public')->delete('branding/old.png');
        $this->assertHeader($message, $expected);
    }

    public function test_remote_public_disk_does_not_perform_file_or_http_probes(): void
    {
        config(['filesystems.disks.public.driver' => 's3', 'filesystems.disks.public.url' => 'https://assets.example.test/public']);
        // No disk is accessed; this verifies the URL-only remote configuration.
        StorefrontBrandingSetting::create(['logo_path' => 'branding/remote.png']);
        Storage::shouldReceive('disk')->never();
        $this->assertHeader($this->message('customer.welcome'), 'https://assets.example.test/public/branding/remote.png');
    }

    public function test_uploaded_logo_is_anonymously_retrievable_through_the_actual_media_route(): void
    {
        $path = 'branding/NextPlay header.png';
        $bytes = file_get_contents(public_path('images/checkout-wordmark.png'));
        Storage::disk('public')->put($path, $bytes);
        StorefrontBrandingSetting::create(['logo_path' => $path]);
        $url = 'https://store.example.test/media/branding/NextPlay%20header.png';

        $this->assertHeader($this->message('customer.registration-code'), $url);
        $image = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertSame($bytes, file_get_contents($image->baseResponse->getFile()->getPathname()));
    }

    private function storeLogo(string $path): void
    {
        Storage::disk('public')->put($path, file_get_contents(public_path('images/checkout-wordmark.png')));
    }

    private function message(string $key): EmailMessage
    {
        return new EmailMessage($key, [['email' => 'recipient@example.test']], 'Test subject', 'Test heading');
    }

    private function assertHeader(EmailMessage $message, string $expected): void
    {
        $html = (new TransactionalEmail($message))->render();
        $doc = new \DOMDocument;
        $doc->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $image = $doc->getElementsByTagName('img')->item(0);
        $this->assertNotNull($image, $message->key);
        $this->assertSame($expected, $image->getAttribute('src'), $message->key);
        $this->assertSame(config('transactional_email.brand.name'), $image->getAttribute('alt'), $message->key);
    }
}
