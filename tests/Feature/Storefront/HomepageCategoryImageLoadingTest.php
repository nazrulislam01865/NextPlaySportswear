<?php

namespace Tests\Feature\Storefront;

use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

final class HomepageCategoryImageLoadingTest extends TestCase
{
    use RefreshDatabase;

    private function document(string $html): DOMXPath
    {
        $dom = new DOMDocument();
        @$dom->loadHTML($html);
        return new DOMXPath($dom);
    }

    public function test_homepage_below_fold_photos_keep_their_dimensions_native_loading_and_loader(): void
    {
        $this->withoutVite();
        $x = $this->document($this->get(route('home'))->assertOk()->getContent());
        foreach (['campaign', 'process', 'teams', 'why'] as $id) {
            $selector = "//*[@id='$id']//img";
            $total = $x->query($selector)->length;
            $this->assertGreaterThan(0, $total, $id);
            $this->assertSame($total, $x->query($selector."[@width and @height and @src and @loading='lazy' and @decoding='async' and @data-card-image and parent::*[@data-card-image-loader]]")->length, $id);
        }
    }

    public function test_sale_banner_only_marks_its_photo_not_its_text_or_link_for_loading(): void
    {
        $x = $this->document(Blade::render('<x-storefront.sale-banner :banner="$banner" />', ['banner' => [
            'desktop_image_url' => '/images/desktop.jpg', 'mobile_image_url' => '/images/mobile.jpg',
            'alt_text' => 'Campaign art', 'heading' => 'Teamwear', 'cta_label' => 'Explore', 'destination_link' => '/products',
        ]]));
        $this->assertSame('/images/mobile.jpg', $x->evaluate('string(//*[@data-feature-image-loader]/picture/source/@srcset)'));
        $this->assertSame('/images/desktop.jpg', $x->evaluate('string(//*[@data-feature-image-loader]/picture//img[@data-feature-image and @loading="lazy"]/@src)'));
        $this->assertSame('Teamwear', $x->evaluate('string(//a[@href="/products"]//strong[not(ancestor::*[@data-feature-image-loader])])'));
        $this->assertSame(1, $x->query('//*[@data-feature-image-loader]/*[@aria-hidden="true"]')->length);
    }
}
