<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class SitemapXmlResponseTest extends TestCase
{
    use RefreshDatabase;

    public function test_sitemap_returns_valid_xml_with_its_declaration_first(): void
    {
        $response = $this->get(route('sitemap'))->assertOk();
        $this->assertStringContainsString('xml', (string) $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('<?xml version="1.0" encoding="UTF-8"?>', $response->getContent());

        $xml = simplexml_load_string($response->getContent());
        $this->assertNotFalse($xml);
        $this->assertSame('urlset', $xml->getName());
    }
}
