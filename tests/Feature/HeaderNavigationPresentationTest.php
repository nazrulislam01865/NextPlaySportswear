<?php

namespace Tests\Feature;

use App\ViewModels\Catalog\NavigationItem;
use DOMDocument;
use DOMXPath;
use Tests\TestCase;

class HeaderNavigationPresentationTest extends TestCase
{
    private function renderNav(array $payload): DOMXPath
    {
        $items = collect($payload)->map(fn (array $item) => NavigationItem::fromArray($item));
        $markup = view('components.storefront.menu.desktop-nav', ['storefrontMenus' => ['header_navigation' => $items]])->render();
        $dom = new DOMDocument;
        $dom->loadHTML('<meta charset="utf-8">'.$markup, LIBXML_NOERROR | LIBXML_NOWARNING);
        return new DOMXPath($dom);
    }

    public function test_real_links_and_deep_descendants_survive_with_a_plain_desktop_quote_link(): void
    {
        $x = $this->renderNav([
            ['label' => 'Home', 'link_type' => 'route', 'route_name' => 'home'],
            ['label' => 'Sports', 'link_type' => 'route', 'route_name' => 'categories.index', 'children' => [
                ['label' => 'Local basketball', 'link_type' => 'category', 'category_slug' => 'local-basketball', 'children' => [
                    ['label' => 'Kit', 'link_type' => 'category', 'category_slug' => 'kit', 'children' => [
                        ['label' => 'Reversible kit', 'link_type' => 'category', 'category_slug' => 'kit-reversible'],
                    ]],
                ]],
            ]],
            ['label' => 'All Categories', 'link_type' => 'route', 'route_name' => 'categories.index'],
            ['label' => 'Bulk Quote', 'link_type' => 'route', 'route_name' => 'quote.request'],
        ]);
        $this->assertEquals(1, $x->evaluate('count(//details[summary/@aria-controls = div/@id])'));
        $this->assertEquals(1, $x->evaluate('count(//a[text()="Home"])'));
        $this->assertSame(route('categories.show', 'kit-reversible'), $x->evaluate('string(//a[text()="Reversible kit"]/@href)'));
        // The quote/category routes are ordinary primary links, not promotional panel actions.
        $primary = '//ul[contains(@class,"nph-nav__items")]/li/a';
        $this->assertEquals(1, $x->evaluate('count('.$primary.'[text()="Bulk Quote" and @href="'.route('quote.request').'"])'));
        $this->assertEquals(1, $x->evaluate('count(//a[@href="'.route('quote.request').'"])'));
        $this->assertEquals(1, $x->evaluate('count('.$primary.'[text()="All Categories" and @href="'.route('categories.index').'"])'));
        $this->assertEquals(0, $x->evaluate('count(//a[@data-header-analytics-label="request_quote" or @data-header-analytics-label="team_quote"])'));
    }

    public function test_mega_menu_art_is_decorative_and_only_explicit_labels_navigate(): void
    {
        $x = $this->renderNav([
            ['label' => 'Team gear', 'url' => '/gear', 'children' => [
                ['label' => 'Warmups', 'url' => '/warmups', 'target' => '_blank', 'image_url' => '/images/warmups.webp', 'children' => [
                    ['label' => 'Training tops', 'url' => '/training'],
                ]],
                ['label' => 'Other gear', 'children' => [
                    ['label' => 'Accessories', 'url' => '/accessories'],
                ]],
            ]],
        ]);
        $this->assertEquals(1, $x->evaluate('count(//section[@aria-label="Warmups"]//*[@aria-hidden="true"]/img[@alt=""][@src="/images/warmups.webp"])'));
        $this->assertEquals(0, $x->evaluate('count(//section//a[descendant::img or descendant::section or descendant::ul or descendant::div])'));
        $this->assertSame('/warmups', $x->evaluate('string(//section//strong/a[normalize-space()="Warmups"]/@href)'));
        $this->assertSame('noopener noreferrer', $x->evaluate('string(//section//strong/a[normalize-space()="Warmups"]/@rel)'));
        $this->assertSame('/warmups', $x->evaluate('string(//a[normalize-space()="View All Warmups"]/@href)'));
        $this->assertSame('/training', $x->evaluate('string(//a[normalize-space()="Training tops"]/@href)'));
        $this->assertEquals(0, $x->evaluate('count(//section[@aria-label="Other gear"]//a[normalize-space()="Other gear"] | //section[@aria-label="Other gear"]//*[@aria-hidden="true"])'));
        $this->assertSame('/accessories', $x->evaluate('string(//a[normalize-space()="Accessories"]/@href)'));
    }

    public function test_sport_collections_show_each_family_its_own_card_and_prioritize_uniforms(): void
    {
        $leaf = fn (string $label, string $path): array => ['label' => $label, 'url' => $path];
        $basketball = ['label' => 'Basketball Uniforms', 'url' => '/basketball', 'image_url' => '/media/basketball.jpg',
            'children' => array_map(fn ($n) => $leaf("Basketball option $n", "/basketball/$n"), range(1, 5))];
        $baseball = ['label' => 'Baseball Uniforms', 'url' => '/baseball', 'target' => '_blank', 'children' => [
            ['label' => 'Baseball Jerseys', 'url' => '/baseball/jerseys', 'image_url' => '/media/jerseys.jpg',
                'children' => [$leaf('Youth Jerseys', '/baseball/youth')]],
        ]];
        $uniforms = ['label' => 'Sports Uniforms', 'url' => '/uniforms', 'image_url' => '/media/uniforms.jpg', 'children' => [
            $baseball, $basketball, $leaf('Coaches Gear', '/coaches'),
        ]];
        $fanGear = ['label' => 'Fan & Event Gear', 'url' => '/fan-gear', 'icon_url' => '/media/fans.svg', 'children' => [
            ['label' => 'Event Giveaway Items', 'url' => '/giveaways', 'image_url' => '/media/giveaways.jpg',
                'children' => [$leaf('World Cup Event Accessories', '/giveaways/accessories')]],
        ]];
        $payload = ['label' => 'Shop by Sport', 'url' => '/categories#sports', 'children' => [
            $leaf('Standalone', '/standalone'), $fanGear, $uniforms, $leaf('Final collection', '/final'),
        ]];
        $x = $this->renderNav([$payload, ['label' => 'Other menu', 'url' => '/other', 'children' => [$uniforms]]]);
        $sport = '//div[contains(@class,"nph-menu__sport-sections")]';
        $cards = $sport.'//section[contains(@class,"nph-menu__group")]';
        $labels = [];
        foreach ($x->query($cards) as $card) {
            $labels[] = $card->getAttribute('aria-label');
        }
        $this->assertSame(['Baseball Uniforms', 'Basketball Uniforms', 'Coaches Gear', 'Event Giveaway Items', 'Standalone', 'Final collection'], $labels);
        $this->assertSame('/uniforms', $x->evaluate('string('.$sport.'//h2/a/@href)'));
        $this->assertSame('/fan-gear', $x->evaluate('string('.$sport.'//h2/a[normalize-space()="Fan & Event Gear"]/@href)'));
        $this->assertSame('/media/giveaways.jpg', $x->evaluate('string('.$cards.'[@aria-label="Event Giveaway Items"]//img/@src)'));
        $this->assertEquals(0, $x->evaluate('count('.$sport.'//h2//img | '.$sport.'//h2//svg | '.$sport.'//h2//*[contains(@class,"nph-category-media")])'));
        $this->assertEquals(1, $x->evaluate('count(//div[@aria-label="Other menu submenu"]//img[@src="/media/uniforms.jpg"])'));
        $this->assertSame('noopener noreferrer', $x->evaluate('string('.$cards.'[@aria-label="Baseball Uniforms"]//strong/a/@rel)'));
        $this->assertSame('/media/jerseys.jpg', $x->evaluate('string('.$cards.'[@aria-label="Baseball Uniforms"]//img/@src)'));
        $this->assertSame('/media/basketball.jpg', $x->evaluate('string('.$cards.'[@aria-label="Basketball Uniforms"]//img/@src)'));
        $this->assertEquals(1, $x->evaluate('count('.$cards.'[@aria-label="Basketball Uniforms"]//*[@data-card-image-loader]/img[@data-card-image])'));
        $this->assertEquals(0, $x->evaluate('count('.$cards.'[@aria-label="Coaches Gear"]//*[@data-card-image-loader])'));
        $this->assertEquals(5, $x->evaluate('count('.$cards.'[@aria-label="Basketball Uniforms"]/ul/li/a)'));
        $this->assertSame('/baseball/youth', $x->evaluate('string('.$cards.'[@aria-label="Baseball Uniforms"]//a[.="Youth Jerseys"]/@href)'));
        $this->assertEquals(0, $x->evaluate('count('.$cards.'[@aria-label="Coaches Gear"]//img | '.$cards.'//a[descendant::img])'));
        $this->assertEquals(0, $x->evaluate('count(//div[@aria-label="Other menu submenu"]//*[contains(@class,"nph-menu__sport-")])'));
    }

    public function test_mobile_families_have_the_same_art_and_keep_their_native_drilldown(): void
    {
        $items = collect([NavigationItem::fromArray(['label' => 'Shop by Sport', 'url' => '/categories#sports', 'children' => [
            ['label' => 'Fan & Event Gear', 'url' => '/fan-gear', 'children' => [['label' => 'Fan items', 'url' => '/fan-items']]],
            ['label' => 'Sports Uniforms', 'url' => '/uniforms', 'image_url' => '/media/uniforms.jpg', 'children' => [
                ['label' => 'Football', 'url' => '/football', 'image_url' => '/media/football.jpg', 'children' => [
                    ['label' => 'Kits', 'url' => '/kits'],
                ]],
                ['label' => 'Staff', 'url' => '/staff'],
            ]],
        ]])]);
        $html = view('storefront.partials.navigation-drawer-panels', ['nodes' => $items, 'path' => 'root', 'level' => 0])->render();
        $dom = new DOMDocument;
        $dom->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $x = new DOMXPath($dom);
        $this->assertSame('Sports Uniforms', $x->evaluate('string(//section[@id="np-drawer-root-0"]/button[@data-drawer-forward][1]/span[contains(@class,"nph-drawer__row-name")])'));
        $this->assertSame('Fan & Event Gear', $x->evaluate('string(//section[@id="np-drawer-root-0"]/button[@data-drawer-forward][2]/span[contains(@class,"nph-drawer__row-name")])'));
        $this->assertEquals(1, $x->evaluate('count(//section[@id=//button[span[.="Fan & Event Gear"]]/@aria-controls]//a[@href="/fan-items"])'));
        $this->assertEquals(0, $x->evaluate('count(//button[span[.="Sports Uniforms"]]//img | //button[span[.="Sports Uniforms"]]//*[contains(@class,"nph-category-media")])'));
        $this->assertEquals(1, $x->evaluate('count(//button[span[.="Football"]]//img[@src="/media/football.jpg"])'));
        $this->assertEquals(0, $x->evaluate('count(//a[span[.="Staff"]]//img)'));
        $this->assertEquals(1, $x->evaluate('count(//section[@id=//button[span[.="Football"]]/@aria-controls]//a[@href="/kits"])'));
    }

    public function test_uses_only_configured_destinations_for_custom_links_and_quote_control(): void
    {
        $x = $this->renderNav([
            ['label' => 'Team fitting', 'url' => '/fitting', 'target' => '_blank'],
            ['label' => 'Label only', 'children' => []],
        ]);
        $this->assertSame('noopener noreferrer', $x->evaluate('string(//a[text()="Team fitting"]/@rel)'));
        $this->assertEquals(0, $x->evaluate('count(//a[@href="#"])'));
        $this->assertEquals(0, $x->evaluate('count(//details | //a[@data-header-analytics-label="request_quote"])'));
    }
}
