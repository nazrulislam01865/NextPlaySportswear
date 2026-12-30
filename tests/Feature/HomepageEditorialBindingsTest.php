<?php

namespace Tests\Feature;

use App\Models\HomepageSection;
use App\Services\Storefront\HomepageSectionService;
use App\Support\HomepageSectionRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

final class HomepageEditorialBindingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Cache::flush();
        HomepageSectionRegistry::ensureRows();
    }

    private function editSection(string $key, array $attributes): void
    {
        HomepageSection::query()->where('key', $key)->firstOrFail()->update($attributes);
        app(HomepageSectionService::class)->flushCache();
    }

    public function test_collection_copy_and_enabled_tabs_control_the_real_gallery_and_its_feed(): void
    {
        $this->editSection('product_gallery', [
            'title' => 'Matchday catalogue', 'description' => 'Picked by the merchandising team.',
            'primary_label' => 'See the catalogue', 'primary_url' => '/products?sort=newest',
            'settings' => ['more_label' => 'Load more kits'],
        ]);
        $this->editSection('featured_products', ['is_active' => false]);
        $this->editSection('latest_products', ['title' => 'Fresh this week']);

        $this->get(route('home'))->assertOk()
            ->assertSee('Matchday catalogue')->assertSee('Picked by the merchandising team.')
            ->assertSee('See the catalogue')->assertSee('href="/products?sort=newest"', false)
            ->assertSee('Load more kits')->assertSee('Fresh this week')
            ->assertSee('data-active="latest"', false)->assertDontSee('data-gear-tab="featured"', false);
        $this->getJson(route('home.gear', ['gear' => 'featured']))->assertNotFound();
        $this->getJson(route('home.gear', ['gear' => 'latest']))->assertOk()->assertJsonPath('active', 'latest');

        $this->editSection('product_gallery', ['is_active' => false]);
        $this->get(route('home'))->assertOk()->assertDontSee('data-home-gear ', false)
            ->assertDontSee('Matchday catalogue')->assertSee('home-team-title');
        $this->getJson(route('home.gear', ['gear' => 'latest']))->assertNotFound();
    }

    public function test_enabled_newsletter_uses_configured_labels_but_submits_to_the_existing_consent_handler(): void
    {
        $this->editSection('newsletter', [
            'title' => 'Updates from the studio', 'description' => 'Our shop newsletter.',
            'settings' => ['email_placeholder' => 'Your inbox address', 'submit_label' => 'Join the list'],
        ]);
        $this->get(route('home'))->assertOk()->assertSee('Updates from the studio')->assertSee('Our shop newsletter.')
            ->assertSee('placeholder="Your inbox address"', false)->assertSee('Join the list')
            ->assertSee('action="'.route('newsletter.store').'"', false);
        $this->postJson(route('newsletter.store'), ['email' => 'homepage-fixture@example.test', 'source' => 'homepage-before-footer'])
            ->assertCreated()->assertJsonPath('ok', true);
        $this->assertDatabaseHas('newsletter_subscribers', [
            'email' => 'homepage-fixture@example.test', 'source' => 'homepage-before-footer',
        ]);

        $this->editSection('newsletter', ['is_active' => false]);
        $this->get(route('home'))->assertOk()->assertDontSee('home-newsletter-title', false)->assertDontSee('Updates from the studio');
    }

    public function test_campaign_uses_saved_promo_slots_and_responsive_photos_and_explicit_destinations(): void
    {
        $this->editSection('season_campaign', [
            'title' => 'Finals season', 'settings' => ['eyebrow' => 'Tournament picks'],
            'image_url' => '/images/finals-desktop.webp', 'image_alt' => 'Finals artwork',
            'mobile_image_url' => '/images/finals-phone.webp',
            'items' => [
                ['id' => 'drinkware', 'title' => 'Bottle bundles', 'description' => 'Build your team bundle.',
                    'image_url' => '/images/bottles.webp', 'image_alt' => 'Team bottle illustration',
                    'url' => '/products?campaign=bottles', 'label' => 'See bundles'],
                ['id' => 'bags', 'title' => 'Weekend bag collection', 'url' => '/products?campaign=bags', 'label' => 'See bags'],
                ['id' => 'compression', 'title' => 'Training tights', 'url' => '/products?campaign=training', 'label' => 'Train now'],
            ],
        ]);

        $this->get(route('home'))->assertOk()->assertSee('Finals season')->assertSee('Tournament picks')
            ->assertSee('src="/images/finals-desktop.webp"', false)->assertSee('srcset="/images/finals-phone.webp"', false)
            ->assertSee('alt="Finals artwork"', false)
            ->assertSeeInOrder(['Bottle bundles', 'Weekend bag collection', 'Training tights'])
            ->assertSee('Build your team bundle.')->assertSee('See bundles')
            ->assertSee('src="/images/bottles.webp"', false)->assertSee('alt="Team bottle illustration"', false)
            ->assertSee('href="/products?campaign=bottles"', false)
            ->assertDontSee('data-discovery-target="hm-promo-drinkware"', false);
    }

    public function test_stock_buttons_do_not_link_to_a_section_that_was_hidden_in_the_editor(): void
    {
        $this->editSection('categories', ['is_active' => false]);
        $this->editSection('shop_by_sport', ['is_active' => false]);
        $this->editSection('process', ['primary_url' => '#categories']);
        $page = $this->get(route('home'))->assertOk()->getContent();
        $doc = new \DOMDocument();
        @$doc->loadHTML($page);
        $xpath = new \DOMXPath($doc);
        $this->assertSame(route('categories.index'), $xpath->evaluate('string(//*[@id="process"]//*[contains(@class, "nph-approval")]//a/@href)'));
        $this->assertSame(route('products.index'), $xpath->evaluate('string(//*[contains(@class, "hm-season-cta")]/@href)'));

        $this->editSection('process', ['is_active' => false]);
        $this->get(route('home'))->assertOk()->assertSee('href="'.route('how-to-order').'"', false)
            ->assertDontSee('id="process"', false);
    }

    public function test_process_team_and_value_present_saved_editorial_content_and_real_links(): void
    {
        $this->editSection('process', [
            'secondary_label' => 'Read the process', 'secondary_url' => '/how-to-order?from=studio',
            'settings' => ['approval_title' => 'Review your mockup', 'approval_text' => 'Check your team details before production.'],
        ]);
        $this->editSection('team_identity', ['settings' => ['eyebrow' => 'CLUB PROGRAMME']]);
        $this->editSection('brand_value', ['description' => 'How we make personalised sportswear.']);

        $this->get(route('home'))->assertOk()->assertSee('Read the process')
            ->assertSee('href="/how-to-order?from=studio"', false)
            ->assertSee('Review your mockup')->assertSee('Check your team details before production.')
            ->assertSee('CLUB PROGRAMME')->assertSee('How we make personalised sportswear.');
    }
}
