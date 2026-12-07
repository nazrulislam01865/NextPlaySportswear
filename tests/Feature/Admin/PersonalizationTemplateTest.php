<?php

namespace Tests\Feature\Admin;

use App\Models\ArtworkPreference;
use App\Models\Category;
use App\Models\PersonalizationTemplate;
use App\Models\Product;
use App\Models\User;
use App\Support\AdminRbac;
use App\Support\ProductRoster;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PersonalizationTemplateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        AdminRbac::syncDefaults(true);
    }

    public function test_wizard_creates_leaf_category_template_and_publishes_configured_fields(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $root = $this->category('Headwear');
        $leaf = $this->category('Custom Caps', $root);

        $this->actingAs($admin, 'admin')->get(route('admin.personalization-templates.index'))->assertOk();
        $this->actingAs($admin, 'admin')->post(route('admin.personalization-templates.store'), $this->basic($leaf))
            ->assertRedirect();

        $template = PersonalizationTemplate::query()->firstOrFail();
        $this->assertFalse($template->is_published);
        $this->assertSame($leaf->id, $template->category_id);

        $this->actingAs($admin, 'admin')->put(route('admin.personalization-templates.fields.update', $template), [
            'fields' => [
                ['key' => 'custom_text', 'label' => 'Custom Text', 'type' => 'text', 'placeholder' => 'Enter text', 'max_length' => 20, 'required' => '1', 'enabled' => '1'],
                ['key' => 'custom_number', 'label' => 'Custom Number', 'type' => 'number', 'placeholder' => 'Enter number', 'max_length' => 4, 'required' => '0', 'enabled' => '1'],
            ],
        ])->assertRedirect(route('admin.personalization-templates.preview', $template));
        $this->actingAs($admin, 'admin')->post(route('admin.personalization-templates.publish', $template))
            ->assertRedirect(route('admin.personalization-templates.index'));

        $template->refresh();
        $this->assertTrue($template->is_published);
        $this->assertCount(2, $template->fields);
        $this->assertSame('custom_number', $template->fields[1]['key']);
        // Regression: the index must compile and render populated template rows,
        // including their conditional Preview and Delete actions.
        $this->actingAs($admin, 'admin')
            ->get(route('admin.personalization-templates.index'))
            ->assertOk()
            ->assertSee('Custom Text &amp; Number (Caps)', false)
            ->assertSee('1.40 Personalization Templates');


        $product = new Product(['jersey_roster_enabled' => true, 'jersey_roster_optional' => false]);
        $product->setRelation('personalizationTemplate', $template);
        $roster = ProductRoster::forProduct($product);
        $this->assertSame('Custom Text & Number', $roster['title']);
        $this->assertSame('Use the same text & number for all items', $roster['shared_entry_label']);
        $this->assertSame('Custom Text', $roster['fields'][0]['label']);
    }

    public function test_additional_fields_are_configured_and_required_fields_remain_primary(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $leaf = $this->category('Jerseys');
        $this->actingAs($admin, 'admin')->post(route('admin.personalization-templates.store'), $this->basic($leaf))->assertRedirect();
        $template = PersonalizationTemplate::query()->firstOrFail();
        $this->put(route('admin.personalization-templates.fields.update', $template), ['fields' => [
            ['key' => 'name', 'label' => 'Player Name', 'type' => 'text', 'max_length' => 60, 'required' => 1, 'enabled' => 1, 'additional' => 1],
            ['key' => 'notes', 'label' => 'Individual Design Instructions', 'type' => 'textarea', 'max_length' => 250, 'required' => 0, 'enabled' => 1, 'additional' => 1],
            ['key' => 'logo', 'label' => 'Individual Artwork / Logo', 'type' => 'file', 'required' => 0, 'enabled' => 1, 'additional' => 1],
        ]])->assertRedirect(route('admin.personalization-templates.preview', $template));
        $template->refresh();
        $this->assertFalse($template->fields[0]['additional']);
        $this->assertTrue($template->fields[1]['additional']);
        $this->assertSame('textarea', $template->fields[1]['type']);
        $this->assertTrue($template->fields[2]['additional']);
        $this->post(route('admin.personalization-templates.publish', $template))->assertRedirect();
        $product = new Product(['jersey_roster_enabled' => true, 'jersey_roster_optional' => false]);
        $product->setRelation('personalizationTemplate', $template->refresh());
        $roster = ProductRoster::forProduct($product);
        $this->assertTrue($roster['optional']);
        $this->assertTrue($roster['fields'][0]['required']);
        $this->assertTrue($roster['fields'][1]['additional']);
    }

    public function test_multiple_selected_templates_keep_distinct_customer_section_titles_and_field_keys(): void
    {
        $product = new Product(['jersey_roster_enabled' => true, 'jersey_roster_optional' => false]);
        $text = new PersonalizationTemplate([
            'section_title' => 'Cap Text', 'name' => 'Text', 'is_active' => true, 'is_published' => true,
            'shared_entry_enabled' => true,
            'fields' => [['key' => 'name', 'label' => 'Text', 'enabled' => true, 'type' => 'text']],
        ]);
        $text->id = 12;
        $number = new PersonalizationTemplate([
            'section_title' => 'Custom Number', 'name' => 'Number', 'is_active' => true, 'is_published' => true,
            'shared_entry_enabled' => false,
            'fields' => [['key' => 'name', 'label' => 'Number', 'enabled' => true, 'type' => 'number']],
        ]);
        $number->id = 19;
        $product->setRelation('personalizationTemplates', collect([$text, $number]));
        $settings = ProductRoster::forProduct($product);

        $this->assertSame('Item Personalization', $settings['title']);
        $this->assertSame(['Cap Text', 'Custom Number'], array_column($settings['sections'], 'title'));
        $this->assertSame(['t12__name', 't19__name'], array_column($settings['fields'], 'key'));
        $this->assertFalse($settings['shared_entry_enabled']);
    }

    public function test_product_template_picker_shows_master_data_without_product_category_selection(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $caps = $this->category('Custom Caps');
        $jerseys = $this->category('Basketball Jerseys');

        PersonalizationTemplate::query()->create($this->basic($caps) + [
            'is_active' => true, 'is_published' => true,
            'fields' => [['key' => 'cap_text', 'label' => 'Custom Text', 'type' => 'text',
                'max_length' => 30, 'required' => true, 'enabled' => true]],
        ]);
        PersonalizationTemplate::query()->create(array_merge($this->basic($jerseys), [
            'name' => 'Jersey Initials', 'section_title' => 'Jersey Text',
            'is_active' => true, 'is_published' => false,
            'fields' => [['key' => 'initials', 'label' => 'Initials', 'type' => 'text',
                'max_length' => 8, 'required' => false, 'enabled' => true]],
        ]));

        // Both category-organized templates must be in the same picker even
        // though a new product has not yet selected its own category.
        $this->actingAs($admin, 'admin')->get(route('admin.products.create'))
            ->assertOk()
            ->assertSee('Add Personalization Template')
            ->assertSee('All template categories')
            ->assertSee('Jersey Initials')
            ->assertSee('Custom Text')
            ->assertDontSee('Choose a product category in Basics to see its templates.');
    }

    public function test_personalization_form_and_filters_use_searchable_controls_and_field_errors(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $leaf = $this->category('Custom Caps');
        $this->actingAs($admin, 'admin')->get(route('admin.personalization-templates.create'))
            ->assertOk()->assertSee('Search categories...')->assertSee('pt-select-trigger')
            ->assertDontSee('Internal reusable template name');
        $this->actingAs($admin, 'admin')->get(route('admin.personalization-templates.index'))
            ->assertOk()->assertSee('Clear filters')->assertSee('Search by template name or field...');
        $this->actingAs($admin, 'admin')->from(route('admin.personalization-templates.create'))
            ->post(route('admin.personalization-templates.store'), array_merge($this->basic($leaf), ['category_id' => '', 'name' => '']))
            ->assertSessionHasErrors(['category_id', 'name']);
        $this->assertSame(0, PersonalizationTemplate::query()->count());
    }

    public function test_parent_category_cannot_be_used_and_duplicate_field_keys_are_rejected(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $parent = $this->category('Sports Uniforms');
        $leaf = $this->category('Basketball Jerseys', $parent);

        $this->actingAs($admin, 'admin')->post(route('admin.personalization-templates.store'), $this->basic($parent))
            ->assertSessionHasErrors('category_id');
        $template = PersonalizationTemplate::query()->create($this->basic($leaf) + ['is_published' => false, 'fields' => []]);
        $this->actingAs($admin, 'admin')->put(route('admin.personalization-templates.fields.update', $template), [
            'fields' => [
                ['key' => 'name', 'label' => 'Name', 'type' => 'text', 'max_length' => 10, 'required' => 0, 'enabled' => 1],
                ['key' => 'name', 'label' => 'Name 2', 'type' => 'text', 'max_length' => 10, 'required' => 0, 'enabled' => 1],
            ],
        ])->assertSessionHasErrors('fields');
        $this->assertSame([], $template->fresh()->fields);
    }

    public function test_unassigned_template_draft_can_be_copied_and_view_only_user_cannot_publish(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $category = $this->category('Headwear');
        $template = PersonalizationTemplate::query()->create($this->basic($category) + [
            'is_published' => false,
            'fields' => [['key' => 'text', 'label' => 'Text', 'type' => 'text', 'max_length' => 10, 'required' => false, 'enabled' => true]],
        ]);

        $this->actingAs($admin, 'admin')->post(route('admin.personalization-templates.duplicate', $template))
            ->assertRedirect();
        $this->assertSame(2, PersonalizationTemplate::query()->count());
        $this->assertFalse(PersonalizationTemplate::query()->latest('id')->firstOrFail()->is_published);

        $viewer = User::factory()->create(['role' => 'catalog_manager', 'is_active' => true]);
        $role = \App\Models\AdminRole::query()->where('slug', 'catalog_manager')->firstOrFail();
        $role->permissions()->detach(\App\Models\AdminPermission::query()->where('key', 'customization.manage')->value('id'));
        $this->actingAs($viewer, 'admin')->post(route('admin.personalization-templates.publish', $template))
            ->assertForbidden();
    }

    public function test_pantone_selector_searches_only_active_master_colors_by_name_code_and_hex_without_a_100_item_cap(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $leaf = $this->category('Custom Socks');
        $template = PersonalizationTemplate::query()->create($this->basic($leaf) + [
            'fields' => [], 'is_published' => false,
        ]);
        for ($i = 1; $i <= 125; $i++) {
            ArtworkPreference::query()->create([
                'type' => ArtworkPreference::PANTONE,
                'name' => 'Pantone Shade '.str_pad((string) $i, 3, '0', STR_PAD_LEFT),
                'code' => 'PANTONE-'.$i,
                'hex_color' => '#'.strtoupper(str_pad(dechex($i), 6, '0', STR_PAD_LEFT)),
                'is_active' => true,
                'sort_order' => $i,
            ]);
        }
        ArtworkPreference::query()->create([
            'type' => ArtworkPreference::PANTONE, 'name' => 'Pantone Hidden',
            'code' => 'HIDDEN-999', 'hex_color' => '#AABBCC', 'is_active' => false,
        ]);
        ArtworkPreference::query()->create([
            'type' => ArtworkPreference::STYLE, 'name' => 'Pantone Not A Color',
            'code' => 'STYLE-999', 'is_active' => true,
        ]);
        $url = route('admin.personalization-templates.pantones.search', $template);
        $this->actingAs($admin, 'admin')->getJson($url)->assertOk()
            ->assertJsonCount(30, 'colors')->assertJsonPath('has_more', true);
        $this->actingAs($admin, 'admin')->getJson($url.'?page=4')->assertOk()
            ->assertJsonCount(30, 'colors')->assertJsonPath('has_more', true);
        $this->actingAs($admin, 'admin')->getJson($url.'?page=5')->assertOk()
            ->assertJsonCount(5, 'colors')->assertJsonPath('has_more', false);
        $this->actingAs($admin, 'admin')->getJson($url.'?q=PANTONE-124')->assertOk()
            ->assertJsonCount(1, 'colors')->assertJsonPath('colors.0.name', 'Pantone Shade 124');
        $this->actingAs($admin, 'admin')->getJson($url.'?q=Shade%20045')->assertOk()
            ->assertJsonCount(1, 'colors')->assertJsonPath('colors.0.code', 'PANTONE-45');
        $this->actingAs($admin, 'admin')->getJson($url.'?q=%2300007D')->assertOk()
            ->assertJsonCount(1, 'colors')->assertJsonPath('colors.0.code', 'PANTONE-125');
        $this->actingAs($admin, 'admin')->getJson($url.'?q=HIDDEN')->assertOk()->assertJsonCount(0, 'colors');
        $this->actingAs($admin, 'admin')->get(route('admin.personalization-templates.fields', $template))
            ->assertOk()->assertSee('Search Pantone name, code, shade or HEX')
            ->assertDontSee('No colors are configured for this product family');
    }

    public function test_personalization_color_field_only_saves_selected_active_pantones_and_keeps_existing_preview_format(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $template = PersonalizationTemplate::query()->create($this->basic($this->category('Socks')) + [
            'fields' => [], 'is_published' => false,
        ]);
        $pantone = ArtworkPreference::query()->create([
            'type' => ArtworkPreference::PANTONE, 'name' => 'Warm Coral',
            'code' => 'P-16-1546', 'hex_color' => '#E76A54', 'is_active' => true,
        ]);
        $inactive = ArtworkPreference::query()->create([
            'type' => ArtworkPreference::PANTONE, 'name' => 'Inactive',
            'code' => 'P-INVALID', 'hex_color' => '#000000', 'is_active' => false,
        ]);
        $url = route('admin.personalization-templates.fields.update', $template);
        $field = [
            'key' => 'sock_color', 'label' => 'Color', 'type' => 'color',
            'color_options' => json_encode([$pantone->id]), 'required' => 0, 'enabled' => 1,
        ];
        $this->actingAs($admin, 'admin')->put($url, ['fields' => [$field]])
            ->assertRedirect(route('admin.personalization-templates.preview', $template));
        $saved = $template->fresh()->fields[0]['color_options'][0];
        $this->assertSame($pantone->id, $saved['id']);
        $this->assertSame('Warm Coral', $saved['name']);
        $this->assertSame('P-16-1546', $saved['code']);
        $this->assertSame('#E76A54', $saved['hex']);
        $this->actingAs($admin, 'admin')->get(route('admin.personalization-templates.fields', $template))
            ->assertOk()->assertSee('Warm Coral');
        $this->actingAs($admin, 'admin')->put($url, ['fields' => [array_merge($field, [
            'color_options' => json_encode([$inactive->id]),
        ])]])->assertSessionHasErrors('fields.0.color_options');
        $this->actingAs($admin, 'admin')->put($url, ['fields' => [array_merge($field, [
            'color_options' => json_encode([999999]),
        ])]])->assertSessionHasErrors('fields.0.color_options');
        $this->assertSame($pantone->id, $template->fresh()->fields[0]['color_options'][0]['id']);
    }

    public function test_artwork_field_group_is_saved_independently_and_uses_existing_category_assignment(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $category = $this->category('Custom Jerseys');
        $individual = [['key' => 'player_name', 'label' => 'Player name', 'type' => 'text', 'max_length' => 60, 'required' => false, 'enabled' => true]];
        $template = PersonalizationTemplate::query()->create($this->basic($category) + ['is_published' => true, 'fields' => $individual]);
        $artworkUrl = route('admin.personalization-templates.fields.update', ['personalizationTemplate' => $template, 'group' => 'artwork']);
        $artworkEditor = route('admin.personalization-templates.fields', ['personalizationTemplate' => $template, 'group' => 'artwork']);
        $fields = [
            ['key' => 'team', 'label' => 'Club name', 'type' => 'text', 'placeholder' => 'Your team', 'max_length' => 80, 'required' => 1, 'enabled' => 1, 'group_label' => 'Shared details', 'width' => 'full'],
            ['key' => 'logo', 'label' => 'Club logo', 'type' => 'image', 'required' => 0, 'enabled' => 1, 'group_label' => 'Files', 'width' => 'half', 'accepted_types' => 'png,jpeg,png', 'max_files' => 3, 'max_file_size_mb' => 8, 'help_text' => 'Upload clear images'],
            ['key' => 'notes', 'label' => 'Instructions', 'type' => 'textarea', 'max_length' => 200, 'required' => 0, 'enabled' => 1, 'width' => 'full'],
        ];
        $this->actingAs($admin, 'admin')->get($artworkEditor)->assertOk()->assertSee('Artwork &amp; Design Fields', false)->assertSee('Maximum files');
        $this->put($artworkUrl, ['field_group' => 'artwork', 'fields' => $fields])->assertRedirect(route('admin.personalization-templates.preview', $template));
        $template->refresh();
        $this->assertSame($individual, $template->fields);
        $this->assertSame($category->id, $template->category_id);
        $this->assertTrue($template->is_published);
        $this->assertSame(['team', 'logo', 'notes'], array_column($template->artwork_fields, 'key'));
        $this->assertSame(['png', 'jpeg'], $template->artwork_fields[1]['accepted_types']);
        $this->assertSame(8, $template->artwork_fields[1]['max_file_size_mb']);
        $this->assertSame(3, $template->artwork_fields[1]['max_files']);
        $this->assertSame('half', $template->artwork_fields[1]['width']);
        $this->assertSame('Files', $template->artwork_fields[1]['group_label']);
        $this->assertSame('Upload clear images', $template->artwork_fields[1]['help_text']);
        $savedArtwork = $template->artwork_fields;
        $this->get(route('admin.personalization-templates.preview', $template))->assertOk()->assertSee('Club logo');
        $this->get(route('admin.personalization-templates.index', ['q' => 'Club logo']))->assertOk()->assertSee('Club logo');
        $this->put(route('admin.personalization-templates.fields.update', $template), ['fields' => $individual])->assertRedirect();
        $this->assertSame($savedArtwork, $template->fresh()->artwork_fields);
        $product = new Product(['jersey_roster_enabled' => true]);
        $product->setRelation('personalizationTemplate', $template->fresh());
        $this->assertSame(['player_name'], array_column(ProductRoster::forProduct($product)['fields'], 'key'));
        $this->post(route('admin.personalization-templates.duplicate', $template))->assertRedirect();
        $this->assertSame($savedArtwork, PersonalizationTemplate::query()->latest('id')->firstOrFail()->artwork_fields);
    }

    public function test_artwork_field_limits_and_scope_are_validated_and_failed_saves_keep_both_groups(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $template = PersonalizationTemplate::query()->create($this->basic($this->category('Custom Towels')) + ['is_published' => false, 'fields' => [], 'artwork_fields' => []]);
        $url = route('admin.personalization-templates.fields.update', ['personalizationTemplate' => $template, 'group' => 'artwork']);
        $field = ['key' => 'logo', 'label' => 'Logo', 'type' => 'image', 'required' => 0, 'enabled' => 1, 'accepted_types' => 'png', 'max_files' => 2, 'max_file_size_mb' => 5];
        $this->actingAs($admin, 'admin')->put($url, ['field_group' => 'artwork', 'fields' => [$field]])->assertRedirect(route('admin.personalization-templates.preview', $template));
        $saved = $template->fresh()->artwork_fields;
        foreach ([['accepted_types' => 'exe'], ['accepted_types' => 'pdf'], ['accepted_types' => ''], ['max_files' => 13], ['max_file_size_mb' => 26], ['width' => 'arbitrary']] as $invalid) {
            $property = array_key_first($invalid);
            $this->put($url, ['field_group' => 'artwork', 'fields' => [array_replace($field, $invalid)]])->assertSessionHasErrors('fields.0.'.$property);
            $this->assertSame($saved, $template->fresh()->artwork_fields);
        }
        $this->put($url, ['field_group' => 'artwork', 'fields' => [$field, $field]])->assertSessionHasErrors('fields');
        $this->put($url, ['field_group' => 'individual', 'fields' => [$field]])->assertStatus(422);
        $this->put($url, ['field_group' => 'artwork'])->assertSessionHasErrors('fields');
        $this->assertSame($saved, $template->fresh()->artwork_fields);
        $this->assertSame([], $template->fresh()->fields);
        $this->get(route('admin.personalization-templates.preview', $template))->assertOk()->assertSee('This template contains shared artwork fields only');
        $this->post(route('admin.personalization-templates.publish', $template))->assertRedirect(route('admin.personalization-templates.index'));
        $this->assertTrue($template->fresh()->artwork_usable);
        $this->assertFalse($template->fresh()->usable);
        $this->put($url, ['field_group' => 'artwork', 'fields_ready' => '1'])->assertRedirect();
        $this->assertSame([], $template->fresh()->artwork_fields);
    }

    public function test_both_field_groups_save_together_and_invalid_group_cannot_partially_write(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $template = PersonalizationTemplate::query()->create($this->basic($this->category('Shared customisation')) + ['is_published' => false, 'fields' => [], 'artwork_fields' => []]);
        $url = route('admin.personalization-templates.fields.update', $template);
        $individual = ['key' => 'notes', 'label' => 'Item notes', 'type' => 'text', 'max_length' => 60, 'required' => false, 'enabled' => true];
        $artwork = ['key' => 'logo', 'label' => 'Team logo', 'type' => 'image', 'required' => true, 'enabled' => true, 'accepted_types' => 'png', 'max_files' => 2, 'max_file_size_mb' => 5, 'width' => 'half'];
        $groups = ['individual' => [$individual], 'artwork' => [$artwork]];
        $this->actingAs($admin, 'admin')->put($url, ['field_group' => 'individual', 'active_field_group' => 'artwork', 'field_groups_json' => json_encode($groups)])->assertRedirect(route('admin.personalization-templates.preview', $template));
        $template->refresh();
        $this->assertTrue($template->fields[0]['additional']);
        $this->assertSame('half', $template->artwork_fields[0]['width']);
        $before = [$template->fields, $template->artwork_fields];
        $groups['individual'][0]['label'] = 'Changed';
        $groups['artwork'][0]['accepted_types'] = 'exe';
        $this->put($url, ['field_group' => 'individual', 'field_groups_json' => json_encode($groups)])->assertSessionHasErrors('artwork.fields.0.accepted_types');
        $template->refresh();
        $this->assertSame($before, [$template->fields, $template->artwork_fields]);
    }

    public function test_text_and_multiline_character_limits_can_exceed_250_in_both_groups(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $template = PersonalizationTemplate::query()->create($this->basic($this->category('Long customisation text')) + ['is_published' => false, 'fields' => [], 'artwork_fields' => []]);
        $url = route('admin.personalization-templates.fields.update', $template);
        $fields = [
            ['key' => 'text', 'label' => 'Long text', 'type' => 'text', 'max_length' => 1000, 'required' => false, 'enabled' => true],
            ['key' => 'notes', 'label' => 'Long notes', 'type' => 'textarea', 'max_length' => 5000, 'required' => false, 'enabled' => true],
        ];
        $groups = ['individual' => $fields, 'artwork' => $fields];
        $this->actingAs($admin, 'admin')->put($url, ['field_groups_json' => json_encode($groups)])->assertRedirect(route('admin.personalization-templates.preview', $template));
        $template->refresh();
        $this->assertSame([1000, 5000], array_column($template->fields, 'max_length'));
        $this->assertSame([1000, 5000], array_column($template->artwork_fields, 'max_length'));
        $this->assertSame(str_repeat('a', 1000), \App\Support\ArtworkFieldSettings::normalizeValue($template->artwork_fields[0], str_repeat('a', 1000)));
        $this->assertNull(\App\Support\ArtworkFieldSettings::normalizeValue($template->artwork_fields[0], str_repeat('a', 1001)));
        $groups['artwork'][1]['max_length'] = 0;
        $this->put($url, ['field_groups_json' => json_encode($groups)])->assertSessionHasErrors('artwork.fields.1.max_length');
        $this->assertSame([1000, 5000], array_column($template->fresh()->artwork_fields, 'max_length'));
    }

    public function test_multiple_artwork_templates_keep_same_named_fields_and_legacy_snapshots_distinct(): void
    {
        $product = new Product;
        $templates = collect([11, 22])->map(function ($id) {
            $template = new PersonalizationTemplate(['name' => 'Artwork '.$id, 'is_active' => true, 'is_published' => true, 'artwork_fields' => [['key' => 'logo', 'label' => 'Logo '.$id, 'type' => 'image', 'enabled' => true]]]);
            $template->id = $id;
            return $template;
        });
        $product->setRelation('artworkTemplates', $templates);
        $settings = \App\Support\ArtworkFieldSettings::forProduct($product);
        $this->assertSame(['t11__logo', 't22__logo'], array_column($settings['fields'], 'key'));
        $files = [['artwork_template_id' => 11, 'artwork_field_key' => 'logo', 'original_name' => 'first.png'], ['artwork_template_id' => 22, 'artwork_field_key' => 'logo', 'original_name' => 'second.png']];
        $snapshot = \App\Support\ArtworkFieldSettings::snapshot($settings, [], $files);
        $this->assertSame(['first.png'], $snapshot['fields']['t11__logo']['value']);
        $this->assertSame(['second.png'], $snapshot['fields']['t22__logo']['value']);
        $legacy = ['template_id' => 22, 'fields' => ['logo' => ['value' => ['old.png']]]];
        $this->assertSame(['old.png'], \App\Support\ArtworkFieldSettings::savedValue($settings, $settings['fields'][1], $legacy));
        $this->assertNull(\App\Support\ArtworkFieldSettings::savedValue($settings, $settings['fields'][0], $legacy));
    }

    private function basic(Category $category): array
    {
        return [
            'category_id' => $category->id, 'name' => 'Custom Text & Number (Caps)',
            'section_title' => 'Custom Text & Number',
            'description' => 'Add custom text and a number to your item.',
            'shared_entry_label' => 'Use the same text & number for all items',
            'shared_entry_enabled' => true, 'is_active' => true,
        ];
    }

    private function category(string $name, ?Category $parent = null): Category
    {
        return Category::query()->create([
            'parent_id' => $parent?->id, 'name' => $name,
            // Required by the existing categories schema; this is a fixture,
            // not a change to production category constraints.
            'description' => '', 'image_url' => '', 'image_alt' => '',
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(8)),
            'display_type' => 'collection', 'category_type' => 'standard',
            'page_template' => 'product_grid', 'status' => 'active',
            'is_active' => true, 'is_visible_in_catalog' => true, 'is_visible_in_menu' => true,
        ]);
    }
}
