<?php

namespace App\Support;

use App\Models\HomepageSection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

final class HomepageSectionRegistry
{
    private const RETIRED_KEYS = [
        'customization_options',
        'support',
        'final_cta',
        'popular_categories',
        'use_cases',
        'design_jersey',
        'bulk_order',
    ];

    /** Active homepage editors, in the prototype's fixed body order. */
    public const STUDIO_SLOTS = [
        'slider' => 0, 'hero' => 0, 'shop_by_sport' => 1, 'categories' => 2,
        'product_gallery' => 3, 'featured_products' => 3, 'latest_products' => 3, 'best_selling_products' => 3,
        'season_campaign' => 4, 'process' => 5, 'team_identity' => 6, 'best_selling_gear' => 7,
        'brand_value' => 8, 'faq' => 9, 'newsletter' => 10,
    ];

    public const CATEGORY_EXPLORER_SPORTS = 'category_explorer_sports';

    public const DISCOVERY_LIMITS = ['shop_by_sport' => null, 'categories' => 9, 'best_selling_gear' => 5, self::CATEGORY_EXPLORER_SPORTS => null];

    public const PROMO_SLOTS = ['drinkware', 'bags', 'compression'];

    /** Text fields stored in the section's existing JSON settings. */
    public static function copyFields(string $key): array
    {
        return match ($key) {
            'product_gallery' => ['more_label' => 'Show more button label'],
            'team_identity', 'season_campaign' => ['eyebrow' => 'Small heading'],
            'process' => ['approval_title' => 'Artwork approval heading', 'approval_text' => 'Artwork approval message'],
            'newsletter' => ['email_placeholder' => 'Email field placeholder', 'submit_label' => 'Subscribe button label'],
            default => [],
        };
    }

    /** @return array<int, string> */
    public static function retiredKeys(): array
    {
        return self::RETIRED_KEYS;
    }

    public static function isRetired(string $key): bool
    {
        return in_array($key, self::RETIRED_KEYS, true);
    }

    /** @return array<string, array<string, mixed>> */
    public static function definitions(): array
    {
        $sections = [
            [
                'key' => 'slider',
                'name' => 'Homepage Slider',
                'component' => 'slider',
                'sort_order' => 10,
                'description' => 'Controls whether the top homepage slider is shown and where it appears. Slider images and text are managed from the slider items page.',
                'fields' => ['publishing'],
            ],
            [
                'key' => 'hero',
                'name' => 'Hero Banner',
                'component' => 'hero',
                'sort_order' => 20,
                'title' => 'Custom Sportswear for Teams, Schools, Events, and Fans',
                'description' => 'Design your own jerseys, uniforms, hoodies, caps, bags, and sports gear. Order online for regular items or request a custom quote for team and bulk orders.',
                'primary_label' => 'Start Your Order',
                'primary_url' => '#jersey',
                'secondary_label' => 'Request Bulk Quote',
                'secondary_url' => '#bulk',
                'image_path' => null,
                'image_url' => '/storage/storefront/home/hero.webp',
                'image_alt' => 'Custom jerseys, caps, hoodies, and sports bag arranged for a team order',
                'mobile_image_path' => null,
                'mobile_image_url' => null,
                'mobile_image_alt' => 'Custom sportswear mobile hero banner',
                'hero_slides' => [
                    [
                        'id' => 'real-team-gear',
                        'image_url' => '/images/storefront/home/hero-slide-real-team-gear.webp',
                        'image_alt' => 'Custom team jerseys displayed in navy, white, and red colors',
                    ],
                    [
                        'id' => 'uniform-detail',
                        'image_url' => '/images/storefront/home/hero-slide-uniform-detail.webp',
                        'image_alt' => 'Custom jersey product images showing personalization options',
                    ],
                    [
                        'id' => 'product-lineup',
                        'image_url' => '/images/storefront/home/hero-slide-product-lineup.webp',
                        'image_alt' => 'Custom sportswear product lineup with jerseys and team apparel',
                    ],
                ],
                'items' => [
                    ['title' => 'Custom names, numbers, logos, and colors'],
                    ['title' => 'Team uniforms for football, baseball, basketball, soccer, and more'],
                    ['title' => 'Bulk pricing available for schools, clubs, leagues, and businesses'],
                    ['title' => 'Design support before production'],
                ],
                'settings' => [
                    'trustline' => 'Serving teams, clubs, businesses, and event organizers across the USA.',
                    'badge_design_support' => 'Custom Design Support',
                    'badge_bulk_pricing' => 'Bulk Pricing Available',
                    'badge_shipping' => 'USA Shipping',
                    'stat_value' => '500+ Teams',
                    'stat_subtitle' => 'Trusted across the USA',
                ],
                'fields' => ['text', 'buttons', 'hero_slides', 'items', 'settings'],
                'item_label' => 'Checklist Lines',
                'item_fields' => ['title'],
            ],
            [
                'key' => 'categories',
                'name' => 'Featured Categories',
                'component' => 'categories',
                'sort_order' => 30,
                'title' => 'What Are You Looking For?',
                'description' => 'Start with admin-selected categories, subcategories, or sub-subcategories and find the right product faster.',
                'fields' => ['text', 'items'],
                'item_label' => 'Homepage Categories',
                'item_fields' => ['category_id'],
            ],
            [
                'key' => 'buyer_paths',
                'name' => 'Buyer Paths',
                'component' => 'buyer_paths',
                'sort_order' => 40,
                'title' => 'Shop by Who You’re Ordering For',
                'description' => 'Choose the path that fits your order.',
                'items' => [
                    ['icon' => '♜', 'title' => 'Teams & Leagues', 'description' => 'Uniforms and gear for full teams, clubs, and local leagues.', 'url' => '/bulk-quote', 'label' => 'Start Your Order'],
                    ['icon' => '★', 'title' => 'Schools & Colleges', 'description' => 'Custom jerseys, PE uniforms, event apparel, and spirit wear.', 'url' => '/bulk-quote', 'label' => 'Start Your Order'],
                    ['icon' => '▣', 'title' => 'Businesses & Events', 'description' => 'Branded apparel, caps, bags, and giveaway items.', 'url' => '/bulk-quote', 'label' => 'Request Bulk Quote'],
                    ['icon' => '✓', 'title' => 'Individual Buyers', 'description' => 'Shop selected products online and customize where available.', 'url' => '/products', 'label' => 'Shop Now'],
                ],
                'fields' => ['text', 'items'],
                'item_label' => 'Buyer Cards',
                'item_fields' => ['icon', 'title', 'description', 'url', 'label'],
            ],
            [
                'key' => 'process',
                'name' => 'Ordering Process',
                'component' => 'process',
                'sort_order' => 80,
                'title' => 'Simple Ordering Process',
                'description' => 'A clear process from product selection to delivery.',
                'primary_label' => 'Start Your Order',
                'primary_url' => '#products',
                'items' => [
                    ['title' => 'Choose your kit', 'description' => 'Find the right style for your team.', 'image_url' => '/images/ordering-process/step-01.webp', 'image_alt' => 'NextPlay navy custom jerseys on display'],
                    ['title' => 'Make it yours', 'description' => 'Add colours, logos, names and numbers.', 'image_url' => '/images/ordering-process/step-02.webp', 'image_alt' => 'Customize a NextPlay jersey on a laptop'],
                    ['title' => 'Approve your artwork', 'description' => 'Review your design before production.', 'image_url' => '/images/ordering-process/step-03.webp', 'image_alt' => 'Front and back jersey artwork ready for approval'],
                    ['title' => 'We make your kit', 'description' => 'Your approved design goes into production.', 'image_url' => '/images/ordering-process/step-04.webp', 'image_alt' => 'NextPlay jersey being stitched in production'],
                    ['title' => 'Delivered to you', 'description' => 'Packed with care and sent to your door.', 'image_url' => '/images/ordering-process/step-05.webp', 'image_alt' => 'Folded NextPlay jersey packed for delivery'],
                ],
                'fields' => ['text', 'buttons', 'items', 'item_images'],
                'item_label' => 'Process Steps',
                'item_fields' => ['title', 'description'],
            ],
            [
                'key' => 'featured_products',
                'name' => 'Featured Products',
                'component' => 'featured_products',
                'sort_order' => 90,
                'title' => 'Featured Products',
                'description' => 'Products marked as featured by the admin appear here automatically.',
                'fields' => ['text'],
            ],
            [
                'key' => 'latest_products',
                'name' => 'Latest Products',
                'component' => 'latest_products',
                'sort_order' => 95,
                'title' => 'Latest',
                'description' => 'The latest created or updated active products appear here automatically.',
                'fields' => ['text'],
            ],
            [
                'key' => 'best_selling_products',
                'name' => 'Best Selling Products',
                'component' => 'best_selling_products',
                'sort_order' => 98,
                'title' => 'Best Selling',
                'description' => 'Products are ranked automatically from paid order quantities. New products are used as a fallback until sales are recorded.',
                'fields' => ['text'],
            ],
            [
                'key' => 'best_selling_gear',
                'name' => 'Best-Selling Gear',
                'component' => 'best_selling_gear',
                'sort_order' => 100,
                'title' => 'BEST-SELLING TEAM GEAR',
                'description' => 'Built for teams. Designed to perform.',
                'settings' => [
                    'background_color' => '',
                ],
                'fields' => ['text', 'items', 'settings'],
                'item_label' => 'Best-Selling Gear Categories',
                'item_fields' => ['category_id', 'title', 'description', 'image_url', 'image_alt', 'url', 'label'],
            ],
            [
                'key' => 'shop_by_sport',
                'name' => 'Shop by Sport',
                'component' => 'shop_by_sport',
                'sort_order' => 15,
                'title' => 'Shop by Sport',
                'description' => 'Browse uniforms, apparel and gear by sport.',
                'fields' => ['text', 'items'],
                'item_label' => 'Sport Categories',
                'item_fields' => ['category_id'],
            ],
            [
                'key' => 'why_choose',
                'name' => 'Why Choose Us',
                'component' => 'why_choose',
                'sort_order' => 130,
                'title' => 'Why Teams Choose NextPlay Sportswear',
                'description' => 'Practical support, clear ordering, and sportswear made around your needs.',
                'items' => [
                    ['icon' => '✓', 'title' => 'Custom Orders Made Clear', 'description' => 'We help you understand what is needed before production starts.'],
                    ['icon' => '✓', 'title' => 'Support for Teams and Bulk Buyers', 'description' => 'Good for clubs, schools, businesses, leagues, and events.'],
                    ['icon' => '✓', 'title' => 'Design Review Before Production', 'description' => 'Your artwork or mockup can be checked before the order moves forward.'],
                    ['icon' => '✓', 'title' => 'Wide Product Range', 'description' => 'Jerseys, uniforms, hoodies, caps, bags, and promotional products in one place.'],
                    ['icon' => '✓', 'title' => 'Online and Bulk Ordering Options', 'description' => 'Order regular products online or contact us for team and bulk pricing.'],
                    ['icon' => '✓', 'title' => 'USA-Focused Shopping Experience', 'description' => 'Clear product pages, size details, order notes, and quote support.'],
                ],
                'fields' => ['text', 'items'],
                'item_label' => 'Reason Cards',
                'item_fields' => ['icon', 'title', 'description'],
            ],
            [
                'key' => 'testimonials',
                'name' => 'Testimonials',
                'component' => 'testimonials',
                'sort_order' => 160,
                'title' => 'What Teams and Customers Say',
                'description' => 'See how clubs, schools, businesses, and event teams use NextPlay for custom sportswear, team uniforms, event kits, and bulk orders.',
                'primary_label' => 'Read all testimonials',
                'primary_url' => '/testimonials',
                'secondary_label' => 'Share your experience',
                'secondary_url' => '/contact-us?topic=testimonial',
                'items' => [
                    ['icon' => 'JM', 'title' => 'Jason Miller', 'subtitle' => 'River Valley Baseball Club · Ohio, USA', 'description' => 'The jerseys came out clean and the ordering process was simple. We shared our team logo and size list, and the team helped us prepare the final order.', 'label' => 'Jerseys'],
                    ['icon' => 'EC', 'title' => 'Emily Carter', 'subtitle' => 'Community Run Event · Texas, USA', 'description' => 'We needed shirts and bags for a weekend event. The quote was clear, and they asked the right questions before moving ahead.', 'label' => 'Event kits'],
                    ['icon' => 'MR', 'title' => 'Marcus Reed', 'subtitle' => 'Northside High Boosters · Georgia, USA', 'description' => 'Good option for our school spirit wear. The hoodie colors matched what we requested, and the design proof helped a lot.', 'label' => 'Artwork'],
                    ['icon' => 'OG', 'title' => 'Olivia Grant', 'subtitle' => 'Grant Family Dental · Arizona, USA', 'description' => 'Ordering caps for our business team was easy. We had a few logo questions, and they helped us clean that up before production.', 'label' => 'Caps'],
                    ['icon' => 'DR', 'title' => 'Daniel Ruiz', 'subtitle' => 'South Bay FC · California, USA', 'description' => 'The soccer kits looked sharp. Not overcomplicated. We sent names, numbers, and sizes, then reviewed the mockup.', 'label' => 'Football kits'],
                    ['icon' => 'LB', 'title' => 'Lauren Brooks', 'subtitle' => 'Lakeview Youth League · Florida, USA', 'description' => 'We used them for a league order. The bulk quote made more sense than ordering every piece one by one.', 'label' => 'Bulk order'],
                ],
                'settings' => [
                    'show_statistics' => true,
                    'show_default_product_ratings' => (bool) config('storefront.product_cards.show_default_rating', true),
                ],
                'fields' => ['text', 'buttons', 'items', 'settings'],
                'item_label' => 'Testimonials',
                'item_fields' => ['icon', 'title', 'subtitle', 'description', 'label'],
            ],
            [
                'key' => 'faq',
                'name' => 'FAQ',
                'component' => 'faq',
                'sort_order' => 170,
                'title' => 'Common Questions',
                'items' => [
                    ['title' => 'Can I order one custom jersey?', 'description' => 'Yes, selected products can be ordered directly online. Some custom products may have a minimum order quantity.'],
                    ['title' => 'Do you offer bulk pricing?', 'description' => 'Yes. For larger orders, especially 500+ or 1,000+ pieces, please contact us for a custom quotation.'],
                    ['title' => 'Can I add player names and numbers?', 'description' => 'Yes. For jerseys and team uniforms, you can usually add names, numbers, logos, and team colors.'],
                    ['title' => 'Do you help with artwork or mockups?', 'description' => 'Yes. You can send your logo or design idea. A proof or mockup may be reviewed before production.'],
                    ['title' => 'How long does production take?', 'description' => 'Production time depends on the product, customization method, quantity, and order season. The timeline should be confirmed before production.'],
                    ['title' => 'Do you ship across the USA?', 'description' => 'Yes, shipping options should be shown or confirmed based on the order and delivery location.'],
                ],
                'settings' => [
                    'show_quick_help' => true,
                    'quick_help_title' => 'Quick Help',
                    'quick_help_description' => 'Find what you need.',
                    'quick_help_cards' => [
                        ['title' => 'Size Guide', 'description' => 'Find your fit', 'url' => '/size-guide', 'icon' => 'ruler', 'enabled' => true],
                        ['title' => 'Artwork Guidelines', 'description' => 'Prepare your design', 'url' => '/artwork-guidelines', 'icon' => 'artwork', 'enabled' => true],
                        ['title' => 'Track Your Order', 'description' => 'Check your order status', 'url' => '/track-order', 'icon' => 'package', 'enabled' => true],
                        ['title' => 'Contact Us', 'description' => "We're here to help", 'url' => '/contact-us', 'icon' => 'chat', 'enabled' => true],
                        ['title' => 'Shipping & Delivery', 'description' => 'Delivery information', 'url' => '/shipping-delivery', 'icon' => 'truck', 'enabled' => true],
                    ],
                ],
                'fields' => ['text', 'items', 'settings'],
                'item_label' => 'Questions',
                'item_fields' => ['title', 'description'],
            ],
        ];

        $sections[] = [
            'key'=>'season_campaign', 'name'=>'Season Campaign', 'component'=>'season_campaign', 'sort_order'=>74,
            'title'=>'A new season. A new look.', 'description'=>'Personalized football kits, basketball uniforms and more.',
            'primary_label'=>'Explore Collection', 'primary_url'=>'#sports', 'fields'=>['text','buttons','image'],
        ];
        $sections[] = [
            'key'=>'team_identity', 'name'=>'Built for Teams', 'component'=>'team_identity', 'sort_order'=>85,
            'title'=>'ONE TEAM. ONE IDENTITY.', 'description'=>'Custom gear for sports teams, schools, clubs, leagues and businesses. Get a quotation for larger orders.',
            'primary_label'=>'Request a Bulk Quote', 'primary_url'=>'/bulk-quote', 'fields'=>['text','buttons','image','items'],
            'item_label'=>'Team audiences', 'item_fields'=>['title'],
            'items'=>array_map(fn ($title)=>['title'=>$title], ['Sports Teams','Schools & Colleges','Clubs & Leagues','Businesses & Events']),
        ];
        $sections[] = [
            'key'=>'brand_value','name'=>'More Than Just Sportswear','component'=>'brand_value','sort_order'=>125,
            'title'=>'More than just sportswear.', 'primary_label'=>'See how it works','primary_url'=>'#process',
            'fields'=>['text','buttons','image','items'], 'item_label'=>'Value points', 'item_fields'=>['title','description'],
            'items'=>[
                ['title'=>'Made for your identity','description'=>'Custom names, numbers, logos and team colours.'],
                ['title'=>'Confidence before production','description'=>'Review your artwork before it goes into production.'],
                ['title'=>'Gear for the whole team','description'=>'Uniforms, performance apparel, headwear, accessories and more.'],
            ],
        ];

        $sections[] = [
            'key' => 'product_gallery', 'name' => 'Your Next Gear', 'component' => 'product_gallery', 'sort_order' => 87,
            'title' => 'Your next gear.', 'description' => 'Explore our custom products.',
            'primary_label' => 'View all products', 'primary_url' => '/products',
            'settings' => ['more_label' => 'Show more products'], 'fields' => ['text', 'primary_button', 'settings'],
        ];
        $sections[] = [
            'key' => 'newsletter', 'name' => 'Stay in the Game', 'component' => 'newsletter', 'sort_order' => 180,
            'title' => 'Stay in the game.', 'description' => 'Get team offers and kit ideas. Useful updates only.',
            'settings' => ['email_placeholder' => 'Your email address', 'submit_label' => 'Subscribe'],
            'fields' => ['text', 'settings'],
        ];
        // Reuse the existing editorial table and picker, not a homepage body slot.
        $sections[] = [
            'key' => self::CATEGORY_EXPLORER_SPORTS, 'name' => 'Browse Categories — Shop by Sport',
            'sort_order' => 0, 'fields' => ['items', 'settings'], 'item_label' => 'Sport categories',
            'item_fields' => ['category_id'], 'items' => [], 'settings' => ['selection_mode' => 'automatic'],
        ];

        $byKey = array_column($sections, null, 'key');
        foreach (['shop_by_sport' => ['Find Your Game', 'All Sports', '/categories#sports'],
                  'categories' => ['Shop by Category', 'All Products', '/products']] as $key => [$name, $label, $url]) {
            $byKey[$key]['name'] = $name;
            $byKey[$key]['fields'] = ['text', 'items', 'primary_button', 'settings'];
            $byKey[$key]['primary_label'] = $label;
            $byKey[$key]['primary_url'] = $url;
        }
        foreach (['featured_products' => 'Featured', 'latest_products' => 'New Arrivals', 'best_selling_products' => 'Best Sellers & Picks'] as $key => $label) {
            $byKey[$key]['name'] = 'Your Next Gear · '.$label;
            $byKey[$key]['fields'] = ['tab_title'];
        }
        $byKey['best_selling_gear']['name'] = 'Complete Your Kit';
        $byKey['faq']['name'] = 'Good to Know & Quick Help';
        $byKey['process']['name'] = 'From Design to Game Day';
        $byKey['process']['secondary_label'] = 'How to order';
        $byKey['process']['secondary_url'] = '/how-to-order';
        $byKey['process']['fields'][] = 'settings';
        $byKey['process']['settings'] = [
            'approval_title' => 'Your approval comes first.',
            'approval_text' => 'Review your artwork before production begins.',
        ];
        $byKey['season_campaign']['fields'] = ['text', 'primary_button', 'image', 'promo_slots', 'settings'];
        $byKey['season_campaign']['item_fields'] = ['category_id', 'title', 'description', 'label', 'url', 'image_url', 'image_alt'];
        $byKey['season_campaign']['settings'] = ['eyebrow' => 'Get game ready'];
        $byKey['season_campaign']['items'] = [
            ['id' => 'drinkware', 'title' => 'Your Drink. Your Style.', 'description' => 'Personalised bottles and drinkware for every occasion.', 'label' => 'Shop Drinkware'],
            ['id' => 'bags', 'title' => 'Pack Light. Go Further.', 'description' => 'Custom drawstring bags for sports, school and events.', 'label' => 'Shop Bags'],
            ['id' => 'compression', 'title' => 'Support Every Move.', 'description' => 'Performance compression wear for training and competition.', 'label' => 'Shop Compression'],
        ];
        $byKey['team_identity']['fields'] = ['text', 'primary_button', 'image', 'items', 'settings'];
        $byKey['team_identity']['settings'] = ['eyebrow' => 'BUILT FOR TEAMS'];
        $byKey['brand_value']['fields'] = ['text', 'primary_button', 'image', 'items'];

        return $byKey;
    }

    /** @return array<int, array<string, mixed>> */
    public static function orderedDefinitions(): array
    {
        return collect(self::definitions())
            ->reject(fn (array $definition) => $definition['key'] === self::CATEGORY_EXPLORER_SPORTS)
            ->sortBy(fn (array $section): int => (int) ($section['sort_order'] ?? 0))
            ->values()
            ->all();
    }

    /** Only controls that affect the current homepage. Legacy records remain intact. */
    public static function homepageEditors(): array
    {
        $definitions = self::definitions();
        return array_map(fn (string $key): array => $definitions[$key], array_keys(self::STUDIO_SLOTS));
    }

    public static function definition(string $key): ?array
    {
        return self::definitions()[$key] ?? null;
    }

    public static function ensureRows(?int $userId = null): void
    {
        if (! Schema::hasTable('homepage_sections')) {
            return;
        }

        // Visiting an editor must never delete archived merchant content.
        $wanted = [...array_keys(self::STUDIO_SLOTS), 'testimonials'];
        $existing = HomepageSection::query()->whereIn('key', $wanted)->pluck('key')->flip()->all();
        foreach (self::orderedDefinitions() as $definition) {
            if (isset($existing[$definition['key']]) || !in_array($definition['key'], $wanted, true)) {
                continue;
            }
            HomepageSection::query()->firstOrCreate(
                ['key' => $definition['key']],
                self::payloadForStorage($definition, $userId)
            );
        }
    }

    /** @return array<string, mixed> */
    public static function payloadForStorage(array $definition, ?int $userId = null): array
    {
        return [
            'name' => (string) $definition['name'],
            'title' => self::nullableString($definition['title'] ?? null),
            'description' => self::nullableString($definition['description'] ?? null),
            'primary_label' => self::nullableString($definition['primary_label'] ?? null),
            'primary_url' => self::nullableString($definition['primary_url'] ?? null),
            'secondary_label' => self::nullableString($definition['secondary_label'] ?? null),
            'secondary_url' => self::nullableString($definition['secondary_url'] ?? null),
            'image_path' => self::nullableString($definition['image_path'] ?? null),
            'image_url' => self::nullableString($definition['image_url'] ?? null),
            'image_alt' => self::nullableString($definition['image_alt'] ?? null),
            'mobile_image_path' => self::nullableString($definition['mobile_image_path'] ?? null),
            'mobile_image_url' => self::nullableString($definition['mobile_image_url'] ?? null),
            'mobile_image_alt' => self::nullableString($definition['mobile_image_alt'] ?? null),
            'hero_slides' => $definition['hero_slides'] ?? null,
            'items' => $definition['items'] ?? null,
            'settings' => $definition['settings'] ?? null,
            'is_active' => true,
            'sort_order' => (int) ($definition['sort_order'] ?? 0),
            'created_by' => $userId,
            'updated_by' => $userId,
        ];
    }

    /** @return array<string, mixed> */
    public static function mergeForView(string $key, ?HomepageSection $section = null): array
    {
        $definition = self::definition($key) ?? [];
        $values = $section ? $section->toArray() : [];
        $merged = array_merge($definition, array_filter($values, static fn ($value): bool => $value !== null));
        // Null media values are deliberate admin removals, not missing defaults.
        foreach (['image_path', 'image_url', 'mobile_image_path', 'mobile_image_url'] as $mediaKey) {
            if (array_key_exists($mediaKey, $values)) {
                $merged[$mediaKey] = $values[$mediaKey];
            }
        }
        unset($merged['eyebrow']);

        // Not every homepage section needs headings, buttons, or media. Keep a
        // predictable view payload so overview/edit screens can safely render
        // publishing-only sections without undefined array-key exceptions.
        foreach ([
            'title',
            'description',
            'primary_label',
            'primary_url',
            'secondary_label',
            'secondary_url',
            'image_path',
            'image_url',
            'image_alt',
            'mobile_image_path',
            'mobile_image_url',
            'mobile_image_alt',
        ] as $nullableKey) {
            $merged[$nullableKey] = $merged[$nullableKey] ?? null;
        }

        $explicit = array_flip($values['settings']['_studio_explicit'] ?? []);
        foreach (['title','description','primary_label','primary_url','secondary_label','secondary_url'] as $field) {
            if (isset($explicit[$field]) && array_key_exists($field, $values)) $merged[$field] = $values[$field] ?? '';
        }
        if ($key === 'categories' && !isset($explicit['description']) && ($merged['description'] ?? null) === 'Start with an admin-managed category and find the right product faster.') {
            $merged['description'] = 'From team uniforms to the finishing touches.';
        }
        foreach (self::studioCopy()[$key] ?? [] as $field => [$previous, $current]) {
            if (!isset($explicit[$field]) && ($merged[$field] ?? null) === $previous) $merged[$field] = $current;
        }

        $merged['key'] = $key;
        $merged['name'] = (string) ($merged['name'] ?? Str::of($key)->replace('_', ' ')->title());
        if (isset(self::STUDIO_SLOTS[$key])) $merged['name'] = $definition['name'];
        $merged['component'] = (string) ($definition['component'] ?? $key);
        $merged['fields'] = $definition['fields'] ?? ['text'];
        $merged['item_fields'] = $definition['item_fields'] ?? ['title', 'description'];
        $merged['item_label'] = $definition['item_label'] ?? 'Items';
        $merged['items'] = is_array($merged['items'] ?? null) ? array_values($merged['items']) : [];
        if ($key === 'season_campaign') {
            $stored = $merged['items'];
            $indexed = collect($stored)->filter(fn ($row) => is_array($row))->keyBy('id');
            $merged['items'] = array_map(function (array $default, int $index) use ($stored, $indexed): array {
                $legacy = $stored[$index] ?? [];
                $row = $indexed->get($default['id'], is_array($legacy) && empty($legacy['id']) ? $legacy : []);
                return array_replace($default, array_filter($row, static fn ($v) => $v !== null && $v !== ''), ['id' => $default['id']]);
            }, $definition['items'], array_keys($definition['items']));
        }
        if (in_array('item_images', $merged['fields'], true)) {
            $merged['items'] = collect($merged['items'])
                ->map(function ($item, int $index) use ($key): array {
                    $item = is_array($item) ? $item : [];
                    $item['id'] = self::nullableString($item['id'] ?? null) ?: $key.'-item-'.($index + 1);

                    $imagePath = self::nullableString($item['image_path'] ?? null);
                    $imageUrl = self::nullableString($item['image_url'] ?? null);
                    $item['image'] = PublicMedia::url($imagePath, $imageUrl, null);
                    $item['image_alt'] = self::nullableString($item['image_alt'] ?? null);

                    return $item;
                })
                ->values()
                ->all();
        }
        $defaultSettings = is_array($definition['settings'] ?? null) ? $definition['settings'] : [];
        $storedSettings = is_array($values['settings'] ?? null) ? $values['settings'] : [];
        $merged['settings'] = array_replace($defaultSettings, $storedSettings);
        if (array_key_exists($key, self::DISCOVERY_LIMITS) && !isset($storedSettings['selection_mode'])) {
            $merged['settings']['selection_mode'] = collect($merged['items'])->contains(fn ($item) => !empty($item['category_id'])) ? 'manual' : 'automatic';
        }
        if ($key === 'faq') {
            // Preserve visibility, URLs, icons and overrides of all existing cards.
            $cards = array_values($merged['settings']['quick_help_cards'] ?? []);
            if (count($cards) === 4 && ! collect($cards)->contains(fn ($row) => ($row['url'] ?? null) === '/shipping-delivery')) {
                $cards[] = $defaultSettings['quick_help_cards'][4];
            }
            foreach ($cards as &$card) {
                if (isset($explicit['quick_help_cards'])) continue;
                if (($card['title'] ?? null) === 'Track Your Order' && ($card['url'] ?? '') === '/track-order') {
                    $card['title'] = 'Track Order';
                    if (($card['description'] ?? '') === 'Check your order status') $card['description'] = 'Check order status';
                }
                if (($card['url'] ?? '') === '/contact-us' && ($card['description'] ?? '') === "We're here to help") $card['description'] = 'We are here to help';
            }
            unset($card);
            $merged['settings']['quick_help_cards'] = $cards;
            if (!isset($explicit['quick_help_title']) && ($merged['settings']['quick_help_title'] ?? null) === 'Quick Help') $merged['settings']['quick_help_title'] = 'Quick help.';
            if (!isset($explicit['quick_help_description']) && ($merged['settings']['quick_help_description'] ?? null) === 'Find what you need.') $merged['settings']['quick_help_description'] = '';
        }
        $merged['is_active'] = (bool) ($merged['is_active'] ?? true);
        $merged['sort_order'] = (int) ($merged['sort_order'] ?? ($definition['sort_order'] ?? 0));
        $merged['image'] = PublicMedia::url($merged['image_path'] ?? null, $merged['image_url'] ?? null, null);
        $merged['mobile_image'] = PublicMedia::url($merged['mobile_image_path'] ?? null, $merged['mobile_image_url'] ?? null, null);
        $merged['mobile_image_alt'] = self::nullableString($merged['mobile_image_alt'] ?? null) ?: ($merged['image_alt'] ?? null);
        $merged['hero_slides'] = collect(is_array($merged['hero_slides'] ?? null) ? $merged['hero_slides'] : [])
            ->map(function ($slide, int $index): ?array {
                if (! is_array($slide)) {
                    return null;
                }

                $imagePath = self::nullableString($slide['image_path'] ?? null);
                $imageUrl = self::nullableString($slide['image_url'] ?? $slide['image'] ?? null);
                $image = PublicMedia::url($imagePath, $imageUrl, null);

                if ($image === null) {
                    return null;
                }

                return [
                    'id' => self::nullableString($slide['id'] ?? null) ?: 'hero-slide-'.($index + 1),
                    'image_path' => $imagePath,
                    'image_url' => $imageUrl,
                    'image' => $image,
                    'image_alt' => self::nullableString($slide['image_alt'] ?? $slide['alt'] ?? null) ?: 'Custom team sportswear',
                ];
            })
            ->filter()
            ->values()
            ->all();

        return $merged;
    }

    private static function studioCopy(): array
    {
        return [
            'featured_products'=>['title'=>['Featured Products','Featured']],
            'latest_products'=>['title'=>['Latest','New Arrivals']],
            'best_selling_products'=>['title'=>['Best Selling','Best Sellers & Picks']],
            'shop_by_sport'=>['title'=>['Shop by Sport','Find your game.']],
            'categories'=>['title'=>['What Are You Looking For?','Shop by category.'],
                'description'=>['Start with admin-selected categories, subcategories, or sub-subcategories and find the right product faster.','From team uniforms to the finishing touches.']],
            'process'=>['title'=>['Simple Ordering Process','From design to game day.'], 'primary_url'=>['#products','#categories']],
            'best_selling_gear'=>['title'=>['BEST-SELLING TEAM GEAR','Complete your kit.'],
                'description'=>['Built for teams. Designed to perform.','Find the finishing touches for your team.']],
            'faq'=>['title'=>['Common Questions','Good to know.']],
        ];
    }

    private static function nullableString(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
