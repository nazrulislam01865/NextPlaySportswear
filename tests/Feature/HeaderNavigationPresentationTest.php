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

    public function test_real_links_and_deep_descendants_survive_without_a_desktop_quote_cta(): void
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
            ['label' => 'Bulk Quote', 'link_type' => 'route', 'route_name' => 'quote.request'],
        ]);
        $this->assertEquals(1, $x->evaluate('count(//details[summary/@aria-controls = div/@id])'));
        $this->assertEquals(1, $x->evaluate('count(//a[text()="Home"])'));
        $this->assertSame(route('categories.show', 'kit-reversible'), $x->evaluate('string(//a[text()="Reversible kit"]/@href)'));
        // Even when the quote flow exists, the desktop bar and its menus must not promote it.
        $this->assertEquals(0, $x->evaluate('count(//a[@href="'.route('quote.request').'"])'));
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
