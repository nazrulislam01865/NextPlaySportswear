<?php

namespace Tests\Feature;

use App\Http\Requests\Storefront\AddCartItemRequest;
use App\Services\Cart\CartService;
use App\Services\Discounts\CouponService;
use App\Services\Promotions\SaleCampaignService;
use App\Services\Storefront\ProductCatalogService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class ProductConfigurationBackendTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        // Never allow this test suite to refresh a development or live database.
        if (! app()->environment('testing')
            || config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.driver') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:'
            || filled(config('database.connections.sqlite.url'))) {
            throw new \RuntimeException('Product configuration tests require an isolated in-memory SQLite database.');
        }

        $connection = DB::connection();
        if ($connection->getDriverName() !== 'sqlite' || $connection->getDatabaseName() !== ':memory:') {
            throw new \RuntimeException('Refusing to refresh a non-memory test database.');
        }
    }

    public function test_cart_request_accepts_complete_design_summary_longer_than_eighty_characters(): void
    {
        $designSummary = 'Fabric: Pro Performance Mesh; Primary Color: Navy Blue; Secondary Color: White; Collar: V-Neck; Imprint: Front and Back';

        $validator = Validator::make([
            'product_slug' => 'test-jersey',
            'quantity' => 12,
            'design_option' => $designSummary,
            'notes' => $designSummary,
            'configuration_json' => json_encode([
                'selections' => [
                    'fabric' => 'pro-performance-mesh',
                    'primary-color' => 'navy-blue',
                    'secondary-color' => 'white',
                    'collar' => 'v-neck',
                ],
            ], JSON_THROW_ON_ERROR),
        ], (new AddCartItemRequest())->rules());

        $this->assertGreaterThan(80, strlen($designSummary));
        $this->assertFalse($validator->fails(), $validator->errors()->toJson());
    }

    public function test_product_builder_keeps_generated_summary_fields_inside_http_limits(): void
    {
        $builder = file_get_contents(resource_path('views/components/storefront/product/builder.blade.php'));

        $this->assertStringContainsString(
            'name="design_option" :value="(selectionSummary() || \'Configured product\').slice(0, 80)"',
            $builder
        );
        $this->assertMatchesRegularExpression(
            '/name="notes" :value="[^"\\r\\n]*selectionSummary\\(\\)[^"\\r\\n]*\\.slice\\(0, 1000\\)"/',
            $builder
        );
    }


    public function test_fixed_options_shipping_and_roster_are_enforced_server_side(): void
    {
        $product = $this->jerseyFixture();
        $catalog = new class($product) extends ProductCatalogService
        {
            public function __construct(private readonly array $fixture)
            {
            }

            public function findBySlug(string $slug): ?array
            {
                return $slug === $this->fixture['slug'] ? $this->fixture : null;
            }
        };

        $summary = (new CartService($catalog, new CouponService))->store([
            'product_slug' => 'test-jersey',
            'quantity' => 2,
            'configuration_json' => json_encode([
                // A customer cannot replace the admin-fixed fabric through a crafted request.
                'selections' => ['fabric' => 'mesh'],
                'multi_selections' => ['imprint' => ['front']],
                'quantities' => ['adult:s' => 2],
                'shipping_method' => 'urgent',
                'roster_enabled' => true,
                'roster' => [
                    ['values' => ['name' => 'Alice']],
                    ['values' => ['name' => 'Beth']],
                ],
            ], JSON_THROW_ON_ERROR),
        ]);

        $item = $summary['items'][0];

        $this->assertSame(2, $item['quantity']);
        $this->assertSame('nba', $item['customization']['configuration']['selections']['fabric']);
        $this->assertCount(2, $item['customization']['configuration']['roster']);
        $this->assertSame('S', $item['customization']['configuration']['roster'][0]['size_label']);
        $this->assertSame('Adult: S × 2', $item['customization']['size_summary']);
        $this->assertSame([
            'group_id' => 'adult',
            'group_label' => 'Adult',
            'size_code' => 's',
            'size_label' => 'S',
            'quantity' => 2,
        ], $item['customization']['size_breakdown'][0]);
        $this->assertSame('Name', $item['customization']['roster_fields'][0]['label']);
        // Shipping is accounted for separately from product customization.
        $this->assertEqualsWithDelta(0.50, $item['customization_unit_price'], 0.001);
        $this->assertEqualsWithDelta(1.00, $item['customization_total'], 0.001);
        $this->assertEqualsWithDelta(10.00, $item['product_shipping_total'], 0.001);
        $this->assertEqualsWithDelta(23.00, $item['line_total'], 0.001);
    }


    public function test_roster_fields_work_for_any_product_profile_without_size_groups(): void
    {
        $product = $this->jerseyFixture();
        $product['slug'] = 'test-bag';
        $product['product_profile'] = 'bag';
        $product['is_customizable'] = false;
        $product['size_groups'] = [];
        $product['minimum_quantity'] = 1;
        $product['maximum_quantity'] = 20;
        $product['option_groups'] = collect($product['option_groups'])
            ->map(function (array $group): array {
                $group['required'] = false;

                return $group;
            })->all();
        $product['roster'] = $product['jersey_roster'];
        unset($product['jersey_roster']);

        $catalog = new class($product) extends ProductCatalogService
        {
            public function __construct(private readonly array $fixture)
            {
            }

            public function findBySlug(string $slug): ?array
            {
                return $slug === $this->fixture['slug'] ? $this->fixture : null;
            }
        };

        $summary = (new CartService($catalog, new CouponService))->store([
            'product_slug' => 'test-bag',
            'quantity' => 2,
            'configuration_json' => json_encode([
                'roster_enabled' => true,
                'roster' => [
                    ['values' => ['name' => 'Alpha']],
                    ['values' => ['name' => 'Beta']],
                ],
            ], JSON_THROW_ON_ERROR),
        ]);

        $item = $summary['items'][0];
        $rows = $item['customization']['configuration']['roster'];

        $this->assertCount(2, $rows);
        $this->assertSame('Alpha', $rows[0]['values']['name']);
        $this->assertSame('Beta', $rows[1]['values']['name']);
        $this->assertSame('', $rows[0]['size_label']);
        $this->assertSame('Name', $item['customization']['roster_fields'][0]['label']);
    }


    public function test_admin_roster_editor_is_generic_and_preserves_product_profile(): void
    {
        $form = file_get_contents(resource_path('views/admin/products/_form.blade.php'));
        $component = file_get_contents(resource_path('views/components/admin/product-roster-fields.blade.php'));

        $this->assertStringContainsString('<x-admin.product-roster-fields :product="$product" />', $form);
        $this->assertStringContainsString('name="product_profile" :value="productProfile"', $form);
        $this->assertStringNotContainsString("rosterEnabled ? 'jersey' : 'standard'", $form);
        $this->assertStringContainsString('openPersonalizationPicker()', $component);
        $this->assertStringContainsString('name="personalization_template_ids[]"', $component);
        $this->assertStringContainsString('name="jersey_roster_enabled" :value="personalizationTemplateIds.length ? 1 : 0"', $component);
        $this->assertStringContainsString('removePersonalizationTemplate(id)', $component);
    }


    public function test_backend_selects_first_quantity_matched_production_rule_ignoring_submitted_method(): void
    {
        $product = $this->jerseyFixture();
        $product['production_speeds'] = [
            [
                'id' => 'small-standard',
                'label' => 'Small Batch Standard',
                'price_delta' => 2.00,
                'minimum_quantity' => 1,
                'maximum_quantity' => 10,
                'minimum_days' => 7,
                'maximum_days' => 9,
            ],
            [
                'id' => 'small-rush',
                'label' => 'Small Batch Rush',
                'price_delta' => 4.00,
                'minimum_quantity' => 1,
                'maximum_quantity' => 10,
                'minimum_days' => 3,
                'maximum_days' => 5,
            ],
            [
                'id' => 'bulk-standard',
                'label' => 'Bulk Standard',
                'price_delta' => 0.75,
                'minimum_quantity' => 11,
                'maximum_quantity' => null,
                'minimum_days' => 12,
                'maximum_days' => 16,
            ],
            [
                'id' => 'bulk-priority',
                'label' => 'Bulk Priority',
                'price_delta' => 1.25,
                'minimum_quantity' => 11,
                'maximum_quantity' => null,
                'minimum_days' => 8,
                'maximum_days' => 10,
            ],
        ];
        $product['shipping_methods'] = [];
        $product['jersey_roster']['enabled'] = false;
        $product['option_groups'][1]['required'] = false;

        $catalog = new class($product) extends ProductCatalogService
        {
            public function __construct(private readonly array $fixture)
            {
            }

            public function findBySlug(string $slug): ?array
            {
                return $slug === $this->fixture['slug'] ? $this->fixture : null;
            }
        };

        $summary = (new CartService($catalog, new CouponService))->store([
            'product_slug' => 'test-jersey',
            'quantity' => 12,
            'configuration_json' => json_encode([
                'quantities' => ['adult:s' => 12],
                // Forged/stale customer selection must not override backend rules.
                'production_speed' => 'bulk-priority',
                'multi_selections' => ['imprint' => ['front']],
            ], JSON_THROW_ON_ERROR),
        ]);

        $item = $summary['items'][0];

        $this->assertSame('bulk-standard', $item['customization']['configuration']['production_speed']);
        $this->assertEqualsWithDelta(1.25, $item['customization_unit_price'], 0.001);

        $small = (new CartService($catalog, new CouponService))->store([
            'product_slug' => 'test-jersey',
            'quantity' => 5,
            'configuration_json' => json_encode([
                'quantities' => ['adult:s' => 5],
                'production_speed' => 'small-rush',
                'multi_selections' => ['imprint' => ['front']],
            ], JSON_THROW_ON_ERROR),
        ]);
        $smallItem = collect($small['items'])->firstWhere('quantity', 5);
        $this->assertNotNull($smallItem);
        $this->assertSame('small-standard', $smallItem['customization']['configuration']['production_speed']);
        $this->assertEqualsWithDelta(2.50, $smallItem['customization_unit_price'], 0.001);
    }

    public function test_storefront_does_not_request_customer_production_method_selection(): void
    {
        $source = file_get_contents(resource_path('js/storefront.js'));
        $builder = file_get_contents(resource_path('views/components/storefront/product/builder.blade.php'));

        $this->assertStringContainsString('return this.productionOptionsForQuantity()[0] || null;', $source);
        $this->assertStringNotContainsString('Please choose a production option.', $source);
        $this->assertStringNotContainsString('production_speed: this.productionSpeed', $source);
        $this->assertStringNotContainsString('chooseProductionSpeed(', $builder);
    }

    public function test_cart_stays_accessible_but_checkout_is_blocked_when_production_rules_change(): void
    {
        session()->forget('nextplay_cart.items');

        $product = $this->jerseyFixture();
        $product['production_methods_enabled'] = true;
        $product['production_speeds'] = [[
            'id' => 'standard',
            'label' => 'Standard',
            'price_delta' => 1.00,
            'minimum_quantity' => 1,
            'maximum_quantity' => 20,
            'minimum_days' => 7,
            'maximum_days' => 10,
        ]];
        $product['shipping_methods'] = [];
        $product['jersey_roster']['enabled'] = false;
        $product['option_groups'][1]['required'] = false;

        $catalog = new class($product) extends ProductCatalogService
        {
            public function __construct(public array $fixture)
            {
            }

            public function findBySlug(string $slug): ?array
            {
                return $slug === $this->fixture['slug'] ? $this->fixture : null;
            }
        };

        $cart = new CartService($catalog, new CouponService);
        $valid = $cart->store([
            'product_slug' => 'test-jersey',
            'quantity' => 5,
            'configuration_json' => json_encode(['quantities' => ['adult:s' => 5]], JSON_THROW_ON_ERROR),
        ]);
        $this->assertTrue($valid['checkout_ready']);
        $this->assertNull($valid['items'][0]['configuration_error']);

        // Simulate admin changing the quantity rule after the cart item was saved.
        $catalog->fixture['production_speeds'][0]['minimum_quantity'] = 10;

        $stale = $cart->summary();
        $this->assertCount(1, $stale['items']);
        $this->assertFalse($stale['checkout_ready']);
        $this->assertNotEmpty($stale['items'][0]['configuration_error']);
        $this->assertNull($stale['items'][0]['customization']['configuration']['production_speed']);

        $catalog->fixture['production_speeds'][0]['minimum_quantity'] = 1;
        $recovered = $cart->summary();
        $this->assertTrue($recovered['checkout_ready']);
        $this->assertNull($recovered['items'][0]['configuration_error']);
    }

    public function test_recent_master_data_customizations_all_support_reusable_additional_charges(): void
    {
        $product = $this->jerseyFixture();
        $types = [
            'jersey_imprint_option',
            'jersey_logo_option',
            'jersey_piping_option',
            'shorts_rope_option',
            'shorts_elastic_waist_drawcord_option',
            'shorts_imprint_option',
        ];

        $product['option_groups'] = collect($types)->map(function (string $type, int $index): array {
            $isFixedOrder = $index >= 3;

            return [
                'id' => str_replace('_', '-', $type),
                'label' => ucwords(str_replace('_', ' ', $type)),
                'jersey_customization_type' => $type,
                'type' => 'buttons',
                'display_mode' => 'customer',
                'required' => false,
                'values' => [[
                    'id' => 'standard',
                    'label' => 'Standard',
                    'price_delta' => $isFixedOrder ? 2.50 : 1.25,
                    'charge_type' => $isFixedOrder ? 'fixed_order' : 'per_unit',
                    'default' => false,
                ]],
            ];
        })->values()->all();
        $product['size_groups'] = [];
        $product['production_speeds'] = [];
        $product['shipping_methods'] = [];
        $product['jersey_roster']['enabled'] = false;

        $catalog = new class($product) extends ProductCatalogService
        {
            public function __construct(private readonly array $fixture)
            {
            }

            public function findBySlug(string $slug): ?array
            {
                return $slug === $this->fixture['slug'] ? $this->fixture : null;
            }
        };

        $selections = collect($types)->mapWithKeys(
            fn (string $type): array => [str_replace('_', '-', $type) => 'standard']
        )->all();

        $summary = (new CartService($catalog, new CouponService))->store([
            'product_slug' => 'test-jersey',
            'quantity' => 4,
            'configuration_json' => json_encode([
                'selections' => $selections,
            ], JSON_THROW_ON_ERROR),
        ]);

        $item = $summary['items'][0];

        // Three $1.25 per-piece charges plus three $2.50 fixed-order charges.
        $this->assertEqualsWithDelta(5.625, $item['customization_unit_price'], 0.001);
        $this->assertEqualsWithDelta(46.50, $item['line_total'], 0.001);
    }

    public function test_hoodie_master_data_customizations_use_reusable_additional_charges(): void
    {
        $product = $this->jerseyFixture();
        $types = [
            'hoodie_different_name_and_number_option',
            'hoodie_imprint_option',
            'hoodie_imprint_area_option',
        ];

        $product['option_groups'] = collect($types)->map(function (string $type, int $index): array {
            return [
                'id' => str_replace('_', '-', $type),
                'label' => ucwords(str_replace('_', ' ', $type)),
                'jersey_customization_type' => $type,
                'type' => 'buttons',
                'display_mode' => 'customer',
                'required' => false,
                'values' => [[
                    'id' => 'standard',
                    'label' => 'Standard',
                    'price_delta' => $index === 0 ? 1.25 : 2.50,
                    'charge_type' => $index === 0 ? 'per_unit' : 'fixed_order',
                    'default' => false,
                ]],
            ];
        })->values()->all();
        $product['size_groups'] = [];
        $product['production_speeds'] = [];
        $product['shipping_methods'] = [];
        $product['jersey_roster']['enabled'] = false;

        $catalog = new class($product) extends ProductCatalogService
        {
            public function __construct(private readonly array $fixture)
            {
            }

            public function findBySlug(string $slug): ?array
            {
                return $slug === $this->fixture['slug'] ? $this->fixture : null;
            }
        };

        $selections = collect($types)->mapWithKeys(
            fn (string $type): array => [str_replace('_', '-', $type) => 'standard']
        )->all();

        $summary = (new CartService($catalog, new CouponService))->store([
            'product_slug' => 'test-jersey',
            'quantity' => 4,
            'configuration_json' => json_encode([
                'selections' => $selections,
            ], JSON_THROW_ON_ERROR),
        ]);

        $item = $summary['items'][0];

        // $1.25 per piece + two $2.50 fixed-order charges = $10 total customization.
        $this->assertEqualsWithDelta(2.50, $item['customization_unit_price'], 0.001);
        $this->assertEqualsWithDelta(34.00, $item['line_total'], 0.001);
    }

    public function test_polo_and_tshirt_master_data_customizations_use_reusable_additional_charges(): void
    {
        $product = $this->jerseyFixture();
        $types = [
            'polo_imprint_area_option',
            'polo_back_detail_option',
            'polo_imprint_option',
            'polo_different_name_and_number_option',
            'polo_size_additional_charges_option',
            'tshirt_pocket_option',
            'tshirt_imprint_option',
            'tshirt_imprint_area_option',
            'tshirt_back_detail_option',
            'tshirt_different_name_and_number_option',
        ];

        $product['option_groups'] = collect($types)->map(function (string $type, int $index): array {
            $isFixedOrder = $index >= 4;

            return [
                'id' => str_replace('_', '-', $type),
                'label' => ucwords(str_replace('_', ' ', $type)),
                'jersey_customization_type' => $type,
                'type' => 'buttons',
                'display_mode' => 'customer',
                'required' => false,
                'values' => [[
                    'id' => 'standard',
                    'label' => 'Standard',
                    'price_delta' => $isFixedOrder ? 2.50 : 1.25,
                    'charge_type' => $isFixedOrder ? 'fixed_order' : 'per_unit',
                    'default' => false,
                ]],
            ];
        })->values()->all();
        $product['size_groups'] = [];
        $product['production_speeds'] = [];
        $product['shipping_methods'] = [];
        $product['jersey_roster']['enabled'] = false;

        $catalog = new class($product) extends ProductCatalogService
        {
            public function __construct(private readonly array $fixture)
            {
            }

            public function findBySlug(string $slug): ?array
            {
                return $slug === $this->fixture['slug'] ? $this->fixture : null;
            }
        };

        $selections = collect($types)->mapWithKeys(
            fn (string $type): array => [str_replace('_', '-', $type) => 'standard']
        )->all();

        $summary = (new CartService($catalog, new CouponService))->store([
            'product_slug' => 'test-jersey',
            'quantity' => 4,
            'configuration_json' => json_encode([
                'selections' => $selections,
            ], JSON_THROW_ON_ERROR),
        ]);

        $item = $summary['items'][0];

        // Four $1.25 per-piece charges + six $2.50 fixed-order charges = $35 customization total.
        $this->assertEqualsWithDelta(8.75, $item['customization_unit_price'], 0.001);
        $this->assertEqualsWithDelta(59.00, $item['line_total'], 0.001);
    }

    public function test_quarter_zip_and_jacket_master_data_customizations_use_reusable_additional_charges(): void
    {
        $product = $this->jerseyFixture();
        $types = [
            'quarter_zip_imprint_option',
            'quarter_zip_pocket_option',
            'quarter_zip_neck_option',
            'jacket_imprint_option',
            'jacket_imprint_area_option',
            'jacket_different_name_and_number_option',
        ];

        $product['option_groups'] = collect($types)->map(function (string $type, int $index): array {
            $isFixedOrder = $index >= 3;

            return [
                'id' => str_replace('_', '-', $type),
                'label' => ucwords(str_replace('_', ' ', $type)),
                'jersey_customization_type' => $type,
                'type' => 'buttons',
                'display_mode' => 'customer',
                'required' => false,
                'values' => [[
                    'id' => 'standard',
                    'label' => 'Standard',
                    'price_delta' => $isFixedOrder ? 2.50 : 1.25,
                    'charge_type' => $isFixedOrder ? 'fixed_order' : 'per_unit',
                    'default' => false,
                ]],
            ];
        })->values()->all();
        $product['size_groups'] = [];
        $product['production_speeds'] = [];
        $product['shipping_methods'] = [];
        $product['jersey_roster']['enabled'] = false;

        $catalog = new class($product) extends ProductCatalogService
        {
            public function __construct(private readonly array $fixture)
            {
            }

            public function findBySlug(string $slug): ?array
            {
                return $slug === $this->fixture['slug'] ? $this->fixture : null;
            }
        };

        $selections = collect($types)->mapWithKeys(
            fn (string $type): array => [str_replace('_', '-', $type) => 'standard']
        )->all();

        $summary = (new CartService($catalog, new CouponService))->store([
            'product_slug' => 'test-jersey',
            'quantity' => 4,
            'configuration_json' => json_encode([
                'selections' => $selections,
            ], JSON_THROW_ON_ERROR),
        ]);

        $item = $summary['items'][0];

        // Three $1.25 per-piece charges + three $2.50 fixed-order charges = $22.50 customization total.
        $this->assertEqualsWithDelta(5.625, $item['customization_unit_price'], 0.001);
        $this->assertEqualsWithDelta(46.50, $item['line_total'], 0.001);
    }

    public function test_tank_top_and_compression_wear_customizations_use_reusable_additional_charges(): void
    {
        $product = $this->jerseyFixture();
        $types = [
            'tank_top_imprint_option',
            'tank_top_imprint_area_option',
            'tank_top_neck_option',
            'tank_top_back_detail_option',
            'tank_top_pocket_option',
            'tank_top_different_name_and_number_charges_option',
            'compression_wear_imprint_option',
        ];

        $product['option_groups'] = collect($types)->map(function (string $type, int $index): array {
            $isFixedOrder = $index >= 4;

            return [
                'id' => str_replace('_', '-', $type),
                'label' => ucwords(str_replace('_', ' ', $type)),
                'jersey_customization_type' => $type,
                'type' => 'buttons',
                'display_mode' => 'customer',
                'required' => false,
                'values' => [[
                    'id' => 'standard',
                    'label' => 'Standard',
                    'price_delta' => $isFixedOrder ? 2.50 : 1.25,
                    'charge_type' => $isFixedOrder ? 'fixed_order' : 'per_unit',
                    'default' => false,
                ]],
            ];
        })->values()->all();
        $product['size_groups'] = [];
        $product['production_speeds'] = [];
        $product['shipping_methods'] = [];
        $product['jersey_roster']['enabled'] = false;

        $catalog = new class($product) extends ProductCatalogService
        {
            public function __construct(private readonly array $fixture)
            {
            }

            public function findBySlug(string $slug): ?array
            {
                return $slug === $this->fixture['slug'] ? $this->fixture : null;
            }
        };

        $selections = collect($types)->mapWithKeys(
            fn (string $type): array => [str_replace('_', '-', $type) => 'standard']
        )->all();

        $summary = (new CartService($catalog, new CouponService))->store([
            'product_slug' => 'test-jersey',
            'quantity' => 4,
            'configuration_json' => json_encode([
                'selections' => $selections,
            ], JSON_THROW_ON_ERROR),
        ]);

        $item = $summary['items'][0];

        // Four $1.25 per-piece charges plus three $2.50 fixed-order charges = $27.50 customization total.
        $this->assertEqualsWithDelta(6.875, $item['customization_unit_price'], 0.001);
        $this->assertEqualsWithDelta(51.50, $item['line_total'], 0.001);
    }

    public function test_socks_and_sweatshirt_customizations_use_reusable_additional_charges(): void
    {
        $product = $this->jerseyFixture();
        $types = [
            'socks_thickness_option',
            'socks_yarn_option',
            'socks_types_option',
            'socks_imprint_method_option',
            'sweatshirt_imprint_option',
            'sweatshirt_imprint_area_option',
            'sweatshirt_different_name_and_number_surcharge_option',
            'sweatshirt_d_back_option',
        ];

        $product['option_groups'] = collect($types)->map(function (string $type, int $index): array {
            $isFixedOrder = $index >= 4;

            return [
                'id' => str_replace('_', '-', $type),
                'label' => ucwords(str_replace('_', ' ', $type)),
                'jersey_customization_type' => $type,
                'type' => 'buttons',
                'display_mode' => 'customer',
                'required' => false,
                'values' => [[
                    'id' => 'standard',
                    'label' => 'Standard',
                    'price_delta' => $isFixedOrder ? 2.50 : 1.25,
                    'charge_type' => $isFixedOrder ? 'fixed_order' : 'per_unit',
                    'default' => false,
                ]],
            ];
        })->values()->all();
        $product['size_groups'] = [];
        $product['production_speeds'] = [];
        $product['shipping_methods'] = [];
        $product['jersey_roster']['enabled'] = false;

        $catalog = new class($product) extends ProductCatalogService
        {
            public function __construct(private readonly array $fixture)
            {
            }

            public function findBySlug(string $slug): ?array
            {
                return $slug === $this->fixture['slug'] ? $this->fixture : null;
            }
        };

        $selections = collect($types)->mapWithKeys(
            fn (string $type): array => [str_replace('_', '-', $type) => 'standard']
        )->all();

        $summary = (new CartService($catalog, new CouponService))->store([
            'product_slug' => 'test-jersey',
            'quantity' => 4,
            'configuration_json' => json_encode([
                'selections' => $selections,
            ], JSON_THROW_ON_ERROR),
        ]);

        $item = $summary['items'][0];

        // Four $1.25 per-piece charges plus four $2.50 fixed-order charges = $30.00 customization total.
        $this->assertEqualsWithDelta(7.50, $item['customization_unit_price'], 0.001);
        $this->assertEqualsWithDelta(54.00, $item['line_total'], 0.001);
    }

    public function test_bag_and_headwear_customizations_use_reusable_additional_charges(): void
    {
        $product = $this->jerseyFixture();
        $types = [
            'bag_size_option',
            'bag_fabric_option',
            'headwear_closure_option',
            'headwear_crown_option',
            'headwear_visor_option',
            'headwear_panels_option',
            'headwear_fabric_option',
        ];

        $product['option_groups'] = collect($types)->map(function (string $type, int $index): array {
            return [
                'id' => str_replace('_', '-', $type),
                'label' => ucwords(str_replace('_', ' ', $type)),
                'jersey_customization_type' => $type,
                'type' => 'buttons',
                'display_mode' => 'customer',
                'required' => false,
                'values' => [[
                    'id' => 'standard',
                    'label' => 'Standard',
                    'price_delta' => $index < 4 ? 1.25 : 2.50,
                    'charge_type' => $index < 4 ? 'per_unit' : 'fixed_order',
                    'default' => false,
                ]],
            ];
        })->values()->all();
        $product['size_groups'] = [];
        $product['production_speeds'] = [];
        $product['shipping_methods'] = [];
        $product['jersey_roster']['enabled'] = false;

        $catalog = new class($product) extends ProductCatalogService
        {
            public function __construct(private readonly array $fixture)
            {
            }

            public function findBySlug(string $slug): ?array
            {
                return $slug === $this->fixture['slug'] ? $this->fixture : null;
            }
        };

        $selections = collect($types)->mapWithKeys(
            fn (string $type): array => [str_replace('_', '-', $type) => 'standard']
        )->all();

        $summary = (new CartService($catalog, new CouponService))->store([
            'product_slug' => 'test-jersey',
            'quantity' => 4,
            'configuration_json' => json_encode(['selections' => $selections], JSON_THROW_ON_ERROR),
        ]);

        $item = $summary['items'][0];

        // Four $1.25 per-piece charges plus three $2.50 fixed-order charges.
        $this->assertEqualsWithDelta(6.875, $item['customization_unit_price'], 0.001);
        $this->assertEqualsWithDelta(51.50, $item['line_total'], 0.001);
    }

    public function test_drinkware_lanyard_and_headband_customizations_use_reusable_additional_charges(): void
    {
        $product = $this->jerseyFixture();
        $types = [
            'drinkware_material_option',
            'drinkware_sample_charge_option',
            'lanyard_material_option',
            'lanyard_standard_attachment_option',
            'lanyard_attachment_surcharge_options',
            'headband_size_option',
            'headband_material_option',
            'headband_imprint_method_option',
        ];

        $product['option_groups'] = collect($types)->map(function (string $type, int $index): array {
            return [
                'id' => str_replace('_', '-', $type),
                'label' => ucwords(str_replace('_', ' ', $type)),
                'jersey_customization_type' => $type,
                'type' => 'buttons',
                'display_mode' => 'customer',
                'required' => false,
                'values' => [[
                    'id' => 'standard',
                    'label' => 'Standard',
                    'price_delta' => $index < 4 ? 1.25 : 2.50,
                    'charge_type' => $index < 4 ? 'per_unit' : 'fixed_order',
                    'default' => false,
                ]],
            ];
        })->values()->all();
        $product['size_groups'] = [];
        $product['production_speeds'] = [];
        $product['shipping_methods'] = [];
        $product['jersey_roster']['enabled'] = false;

        $catalog = new class($product) extends ProductCatalogService
        {
            public function __construct(private readonly array $fixture) {}
            public function findBySlug(string $slug): ?array
            {
                return $slug === $this->fixture['slug'] ? $this->fixture : null;
            }
        };

        $selections = collect($types)->mapWithKeys(
            fn (string $type): array => [str_replace('_', '-', $type) => 'standard']
        )->all();

        $summary = (new CartService($catalog, new CouponService))->store([
            'product_slug' => 'test-jersey',
            'quantity' => 4,
            'configuration_json' => json_encode(['selections' => $selections], JSON_THROW_ON_ERROR),
        ]);

        $item = $summary['items'][0];

        // Four $1.25 per-piece charges plus four $2.50 fixed-order charges.
        $this->assertEqualsWithDelta(7.50, $item['customization_unit_price'], 0.001);
        $this->assertEqualsWithDelta(54.00, $item['line_total'], 0.001);
    }

    public function test_silicone_wristband_and_baseball_belt_customizations_use_reusable_additional_charges(): void
    {
        $product = $this->jerseyFixture();
        $types = [
            'silicone_wristband_product_size_option',
            'silicone_wristband_material_option',
            'silicone_wristband_imprint_method_option',
            'silicone_wristband_customized_options',
            'baseball_belt_size_option',
            'baseball_belt_material_option',
            'baseball_belt_imprint_option',
            'baseball_belt_imprint_area_option',
            'baseball_belt_imprint_size_option',
            'baseball_belt_color_option',
        ];

        $product['option_groups'] = collect($types)->map(function (string $type, int $index): array {
            return [
                'id' => str_replace('_', '-', $type),
                'label' => ucwords(str_replace('_', ' ', $type)),
                'jersey_customization_type' => $type,
                'type' => 'buttons',
                'display_mode' => 'customer',
                'required' => false,
                'values' => [[
                    'id' => 'standard',
                    'label' => 'Standard',
                    'price_delta' => $index < 5 ? 1.25 : 2.50,
                    'charge_type' => $index < 5 ? 'per_unit' : 'fixed_order',
                    'default' => false,
                ]],
            ];
        })->values()->all();
        $product['size_groups'] = [];
        $product['production_speeds'] = [];
        $product['shipping_methods'] = [];
        $product['jersey_roster']['enabled'] = false;

        $catalog = new class($product) extends ProductCatalogService
        {
            public function __construct(private readonly array $fixture) {}
            public function findBySlug(string $slug): ?array
            {
                return $slug === $this->fixture['slug'] ? $this->fixture : null;
            }
        };

        $selections = collect($types)->mapWithKeys(
            fn (string $type): array => [str_replace('_', '-', $type) => 'standard']
        )->all();

        $summary = (new CartService($catalog, new CouponService))->store([
            'product_slug' => 'test-jersey',
            'quantity' => 4,
            'configuration_json' => json_encode(['selections' => $selections], JSON_THROW_ON_ERROR),
        ]);

        $item = $summary['items'][0];

        // Five $1.25 per-piece charges plus five $2.50 fixed-order charges.
        $this->assertEqualsWithDelta(9.375, $item['customization_unit_price'], 0.001);
        $this->assertEqualsWithDelta(61.50, $item['line_total'], 0.001);
    }

    public function test_towel_armsleeve_and_fabric_wristband_customizations_use_reusable_additional_charges(): void
    {
        $product = $this->jerseyFixture();
        $types = [
            'towel_size_option',
            'towel_material_option',
            'towel_front_fabric_option',
            'towel_back_fabric_option',
            'towel_imprint_size_option',
            'towel_available_backing_color_option',
            'armsleeve_size_option',
            'armsleeve_fabric_option',
            'armsleeve_imprint_method_option',
            'fabric_wristband_size_option',
            'fabric_wristband_material_option',
            'fabric_wristband_standard_attachment_option',
            'fabric_wristband_imprint_method_option',
            'fabric_wristband_locking_closures_option',
        ];

        $product['option_groups'] = collect($types)->map(function (string $type, int $index): array {
            return [
                'id' => str_replace('_', '-', $type),
                'label' => ucwords(str_replace('_', ' ', $type)),
                'jersey_customization_type' => $type,
                'type' => 'buttons',
                'display_mode' => 'customer',
                'required' => false,
                'values' => [[
                    'id' => 'standard',
                    'label' => 'Standard',
                    'price_delta' => $index < 7 ? 1.00 : 2.00,
                    'charge_type' => $index < 7 ? 'per_unit' : 'fixed_order',
                    'default' => false,
                ]],
            ];
        })->values()->all();
        $product['size_groups'] = [];
        $product['production_speeds'] = [];
        $product['shipping_methods'] = [];
        $product['jersey_roster']['enabled'] = false;

        $catalog = new class($product) extends ProductCatalogService
        {
            public function __construct(private readonly array $fixture) {}
            public function findBySlug(string $slug): ?array
            {
                return $slug === $this->fixture['slug'] ? $this->fixture : null;
            }
        };

        $selections = collect($types)->mapWithKeys(
            fn (string $type): array => [str_replace('_', '-', $type) => 'standard']
        )->all();

        $summary = (new CartService($catalog, new CouponService))->store([
            'product_slug' => 'test-jersey',
            'quantity' => 4,
            'configuration_json' => json_encode(['selections' => $selections], JSON_THROW_ON_ERROR),
        ]);

        $item = $summary['items'][0];

        // Seven $1 per-piece charges plus seven $2 fixed-order charges.
        $this->assertEqualsWithDelta(10.50, $item['customization_unit_price'], 0.001);
        $this->assertEqualsWithDelta(66.00, $item['line_total'], 0.001);
    }

    public function test_knitted_gloves_and_bandana_customizations_use_reusable_additional_charges(): void
    {
        $product = $this->jerseyFixture();
        $types = [
            'knitted_gloves_size_option',
            'knitted_gloves_logo_option',
            'knitted_gloves_material_option',
            'knitted_gloves_color_option',
            'knitted_gloves_touch_screen_function_option',
            'knitted_gloves_inner_lining_option',
            'knitted_gloves_cuff_type_option',
            'knitted_gloves_fabric_feature_option',
            'bandana_size_option',
            'bandana_fabric_option',
            'bandana_mask_layers_option',
            'bandana_imprint_method_option',
        ];

        $product['option_groups'] = collect($types)->map(function (string $type, int $index): array {
            return [
                'id' => str_replace('_', '-', $type),
                'label' => ucwords(str_replace('_', ' ', $type)),
                'jersey_customization_type' => $type,
                'type' => 'buttons',
                'display_mode' => 'customer',
                'required' => false,
                'values' => [[
                    'id' => 'standard',
                    'label' => 'Standard',
                    'price_delta' => $index < 6 ? 1.00 : 2.00,
                    'charge_type' => $index < 6 ? 'per_unit' : 'fixed_order',
                    'default' => false,
                ]],
            ];
        })->values()->all();
        $product['size_groups'] = [];
        $product['production_speeds'] = [];
        $product['shipping_methods'] = [];
        $product['jersey_roster']['enabled'] = false;

        $catalog = new class($product) extends ProductCatalogService
        {
            public function __construct(private readonly array $fixture) {}
            public function findBySlug(string $slug): ?array
            {
                return $slug === $this->fixture['slug'] ? $this->fixture : null;
            }
        };

        $selections = collect($types)->mapWithKeys(
            fn (string $type): array => [str_replace('_', '-', $type) => 'standard']
        )->all();

        $summary = (new CartService($catalog, new CouponService))->store([
            'product_slug' => 'test-jersey',
            'quantity' => 4,
            'configuration_json' => json_encode(['selections' => $selections], JSON_THROW_ON_ERROR),
        ]);

        $item = $summary['items'][0];

        // Six $1 per-piece charges plus six $2 fixed-order charges.
        $this->assertEqualsWithDelta(9.00, $item['customization_unit_price'], 0.001);
        $this->assertEqualsWithDelta(60.00, $item['line_total'], 0.001);
    }

    public function test_premium_scarf_and_training_vest_customizations_use_reusable_additional_charges(): void
    {
        $types = [
            'training_vest_color_option',
            'training_vest_fabric_option',
            'training_vest_size_option',
            'training_vest_vest_type_option',
            'training_vest_imprint_option',
            'training_vest_logo_option',
            'premium_scarf_size_option',
            'premium_scarf_material_option',
            'premium_scarf_craft_option',
            'premium_scarf_layer_option',
            'premium_scarf_imprint_size_option',
            'premium_scarf_yarn_color_option',
        ];

        $product = $this->jerseyFixture();
        $product['option_groups'] = collect($types)->map(function (string $type, int $index): array {
            return [
                'id' => str_replace('_', '-', $type),
                'label' => ucwords(str_replace('_', ' ', $type)),
                'type' => 'select',
                'display_mode' => 'customer',
                'required' => false,
                'values' => [[
                    'id' => 'standard',
                    'label' => 'Standard',
                    'price_delta' => $index < 6 ? 1.00 : 2.00,
                    'charge_type' => $index < 6 ? 'per_unit' : 'fixed_order',
                    'default' => false,
                ]],
            ];
        })->values()->all();
        $product['size_groups'] = [];
        $product['production_speeds'] = [];
        $product['shipping_methods'] = [];
        $product['jersey_roster']['enabled'] = false;

        $catalog = new class($product) extends ProductCatalogService
        {
            public function __construct(private readonly array $fixture) {}
            public function findBySlug(string $slug): ?array
            {
                return $slug === $this->fixture['slug'] ? $this->fixture : null;
            }
        };

        $selections = collect($types)->mapWithKeys(
            fn (string $type): array => [str_replace('_', '-', $type) => 'standard']
        )->all();

        $summary = (new CartService($catalog, new CouponService))->store([
            'product_slug' => 'test-jersey',
            'quantity' => 4,
            'configuration_json' => json_encode(['selections' => $selections], JSON_THROW_ON_ERROR),
        ]);

        $item = $summary['items'][0];

        // Six $1 per-piece charges plus six $2 fixed-order charges.
        $this->assertEqualsWithDelta(9.00, $item['customization_unit_price'], 0.001);
        $this->assertEqualsWithDelta(60.00, $item['line_total'], 0.001);
    }

    public function test_size_specific_extra_charges_are_applied_per_selected_piece(): void
    {
        $product = $this->jerseyFixture();
        $product['jersey_roster']['enabled'] = false;
        $product['shipping_methods'] = [];
        $product['option_groups'] = [];
        $product['size_groups'][0]['sizes'] = [
            ['code' => 's', 'label' => 'S', 'price_delta' => 0],
            ['code' => 'm', 'label' => 'M', 'price_delta' => 2.50],
        ];

        $catalog = new class($product) extends ProductCatalogService
        {
            public function __construct(private readonly array $fixture) {}
            public function findBySlug(string $slug): ?array
            {
                return $slug === $this->fixture['slug'] ? $this->fixture : null;
            }
        };

        $summary = (new CartService($catalog, new CouponService))->store([
            'product_slug' => 'test-jersey',
            'quantity' => 4,
            'configuration_json' => json_encode([
                'quantities' => ['adult:s' => 1, 'adult:m' => 3],
            ], JSON_THROW_ON_ERROR),
        ]);

        $item = $summary['items'][0];
        $this->assertEqualsWithDelta(1.875, $item['customization_unit_price'], 0.001);
        $this->assertEqualsWithDelta(31.50, $item['line_total'], 0.001);
    }

    public function test_size_extra_charge_editor_uses_a_shared_component(): void
    {
        $form = file_get_contents(resource_path('views/admin/products/_form.blade.php'));
        $card = file_get_contents(resource_path('views/components/admin/product-size-group-card.blade.php'));
        $component = file_get_contents(resource_path('views/components/admin/size-extra-charge-fields.blade.php'));

        $this->assertStringContainsString('<x-admin.product-size-group-card />', $form);
        $this->assertStringContainsString('<x-admin.size-extra-charge-fields />', $card);
        $this->assertStringContainsString('has_size_extra_charges', $component);
        $this->assertStringContainsString('size_charges', $component);
        $this->assertStringContainsString('[code]', $component);
        $this->assertStringContainsString('[amount]', $component);
        $this->assertStringContainsString('(size, sizeIndex) in (group.sizes || [])', $component);
        $this->assertStringContainsString('setSizeChargeValue(group, size, $event.target.value)', $component);
        $this->assertStringNotContainsString('size_price_adjustments][${sizeCode(group, size)}', $component);

        $builder = file_get_contents(resource_path('views/components/storefront/product/builder.blade.php'));
        $label = file_get_contents(resource_path('views/components/storefront/product/size-charge-label.blade.php'));
        $this->assertStringContainsString('<x-storefront.product.size-charge-label', $builder);
        $this->assertStringContainsString(':amount="$size[\'price_delta\']"', $builder);
        $this->assertStringContainsString('Included', $label);
        $this->assertStringContainsString('/ piece', $label);

        $request = file_get_contents(app_path('Http/Requests/Admin/ProductFormRequest.php'));
        $controller = file_get_contents(app_path('Http/Controllers/Admin/ProductController.php'));
        $normalizer = file_get_contents(app_path('Support/ProductSizeExtraCharges.php'));
        $this->assertStringContainsString("size_groups.*.size_charges.*.amount", $request);
        $this->assertStringContainsString('ProductSizeExtraCharges::adjustments($groupData)', $controller);
        $this->assertStringContainsString("\$groupData['size_charges']", $normalizer);

        $this->assertStringContainsString("'size_price_adjustments' => \$group->sizes->flatMap", $form);
        $this->assertStringContainsString('ProductSizeExtraCharges::editorAdjustmentAliases', $form);
        $this->assertStringContainsString("'has_size_extra_charges' => \$group->sizes->contains", $form);
    }


    public function test_sample_request_is_server_authoritative_and_added_once_to_the_total(): void
    {
        $product = $this->jerseyFixture();
        $product['option_groups'] = [];
        $product['shipping_methods'] = [];
        $product['production_speeds'] = [];
        $product['jersey_roster']['enabled'] = false;
        $product['sample'] = ['available' => true, 'charge' => 12.50, 'charge_type' => 'fixed_order'];

        $catalog = new class($product) extends ProductCatalogService
        {
            public function __construct(private readonly array $fixture) {}
            public function findBySlug(string $slug): ?array
            {
                return $slug === $this->fixture['slug'] ? $this->fixture : null;
            }
        };

        $summary = (new CartService($catalog, new CouponService))->store([
            'product_slug' => 'test-jersey',
            'quantity' => 2,
            'configuration_json' => json_encode([
                'quantities' => ['adult:s' => 2],
                'sample_requested' => true,
            ], JSON_THROW_ON_ERROR),
        ]);

        $item = $summary['items'][0];
        $this->assertTrue($item['customization']['configuration']['sample_requested']);
        $this->assertTrue($item['customization']['sample']['requested']);
        $this->assertEqualsWithDelta(12.50, $item['customization']['sample']['charge'], 0.001);
        $this->assertEqualsWithDelta(12.50, $item['customization_total'], 0.001);
        $this->assertEqualsWithDelta(24.50, $item['line_total'], 0.001);

        // Start a new cart for the independent unavailable-sample scenario.
        (new CartService($catalog, new CouponService))->clear();
        $product['sample'] = ['available' => false, 'charge' => 999.00, 'charge_type' => 'fixed_order'];
        $catalogWithoutSample = new class($product) extends ProductCatalogService
        {
            public function __construct(private readonly array $fixture) {}
            public function findBySlug(string $slug): ?array
            {
                return $slug === $this->fixture['slug'] ? $this->fixture : null;
            }
        };

        $summary = (new CartService($catalogWithoutSample, new CouponService))->store([
            'product_slug' => 'test-jersey',
            'quantity' => 2,
            'configuration_json' => json_encode([
                'quantities' => ['adult:s' => 2],
                'sample_requested' => true,
            ], JSON_THROW_ON_ERROR),
        ]);

        $this->assertCount(1, $summary['items']);
        $item = $summary['items'][0];
        $this->assertFalse($item['customization']['configuration']['sample_requested']);
        $this->assertEqualsWithDelta(0.0, $item['customization_total'], 0.001);
        $this->assertEqualsWithDelta(12.0, $item['line_total'], 0.001);
    }

    public function test_sample_option_is_wired_through_admin_storefront_and_server_pricing(): void
    {
        $form = file_get_contents(resource_path('views/admin/products/_form.blade.php'));
        $builder = file_get_contents(resource_path('views/components/storefront/product/builder.blade.php'));
        $adminSample = file_get_contents(resource_path('views/components/admin/product-sample-settings.blade.php'));
        $storefrontSample = file_get_contents(resource_path('views/components/storefront/product/sample-option.blade.php'));
        $storefrontJs = file_get_contents(resource_path('js/storefront.js'));
        $cartService = file_get_contents(app_path('Services/Cart/CartService.php'));

        $this->assertStringContainsString('<x-admin.product-sample-settings', $form);
        $this->assertStringContainsString('name="sample_available"', $adminSample);
        $this->assertStringContainsString('name="sample_charge"', $adminSample);
        $this->assertStringContainsString('<x-storefront.product.sample-option :sample="$sample"', $builder);
        $this->assertStringContainsString('!empty($sample[\'available\'])', $builder);
        $this->assertStringContainsString('toggleSample($event.target.checked)', $storefrontSample);
        $this->assertStringContainsString(':checked="sampleRequested"', $storefrontSample);
        $this->assertStringContainsString('Sample Available', $storefrontSample);
        $this->assertStringContainsString('sample_requested', $storefrontJs);
        $this->assertStringContainsString("data_get(\$product, 'sample.charge'", $cartService);
    }

    public function test_live_sale_is_subtracted_from_the_exact_quantity_table_price_when_added_to_cart(): void
    {
        $product = $this->jerseyFixture();
        $product['slug'] = 'sale-table-jersey';
        $product['option_groups'] = [];
        $product['size_groups'] = [];
        $product['shipping_methods'] = [];
        $product['jersey_roster']['enabled'] = false;
        $product['price_tiers'] = [
            ['min' => 1, 'max' => 9, 'unit' => 5.05],
            ['min' => 10, 'max' => null, 'unit' => 4.05],
        ];
        $product['price_table'] = [
            'headers' => ['Quantity', 'Product Price'],
            'rows' => [['1-9', '$5.06'], ['10+', '$4.06']],
            'highlight_column' => 1,
            'price_tiers' => $product['price_tiers'],
        ];

        $catalog = new class($product) extends ProductCatalogService
        {
            public function __construct(private readonly array $fixture) {}

            public function findBySlug(string $slug): ?array
            {
                return $slug === $this->fixture['slug'] ? $this->fixture : null;
            }
        };
        // The actual sale service calculates this price against whichever
        // quantity bracket is selected, not the product card's starting price.
        $campaigns = new class extends SaleCampaignService
        {
            public function __construct() {}

            public function pricingForProduct(array $product, float $originalPrice): ?array
            {
                $salePrice = round($originalPrice * 0.8, 2);

                return ['sale_price' => $salePrice, 'discount_amount' => round($originalPrice - $salePrice, 2), 'discount_percentage' => 20];
            }
        };
        $cart = new CartService($catalog, new CouponService, $campaigns);
        $result = $cart->store([
            'product_slug' => 'sale-table-jersey',
            'quantity' => 10,
            'configuration_json' => json_encode(['order_quantity' => 10], JSON_THROW_ON_ERROR),
        ]);

        $item = $result['items'][0];
        $this->assertSame(4.06, $item['original_unit_price']);
        $this->assertSame(3.25, $item['unit_price']);
        $this->assertSame(32.50, $item['line_subtotal']);
        $this->assertSame(8.10, $item['offer_savings']);
        $this->assertSame('Sale', $item['offer_label']);

        // The two brackets are independent purchases; identical non-sized
        // configurations otherwise merge into the same cart line.
        $cart->clear();
        $otherBracket = $cart->store([
            'product_slug' => 'sale-table-jersey',
            'quantity' => 5,
            'configuration_json' => json_encode(['order_quantity' => 5], JSON_THROW_ON_ERROR),
        ]);
        $this->assertCount(1, $otherBracket['items']);
        $fivePieces = collect($otherBracket['items'])->firstWhere('quantity', 5);
        $this->assertNotNull($fivePieces);
        $this->assertSame(5.06, $fivePieces['original_unit_price']);
        $this->assertSame(4.05, $fivePieces['unit_price']);
    }

    public function test_unisex_size_chart_uses_scoped_price_in_cart_without_master_audience(): void
    {
        $product = $this->jerseyFixture();
        $product['slug'] = 'unisex-price-jersey';
        $product['pricing_gender'] = '';
        $product['option_groups'] = [];
        $product['shipping_methods'] = [];
        $product['jersey_roster']['enabled'] = false;
        $product['size_groups'] = [
            ['id' => 'unisex-size-chart', 'label' => 'Unisex Size Chart', 'audience' => null,
                'sizes' => [['code' => 'xs', 'label' => 'XS', 'price_delta' => 0]]],
            ['id' => 'youth-size-chart', 'label' => 'Youth Size Chart', 'audience' => 'custom',
                'sizes' => [['code' => '2t', 'label' => '2T', 'price_delta' => 0]]],
        ];
        $product['price_tiers'] = [['min' => 1, 'max' => 4, 'unit' => 4.57], ['min' => 5, 'max' => 11, 'unit' => 4.23]];
        $product['price_table'] = [
            'headers' => ['Quantity', 'Product Price'], 'rows' => [['1-4', '4.57'], ['5-11', '4.23']],
            'highlight_column' => 1, 'price_tiers' => $product['price_tiers'],
        ];
        $product['size_price_tables'] = [[
            'key' => 'gender:9', 'label' => 'Unisex', 'scope_type' => 'gender', 'match_token' => 'unisex',
            'headers' => ['Quantity', 'Product Price'], 'rows' => [['1-4', '4.55'], ['5-11', '4.55']],
            'highlight_column' => 1,
            'price_tiers' => [['min' => 1, 'max' => 4, 'unit' => 4.55], ['min' => 5, 'max' => 11, 'unit' => 4.55]],
        ]];
        $catalog = new class($product) extends ProductCatalogService
        {
            public function __construct(private readonly array $fixture) {}
            public function findBySlug(string $slug): ?array
            {
                return $slug === $this->fixture['slug'] ? $this->fixture : null;
            }
        };
        $cart = new CartService($catalog, new CouponService);
        $result = $cart->store([
            'product_slug' => $product['slug'], 'quantity' => 5,
            'configuration_json' => json_encode(['quantities' => ['unisex-size-chart:xs' => 5]], JSON_THROW_ON_ERROR),
        ]);
        $item = $result['items'][0];
        $this->assertSame('gender:9', $item['customization']['configuration']['size_price_key']);
        $this->assertEqualsWithDelta(4.55, $item['unit_price'], 0.001);
        $this->assertEqualsWithDelta(22.75, $item['line_subtotal'], 0.001);

        $cart->clear();
        $result = $cart->store([
            'product_slug' => $product['slug'], 'quantity' => 5,
            'configuration_json' => json_encode(['quantities' => ['youth-size-chart:2t' => 5], 'size_price_key' => 'gender:9'], JSON_THROW_ON_ERROR),
        ]);
        $item = $result['items'][0];
        $this->assertArrayNotHasKey('size_price_key', $item['customization']['configuration']);
        $this->assertEqualsWithDelta(4.23, $item['unit_price'], 0.001);
        $this->assertEqualsWithDelta(21.15, $item['line_subtotal'], 0.001);
    }

    public function test_review_estimate_matches_the_cart_after_submitting_the_real_product_form(): void
    {
        $product = $this->jerseyFixture();
        $product['option_groups'] = [
            ['id' => 'collar', 'label' => 'Neck & Collar', 'type' => 'select', 'display_mode' => 'customer', 'required' => false,
                'values' => [['id' => 'plain', 'label' => 'Plain', 'price_delta' => 0, 'charge_type' => 'included', 'default' => true],
                    ['id' => 'v', 'label' => 'V-neck', 'price_delta' => 1.25, 'charge_type' => 'per_unit']]],
            ['id' => 'placements', 'label' => 'Placements', 'type' => 'checkbox', 'display_mode' => 'customer', 'required' => false, 'maximum_selections' => 3,
                'values' => [['id' => 'front', 'label' => 'Front', 'price_delta' => 2, 'charge_type' => 'fixed_order'],
                    ['id' => 'back', 'label' => 'Back', 'price_delta' => .50, 'charge_type' => 'per_unit'],
                    ['id' => 'logo', 'label' => 'Logo', 'price_delta' => 9, 'charge_type' => 'included']]],
        ];
        $product['jersey_roster']['enabled'] = false;
        $product['size_groups'][0]['sizes'][1]['price_delta'] = 2.50;
        $product['sample'] = ['available' => true, 'charge' => 12.50, 'charge_type' => 'fixed_order'];
        $product['production_speeds'] = [['id' => 'std', 'label' => 'Standard', 'minimum_quantity' => 1, 'minimum_days' => 1, 'maximum_days' => 2, 'price_delta' => 0.50]];
        $product['shipping_methods'] = [['id' => 'delivery', 'label' => 'Delivery', 'charge_type' => 'fixed_order', 'price_delta' => 8, 'default' => true]];
        $this->app->instance(ProductCatalogService::class, new class ($product) extends ProductCatalogService {
            public function __construct(private readonly array $fixture) {}
            public function findBySlug(string $slug): ?array { return $slug === $this->fixture['slug'] ? $this->fixture : null; }
            public function findFullBySlug(string $slug): ?array { return $this->findBySlug($slug); }
        });

        $this->post(route('cart.items.store'), [
            'product_slug' => $product['slug'],
            'quantity' => 4,
            'configuration_json' => json_encode([
                'quantities' => ['adult:s' => 1, 'adult:m' => 3],
                'sample_requested' => true,
                'shipping_method' => 'delivery',
            ], JSON_THROW_ON_ERROR),
        ])->assertSessionHasNoErrors()->assertRedirect(route('cart.index'));

        $items = app(CartService::class)->summary()['items'];
        $this->assertCount(1, $items);
        $line = $items[0];
        // 4 × $6 base, 3 × $2.50 size extra, $12.50 fixed sample, 4 × $0.50
        // production and $8 delivery; equivalent browser-factory test is in tests/frontend.
        $this->assertEquals(6, $line['unit_price']);
        $this->assertEquals(24, $line['line_subtotal']);
        $this->assertEquals(22, $line['customization_total']);
        $this->assertEquals(8, $line['product_shipping_total']);
        $this->assertEquals(54, $line['line_total']);
        // Unlike a browser, the test HTTP client does not automatically replay
        // the guest session cookie. Preserve the actual session for the second POST.
        $guestSession = session()->getId();
        $this->withCookie(config('session.cookie'), $guestSession);

        $this->post(route('cart.items.store'), [
            'product_slug' => $product['slug'], 'quantity' => 4,
            'configuration_json' => json_encode([
                'quantities' => ['adult:s' => 1, 'adult:m' => 3], 'sample_requested' => true,
                'shipping_method' => 'delivery', 'selections' => ['collar' => 'v'],
                'multi_selections' => ['placements' => ['front', 'back', 'logo']],
            ], JSON_THROW_ON_ERROR),
        ])->assertSessionHasNoErrors()->assertRedirect(route('cart.index'));
        $cart = app(CartService::class);
        $all = $cart->items(); // Per-product estimates, before consolidating the order's shipment.
        $this->assertSame($guestSession, session()->getId());
        $this->assertCount(2, $all);
        $this->assertCount(2, collect($all)->pluck('key')->unique());
        $this->assertEquals(54, collect($all)->firstWhere('key', $line['key'])['line_total']);
        $charged = collect($all)->first(fn ($item) => data_get($item, 'customization.configuration.selections.collar') === 'v');
        $this->assertNotNull($charged);
        // V-neck $5, Front $2 once, Back $2, size $7.50, sample $12.50;
        // included Logo adds nothing. Production +$2, shipping +$8.
        $this->assertEquals(6, $charged['unit_price']);
        $this->assertEquals(24, $charged['line_subtotal']);
        $this->assertEquals(31, $charged['customization_total']);
        $this->assertEquals(8, $charged['product_shipping_total']);
        $this->assertEquals(63, $charged['line_total']);

        // Across both products, the fixed $8 delivery is a shipment charge,
        // not a fee per line. The first/last line receiving it is immaterial.
        $combined = $cart->summary();
        $this->assertCount(2, $combined['items']);
        $this->assertEquals(101, $combined['merchandise_total']);
        $this->assertEquals(8, $combined['product_shipping_total']);
        $this->assertEquals(109, $combined['total']);
        $this->assertEquals(109, collect($combined['items'])->sum('line_total'));
    }

    private function jerseyFixture(): array
    {
        return [
            'slug' => 'test-jersey',
            'title' => 'Test Jersey',
            'short_title' => 'Test Jersey',
            'summary' => '',
            'sku' => 'TEST-1',
            'category' => 'Jerseys',
            'sport' => 'Baseball',
            'image' => '/x.jpg',
            'alt' => '',
            'url' => '/product/test-jersey',
            'base_price' => 6,
            'price' => 'From $6',
            'minimum_quantity' => 1,
            'maximum_quantity' => 100,
            'is_customizable' => true,
            'track_inventory' => false,
            'allow_backorder' => true,
            'product_profile' => 'jersey',
            'price_tiers' => [['min' => 1, 'max' => null, 'unit' => 6]],
            'option_groups' => [
                [
                    'id' => 'fabric',
                    'label' => 'Fabric',
                    'type' => 'select',
                    'display_mode' => 'fixed',
                    'fixed_value_code' => 'nba',
                    'required' => false,
                    'values' => [
                        ['id' => 'nba', 'label' => 'NBA', 'price_delta' => 0, 'charge_type' => 'included', 'default' => true],
                        ['id' => 'mesh', 'label' => 'Mesh', 'price_delta' => 1, 'charge_type' => 'per_unit', 'default' => false],
                    ],
                ],
                [
                    'id' => 'imprint',
                    'label' => 'Imprint',
                    'type' => 'checkbox',
                    'display_mode' => 'customer',
                    'required' => true,
                    'minimum_selections' => 1,
                    'maximum_selections' => 2,
                    'values' => [
                        ['id' => 'front', 'label' => 'Front', 'price_delta' => .5, 'charge_type' => 'per_unit', 'default' => false],
                    ],
                ],
            ],
            'size_groups' => [[
                'id' => 'adult',
                'label' => 'Adult',
                'sizes' => [
                    ['code' => 's', 'label' => 'S', 'price_delta' => 0],
                    ['code' => 'm', 'label' => 'M', 'price_delta' => 0],
                ],
            ]],
            'artwork_methods' => [],
            'production_speeds' => [],
            'shipping_methods' => [[
                'id' => 'urgent',
                'label' => 'Urgent',
                'price_delta' => 10,
                'charge_type' => 'fixed_order',
                'default' => true,
            ]],
            'jersey_roster' => [
                'enabled' => true,
                'optional' => false,
                'fields' => [[
                    'key' => 'name',
                    'label' => 'Name',
                    'type' => 'text',
                    'max_length' => 20,
                    'required' => true,
                    'enabled' => true,
                ]],
            ],
        ];
    }
    public function test_size_charge_edit_hydration_and_sidebar_state_are_stable_across_navigation(): void
    {
        $form = file_get_contents(resource_path('views/admin/products/_form.blade.php'));
        $adminJs = file_get_contents(resource_path('js/admin.js'));
        $layout = file_get_contents(resource_path('views/components/layouts/admin.blade.php'));

        $this->assertStringContainsString('editorAdjustmentAliases', $form);
        $this->assertStringContainsString('sizeChargeKeys(group, size)', $adminJs);
        $this->assertStringContainsString('sizeChargeAmount(group, size)', $adminJs);
        $this->assertStringContainsString('<x-admin.sidebar-prepaint-state />', $layout);
        $this->assertStringContainsString('<x-admin.sidebar-scroll-restore />', $layout);
    }

}
