<?php

namespace Tests\Feature\Storefront;

use App\Models\Category;
use App\Services\Catalog\NavigationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HeaderNavigationScaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_visible_database_children_and_their_owners_survive_large_dynamic_menus_and_reparenting(): void
    {
        // No configured menu and no fixed prototype labels. This entry point
        // expands its default category slot solely from current database rows.
        $expected = [];
        $create = function (string $slug, ?Category $parent = null, bool $visible = true) use (&$expected): Category {
            $category = Category::create([
                'slug' => $slug, 'name' => $slug, 'parent_id' => $parent?->id, 'description' => '',
                'image_url' => '', 'image_alt' => '', 'status' => $visible ? 'active' : 'draft',
                'is_active' => true, 'is_visible_in_menu' => true, 'is_visible_in_catalog' => true,
            ]);
            if ($visible && (! $parent || array_key_exists($parent->slug, $expected))) {
                $expected[$slug] = $parent?->slug;
            }

            return $category;
        };
        $roots = [];
        for ($i = 1; $i <= 7; $i++) {
            $roots[] = $create("qa-tree-r-$i");
        }
        $groups = [];
        for ($i = 1; $i <= 6; $i++) {
            $groups[] = $create("qa-tree-group-$i", $roots[0]);
        }
        $leaf = null;
        for ($i = 1; $i <= 16; $i++) {
            $leaf = $create("qa-tree-item-$i", $groups[5]);
        }
        $depth3 = $create('qa-tree-detail', $leaf);
        $last = $create('qa-tree-final', $depth3);
        $this->assertCount(31, $expected);
        $draft = $create('qa-tree-draft', $roots[0], false);
        $create('qa-tree-invisible-child', $draft);

        $service = app(NavigationService::class);
        $collect = function () use ($service): array {
            $owners = [];
            $visit = function ($nodes, ?string $owner = null) use (&$visit, &$owners): void {
                foreach ($nodes as $node) {
                    if ($node->link_type !== 'category') {
                        continue;
                    }
                    $this->assertArrayNotHasKey($node->category, $owners, 'Duplicate category across parents.');
                    $owners[$node->category] = $owner;
                    $this->assertSame(route('categories.show', $node->category), $node->resolvedUrl());
                    $visit($node->childrenRecursive, $node->category);
                }
            };
            $visit($service->storefrontMenus()['header_navigation']);
            ksort($owners);

            return $owners;
        };
        ksort($expected);
        $this->assertSame($expected, $collect());

        // This tests the actual rendering entry, rather than only the projection.
        $page = $this->get(route('cart.index'))->assertOk();
        foreach (array_keys($expected) as $slug) {
            $page->assertSee(route('categories.show', $slug), false);
        }
        $page->assertDontSee('qa-tree-draft')->assertDontSee('qa-tree-invisible-child');

        $leaf->update(['parent_id' => $groups[0]->id, 'menu_label' => 'Moved item']);
        $service->flushCache();
        $expected[$leaf->slug] = $groups[0]->slug;
        $this->assertSame($expected, $collect());
        $this->get(route('cart.index'))->assertOk()->assertSee('Moved item')->assertSee(route('categories.show', $last->slug), false);
    }
}
