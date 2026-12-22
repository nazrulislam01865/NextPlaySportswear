<?php

namespace Tests\Feature;

use App\Models\NewsletterSubscriber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NewsletterConsentPrivacyTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_opt_in_is_saved_once_and_repeat_submissions_preserve_original_consent(): void
    {
        $response = $this->postJson(route('newsletter.store'), [
            'email' => 'NEWSLETTER@example.test',
            'source' => 'homepage-newsletter',
        ])->assertCreated()->assertJsonPath('ok', true);

        $entry = NewsletterSubscriber::where('email', 'newsletter@example.test')->sole();
        $this->assertSame(NewsletterSubscriber::STATUS_ACTIVE, $entry->status);
        $this->assertNotNull($entry->subscribed_at);
        $this->travel(1)->hour();
        $this->postJson(route('newsletter.store'), [
            'email' => 'newsletter@example.test',
            'source' => 'different-form',
        ])->assertCreated()->assertExactJson($response->json());

        $this->assertSame($entry->getRawOriginal(), $entry->fresh()->getRawOriginal());
        $this->assertDatabaseCount('newsletter_subscribers', 1);
    }

    public function test_public_submissions_do_not_reverse_or_disclose_an_existing_opt_out(): void
    {
        $entry = NewsletterSubscriber::create([
            'email' => 'past-subscriber@example.test',
            'status' => NewsletterSubscriber::STATUS_UNSUBSCRIBED,
            'subscribed_at' => now()->subMonth(),
            'unsubscribed_at' => now()->subWeek(),
            'source' => 'original-form',
        ])->fresh();

        $new = $this->postJson(route('newsletter.store'), ['email' => 'new-subscriber@example.test'])->assertCreated();
        $this->postJson(route('newsletter.store'), ['email' => $entry->email])
            ->assertCreated()->assertExactJson($new->json());
        $this->assertSame($entry->getRawOriginal(), $entry->fresh()->getRawOriginal());
    }
}
