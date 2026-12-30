<?php

namespace App\Http\Requests\Admin;

use App\Models\Category;
use App\Rules\SafePublicUrl;
use App\Support\HomepageSectionRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Validation\Validator;

class HomepageSectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'title' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:3000'],
            'primary_label' => ['nullable', 'string', 'max:160'],
            'primary_url' => ['nullable', 'string', 'max:2048', new SafePublicUrl()],
            'secondary_label' => ['nullable', 'string', 'max:160'],
            'secondary_url' => ['nullable', 'string', 'max:2048', new SafePublicUrl()],
            'image_file' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,avif', 'max:10240'],
            'image_url' => ['nullable', 'string', 'max:2048', new SafePublicUrl()],
            'image_alt' => ['nullable', 'string', 'max:255'],
            'remove_image' => ['nullable', 'boolean'],
            'mobile_image_file' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,avif', 'max:10240'],
            'mobile_image_url' => ['nullable', 'string', 'max:2048', new SafePublicUrl()],
            'mobile_image_alt' => ['nullable', 'string', 'max:255'],
            'remove_mobile_image' => ['nullable', 'boolean'],
            'hero_slides' => ['nullable', 'array', 'max:12'],
            'hero_slides.*.id' => ['nullable', 'string', 'max:80'],
            'hero_slides.*.image_path' => ['nullable', 'string', 'max:2048'],
            'hero_slides.*.image_url' => ['nullable', 'string', 'max:2048', new SafePublicUrl()],
            'hero_slides.*.image_alt' => ['nullable', 'string', 'max:255'],
            'hero_slides.*.image_file' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,avif', 'max:10240'],
            'items' => ['nullable', 'array', 'list'],
            'items.*' => ['array'],
            'items_present' => ['sometimes', 'boolean'],
            'items.*.id' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9_-]+$/'],
            'items.*.icon' => ['nullable', 'string', 'max:20'],
            'items.*.title' => ['nullable', 'string', 'max:255'],
            'items.*.subtitle' => ['nullable', 'string', 'max:255'],
            'items.*.description' => ['nullable', 'string', 'max:2000'],
            'items.*.url' => ['nullable', 'string', 'max:2048', new SafePublicUrl()],
            'items.*.label' => ['nullable', 'string', 'max:160'],
            'items.*.image_url' => ['nullable', 'string', 'max:2048', new SafePublicUrl()],
            'items.*.image_alt' => ['nullable', 'string', 'max:255'],
            'items.*.image_file' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,avif', 'max:10240'],
            'items.*.remove_image' => ['nullable', 'boolean'],
            // Duplicate category selections are checked below so the user sees
            // the real category names instead of technical array field names.
            'items.*.category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'settings' => ['nullable', 'array'],
            'settings.selection_mode' => ['sometimes', 'in:automatic,manual'],
            'settings.more_label' => ['nullable', 'string', 'max:160'],
            'settings.eyebrow' => ['nullable', 'string', 'max:160'],
            'settings.approval_title' => ['nullable', 'string', 'max:160'],
            'settings.approval_text' => ['nullable', 'string', 'max:255'],
            'settings.email_placeholder' => ['nullable', 'string', 'max:160'],
            'settings.submit_label' => ['nullable', 'string', 'max:160'],
            'settings.show_statistics' => ['nullable', 'boolean'],
            'settings.show_default_product_ratings' => ['nullable', 'boolean'],
            'settings.trustline' => ['nullable', 'string', 'max:500'],
            'settings.badge_design_support' => ['nullable', 'string', 'max:160'],
            'settings.badge_bulk_pricing' => ['nullable', 'string', 'max:160'],
            'settings.badge_shipping' => ['nullable', 'string', 'max:160'],
            'settings.stat_value' => ['nullable', 'string', 'max:80'],
            'settings.stat_subtitle' => ['nullable', 'string', 'max:160'],
            'settings.background_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'settings.show_quick_help' => ['nullable', 'boolean'],
            'settings.quick_help_title' => ['nullable', 'string', 'max:120'],
            'settings.quick_help_description' => ['nullable', 'string', 'max:255'],
            'settings.quick_help_cards' => ['sometimes', 'array', 'between:4,5'],
            'settings.quick_help_cards.*.title' => ['required', 'string', 'max:100'],
            'settings.quick_help_cards.*.description' => ['required', 'string', 'max:180'],
            'settings.quick_help_cards.*.url' => ['required', 'string', 'max:2048', new SafePublicUrl()],
            'settings.quick_help_cards.*.icon' => ['required', 'in:ruler,artwork,package,chat,truck'],
            'settings.quick_help_cards.*.enabled' => ['required', 'boolean'],
            'settings.quick_help_cards.*.remove_icon' => ['nullable', 'boolean'],
            'settings.quick_help_cards.*.icon_file' => ['nullable', 'image', 'mimes:png,webp,jpg,jpeg', 'max:2048'],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => [in_array($this->route('key'), ['hero', 'slider'], true) ? 'required' : 'sometimes', 'integer', 'min:0', 'max:1000000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'hero_slides.array' => 'The hero slider image list could not be read. Please refresh the page and try again.',
            'hero_slides.max' => 'The hero slider can contain up to 12 images.',
            'hero_slides.*.image_file.image' => 'Each hero slider upload must be a valid image.',
            'hero_slides.*.image_file.mimes' => 'Hero slider images must be JPG, PNG, WebP, or AVIF files.',
            'hero_slides.*.image_file.max' => 'Each hero slider image must be no larger than 10 MB.',
            'items.array' => 'The homepage item list could not be read. Please refresh the page and try again.',
            'items.*.category_id.integer' => 'One of the selected homepage categories is invalid. Please select it again.',
            'items.*.category_id.exists' => 'One of the selected categories is no longer available. Please choose another category.',
            'items.*.icon.max' => 'An item icon or set of initials cannot be longer than 20 characters.',
            'items.*.title.max' => 'An item title cannot be longer than 255 characters.',
            'items.*.subtitle.max' => 'An item subtitle cannot be longer than 255 characters.',
            'items.*.description.max' => 'An item description cannot be longer than 2,000 characters.',
            'items.*.label.max' => 'An item button label cannot be longer than 160 characters.',
            'items.*.image_alt.max' => 'An item image description cannot be longer than 255 characters.',
            'items.*.image_file.image' => 'Each process step upload must be a valid image.',
            'items.*.image_file.mimes' => 'Process step images must be JPG, PNG, WebP, or AVIF files.',
            'items.*.image_file.max' => 'Each process step image must be no larger than 10 MB.',
            'settings.background_color.regex' => 'Choose a valid 6-digit hex background color such as #06152C.',
            'settings.quick_help_cards.between' => 'Enter four or five Quick Help cards.',
            'settings.quick_help_cards.*.url.required' => 'Each Quick Help card needs a destination link.',
            'settings.quick_help_cards.*.icon_file' => 'Choose a PNG, WebP, or JPEG icon under 2 MB.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'hero_slides.*.image_url' => 'hero slider image URL',
            'hero_slides.*.image_alt' => 'hero slider image description',
            'hero_slides.*.image_file' => 'hero slider image',
            'items.*.id' => 'item identifier',
            'items.*.icon' => 'item icon or initials',
            'items.*.title' => 'item title',
            'items.*.subtitle' => 'item subtitle',
            'items.*.description' => 'item description',
            'items.*.url' => 'item link',
            'items.*.label' => 'item button label',
            'items.*.image_url' => 'item image URL',
            'items.*.image_alt' => 'item image description',
            'items.*.image_file' => 'item image',
            'items.*.category_id' => 'selected category',
            'settings.show_statistics' => 'testimonial statistics visibility',
            'settings.show_default_product_ratings' => 'default product ratings visibility',
            'settings.trustline' => 'hero trust line',
            'settings.badge_design_support' => 'custom design support badge',
            'settings.badge_bulk_pricing' => 'bulk pricing badge',
            'settings.badge_shipping' => 'shipping badge',
            'settings.stat_value' => 'hero statistic value',
            'settings.stat_subtitle' => 'hero statistic subtitle',
            'settings.background_color' => 'Best-Selling Gear background color',
            'settings.quick_help_cards.*.url' => 'Quick Help card link',
            'settings.quick_help_cards.*.icon_file' => 'Quick Help card icon',
        ];
    }

    protected function prepareForValidation(): void
    {
        $payload = [
            'remove_image' => $this->boolean('remove_image'),
            'remove_mobile_image' => $this->boolean('remove_mobile_image'),
            'primary_url' => trim((string) $this->input('primary_url', '')) ?: null,
            'secondary_url' => trim((string) $this->input('secondary_url', '')) ?: null,
            'image_url' => trim((string) $this->input('image_url', '')) ?: null,
            'mobile_image_url' => trim((string) $this->input('mobile_image_url', '')) ?: null,
        ];

        $sectionKey = (string) $this->route('key');

        if ($sectionKey === 'testimonials' && $this->has('settings')) {
            $payload['settings'] = [
                'show_statistics' => $this->boolean('settings.show_statistics'),
                'show_default_product_ratings' => $this->boolean('settings.show_default_product_ratings'),
            ];
        } elseif ($sectionKey === 'hero' && $this->has('settings')) {
            $payload['settings'] = $this->normalizedHeroSettings();
        } elseif ($sectionKey === 'faq' && $this->has('settings')) {
            $payload['settings'] = $this->normalizedQuickHelpSettings();
        }

        $this->merge($payload);
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $key = (string) $this->route('key');
            $definition = HomepageSectionRegistry::definition($key);
            $fields = $definition['fields'] ?? [];
            $itemFields = $definition['item_fields'] ?? [];

            if (in_array('buttons', $fields, true) || in_array('primary_button', $fields, true)) {
                if (filled($this->input('primary_label')) && blank($this->input('primary_url'))) {
                    $validator->errors()->add('primary_url', 'Enter the primary button destination or remove the label.');
                }

                if (filled($this->input('secondary_label')) && blank($this->input('secondary_url'))) {
                    $validator->errors()->add('secondary_url', 'Enter the secondary button destination or remove the label.');
                }
            }

            if (in_array('category_id', $itemFields, true)) {
                if ($key !== 'season_campaign') $this->addDuplicateCategoryErrors($validator);
                $this->validateCategoryRows($validator, $key);
            }
        });
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        $data = $this->safe()->except(['image_file', 'image_url', 'remove_image', 'mobile_image_file', 'mobile_image_url', 'remove_mobile_image', 'hero_slides']);

        foreach (['title', 'description', 'primary_label', 'primary_url', 'secondary_label', 'secondary_url', 'image_alt', 'mobile_image_alt'] as $field) {
            if (array_key_exists($field, $data) && is_string($data[$field])) {
                $data[$field] = trim(strip_tags($data[$field])) ?: null;
            }
        }

        $sectionKey = (string) $this->route('key');
        $definition = HomepageSectionRegistry::definition($sectionKey) ?? [];
        $fields = $definition['fields'] ?? [];
        // PATCH requests (including older clients) must leave unsubmitted controls intact.
        if ((in_array('items', $fields, true) || in_array('promo_slots', $fields, true)) &&
            ($this->has('items') || $this->boolean('items_present'))) {
            $data['items'] = $this->cleanItems((array) ($this->validated('items') ?? []));
        } else {
            unset($data['items']);
        }
        unset($data['items_present'], $data['settings']);
        if (in_array('settings', $fields, true) && $this->has('settings')) {
            $data['settings'] = match ($sectionKey) {
                'hero' => $this->normalizedHeroSettings(),
                'testimonials' => [
                    'show_statistics' => $this->boolean('settings.show_statistics'),
                    'show_default_product_ratings' => $this->boolean('settings.show_default_product_ratings'),
                ],
                'faq' => $this->normalizedQuickHelpSettings(),
                default => $this->studioSettings($sectionKey),
            };
        }
        // Only the two legacy banners have a user-sortable position.
        if (!in_array($sectionKey, ['hero', 'slider', 'testimonials'], true)) unset($data['sort_order']);
        if ($this->has('is_active')) $data['is_active'] = $this->boolean('is_active');

        if (!in_array('buttons', $fields, true)) {
            unset($data['secondary_label'], $data['secondary_url']);
            if (!in_array('primary_button', $fields, true)) unset($data['primary_label'], $data['primary_url']);
        }
        if (!in_array('text', $fields, true)) {
            unset($data['description']);
            if (!in_array('tab_title', $fields, true)) unset($data['title']);
        }
        // prepareForValidation normalizes absent URLs. Do not persist a null
        // over a stored link on an unrelated settings-only update.
        if (!$this->has('primary_label') && blank($data['primary_url'] ?? null)) unset($data['primary_url']);
        if (!$this->has('secondary_label') && blank($data['secondary_url'] ?? null)) unset($data['secondary_url']);
        return $data;
    }

    /** @return array<string, string> */
    private function normalizedHeroSettings(): array
    {
        return collect([
            'trustline',
            'badge_design_support',
            'badge_bulk_pricing',
            'badge_shipping',
            'stat_value',
            'stat_subtitle',
        ])->mapWithKeys(function (string $key): array {
            $value = trim(strip_tags((string) $this->input('settings.'.$key, '')));

            return [$key => $value];
        })->all();
    }

    private function studioSettings(string $key): array
    {
        $settings = [];
        if (array_key_exists($key, HomepageSectionRegistry::DISCOVERY_LIMITS) && $this->has('settings.selection_mode')) {
            $settings['selection_mode'] = $this->input('settings.selection_mode');
        }
        foreach (HomepageSectionRegistry::copyFields($key) as $field => $label) {
            if ($this->has('settings.'.$field)) {
                $settings[$field] = trim(strip_tags((string) $this->input('settings.'.$field)));
            }
        }
        return $settings;
    }

    private function validateCategoryRows(Validator $validator, string $key): void
    {
        if ($validator->errors()->isNotEmpty()) return;
        $items = (array) $this->input('items', []);
        $ids = collect($items)->pluck('category_id')->filter()->map(fn ($id) => (int) $id)->values();
        if ($key === 'season_campaign' && $this->has('items') &&
            (count($items) !== 3 || array_column($items, 'id') !== HomepageSectionRegistry::PROMO_SLOTS)) {
            $validator->errors()->add('items', 'Keep the three campaign cards in the original slot order.');
            return;
        }
        $max = HomepageSectionRegistry::DISCOVERY_LIMITS[$key] ?? null;
        if (!$items) return;
        $saved = collect(\App\Models\HomepageSection::query()->where('key', $key)->first(['items'])?->items ?? []);
        $previous = $saved->pluck('category_id')->filter()->map(fn ($id) => (int) $id)->values();
        if ($max !== null && count($items) > $max && $previous->all() !== $ids->all()) {
            $validator->errors()->add('items', "Choose at most {$max} entries for this homepage section.");
        }
        $newIds = $ids->diff($previous)->unique();
        if ($newIds->isNotEmpty()) {
            $onlySports = $key === HomepageSectionRegistry::CATEGORY_EXPLORER_SPORTS;
            $query = Category::query();
            $available = $onlySports ? $query->storefrontSportRoots() : $query->storefrontReachable();
            if ($available->whereKey($newIds->all())->count() !== $newIds->count()) {
                $validator->errors()->add('items', $onlySports
                    ? 'Choose only available top-level sport categories.'
                    : 'Choose categories that are available in the storefront catalogue.');
            }
        }
    }

    /** @return array<string, mixed> */
    private function normalizedQuickHelpSettings(): array
    {
        $cards = array_values((array) $this->input('settings.quick_help_cards', []));

        return [
            'show_quick_help' => $this->boolean('settings.show_quick_help'),
            'quick_help_title' => trim(strip_tags((string) $this->input('settings.quick_help_title', ''))),
            'quick_help_description' => trim(strip_tags((string) $this->input('settings.quick_help_description', ''))),
            'quick_help_cards' => array_map(static function ($card): array {
                $card = is_array($card) ? $card : [];

                return [
                    'title' => trim(strip_tags((string) ($card['title'] ?? ''))),
                    'description' => trim(strip_tags((string) ($card['description'] ?? ''))),
                    'url' => trim((string) ($card['url'] ?? '')),
                    'icon' => trim((string) ($card['icon'] ?? '')),
                    'enabled' => filter_var($card['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN),
                    'remove_icon' => filter_var($card['remove_icon'] ?? false, FILTER_VALIDATE_BOOLEAN),
                ];
            }, $cards),
        ];
    }

    private function addDuplicateCategoryErrors(Validator $validator): void
    {
        $positionsByCategory = collect((array) $this->input('items', []))->values()
            ->map(function ($item, int $index): ?array {
                if (! is_array($item)) {
                    return null;
                }

                $categoryId = (int) ($item['category_id'] ?? 0);

                return $categoryId > 0
                    ? ['category_id' => $categoryId, 'position' => $index + 1]
                    : null;
            })
            ->filter()
            ->groupBy('category_id')
            ->map(fn (Collection $rows): array => $rows->pluck('position')->map(fn ($position): int => (int) $position)->values()->all())
            ->filter(fn (array $positions): bool => count($positions) > 1);

        if ($positionsByCategory->isEmpty()) {
            return;
        }

        $categoryLabels = $this->categoryLabels($positionsByCategory->keys()->map(fn ($id): int => (int) $id)->all());

        foreach ($positionsByCategory as $categoryId => $positions) {
            $label = $categoryLabels[(int) $categoryId] ?? 'Category #'.(int) $categoryId;
            $validator->errors()->add(
                'items',
                sprintf(
                    '“%s” is listed more than once (items %s). Keep it only once or choose a different category.',
                    $label,
                    $this->formatPositions($positions),
                ),
            );
        }
    }

    /**
     * @param array<int, int> $categoryIds
     * @return array<int, string>
     */
    private function categoryLabels(array $categoryIds): array
    {
        if ($categoryIds === []) {
            return [];
        }

        return Category::query()
            ->with('ancestors')
            ->whereKey($categoryIds)
            ->get()
            ->mapWithKeys(function (Category $category): array {
                $parts = $category->ancestors
                    ->sortByDesc(fn (Category $ancestor): int => (int) ($ancestor->pivot?->depth ?? 0))
                    ->map(fn (Category $ancestor): string => (string) ($ancestor->short_title ?: $ancestor->displayLabel()))
                    ->filter()
                    ->values()
                    ->all();

                $parts[] = (string) ($category->short_title ?: $category->displayLabel());

                return [(int) $category->id => implode(' › ', array_values(array_unique(array_filter($parts))))];
            })
            ->all();
    }

    /** @param array<int, int> $positions */
    private function formatPositions(array $positions): string
    {
        $positions = array_values(array_unique(array_map('intval', $positions)));

        if (count($positions) <= 1) {
            return (string) ($positions[0] ?? '');
        }

        $last = array_pop($positions);

        return implode(', ', $positions).' and '.$last;
    }

    /** @return array<int, array<string, string>> */
    private function cleanItems(array $items): array
    {
        $clean = [];

        $definition = HomepageSectionRegistry::definition((string) $this->route('key')) ?? [];
        $allowed = array_flip(array_merge($definition['item_fields'] ?? [], ['id'],
            in_array('item_images', $definition['fields'] ?? [], true) ? ['image_url', 'image_alt'] : []));
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $item = array_intersect_key($item, $allowed);
            $row = [];
            $id = trim((string) ($item['id'] ?? ''));
            if ($id !== '') {
                $row['id'] = $id;
            }

            foreach (['icon', 'title', 'subtitle', 'description', 'url', 'label', 'image_url', 'image_alt'] as $field) {
                $value = trim(strip_tags((string) ($item[$field] ?? '')));
                if ($value !== '') {
                    $row[$field] = $value;
                }
            }

            $categoryId = (int) ($item['category_id'] ?? 0);
            if ($categoryId > 0) {
                $row['category_id'] = $categoryId;
            }

            if ($row !== []) {
                $clean[] = $row;
            }
        }

        return $clean;
    }
}
