@push('admin-page-styles')
    <link rel="stylesheet" href="{{ asset('css/nextplay-catalog-focused-fixes-20261113.css') }}?v={{ filemtime(public_path('css/nextplay-catalog-focused-fixes-20261113.css')) }}">
@endpush

@php
    $isEdit = $product->exists;
    $pivotPrimaryCategoryId = $product->relationLoaded('categories')
        ? optional($product->categories->firstWhere('pivot.is_primary', true) ?? $product->categories->first())->id
        : null;
    $legacyPrimaryCategoryId = $product->subcategory_id ?: $product->category_id;
    $primaryCategoryId = old('primary_category_id', $pivotPrimaryCategoryId ?: $legacyPrimaryCategoryId);
    $assignedCategoryIds = $product->relationLoaded('categories')
        ? $product->categories->pluck('id')->map(fn ($id) => (int) $id)->all()
        : [];
    if ($assignedCategoryIds === []) {
        $assignedCategoryIds = collect([$product->category_id, $product->subcategory_id])->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
    }
    $showInCategoryPageValue = old(
        'show_in_category_page',
        $isEdit ? ($primaryCategoryId && in_array((int) $primaryCategoryId, $assignedCategoryIds, true)) : true
    );
    $showInCategoryPage = filter_var($showInCategoryPageValue, FILTER_VALIDATE_BOOLEAN);
    $isFeaturedProduct = filter_var(old('is_featured', (int) ($product->is_featured ?? false)), FILTER_VALIDATE_BOOLEAN);
    $dynamicCatalogAttributeIds = $product->relationLoaded('optionGroups')
        ? $product->optionGroups->where('use_as_filter', true)->pluck('catalog_attribute_id')->filter()->map(fn($id)=>(int)$id)
        : collect();
    $persistedManualAttributeValueIds = $product->relationLoaded('attributeValues')
        ? $product->attributeValues->reject(fn($value) => $dynamicCatalogAttributeIds->contains((int) $value->attribute_id))->pluck('id')->all()
        : [];
    $selectedAttributeValueIds = collect(old('attribute_value_ids', $persistedManualAttributeValueIds))->map(fn($id)=>(int)$id)->all();
    $storedSpecificationRows = collect($product->specifications ?? [])
        ->mapWithKeys(function ($value, $label) {
            if (is_array($value)) {
                $rowLabel = $value['label'] ?? $value['name'] ?? $label;
                $rowValue = $value['value'] ?? $value['information'] ?? null;

                return filled($rowLabel) && filled($rowValue) ? [(string) $rowLabel => (string) $rowValue] : [];
            }

            return filled($label) && filled($value) ? [(string) $label => (string) $value] : [];
        });
    $fabricLikeSpecificationLabels = ['Fabric', 'Material', 'Materials', 'Metarial', 'Metarials', 'Meterial', 'Meterials'];
    $fabricSpecificationLabel = collect($fabricLikeSpecificationLabels)
        ->first(fn ($label) => filled($storedSpecificationRows->get($label))) ?: 'Fabric';
    $productSpecificationLabels = ['SKU', 'Product Type', $fabricSpecificationLabel, 'Fit', 'Customization', 'Size Range', 'MOQ', 'Lead Time'];
    $productSpecificationText = old('product_specification_text');
    if ($productSpecificationText === null) {
        $knownSpecificationRows = collect($productSpecificationLabels)
            ->map(fn ($label) => $label.': '.($storedSpecificationRows->get($label) ?: ''));
        $extraSpecificationRows = $storedSpecificationRows
            ->reject(fn ($value, $label) => in_array((string) $label, $productSpecificationLabels, true))
            ->map(fn ($value, $label) => $label.': '.$value)
            ->values();
        $productSpecificationText = $knownSpecificationRows
            ->merge($extraSpecificationRows)
            ->implode(PHP_EOL);
    }
    $specificationOptionSummary = static function (string $type) use ($product): string {
        if (! $product->relationLoaded('optionGroups')) {
            return '';
        }

        return $product->optionGroups
            ->where('jersey_customization_type', $type)
            ->where('is_active', true)
            ->flatMap(fn ($group) => $group->relationLoaded('values') ? $group->values->where('is_active', true)->pluck('label') : [])
            ->filter()
            ->unique()
            ->values()
            ->implode(', ');
    };
    $specificationSizeRange = '';
    if ($product->relationLoaded('sizeGroups')) {
        $firstSizeGroup = $product->sizeGroups->where('is_active', true)->first();
        $sizeLabels = $firstSizeGroup && $firstSizeGroup->relationLoaded('sizes')
            ? $firstSizeGroup->sizes->where('is_active', true)->pluck('label')->filter()->values()
            : collect();
        $specificationSizeRange = $sizeLabels->isEmpty()
            ? ''
            : ($sizeLabels->first() === $sizeLabels->last() ? $sizeLabels->first() : $sizeLabels->first().' – '.$sizeLabels->last());
    }
    $specificationLeadTime = '';
    if ($product->relationLoaded('productionSpeeds')) {
        $activeSpeeds = $product->productionSpeeds->where('is_active', true);
        if ($activeSpeeds->isNotEmpty()) {
            $minDays = (int) $activeSpeeds->min('minimum_days');
            $maxDays = (int) $activeSpeeds->max('maximum_days');
            $specificationLeadTime = ($minDays === 0 && $maxDays === 0)
                ? 'To be confirmed'
                : ($minDays === $maxDays ? $minDays.' Business Days' : $minDays.'–'.$maxDays.' Business Days');
        }
    }
    $productSpecificationAutoValues = [
        'SKU' => old('sku', $storedSpecificationRows->get('SKU') ?: $product->sku),
        'Product Type' => old('product_type', $product->product_type),
        'Fabric' => collect(\App\Enums\JerseyCustomizationType::fabricTypeValues())->map(fn ($type) => $specificationOptionSummary($type))->filter()->implode(', '),
        'Fit' => collect([$specificationOptionSummary('jersey_style'), $specificationOptionSummary('sleeves_and_cuffs')])->filter()->implode(', '),
        'Customization' => '',
        'Size Range' => $specificationSizeRange,
        'MOQ' => $product->minimum_quantity ? number_format((int) $product->minimum_quantity).' '.((int) $product->minimum_quantity === 1 ? 'Piece' : 'Pieces') : '',
        'Lead Time' => $specificationLeadTime,
    ];
    $existingProductImages = $product->relationLoaded('images') ? $product->images->keyBy('id') : collect();
    $submittedImageValues = old('image_urls');
    $imageValues = $submittedImageValues !== null
        ? collect($submittedImageValues)->map(function ($image, $index) use ($existingProductImages) {
            $existing = $existingProductImages->get((int) ($image['existing_id'] ?? 0));

            return [
                'client_key' => filled($image['existing_id'] ?? null) ? 'existing-'.$image['existing_id'] : 'old-'.$index,
                'existing_id' => $image['existing_id'] ?? '',
                'media_library_image_id' => $image['media_library_image_id'] ?? ($existing?->media_library_image_id ?? ''),
                'url' => $image['url'] ?? '',
                'preview' => $existing?->publicUrl() ?: ($image['url'] ?? ''),
                'name' => $image['name'] ?? ($image['alt'] ?? ''),
                'is_primary' => filter_var($image['is_primary'] ?? false, FILTER_VALIDATE_BOOL),
            ];
        })->values()->all()
        : $existingProductImages->values()->map(fn ($image) => [
            'client_key' => 'existing-'.$image->id,
            'existing_id' => $image->id,
            'media_library_image_id' => $image->media_library_image_id ?: '',
            'url' => $image->media_library_image_id ? '' : (\App\Support\PublicMedia::storedPathFromUrl($image->url) ? '' : ($image->url ?: '')),
            'preview' => $image->publicUrl(),
            'name' => $image->alt_text,
            'is_primary' => $image->is_primary,
        ])->all();
    $nativeCurrency = $marketEditor['native'];
    $nativeSymbol = \App\Support\MarketContext::symbol($nativeCurrency);
    $storedPriceHeaders = collect(old('price_table_headers', $product->price_table_headers ?? []))->values();
    if ($storedPriceHeaders->isEmpty()) {
        $storedPriceHeaders = collect(['Quantity', 'Unit Price ('.$nativeCurrency.')', 'Setup Fee ('.$nativeCurrency.')']);
    }
    $priceHeaderValues = $storedPriceHeaders->slice(1)->values()->all();
    $storedPriceRows = collect(old('price_table_rows', $product->price_table_rows ?? []))->values();
    $storedPriceRanges = collect(old('price_table_ranges', []))->values();
    $storedPriceTiers = $product->relationLoaded('priceTiers') ? $product->priceTiers->values() : collect();
    if ($storedPriceRows->isEmpty() && $storedPriceTiers->isNotEmpty()) {
        $storedPriceRows = $storedPriceTiers->map(fn ($tier) => [
            (string) $tier->minimum_quantity,
            $nativeSymbol.number_format((float) $tier->unit_price, 2),
            $tier->savings_label ?: '—',
        ])->values();
    }
    $parseLegacyQuantityRange = static function ($value): array {
        preg_match_all('/\d+/', str_replace(',', '', (string) $value), $matches);
        $numbers = collect($matches[0] ?? [])->map(fn ($number) => (int) $number)->values();

        return [
            'minimum_quantity' => $numbers->get(0) ?: 1,
            'maximum_quantity' => str_contains((string) $value, '+') ? null : $numbers->get(1),
        ];
    };
    $priceRowValues = $storedPriceRows->map(function ($row, $index) use ($storedPriceRanges, $storedPriceTiers, $parseLegacyQuantityRange, $priceHeaderValues) {
        $range = $storedPriceRanges->get($index);
        $tier = $storedPriceTiers->get($index);
        $legacyRange = $parseLegacyQuantityRange($row[0] ?? '');
        $minimum = data_get($range, 'minimum_quantity', $tier?->minimum_quantity ?? $legacyRange['minimum_quantity']);
        $maximum = data_get($range, 'maximum_quantity', $tier?->maximum_quantity ?? $legacyRange['maximum_quantity']);
        $cells = collect($row)->slice(1)->values()->take(count($priceHeaderValues))->all();

        return [
            'minimum_quantity' => $minimum,
            'maximum_quantity' => $maximum,
            'cells' => array_pad($cells, count($priceHeaderValues), ''),
        ];
    })->values()->all();
    if ($priceRowValues === []) {
        $priceRowValues = [[
            'minimum_quantity' => 1,
            'maximum_quantity' => null,
            'cells' => array_pad([], count($priceHeaderValues), ''),
        ]];
    }
    $optionValues = old('option_groups', $product->relationLoaded('optionGroups') ? $product->optionGroups->where('is_active', true)->filter(fn($group) => ($group->display_mode ?: 'customer') !== 'hidden')->map(fn($group) => [
        'name' => $group->name, 'code' => $group->code, 'section' => $group->section, 'type' => $group->type,
        'jersey_customization_type' => $group->jersey_customization_type,
        'display_mode' => $group->display_mode ?: 'customer', 'fixed_value_code' => $group->fixed_value_code,
        'fixed_text_value' => $group->fixed_text_value, 'show_in_summary' => $group->show_in_summary,
        'use_as_filter' => $group->use_as_filter, 'catalog_attribute_id' => $group->catalog_attribute_id, 'description' => $group->description,
        'placeholder' => $group->placeholder, 'is_required' => $group->is_required,
        'minimum_selections' => $group->minimum_selections, 'maximum_selections' => $group->maximum_selections,
        'accepted_file_types' => $group->accepted_file_types, 'maximum_file_size_mb' => $group->maximum_file_size_mb,
        'is_active' => true,
        'values' => $group->values->where('is_active', true)->map(fn($value) => [
            'existing_id' => $value->id, 'jersey_customization_option_id' => $value->jersey_customization_option_id, 'world_cup_customization_option_id' => $value->world_cup_customization_option_id,
            'label' => $value->label, 'code' => $value->code, 'description' => $value->description,
            'color_hex' => $value->color_hex ?: '', 'image_url' => $value->image_url,
            'image_previews' => collect($value->publicImages())->pluck('url')->values()->all(),
            'price_adjustment' => $value->price_adjustment, 'charge_type' => $value->charge_type ?: 'per_unit',
            'stock_quantity' => $value->stock_quantity, 'clear_images' => false,
            'is_default' => $value->is_default, 'is_active' => true,
        ])->values()->all(),
    ])->values()->all() : []);
    $fabricPriceTableValues = [];
    $submittedFabricPriceTables = old('fabric_price_tables');
    if (is_array($submittedFabricPriceTables)) {
        $fabricPriceTableValues = collect($submittedFabricPriceTables)
            ->filter(fn ($table) => is_array($table))
            ->mapWithKeys(function ($table) use ($priceHeaderValues, $priceRowValues) {
                $fabricKey = trim((string) ($table['fabric_key'] ?? ''));
                if ($fabricKey === '') {
                    return [];
                }

                $headers = collect($table['price_table_headers'] ?? [])->values();
                if ($headers->isNotEmpty() && trim((string) $headers->first()) === 'Quantity') {
                    $headers = $headers->slice(1)->values();
                }
                $headers = $headers->map(fn ($header) => trim((string) $header))->filter()->values()->all() ?: $priceHeaderValues;
                $rows = collect($table['price_table_rows'] ?? [])->values();
                $ranges = collect($table['price_table_ranges'] ?? [])->values();
                $rowValues = $rows->map(function ($row, $index) use ($ranges, $headers) {
                    $row = is_array($row) ? $row : [];
                    $range = $ranges->get($index, []);
                    $cells = collect($row)->slice(1)->values()->take(count($headers))->all();

                    return [
                        'minimum_quantity' => data_get($range, 'minimum_quantity', 1),
                        'maximum_quantity' => data_get($range, 'maximum_quantity'),
                        'cells' => array_pad($cells, count($headers), ''),
                    ];
                })->values()->all() ?: $priceRowValues;

                return [$fabricKey => [
                    'fabric_key' => $fabricKey,
                    'jersey_customization_option_id' => $table['jersey_customization_option_id'] ?? '',
                    'fabric_code' => $table['fabric_code'] ?? '',
                    'fabric_label' => $table['fabric_label'] ?? '',
                    'has_custom_pricing' => filter_var($table['has_custom_pricing'] ?? false, FILTER_VALIDATE_BOOLEAN),
                    'headers' => $headers,
                    'rows' => $rowValues,
                    'highlight_column' => (int) ($table['price_table_highlight_column'] ?? 1),
                    'note' => $table['price_table_note'] ?? '',
                ]];
            })
            ->all();
    } elseif ($product->relationLoaded('fabricPriceTables')) {
        $fabricPriceTableValues = $product->fabricPriceTables
            ->where('is_active', true)
            ->mapWithKeys(function ($table) use ($parseLegacyQuantityRange, $priceHeaderValues, $priceRowValues) {
                $headers = collect($table->price_table_headers ?? [])->values();
                if ($headers->isNotEmpty() && trim((string) $headers->first()) === 'Quantity') {
                    $headers = $headers->slice(1)->values();
                }
                $headers = $headers->map(fn ($header) => trim((string) $header))->filter()->values()->all() ?: $priceHeaderValues;
                $storedRows = collect($table->price_table_rows ?? [])->values();
                $storedRanges = collect($table->price_table_ranges ?? [])->values();
                $tiers = $table->relationLoaded('tiers') ? $table->tiers->values() : collect();
                if ($storedRows->isEmpty() && $tiers->isNotEmpty()) {
                    $storedRows = $tiers->map(fn ($tier) => [
                        $tier->maximum_quantity ? $tier->minimum_quantity.'-'.$tier->maximum_quantity : $tier->minimum_quantity.'+',
                        $nativeSymbol.number_format((float) $tier->unit_price, 2),
                        $tier->savings_label ?: '',
                    ])->values();
                }
                $rows = $storedRows->map(function ($row, $index) use ($storedRanges, $tiers, $parseLegacyQuantityRange, $headers) {
                    $row = is_array($row) ? $row : [];
                    $range = $storedRanges->get($index);
                    $tier = $tiers->get($index);
                    $legacyRange = $parseLegacyQuantityRange($row[0] ?? '');
                    $cells = collect($row)->slice(1)->values()->take(count($headers))->all();

                    return [
                        'minimum_quantity' => data_get($range, 'minimum_quantity', $tier?->minimum_quantity ?? $legacyRange['minimum_quantity']),
                        'maximum_quantity' => data_get($range, 'maximum_quantity', $tier?->maximum_quantity ?? $legacyRange['maximum_quantity']),
                        'cells' => array_pad($cells, count($headers), ''),
                    ];
                })->values()->all() ?: $priceRowValues;

                return [$table->fabric_key => [
                    'fabric_key' => $table->fabric_key,
                    'jersey_customization_option_id' => $table->jersey_customization_option_id,
                    'fabric_code' => $table->fabric_code,
                    'fabric_label' => $table->fabric_label,
                    'has_custom_pricing' => true,
                    'headers' => $headers,
                    'rows' => $rows,
                    'highlight_column' => (int) ($table->price_table_highlight_column ?: 1),
                    'note' => $table->price_table_note ?: '',
                ]];
            })
            ->all();
    }
    $submittedSizeValues = old('size_groups_present') ? old('size_groups', []) : old('size_groups');
    $sizeValues = is_array($submittedSizeValues)
        ? collect($submittedSizeValues)->map(fn ($group) => array_merge([
            'existing_id' => '', 'size_option_group_id' => '', 'name' => '', 'code' => '',
            'audience_label' => '', 'description_html' => '', 'sizes' => [], 'sizes_text' => '',
            'size_codes' => [], 'size_price_adjustments' => [], 'has_size_extra_charges' => false,
            'chart_enabled' => false, 'chart_html' => '', 'chart_title' => '', 'chart_note' => '',
            'chart_columns' => [], 'chart_rows' => [], 'chart_columns_text' => '', 'chart_rows_text' => '',
            'chart_image_url' => '', 'chart_image_preview' => '', 'is_active' => true,
        ], is_array($group) ? $group : []))->values()->all()
        : ($product->relationLoaded('sizeGroups') ? $product->sizeGroups->where('is_active', true)->reject(fn ($group) => str_starts_with($group->code, \App\Support\ProductSizing::FEATURE_SIZE_PREFIX))->map(fn($group) => [
            'existing_id' => $group->id,
            'size_option_group_id' => $group->size_option_group_id,
            'name' => $group->name,
            'code' => $group->code,
            'audience_label' => $group->masterGroup?->audience?->label() ?? 'Legacy',
            'description_html' => $group->description_html,
            'chart_html' => $group->chart_html,
            'sizes' => $group->sizes->where('is_active', true)->filter(fn($size) => \App\Support\ProductSizing::isSizeLabel($size->label))->pluck('label')->values()->all(),
            'size_entries' => $group->sizes->where('is_active', true)->filter(fn($size) => \App\Support\ProductSizing::isSizeLabel($size->label))->map(fn($size) => $size->only(['label', 'code']))->values()->all(),
            'sizes_text' => $group->sizes->pluck('label')->implode(', '),
            'size_codes' => $group->sizes->mapWithKeys(fn($size) => [$size->label => $size->code])->all(),
            'size_price_adjustments' => $group->sizes->flatMap(
                fn($size) => \App\Support\ProductSizeExtraCharges::editorAdjustmentAliases(
                    (string) $size->code,
                    (string) $size->label,
                    $size->price_adjustment
                )
            )->all(),
            'has_size_extra_charges' => $group->sizes->contains(fn($size) => (float) $size->price_adjustment > 0),
            'chart_enabled' => $group->chart_enabled,
            'chart_title' => $group->chart_title,
            'chart_note' => $group->chart_note,
            'chart_columns' => $group->chart_columns ?? [],
            'chart_rows' => $group->chart_rows ?? [],
            'chart_columns_text' => collect($group->chart_columns ?? [])->implode(', '),
            'chart_rows_text' => collect($group->chart_rows ?? [])->map(fn($row) => collect($row)->implode(' | '))->implode("\n"),
            'chart_image_url' => $group->chart_image_url,
            'chart_image_preview' => $group->chartImageUrl(),
            'is_active' => true,
        ])->values()->all() : []);
    $priceScopeOptions = \App\Support\SizePriceMaster::options($genderOptions, $catalogAttributes);
    $physicalFeatureTypes = array_merge(\App\Support\ProductSizing::PHYSICAL_TYPES,
        array_values(array_filter(array_column(\App\Enums\WorldCupCustomizationType::cases(), 'value'), \App\Support\ProductSizing::physicalType(...))));
    $quantityPriceScopeKeys = [];
    foreach ($physicalFeatureTypes as $type) {
        $enum = \App\Enums\JerseyCustomizationType::tryFrom($type) ?? \App\Enums\WorldCupCustomizationType::tryFrom($type);
        if (! $enum) continue;
        $quantityPriceScopeKeys[$type] = \App\Support\SizePriceMaster::chartKeys($priceScopeOptions, [
            'id' => \App\Support\ProductSizing::featureSizeCode($type), 'label' => $enum->label(), 'sizes' => [true],
        ]);
    }
    $optionValues = array_map(function ($group) {
        $group['size_usage'] = ($group['display_mode'] ?? null) === \App\Support\ProductSizing::QUANTITY_MODE ? 'quantity' : 'feature';
        return $group;
    }, array_values(array_filter((array) $optionValues, 'is_array')));
    $sizeOptionGroups = array_map(function ($group) use ($priceScopeOptions) {
        $chart = ['id' => $group['slug'], 'label' => $group['name'], 'audience' => $group['audience'],
            'sizes' => array_map(fn ($label) => ['label' => $label, 'code' => $group['size_codes'][$label] ?? $label], $group['sizes'])];
        $group['price_scope_keys'] = \App\Support\SizePriceMaster::chartKeys($priceScopeOptions, $chart);
        return $group;
    }, $sizeOptionGroups);
    $sizeValues = array_map(function ($group) use ($priceScopeOptions) {
        if (is_array($group['size_entries'] ?? null) && $group['size_entries']) {
            $group['sizes'] = array_column($group['size_entries'], 'label');
            $group['size_codes'] = array_column($group['size_entries'], 'code', 'label');
        }
        $group['price_scope_keys'] = empty($group['size_option_group_id'])
            ? \App\Support\SizePriceMaster::chartKeys($priceScopeOptions, \App\Support\SizePriceMaster::legacyChart($group)) : [];
        return $group;
    }, $sizeValues);
    $storedSpeedValues = collect($product->relationLoaded('productionSpeeds')
        ? $product->productionSpeeds->where('is_active', true)->map(fn($speed) => $speed->only([
            'name', 'code', 'description', 'price_adjustment', 'minimum_quantity', 'maximum_quantity',
            'minimum_days', 'maximum_days', 'is_active',
        ]))->values()->all()
        : [])->values();

    $productionHeaderValues = collect(old('production_table_headers', $product->production_table_headers ?? []))
        ->map(fn ($header) => trim((string) $header))
        ->filter()
        ->values();
    $productionRowValues = collect(old('production_table_rows', $product->production_table_rows ?? []))->values();

    // Preserve existing products created by the previous quantity-linked editor.
    // This fallback only reads this product's saved production options; it never
    // copies ranges from the price table or any master data.
    if ($productionHeaderValues->isEmpty() && $storedSpeedValues->isNotEmpty()) {
        $productionHeaderValues = $storedSpeedValues->pluck('name')->filter()->unique()->values();
        $productionRowValues = $storedSpeedValues
            ->groupBy(fn ($speed) => (int) data_get($speed, 'minimum_quantity', 1).'|'.(filled(data_get($speed, 'maximum_quantity')) ? (int) data_get($speed, 'maximum_quantity') : ''))
            ->map(function ($speeds) use ($productionHeaderValues) {
                $first = $speeds->first();
                $minimum = max(1, (int) data_get($first, 'minimum_quantity', 1));
                $maximum = filled(data_get($first, 'maximum_quantity')) ? (int) data_get($first, 'maximum_quantity') : null;
                $range = $maximum === null ? $minimum.'+' : $minimum.'-'.$maximum;

                return [
                    'range' => $range,
                    'cells' => $productionHeaderValues->map(function ($header) use ($speeds) {
                        $speed = $speeds->firstWhere('name', $header);

                        return [
                            'enabled' => (bool) $speed,
                            'description' => data_get($speed, 'description', ''),
                            'price_adjustment' => data_get($speed, 'price_adjustment', 0),
                            'production_time' => ((int) data_get($speed, 'minimum_days', 1) === 0 && (int) data_get($speed, 'maximum_days', data_get($speed, 'minimum_days', 1)) === 0)
                                ? 'To be confirmed'
                                : \App\Support\ProductionTime::format(
                                    data_get($speed, 'minimum_days', 1),
                                    data_get($speed, 'maximum_days', data_get($speed, 'minimum_days', 1))
                                ),
                            'minimum_days' => data_get($speed, 'minimum_days', 1),
                            'maximum_days' => data_get($speed, 'maximum_days', data_get($speed, 'minimum_days', 1)),
                        ];
                    })->values()->all(),
                ];
            })->values();
    }

    if ($productionHeaderValues->isEmpty()) {
        $productionHeaderValues = collect(['Standard Production']);
    }
    if ($productionRowValues->isEmpty()) {
        $productionRowValues = collect([[
            'range' => '1+',
            'cells' => [[
                'enabled' => false,
                'description' => '',
                'price_adjustment' => 0,
                'production_time' => '1 day',
                'minimum_days' => 1,
                'maximum_days' => 1,
            ]],
        ]]);
    }
    $productionRowValues = $productionRowValues->map(function ($row) use ($productionHeaderValues) {
        $row = is_array($row) ? $row : [];
        $cells = collect($row['cells'] ?? [])->values();

        return [
            'range' => (string) ($row['range'] ?? ''),
            'cells' => $productionHeaderValues->map(function ($header, $index) use ($cells) {
                $cell = (array) $cells->get($index, []);

                return [
                    'enabled' => (bool) ($cell['enabled'] ?? false),
                    'description' => (string) ($cell['description'] ?? ''),
                    'price_adjustment' => $cell['price_adjustment'] ?? 0,
                    'production_time' => $cell['production_time'] ?? \App\Support\ProductionTime::format(
                        $cell['minimum_days'] ?? 1,
                        $cell['maximum_days'] ?? ($cell['minimum_days'] ?? 1)
                    ),
                    'minimum_days' => $cell['minimum_days'] ?? 1,
                    'maximum_days' => $cell['maximum_days'] ?? ($cell['minimum_days'] ?? 1),
                ];
            })->values()->all(),
        ];
    })->values();
    $hasOldProductionInput = session()->hasOldInput();
    $existingProductionSpeeds = $product->relationLoaded('productionSpeeds')
        ? $product->productionSpeeds->values()
        : collect();
    $productionMethodsById = collect($productionMethodOptions ?? [])->keyBy(fn ($method) => (int) $method->id);
    $availableProductionCodes = collect($productionMethodOptions ?? [])
        ->pluck('code')
        ->map(fn ($code) => \Illuminate\Support\Str::slug((string) $code))
        ->filter()
        ->values();

    $savedSelectedProductionCodes = $existingProductionSpeeds
        ->map(function ($speed) use ($productionMethodsById, $availableProductionCodes) {
            $master = $productionMethodsById->get((int) ($speed->production_method_id ?? 0));
            if ($master) {
                return \Illuminate\Support\Str::slug((string) $master->code);
            }

            $legacyCode = \Illuminate\Support\Str::slug((string) $speed->code);
            if ($availableProductionCodes->contains($legacyCode)) {
                return $legacyCode;
            }

            $legacyName = \Illuminate\Support\Str::slug((string) $speed->name);
            $legacyMaster = $productionMethodsById->first(function ($method) use ($legacyCode, $legacyName) {
                $masterCode = \Illuminate\Support\Str::slug((string) $method->code);
                $masterName = \Illuminate\Support\Str::slug((string) $method->name);

                return ($legacyName !== '' && $legacyName === $masterName)
                    || ($masterCode !== '' && \Illuminate\Support\Str::startsWith($legacyCode, $masterCode.'-'));
            });

            return $legacyMaster ? \Illuminate\Support\Str::slug((string) $legacyMaster->code) : null;
        })
        ->filter()
        ->unique()
        ->values();

    $selectedProductionCodes = collect($hasOldProductionInput
        ? old('production_method_codes', [])
        : $savedSelectedProductionCodes)
        ->map(fn ($code) => \Illuminate\Support\Str::slug((string) $code))
        ->filter()
        ->unique()
        ->values();

    if (! $hasOldProductionInput && isset($productionMethodOptions) && $productionMethodOptions->isNotEmpty()) {
        $hasMatchingMasterProduction = $selectedProductionCodes
            ->intersect($availableProductionCodes)
            ->isNotEmpty();

        if ((! $product->exists && $selectedProductionCodes->isEmpty()) || (! $hasMatchingMasterProduction && $selectedProductionCodes->isNotEmpty())) {
            $defaultProductionCodes = $productionMethodOptions
                ->where('is_default', true)
                ->pluck('code')
                ->map(fn ($code) => \Illuminate\Support\Str::slug((string) $code))
                ->filter()
                ->values();
            $selectedProductionCodes = $defaultProductionCodes->isNotEmpty()
                ? $defaultProductionCodes
                : $productionMethodOptions->where('is_active', true)->take(1)->pluck('code')->map(fn ($code) => \Illuminate\Support\Str::slug((string) $code))->values();
        }
    }

    $oldProductionMethodRules = collect((array) old('production_method_rules', []))
        ->mapWithKeys(fn ($rules, $code) => [
            \Illuminate\Support\Str::slug((string) $code) => collect((array) $rules)->values()->map(function ($rule, $index) {
                $rule = is_array($rule) ? $rule : [];

                return [
                    '_key' => 'old-'.$index,
                    'minimum_quantity' => $rule['minimum_quantity'] ?? 1,
                    'maximum_quantity' => $rule['maximum_quantity'] ?? '',
                    'minimum_days' => $rule['minimum_days'] ?? '',
                    'maximum_days' => $rule['maximum_days'] ?? '',
                    'price_adjustment' => $rule['price_adjustment'] ?? 0,
                    'market_price_adjustments' => $rule['market_price_adjustments'] ?? [],
                ];
            })->all(),
        ]);

    $productionMethodRuleValues = collect($productionMethodOptions ?? [])->mapWithKeys(function ($method) use ($hasOldProductionInput, $oldProductionMethodRules, $existingProductionSpeeds) {
        $code = \Illuminate\Support\Str::slug((string) $method->code);
        if ($hasOldProductionInput) {
            $rules = collect($oldProductionMethodRules->get($code, []))->values();
        } else {
            $rules = $existingProductionSpeeds
                ->filter(function ($speed) use ($method, $code) {
                    if ((int) ($speed->production_method_id ?? 0) === (int) $method->id) {
                        return true;
                    }

                    if (! empty($speed->production_method_id)) {
                        return false;
                    }

                    $speedCode = \Illuminate\Support\Str::slug((string) $speed->code);
                    $speedName = \Illuminate\Support\Str::slug((string) $speed->name);
                    $methodName = \Illuminate\Support\Str::slug((string) $method->name);

                    return $speedCode === $code
                        || ($speedName !== '' && $speedName === $methodName)
                        || ($code !== '' && \Illuminate\Support\Str::startsWith($speedCode, $code.'-'));
                })
                ->sortBy(fn ($speed) => (int) ($speed->minimum_quantity ?? 1))
                ->values()
                ->map(fn ($speed, $index) => [
                    '_key' => 'saved-'.$method->id.'-'.$index,
                    'market_charge_key' => 'production:'.$speed->code.':'.($speed->minimum_quantity ?: 1).':'.($speed->maximum_quantity ?? 'open'),
                    'minimum_quantity' => max(1, (int) ($speed->minimum_quantity ?? 1)),
                    'maximum_quantity' => $speed->maximum_quantity === null ? '' : (int) $speed->maximum_quantity,
                    'minimum_days' => max(0, (int) ($speed->minimum_days ?? 0)),
                    'maximum_days' => max(0, (int) ($speed->maximum_days ?? ($speed->minimum_days ?? 0))),
                    'price_adjustment' => number_format(max(0, (float) ($speed->price_adjustment ?? 0)), 2, '.', ''),
                ]);
        }

        if ($rules->isEmpty()) {
            $rules = collect([[
                '_key' => 'default-0',
                'minimum_quantity' => 1,
                'maximum_quantity' => '',
                'minimum_days' => '',
                'maximum_days' => '',
                'price_adjustment' => '0.00',
            ]]);
        }

        return [$code => $rules->values()->all()];
    });

    $hasOldShippingInput = session()->hasOldInput();
    $selectedShippingCodes = collect($hasOldShippingInput
        ? old('shipping_method_codes', [])
        : ($product->relationLoaded('shippingMethods') ? $product->shippingMethods->pluck('code')->all() : []))
        ->map(fn ($code) => \Illuminate\Support\Str::slug((string) $code))
        ->filter()
        ->unique()
        ->values();
    $defaultShippingCode = \Illuminate\Support\Str::slug((string) ($hasOldShippingInput
        ? old('shipping_method_default_code')
        : optional($product->relationLoaded('shippingMethods') ? $product->shippingMethods->firstWhere('is_default', true) : null)->code));
    if ($defaultShippingCode === '' && $selectedShippingCodes->isNotEmpty()) {
        $defaultShippingCode = (string) $selectedShippingCodes->first();
    }
    $shippingValues = $selectedShippingCodes
        ->map(fn ($code) => ['code' => $code, 'is_default' => $code === $defaultShippingCode])
        ->values()
        ->all();
    $existingShippingMethodsByCode = $product->relationLoaded('shippingMethods')
        ? $product->shippingMethods->keyBy(fn ($method) => \Illuminate\Support\Str::slug((string) $method->code))
        : collect();
    $oldShippingExtraCharges = collect((array) old('shipping_method_extra_charges', []))
        ->mapWithKeys(fn ($amount, $code) => [\Illuminate\Support\Str::slug((string) $code) => $amount]);
    $shippingExtraChargeValues = collect($shippingMethodOptions ?? [])->mapWithKeys(function ($method) use ($hasOldShippingInput, $oldShippingExtraCharges, $existingShippingMethodsByCode) {
        $code = \Illuminate\Support\Str::slug((string) $method->code);
        $saved = $existingShippingMethodsByCode->get($code);
        $value = $hasOldShippingInput
            ? $oldShippingExtraCharges->get($code, '0.00')
            : number_format(max(0, (float) ($saved?->price_adjustment ?? 0)), 2, '.', '');

        return [$code => $value];
    });
    $defaultRosterFields = \App\Support\ProductRoster::defaultFields();
    $rosterFieldValues = old('jersey_roster_fields', $product->jersey_roster_fields ?: $defaultRosterFields);
    $selectedFaqIds = collect(session()->hasOldInput()
        ? old('faq_ids', [])
        : ($product->relationLoaded('faqs') ? $product->faqs->pluck('id')->all() : []))
        ->map(fn ($id) => (int) $id)
        ->filter()
        ->unique()
        ->values();
    $optionGroupValidationErrors = collect($errors->getMessages())
        ->reduce(function (array $grouped, array $messages, string $key): array {
            if (preg_match('/^option_groups\.(\d+)\./', $key, $matches) !== 1) {
                return $grouped;
            }

            $index = (int) $matches[1];
            $grouped[$index] = array_values(array_unique(array_merge($grouped[$index] ?? [], $messages)));

            return $grouped;
        }, []);
    $primaryCategoryName = optional(collect($categoryOptions)->firstWhere('id', (int) $primaryCategoryId))->indented_name;
    $categorySearchOptions = collect($categoryOptions)->map(fn ($category) => [
        'id' => (int) $category->id,
        'name' => $category->name,
        'label' => $category->indented_name,
        'slug' => $category->slug,
        'depth' => (int) ($category->depth ?? 0),
        'parent_id' => $category->parent_id ? (int) $category->parent_id : null,
    ])->values()->all();
    $featureValues = old('features', $product->features ?? []);
    $featureIconValues = old('feature_icons', $product->feature_icons ?? []);
    $featureStorefrontValues = session()->hasOldInput()
        ? old('feature_storefront', [])
        : (is_array($product->feature_storefront)
            ? $product->feature_storefront
            : (function () use ($featureValues) {
                $selected = 0;

                return collect($featureValues)->map(function ($feature) use (&$selected) {
                    $show = filled(trim((string) $feature)) && $selected < 4;
                    if ($show) {
                        $selected++;
                    }

                    return $show;
                })->values()->all();
            })());

    $initial = [
        'marketEditor' => $marketEditor,
        'productName' => old('name', $product->name),
        'productSku' => old('sku', $storedSpecificationRows->get('SKU') ?: $product->sku),
        'shortDescription' => old('short_description', $product->short_description),
        'features' => $featureValues,
        'featureIcons' => $featureIconValues,
        'featureStorefront' => $featureStorefrontValues,
        'featureIconPreviews' => collect($featureIconValues)
            ->map(fn ($path) => filled($path) ? \App\Support\PublicMedia::url((string) $path) : '')
            ->values()->all(),
        'descriptionHtml' => old('description_html', $product->description_html),
        'fulfillmentHtml' => old('fulfillment_html', $product->fulfillment_html),
        'slug' => old('slug', $product->slug),
        'primaryCategoryId' => $primaryCategoryId ? (int) $primaryCategoryId : '',
        'primaryCategoryName' => $primaryCategoryName,
        'isFeatured' => $isFeaturedProduct,
        'showInCategoryPage' => $showInCategoryPage,
        'categoryOptions' => $categorySearchOptions,
        'imageUrls' => $imageValues,
        'mediaLibraryIndexUrl' => \Illuminate\Support\Facades\Route::has('admin.media-library.index') ? route('admin.media-library.index', ['purpose' => 'product']) : url('/admin/media-library?purpose=product'),
        'mediaLibraryStoreUrl' => \Illuminate\Support\Facades\Route::has('admin.media-library.store') ? route('admin.media-library.store') : url('/admin/media-library'),
        'priceHeaders' => $priceHeaderValues,
        'pricingMode' => old('pricing_mode', 'standard'),
        'priceRows' => $priceRowValues,
        'priceHighlightColumn' => (int) old('price_table_highlight_column', $product->price_table_highlight_column ?? 1),
        'fabricPriceTables' => $fabricPriceTableValues,
        'sizePriceOptions' => $priceScopeOptions,
        'physicalFeatureTypes' => $physicalFeatureTypes,
        'quantityPriceScopeKeys' => $quantityPriceScopeKeys,
        'mainPriceScopeKey' => (string) old('main_price_scope_key', $product->main_price_scope['key'] ?? ''),
        'mainPriceScopeLabel' => $product->main_price_scope['label'] ?? '',
        'sizePriceTables' => is_array(old('size_price_tables')) ? old('size_price_tables') : collect($product->size_price_tables ?? [])->map(fn ($table) => [
            'key' => $table['key'], 'saved_label' => $table['label'],
            'headers' => array_slice($table['headers'], 1),
            'rows' => collect($table['rows'])->map(fn ($row, $index) => [
                'minimum_quantity' => $table['price_tiers'][$index]['min'] ?? 1,
                'maximum_quantity' => $table['price_tiers'][$index]['max'] ?? null,
                'maximum_quantity_auto' => false,
                'cells' => array_slice($row, 1),
            ])->values()->all(),
            'highlight_column' => $table['highlight_column'], 'note' => $table['note'] ?? '',
        ])->values()->all(),
        'fabricCustomizationTypes' => \App\Enums\JerseyCustomizationType::fabricTypeValues(),
        'optionGroups' => $optionValues,
        'optionGroupErrors' => $optionGroupValidationErrors,
        'jerseyCustomizationTypes' => $jerseyCustomizationTypes,
        'customizationTypeGroups' => collect(\App\Enums\JerseyCustomizationType::menuGroups())
            ->map(fn ($group, $groupKey) => [
                'key' => $groupKey,
                'number' => $group['number'],
                'label' => $group['label'],
                'size_options_enabled' => \App\Support\ProductSizing::supportsMasterDataSizeOptions($groupKey),
                'types' => collect(\App\Enums\JerseyCustomizationType::productConfigurationTypesForGroup($groupKey))->map(fn ($type) => [
                    'value' => $type->value,
                    'label' => $type->label(),
                    'group' => $type->group(),
                ])->values()->all(),
            ])
            ->concat(collect(\App\Support\WorldCupCustomizationRegistry::menuCategories())->map(fn ($category, $categoryKey) => [
                'key' => 'world_cup:'.$categoryKey,
                'number' => $category['number'],
                'label' => 'World Cup / '.$category['label'],
                'size_options_enabled' => false,
                'types' => collect($category['types'])->map(fn ($type) => [
                    'value' => $type->value,
                    'label' => $type->label(),
                    'group' => 'world_cup:'.$type->categoryKey(),
                ])->values()->all(),
            ]))
            ->values()
            ->all(),
        'jerseyCustomizationOptions' => $jerseyCustomizationOptions,
        'worldCupCustomizationOptions' => $worldCupCustomizationOptions,
        'sizeOptionGroups' => $sizeOptionGroups,
        'sizeGroups' => $sizeValues,
        'productionHeaders' => $productionHeaderValues->all(),
        'productionRows' => $productionRowValues->all(),
        'shippingMethods' => $shippingValues,
        'rosterFields' => $rosterFieldValues,
        'artworkTemplateIds' => old('artwork_template_ids', $product->exists ? ($product->artworkTemplates->isNotEmpty() ? $product->artworkTemplates->pluck('id')->all() : array_values(array_filter([$product->artwork_template_id]))) : []),
        'personalizationTemplateIds' => old('personalization_template_ids', $product->exists ? $product->personalizationTemplates->pluck('id')->all() : []),
        'personalizationTemplates' => collect($personalizationTemplates ?? [])->map(fn ($t) => [
            'id' => $t->id,
            'category_id' => $t->category_id,
            'category_label' => $t->category
                ? $t->category->ancestors->pluck('name')->push($t->category->name)->implode(' › ')
                : 'Uncategorized',
            'name' => $t->name,
            'section_title' => $t->section_title,
            'fields' => collect($t->fields ?? [])->filter(fn ($field) => is_array($field) && ($field['enabled'] ?? true))
                ->map(fn ($field) => trim((string) ($field['label'] ?? 'Field')).' · '.(['text' => 'Text', 'number' => 'Number', 'color' => 'Color', 'image' => 'Image upload', 'file' => 'File upload'][$field['type'] ?? 'text'] ?? 'Text'))
                ->take(6)->values()->all(),
            'artwork_fields' => collect($t->artwork_fields ?? [])->filter(fn ($field) => is_array($field) && ($field['enabled'] ?? true))->map(fn ($field) => array_replace($field, ['enabled' => true, 'type_label' => \App\Models\PersonalizationTemplate::FIELD_TYPES[$field['type'] ?? 'text'] ?? 'Text']))->values()->all(),
            'artwork_available' => $t->artwork_usable,
            'artwork_status' => ! $t->is_published ? 'Draft' : (! $t->is_active ? 'Inactive' : ($t->artwork_usable ? 'Active' : 'Needs fields')),
            'color_fields' => collect($t->fields ?? [])->where('type', 'color')
                ->filter(fn ($field) => (bool) ($field['enabled'] ?? true))
                ->map(fn ($field) => ['label' => $field['label'], 'colors' => $field['color_options'] ?? []])->values()->all(),
            'available' => (bool) ($t->is_active && $t->is_published && collect($t->fields ?? [])
                ->contains(fn ($field) => is_array($field) && ($field['enabled'] ?? true))),
            'status' => ! $t->is_published ? 'Draft' : (! $t->is_active ? 'Inactive' : (collect($t->fields ?? [])->contains(fn ($field) => is_array($field) && ($field['enabled'] ?? true)) ? 'Active' : 'Needs fields')),
        ])->values()->all(),
        'productProfile' => old('product_profile', $product->product_profile ?: 'standard'),
        'productionMethodsEnabled' => (bool) old('production_methods_enabled', $product->production_methods_enabled ?? false),
        'shippingMethodsEnabled' => (bool) old('shipping_methods_enabled', $product->shipping_methods_enabled ?? false),
        'rosterEnabled' => (bool) old('jersey_roster_enabled', $product->jersey_roster_enabled ?? false),
        'rosterPanelOpen' => true,
        'rosterOptional' => (bool) old('jersey_roster_optional', $product->jersey_roster_optional ?? true),
        'artworkUploadEnabled' => (bool) old('artwork_upload_enabled', $product->artwork_upload_enabled ?? false),
        'artworkUploadRequired' => (bool) old('artwork_upload_required', $product->artwork_upload_required ?? false),
        'artworkUploadTitle' => old('artwork_upload_title', $product->artwork_upload_title ?: 'Upload Custom Artwork'),
        'artworkUploadDescription' => old('artwork_upload_description', $product->artwork_upload_description ?: 'Upload one or more artwork files for the production team.'),
        'artworkUploadMaxFiles' => (int) old('artwork_upload_max_files', $product->artwork_upload_max_files ?: 5),
        'artworkUploadMaxFileSizeMb' => (int) old('artwork_upload_max_file_size_mb', $product->artwork_upload_max_file_size_mb ?: 15),
        'artworkUploadAcceptedTypes' => old('artwork_upload_accepted_types', $product->artwork_upload_accepted_types ?: 'pdf,svg,png,jpg,jpeg,webp'),
    ];
    $currentProductStatus = old('status', $product->status ?: 'draft');
    $validationErrorMessages = collect($errors->getMessages())->map(fn ($messages) => $messages[0] ?? 'Please review this field.')->all();
    $validationFieldAliases = [
        'sku' => 'product_specification_text',
        'slug' => 'name',
        'category_id' => 'primary_category_id',
        'subcategory_id' => 'primary_category_id',
        'base_price' => 'price_table_rows.0.1',
        'minimum_quantity' => 'price_table_ranges.0.minimum_quantity',
        'maximum_quantity' => 'price_table_ranges.0.maximum_quantity',
        'price_tiers.0.unit_price' => 'price_table_rows.0.1',
        'fabric_price_tables' => 'option_groups',
        'size_price_tables' => 'size_price_tables_json',
        'main_price_scope_key' => 'main_price_scope_key',
    ];
@endphp

@once
<link rel="stylesheet" href="{{ asset('css/admin-product-markets.css') }}?v=6">
<script src="{{ asset('js/admin-product-markets.js') }}?v=6"></script>
<script>
window.adminProductFormFabric = function (initial = {}) {
    const baseFactory = window.adminProductForm;
    const form = baseFactory ? baseFactory(initial) : {};
    const baseInit = form.init || function () {};
    const nativeCalculatedMaximum = form.calculatedMaximumForPriceRow;
    const baseIsStepComplete = form.isStepComplete || (() => false);
    const baseSelectMasterItem = form.selectMasterItem || null;
    const baseAddOptionValue = form.addOptionValue || null;
    const baseImportPriceTable = form.importPriceTable || null;
    const basePreparePriceImportMapping = form.preparePriceImportMapping || null;
    const baseClosePriceImportMapping = form.closePriceImportMapping || null;
    const baseApplyPriceImportMapping = form.applyPriceImportMapping || null;
    const baseConfirmNewFeature = form.confirmNewFeature || null;
    const baseSelectSizeGroup = form.selectSizeGroup;
    const baseIsSizeGroupSelected = form.isSizeGroupSelected;

    return Object.assign(form, window.nextPlayProductMarkets(initial.marketEditor || {}), {
        // The product form also supports previously compiled admin.js assets.
        // Keep the Master Data picker state here so a Vite rebuild is not required.
        calculatedMaximumForPriceRow(index) {
            // A regional table supports an explicit 10+ final band. Importing
            // that band must not silently turn it into exactly ten pieces.
            if (this.marketActive !== this.marketNative && index === this.priceRows.length - 1) return '';
            return nativeCalculatedMaximum.call(this,index);
        },
        physicalSizeSelections: {},
        physicalFeatureTypes: initial.physicalFeatureTypes || [],
        isPhysicalFeature(group) {
            return this.physicalFeatureTypes.includes(group?.jersey_customization_type);
        },
        quantityFeatures() {
            return (this.optionGroups || []).filter(group => this.isPhysicalFeature(group) && group.size_usage === 'quantity');
        },
        quantityFeatureScopeKeys: initial.quantityPriceScopeKeys || {},
        isSizeGroupSelected(id) {
            if (typeof id === 'string' && id.startsWith('physical-')) return this.sizeGroups.some(group => group.code === id);
            return baseIsSizeGroupSelected ? baseIsSizeGroupSelected.call(this, id) : this.sizeGroups.some(group => Number(group.size_option_group_id || 0) === Number(id));
        },
        togglePhysicalSize(master, id, checked) {
            const current = this.physicalSizeSelections[master.id] || [];
            this.physicalSizeSelections[master.id] = checked ? [...new Set([...current, id])].slice(0, 200) : current.filter(value => value !== id);
        },
        selectSizeGroup(master) {
            if (!master) return;
            if (!master.physical_type) return baseSelectSizeGroup.call(this, master);
            if (this.isSizeGroupSelected(master.id)) return;
            const ids = this.physicalSizeSelections[master.id] || [];
            const entries = master.physical_options.filter(option => ids.includes(option.id));
            if (!entries.length || entries.length > 200 || this.optionGroups.some(group => group.jersey_customization_type === master.physical_type)) return;
            this.sizeGroups.push({client_key: this.clientKey(), name: master.name, code: master.slug,
                physical_type: master.physical_type, physical_size_option_ids: entries.map(option => option.id),
                audience_label: master.audience_label, sizes: entries.map(option => option.label),
                size_entries: entries.map(({label, code}) => ({label, code})),
                size_codes: Object.fromEntries(entries.map(option => [option.label, option.code])),
                size_price_adjustments: {}, has_size_extra_charges: false, chart_enabled: false,
                price_scope_keys: master.price_scope_keys || [], is_active: true});
            this.handleProgressChange(false);
        },
        mainPriceScopeKey: String(initial.mainPriceScopeKey || ''),
        mainPriceScopeLabel: initial.mainPriceScopeLabel || '',
        sizePriceTables: (initial.sizePriceTables || []).filter(table => table && Array.isArray(table.headers) && Array.isArray(table.rows)).map((table, index) => ({ ...table, client_key: `size-price-${index}` })),
        sizePriceSequence: (initial.sizePriceTables || []).length,
        activeSizePriceEditor: (initial.sizePriceTables || []).length ? 'size-price-0' : '',
        allSizePriceOptions: initial.sizePriceOptions || [],
        availableSizePriceOptions(groups = this.sizeGroups || []) {
            const keys = new Set(groups.flatMap(group => {
                if (group.is_active === false || group.is_active === 0 || group.is_active === '0') return [];
                if (group.size_option_group_id) {
                    const master = (initial.sizeOptionGroups || []).find(item => Number(item.id) === Number(group.size_option_group_id));
                    return master?.price_scope_keys || [];
                }
                return group.price_scope_keys || [];
            }));
            this.quantityFeatures().forEach(group => {
                if ((group.values || []).length) (this.quantityFeatureScopeKeys[group.jersey_customization_type] || []).forEach(key => keys.add(key));
            });
            return this.allSizePriceOptions.filter(option => keys.has(option.key));
        },
        // A scope can be shared by more than one chart. Only scopes that actually
        // disappear are affected by removing a chart.
        missingSizePriceScopes(groups = this.sizeGroups || []) {
            const available = new Set(this.availableSizePriceOptions(groups).map(option => option.key));
            return {
                main: Boolean(this.mainPriceScopeKey && !available.has(this.mainPriceScopeKey)),
                tables: this.sizePriceTables.filter(table => table.key && !available.has(table.key)),
            };
        },
        removeProductSizeGroup(index) {
            const group = this.sizeGroups[index];
            if (!group) return;
            const remaining = this.sizeGroups.filter((_, i) => i !== index);
            const before = this.missingSizePriceScopes();
            const after = this.missingSizePriceScopes(remaining);
            const mainLost = after.main && !before.main;
            const lost = after.tables.filter(table => !before.tables.includes(table));
            if (mainLost || lost.length) {
                const effects = [];
                if (mainLost) effects.push(`The main price table (${this.allSizePriceOptions.find(option => option.key === this.mainPriceScopeKey)?.label || this.mainPriceScopeLabel || this.mainPriceScopeKey}) will become All sizes / unassigned. Its quantities and prices will be retained.`);
                if (lost.length) effects.push(`Remove ${lost.length} affected additional price table(s): ${lost.map(table => this.sizePriceLabel(table)).join(', ')}.`);
                if (!window.confirm([`Remove size group "${group.name}"?`, ...effects, 'Continue only if these pricing changes are intended. Cancel to keep the chart and review the pricing first.'].join('\n\n'))) {
                    return;
                }
                if (mainLost) this.mainPriceScopeKey = '';
                // Keep every unaffected table, including any unsaved edits.
                for (let i = this.sizePriceTables.length - 1; i >= 0; i--) {
                    if (lost.includes(this.sizePriceTables[i])) this.removeSizePriceTable(i);
                }
            }
            this.sizeGroups.splice(index, 1);
            this.handleProgressChange(false);
        },
        templateCategoryApprovals: {},
        categoryMismatch(template) {
            return Boolean(this.categoryId && template?.category_id && String(template.category_id) !== String(this.categoryId));
        },
        templateApprovalKey(scope, template) {
            return `${scope}:${this.categoryId}:${template.id}:${template.category_id}`;
        },
        templateCategoryMessage(template) {
            return `${template.name || template.section_title}: ${template.category_label || 'Different category'}`;
        },
        confirmation: {title: '', message: '', details: [], confirmLabel: 'Proceed', onConfirm: null, onCancel: null},
        openConfirmation({title, message, details = [], confirmLabel = 'Proceed', onConfirm, onCancel = null}) {
            if (this.$refs.adminConfirmationDialog.open) return;
            this.confirmation = {title, message, details, confirmLabel, onConfirm, onCancel};
            this.$refs.adminConfirmationDialog.showModal();
            this.$nextTick(() => this.$refs.adminConfirmationCancel?.focus());
        },
        resolveConfirmation(accepted) {
            if (!this.$refs.adminConfirmationDialog.open) return;
            const callback = accepted ? this.confirmation.onConfirm : this.confirmation.onCancel;
            this.$refs.adminConfirmationDialog.close();
            this.confirmation = {title: '', message: '', details: [], confirmLabel: 'Proceed', onConfirm: null, onCancel: null};
            if (callback) callback();
        },
        confirmTemplateCategory(template, scope, onConfirm) {
            const key = this.templateApprovalKey(scope, template);
            if (!this.categoryMismatch(template) || this.templateCategoryApprovals[key]) {
                onConfirm();
                return;
            }
            this.openConfirmation({
                title: 'Category mismatch',
                message: 'This template belongs to a different category. Do you want to proceed with this selection?',
                details: [
                    {label: 'Product category', value: this.selectedCategoryName?.() || this.categoryName || this.categoryId},
                    {label: 'Selected template', value: template.name || template.section_title},
                    {label: 'Selected template category', value: template.category_label || 'Different category'},
                ],
                onConfirm: () => { this.templateCategoryApprovals[key] = true; onConfirm(); },
            });
        },
        pendingTemplateCategoryMismatches() {
            return [
                ...this.personalizationTemplateIds.map(id => ({scope: 'individual', template: this.personalizationTemplateById(id)})),
                ...this.artworkTemplateIds.map(id => ({scope: 'artwork', template: this.personalizationTemplateById(id)})),
            ].filter(({scope, template}) => this.categoryMismatch(template) && !this.templateCategoryApprovals[this.templateApprovalKey(scope, template)]);
        },
        submitProductForm(event) {
            const missing = this.missingSizePriceScopes();
            if (missing.main || missing.tables.length) {
                event.preventDefault();
                if (missing.tables.length && !missing.main) this.activeSizePriceEditor = missing.tables[0].client_key;
                this.goToStep('pricing');
                window.alert('A price table refers to a size or category that is no longer assigned. Choose an available scope, explicitly use all sizes for the main table, or remove the affected additional table before saving.');
                return;
            }
            const mismatches = this.pendingTemplateCategoryMismatches();
            if (mismatches.length) {
                event.preventDefault();
                const form = event.currentTarget || event.target;
                const submitter = event.submitter;
                this.openConfirmation({
                    title: 'Category mismatch',
                    message: 'The listed templates belong to a different category. Do you want to proceed and save this product?',
                    details: [
                        {label: 'Product category', value: this.selectedCategoryName?.() || this.categoryName || this.categoryId},
                        ...mismatches.map(({scope, template}) => ({label: scope === 'artwork' ? 'Artwork & Design' : 'Item Personalisation', value: this.templateCategoryMessage(template)})),
                    ],
                    confirmLabel: 'Proceed & save',
                    onConfirm: () => {
                        mismatches.forEach(({scope, template}) => { this.templateCategoryApprovals[this.templateApprovalKey(scope, template)] = true; });
                        this.$nextTick(() => submitter ? form.requestSubmit(submitter) : form.requestSubmit());
                    },
                    onCancel: () => {
                        const section = mismatches[0].scope === 'artwork' ? 'artwork' : 'item-personalization';
                        this.$nextTick(() => document.getElementById(section)?.scrollIntoView({behavior: 'smooth', block: 'center'}));
                    },
                });
                return;
            }
            if (!this.prepareMarketSubmit(event)) return;
            this.syncProductImageInput();
            this.$refs.sizePricePayload.value = this.sizePricePayload();
        },
        hasUnusedSizePriceOption() {
            return this.availableSizePriceOptions().some(option => option.key !== this.mainPriceScopeKey && !this.sizePriceTables.some(table => table.key === option.key));
        },
        addSizePriceTable() {
            if (this.sizePriceTables.length >= 50 || !this.hasUnusedSizePriceOption()) return;
            const headers = (this.priceHeaders || []).slice();
            const rows = this.cloneDefaultFabricRows(headers).map(row => ({...row, maximum_quantity_auto: false}));
            const client_key = `size-price-${this.sizePriceSequence++}`;
            this.sizePriceTables.push({client_key, key: '', headers: headers.length ? headers : ['Product price'],
                rows: rows.length ? rows : [{minimum_quantity: 1, maximum_quantity: null, cells: ['']}],
                highlight_column: Number(this.priceHighlightColumn || 1), note: ''});
            this.activeSizePriceEditor = client_key;
        },
        removeSizePriceTable(index) {
            const removed = this.sizePriceTables.splice(index, 1)[0];
            if (this.activeSizePriceEditor === removed?.client_key) this.activeSizePriceEditor = this.sizePriceTables[Math.max(0, index - 1)]?.client_key || '';
        },
        sizePriceLabel(table) {
            return this.allSizePriceOptions.find(option => option.key === table.key)?.label || table.saved_label || 'New price table';
        },
        sizePricePayload() {
            return JSON.stringify(this.sizePriceTables.map(table => ({key: table.key,
                headers: table.headers.map(value => String(value ?? '')),
                rows: table.rows.map(row => ({minimum_quantity: row.minimum_quantity === '' ? null : row.minimum_quantity,
                    maximum_quantity: row.maximum_quantity === '' ? null : (row.maximum_quantity ?? null),
                    cells: row.cells.map(value => String(value ?? ''))})),
                highlight_column: table.highlight_column, note: table.note || '',
            })));
        },
        importSizePriceTable(event, table) {
            this.rememberPriceImportTarget(null, '');
            return this.importPriceTable(event, table, this.sizePriceLabel(table));
        },
        personalizationTemplateIds: (initial.personalizationTemplateIds || []).map(String),
        personalizationTemplates: Array.isArray(initial.personalizationTemplates) ? initial.personalizationTemplates : [],
        artworkTemplateIds: (initial.artworkTemplateIds || (initial.artworkTemplateId ? [initial.artworkTemplateId] : [])).map(String),
        personalizationPickerScope: 'individual',
        personalizationPickerOpen: false,
        personalizationPickerSearch: '',
        personalizationPickerCategoryId: '',
        personalizationTemplateById(id) {
            return this.personalizationTemplates.find(template => String(template.id) === String(id));
        },
        selectedArtworkTemplates() {
            return this.artworkTemplateIds.map(id=>this.personalizationTemplateById(id) || {id,name:'Artwork template',artwork_available:false,artwork_fields:[]});
        },
        hasUsableArtworkTemplate() {
            return this.selectedArtworkTemplates().some(template=>template.artwork_available);
        },
        isStepComplete(stepId) {
            return (stepId === 'artwork' && this.hasUsableArtworkTemplate()) || baseIsStepComplete.call(this, stepId);
        },
        pickerTemplates() {
            if (this.personalizationPickerScope !== 'artwork') return this.personalizationTemplates;
            return this.personalizationTemplates.map(template => ({...template,
                fields: (template.artwork_fields || []).map(field => `${field.label} · ${field.type_label}`),
                available: template.artwork_available,
                status: template.artwork_status,
            }));
        },
        pickerTemplateSelected(id) {
            return this.personalizationPickerScope === 'artwork'
                ? this.artworkTemplateIds.includes(String(id)) : this.isPersonalizationTemplateSelected(id);
        },
        pickerSelectionCount() {
            return this.personalizationPickerScope === 'artwork' ? this.artworkTemplateIds.length : this.personalizationTemplateIds.length;
        },
        pickerSelectionLimitReached() {
            return this.pickerSelectionCount() >= 10;
        },
        selectPickerTemplate(template) {
            if (this.personalizationPickerScope !== 'artwork') return this.addPersonalizationTemplate(template);
            if (!this.personalizationTemplateById(template?.id)?.artwork_available || this.pickerTemplateSelected(template.id) || this.pickerSelectionLimitReached()) return;
            this.confirmTemplateCategory(template, 'artwork', () => {
                this.artworkTemplateIds.push(String(template.id));
                this.handleProgressChange(false);
            });
        },
        removeArtworkTemplate(id) {
            const template = this.personalizationTemplateById(id);
            if (template) delete this.templateCategoryApprovals[this.templateApprovalKey('artwork', template)];
            this.artworkTemplateIds = this.artworkTemplateIds.filter(value=>value !== String(id));
            this.handleProgressChange(false);
        },
        filteredPersonalizationTemplates() {
            const query = String(this.personalizationPickerSearch || '').trim().toLowerCase();
            const category = String(this.personalizationPickerCategoryId || '');
            return this.pickerTemplates().filter(template =>
                (!category || String(template.category_id) === category) &&
                (!query || [template.name, template.section_title, template.category_label, ...(template.fields || [])]
                    .some(text => String(text || '').toLowerCase().includes(query)))
            );
        },
        isPersonalizationTemplateSelected(id) {
            return this.personalizationTemplateIds.includes(String(id));
        },
        personalizationPickerCategories() {
            const categories = new Map();
            this.pickerTemplates().forEach(template => {
                if (template.category_id && !categories.has(String(template.category_id))) {
                    categories.set(String(template.category_id), template.category_label);
                }
            });
            return [...categories].map(([id, label]) => ({id, label})).sort((a, b) => a.label.localeCompare(b.label));
        },
        openPersonalizationPicker(scope = 'individual') {
            this.personalizationPickerScope = scope;
            this.personalizationPickerSearch = '';
            this.personalizationPickerCategoryId = String(this.categoryId || '');
            this.personalizationPickerOpen = true;
            document.documentElement.classList.add('overflow-hidden');
        },
        closePersonalizationPicker() {
            this.personalizationPickerOpen = false;
            document.documentElement.classList.remove('overflow-hidden');
        },
        artworkAssignmentBlocked(template) {
            return Boolean(template?.artwork_available && !this.artworkTemplateIds.includes(String(template.id))
                && this.artworkTemplateIds.length >= 10);
        },
        addPersonalizationTemplate(template) {
            // Both groups belong to the same Master Data template. Reuse the loaded record.
            template = this.personalizationTemplateById(template?.id);
            if (!template?.available || this.isPersonalizationTemplateSelected(template.id)
                || this.personalizationTemplateIds.length >= 10 || this.artworkAssignmentBlocked(template)) return;
            this.confirmTemplateCategory(template, 'individual', () => {
                const id = String(template.id);
                if (this.isPersonalizationTemplateSelected(id) || this.personalizationTemplateIds.length >= 10
                    || this.artworkAssignmentBlocked(template)) return;
                this.personalizationTemplateIds.push(id);
                if (template.artwork_available) {
                    if (!this.artworkTemplateIds.includes(id)) this.artworkTemplateIds.push(id);
                    // One category confirmation covers both groups of the same template.
                    if (this.templateCategoryApprovals[this.templateApprovalKey('individual', template)]) {
                        this.templateCategoryApprovals[this.templateApprovalKey('artwork', template)] = true;
                    }
                }
                this.rosterEnabled = true;
                this.handleProgressChange(false);
            });
        },
        removePersonalizationTemplate(id) {
            const template = this.personalizationTemplateById(id);
            if (template) delete this.templateCategoryApprovals[this.templateApprovalKey('individual', template)];
            this.personalizationTemplateIds = this.personalizationTemplateIds.filter(value => value !== String(id));
            this.rosterEnabled = this.personalizationTemplateIds.length > 0;
            this.handleProgressChange(false);
        },
        // Cross-category templates are allowed after explicit confirmation.
        selectCategory(id, label = '') {
            const next = id === '' || id === null ? '' : String(id);
            if (String(this.categoryId || '') !== next) this.templateCategoryApprovals = {};
            this.categoryId = next;
            this.categoryName = label || this.selectedCategoryName();
            this.closeCategoryDropdown();
            this.handleProgressChange();
        },
        confirmNewFeature() {
            const type = String(this.newFeatureType || '');
            if (type.startsWith('__size_options__:')) {
                const context = type.slice('__size_options__:'.length);
                if (!context) {
                    this.newFeatureNameError = 'Choose a valid size option section before continuing.';
                    return;
                }

                this.closeNewFeatureDialog();
                this.$nextTick(() => this.openSizeGroupPicker(context));
                return;
            }

            if (this.physicalFeatureTypes.includes(type) && this.sizeGroups.some(group => group.code === 'physical-' + type.replace(/_/g, '-'))) {
                this.newFeatureNameError = 'This size source is already assigned in Sizes & Quantities. Remove that assignment first.';
                return;
            }
            if (baseConfirmNewFeature) {
                return baseConfirmNewFeature.call(this);
            }
        },
        sizePickerContexts() {
            // Use the registry's size-enabled sections, and actual available groups
            // instead of inferring a section from unrelated product option choices.
            const contexts = new Map((this.customizationTypeGroups || [])
                .filter(group => group.size_options_enabled !== false)
                .map(group => [String(group.key || group.types?.[0]?.group || ''), group.label])
                .filter(([key]) => key));
            (this.sizeOptionGroups || []).forEach(group => {
                const key = String(group.customization_group || '');
                if (key && !contexts.has(key)) contexts.set(key, group.customization_group_label || key);
            });
            return [...contexts].map(([key, label]) => ({key, label}));
        },
        openSizeGroupPicker(preferredContext = '') {
            const explicitContext = String(preferredContext || '').trim();
            this.sizeGroupPickerSearch = '';
            this.sizeGroupPickerContext = explicitContext && (this.sizeOptionGroups || []).some(group => String(group.customization_group || '') === explicitContext) ? explicitContext : '';
            this.sizeGroupPickerOpen = true;
            document.documentElement.classList.add('overflow-hidden');
        },
        fabricPriceTables: initial.fabricPriceTables || {},
        fabricCustomizationTypes: initial.fabricCustomizationTypes || [],
        priceImportTargetTable: null,
        priceImportTargetLabel: '',
        priceImportTargetMode: 'product',
        fabricPriceImportTargetKey: '',
        fabricPriceImportTargetGroupIndex: null,
        fabricPriceImportTargetValueIndex: null,
        init() {
            if (this.marketMounted) return;
            baseInit.call(this);
            this.rosterEnabled = this.personalizationTemplateIds.length > 0;
            (this.optionGroups || []).forEach((group) => {
                (group.values || []).forEach((value) => this.ensureFabricPricing(value, group));
            });
            this.initializeMarketEditor();
        },
        isFabricGroup(group) {
            return this.fabricCustomizationTypes.includes(group?.jersey_customization_type || '');
        },
        fabricPricingValues() {
            return (this.optionGroups || []).flatMap((group) => {
                if (! this.isFabricGroup(group)) {
                    return [];
                }

                return (group.values || []).filter((value) => value && value.is_active !== false);
            });
        },
        hasCompleteFabricPricing() {
            const fabrics = this.fabricPricingValues();

            return fabrics.length > 0
                && fabrics.every((value) => Boolean(value?.fabric_price_table?.has_custom_pricing));
        },
        defaultFabricPricingLabel() {
            const fabrics = this.fabricPricingValues();
            const defaultFabric = fabrics.find((value) => Boolean(value?.is_default)) || fabrics[0] || null;

            return defaultFabric?.label
                ? `the default fabric (${defaultFabric.label})`
                : 'the default fabric';
        },
        priceImportDialogTitle() {
            return this.priceImportTargetTable
                ? `Map the ${this.priceImportTargetLabel || 'fabric'} price table`
                : 'Map the uploaded price table';
        },
        priceImportDialogDescription() {
            return this.priceImportTargetTable
                ? 'Import this spreadsheet into the selected table only. The default product price table will not change.'
                : 'No predefined Excel structure is required. Select how this spreadsheet should become the customer-visible price table.';
        },
        isImportingFabricTable(table) {
            const activeTable = this.resolvePriceImportTargetTable();
            return Boolean(this.priceImportBusy && activeTable && activeTable === table);
        },
        resolveFabricPriceTableByKey(fabricKey) {
            const key = String(fabricKey || '').trim();
            if (key === '') {
                return null;
            }

            for (const group of (this.optionGroups || [])) {
                for (const value of (group.values || [])) {
                    if (! value?.fabric_price_table) {
                        continue;
                    }

                    const valueKey = String(value.fabric_price_table.fabric_key || this.fabricPriceKey(value) || '').trim();
                    if (valueKey === key) {
                        return value.fabric_price_table;
                    }
                }
            }

            return null;
        },
        resolveFabricPriceTableByPosition(groupIndex, valueIndex) {
            // Null means no fabric target, not fabric group 0 / value 0.
            if (groupIndex === null || groupIndex === undefined || valueIndex === null || valueIndex === undefined) return null;
            const gIndex = Number(groupIndex);
            const vIndex = Number(valueIndex);
            if (! Number.isInteger(gIndex) || ! Number.isInteger(vIndex)) {
                return null;
            }
            return this.optionGroups?.[gIndex]?.values?.[vIndex]?.fabric_price_table || null;
        },
        hasRememberedFabricImportTarget() {
            return this.priceImportTargetMode === 'fabric'
                || String(this.fabricPriceImportTargetKey || '').trim() !== ''
                || this.fabricPriceImportTargetGroupIndex !== null
                || this.fabricPriceImportTargetValueIndex !== null;
        },
        resolvePriceImportTargetTable() {
            if (! this.hasRememberedFabricImportTarget()) {
                return null;
            }

            if (this.priceImportTargetTable?.client_key) {
                return this.sizePriceTables.find(table => table.client_key === this.priceImportTargetTable.client_key) || null;
            }

            const positionedTarget = this.resolveFabricPriceTableByPosition(
                this.fabricPriceImportTargetGroupIndex,
                this.fabricPriceImportTargetValueIndex,
            );
            const keyTarget = this.resolveFabricPriceTableByKey(this.fabricPriceImportTargetKey);

            return positionedTarget || keyTarget || this.priceImportTargetTable || null;
        },
        rememberPriceImportTarget(targetTable = null, targetLabel = '', fabricKey = '', groupIndex = null, valueIndex = null) {
            this.priceImportTargetTable = targetTable || null;
            this.priceImportTargetLabel = targetLabel || '';
            this.priceImportTargetMode = targetTable ? 'fabric' : 'product';
            this.fabricPriceImportTargetKey = targetTable ? String(fabricKey || targetTable.fabric_key || '').trim() : '';
            this.fabricPriceImportTargetGroupIndex = targetTable && groupIndex !== null ? Number(groupIndex) : null;
            this.fabricPriceImportTargetValueIndex = targetTable && valueIndex !== null ? Number(valueIndex) : null;
        },
        preparePriceImportMapping(matrix, fileName, targetTable = null, targetLabel = '') {
            const rememberedFabricTarget = this.hasRememberedFabricImportTarget()
                ? {
                    table: this.resolvePriceImportTargetTable(),
                    label: this.priceImportTargetLabel,
                    key: this.fabricPriceImportTargetKey,
                    groupIndex: this.fabricPriceImportTargetGroupIndex,
                    valueIndex: this.fabricPriceImportTargetValueIndex,
                }
                : null;

            if (targetTable) {
                this.rememberPriceImportTarget(targetTable, targetLabel, targetTable.fabric_key || '', this.fabricPriceImportTargetGroupIndex, this.fabricPriceImportTargetValueIndex);
            } else if (! rememberedFabricTarget) {
                this.rememberPriceImportTarget(null, '');
            }

            const activeTarget = this.resolvePriceImportTargetTable();
            const activeLabel = activeTarget ? (this.priceImportTargetLabel || targetLabel || 'fabric') : '';

            if (basePreparePriceImportMapping) {
                const result = basePreparePriceImportMapping.call(this, matrix, fileName, activeTarget, activeLabel);

                // Older compiled admin.js builds ignore the target arguments and reset the import target.
                // Restore the fabric target immediately so Generate can never fall back to the main table.
                if (activeTarget) {
                    this.rememberPriceImportTarget(
                        activeTarget,
                        activeLabel,
                        this.fabricPriceImportTargetKey || activeTarget.fabric_key || '',
                        this.fabricPriceImportTargetGroupIndex,
                        this.fabricPriceImportTargetValueIndex,
                    );
                }

                return result;
            }
        },
        closePriceImportMapping() {
            if (baseClosePriceImportMapping) {
                baseClosePriceImportMapping.call(this);
            } else {
                this.priceImportMappingOpen = false;
                this.priceImportMappingError = '';
            }
            this.rememberPriceImportTarget(null, '');
        },
        importPriceTable(event, targetTable = null, targetLabel = '') {
            if (targetTable) {
                this.rememberPriceImportTarget(
                    targetTable,
                    targetLabel,
                    this.fabricPriceImportTargetKey || targetTable.fabric_key || '',
                    this.fabricPriceImportTargetGroupIndex,
                    this.fabricPriceImportTargetValueIndex,
                );
                targetTable.import_status = '';
                targetTable.import_error = '';
            } else {
                this.rememberPriceImportTarget(null, '');
            }
            if (baseImportPriceTable) {
                return baseImportPriceTable.call(this, event, targetTable, targetLabel);
            }
        },
        importFabricPriceTable(event, table, label = '', fabricKey = '', groupIndex = null, valueIndex = null) {
            if (! table) {
                return;
            }
            const resolvedKey = String(fabricKey || table.fabric_key || '').trim();
            if (resolvedKey !== '') {
                table.fabric_key = resolvedKey;
            }
            table.has_custom_pricing = true;
            this.rememberPriceImportTarget(table, label, resolvedKey, groupIndex, valueIndex);
            return this.importPriceTable(event, table, label);
        },
        applyPriceImportMapping() {
            const targetTable = this.resolvePriceImportTargetTable();
            if (! targetTable) {
                if (this.hasRememberedFabricImportTarget()) {
                    this.priceImportMappingError = 'The selected price table could not be found. Close this import window and click Import Excel on the intended table again.';
                    return;
                }
                if (baseApplyPriceImportMapping) {
                    return baseApplyPriceImportMapping.call(this);
                }
                return;
            }

            this.priceImportMappingError = '';
            try {
                const dataRows = this.priceImportMatrix
                    .slice(Number(this.priceImportHeaderRowIndex) + 1)
                    .filter(row => row.some(cell => String(cell ?? '').trim() !== ''));
                if (!dataRows.length) throw new Error('No data rows were found below the selected header row.');

                let rangeColumn = null;
                let minColumn = null;
                let maxColumn = null;
                if (this.priceImportQuantityMode === 'range') {
                    rangeColumn = Number(this.priceImportQuantityColumn);
                    if (!Number.isInteger(rangeColumn)) throw new Error('Choose the column that contains quantity ranges.');
                } else {
                    minColumn = Number(this.priceImportMinColumn);
                    maxColumn = this.priceImportMaxColumn === '' ? null : Number(this.priceImportMaxColumn);
                    if (!Number.isInteger(minColumn)) throw new Error('Choose the minimum quantity column.');
                    if (maxColumn !== null && !Number.isInteger(maxColumn)) throw new Error('Choose a valid maximum quantity column.');
                    if (maxColumn !== null && maxColumn === minColumn) throw new Error('Minimum and maximum quantity must use different columns.');
                }

                const mappedQuantity = new Set(
                    this.priceImportQuantityMode === 'range'
                        ? [String(rangeColumn)]
                        : [String(minColumn), ...(maxColumn === null ? [] : [String(maxColumn)])],
                );
                const valueIndexes = this.priceImportIncludedColumns
                    .map(Number)
                    .filter(index => Number.isInteger(index) && !mappedQuantity.has(String(index)));
                if (!valueIndexes.length) throw new Error('Select at least one storefront price-table column.');
                if (valueIndexes.length > 19) throw new Error('A maximum of 19 storefront columns can be imported.');

                const primaryIndex = Number(this.priceImportPrimaryPriceColumn);
                if (!valueIndexes.includes(primaryIndex)) throw new Error('Choose a primary live price column from the selected storefront columns.');

                const importedRows = [];
                dataRows.forEach((row, sourceIndex) => {
                    const values = valueIndexes.map(index => String(row[index] ?? '').trim());
                    const quantityRaw = this.priceImportQuantityMode === 'range'
                        ? String(row[rangeColumn] ?? '').trim()
                        : String(row[minColumn] ?? '').trim();
                    if (quantityRaw === '' && values.every(value => value === '')) return;

                    let range;
                    if (this.priceImportQuantityMode === 'range') {
                        range = this.parseQuantityRange(row[rangeColumn]);
                    } else {
                        const minimum = this.spreadsheetInteger(row[minColumn]);
                        const maximum = maxColumn === null ? '' : this.spreadsheetInteger(row[maxColumn], { allowBlank: true });
                        if (!Number.isInteger(minimum)) throw new Error(`Spreadsheet row ${Number(this.priceImportHeaderRowIndex) + sourceIndex + 2} has an invalid minimum quantity.`);
                        if (maximum !== '' && (!Number.isInteger(maximum) || maximum < minimum)) {
                            throw new Error(`Spreadsheet row ${Number(this.priceImportHeaderRowIndex) + sourceIndex + 2} has an invalid maximum quantity.`);
                        }
                        range = { minimum_quantity: minimum, maximum_quantity: maximum };
                    }

                    if (values.every(value => value === '')) {
                        throw new Error(`Spreadsheet row ${Number(this.priceImportHeaderRowIndex) + sourceIndex + 2} has a quantity but no selected storefront values.`);
                    }
                    importedRows.push({ ...range, cells: values });
                });

                if (!importedRows.length) throw new Error('No usable price rows were found using the selected mapping.');
                if (importedRows.length > 200) throw new Error('A maximum of 200 price rows can be imported.');

                importedRows.forEach((row, index) => {
                    const minimum = Number(row.minimum_quantity);
                    if (!Number.isInteger(minimum) || minimum < 1) {
                        row.minimum_quantity = '';
                        row.maximum_quantity = '';
                        return;
                    }

                    const nextMinimum = Number(importedRows[index + 1]?.minimum_quantity);
                    if (Number.isInteger(nextMinimum) && nextMinimum > minimum && String(row.maximum_quantity ?? '').trim() === '') {
                        row.maximum_quantity = nextMinimum - 1;
                        return;
                    }

                    const maximum = Number(row.maximum_quantity);
                    if (String(row.maximum_quantity ?? '').trim() !== '' && (!Number.isInteger(maximum) || maximum < minimum)) {
                        row.maximum_quantity = '';
                    }
                });

                const importedHeaders = valueIndexes.map(index => this.priceImportHeaders[index]);
                const importedHighlightColumn = valueIndexes.indexOf(primaryIndex) + 1;
                const statusMessage = `${importedRows.length} row${importedRows.length === 1 ? '' : 's'} and ${importedHeaders.length} column${importedHeaders.length === 1 ? '' : 's'} generated from ${this.priceImportFileName}. Quantity maximums were completed automatically from the next row's starting quantity.`;

                targetTable.headers = importedHeaders;
                targetTable.rows = importedRows.map(row => ({
                    minimum_quantity: row.minimum_quantity,
                    maximum_quantity: row.maximum_quantity,
                    maximum_quantity_auto: String(row.maximum_quantity ?? '').trim() === '',
                    cells: Array.isArray(row.cells) ? row.cells.slice() : [],
                }));
                targetTable.highlight_column = importedHighlightColumn;
                targetTable.has_custom_pricing = true;
                targetTable.import_status = statusMessage;
                targetTable.import_error = '';
                this.normalizeFabricPriceTable(targetTable);
                this.closePriceImportMapping();
            } catch (error) {
                this.priceImportMappingError = error instanceof Error ? error.message : 'The selected spreadsheet mapping could not be applied.';
                const failedTargetTable = this.resolvePriceImportTargetTable();
                if (failedTargetTable) {
                    failedTargetTable.import_error = this.priceImportMappingError;
                }
            }
        },
        fabricPriceKey(value) {
            const masterId = Number(value?.jersey_customization_option_id || 0);
            if (masterId > 0) {
                return `master:${masterId}`;
            }
            const code = String(value?.code || value?.label || '').trim().toLowerCase()
                .replace(/[^a-z0-9]+/g, '-')
                .replace(/^-+|-+$/g, '');
            return code ? `code:${code}` : '';
        },
        cloneDefaultFabricRows(headers = null) {
            const sourceHeaders = Array.isArray(headers) && headers.length ? headers : (this.priceHeaders || []);
            return (this.priceRows || []).map((row, index) => {
                const copiedCells = Array.isArray(row.cells) ? row.cells.slice(0, sourceHeaders.length) : [];
                return {
                    minimum_quantity: row.minimum_quantity || (index === 0 ? 1 : ''),
                    maximum_quantity: row.maximum_quantity || '',
                    maximum_quantity_auto: true,
                    cells: copiedCells.concat(Array(Math.max(sourceHeaders.length - copiedCells.length, 0)).fill('')),
                };
            });
        },
        fabricPriceTableTemplate(value) {
            const key = this.fabricPriceKey(value);
            const saved = key && this.fabricPriceTables ? this.fabricPriceTables[key] : null;
            const headers = Array.isArray(saved?.headers) && saved.headers.length ? saved.headers.slice() : (this.priceHeaders || []).slice();
            const rows = Array.isArray(saved?.rows) && saved.rows.length
                ? saved.rows.map((row, index) => ({
                    minimum_quantity: row.minimum_quantity || (index === 0 ? 1 : ''),
                    maximum_quantity: row.maximum_quantity || '',
                    maximum_quantity_auto: true,
                    cells: Array.isArray(row.cells) ? row.cells.slice(0, headers.length).concat(Array(Math.max(headers.length - row.cells.length, 0)).fill('')) : Array(headers.length).fill(''),
                }))
                : this.cloneDefaultFabricRows(headers);

            return {
                fabric_key: key,
                has_custom_pricing: Boolean(saved?.has_custom_pricing),
                headers: headers.length ? headers : ['Unit Price ('+this.marketActive+')'],
                rows: rows.length ? rows : [{minimum_quantity: 1, maximum_quantity: '', maximum_quantity_auto: true, cells: Array(headers.length || 1).fill('')}],
                highlight_column: Number(saved?.highlight_column || this.priceHighlightColumn || 1),
                note: saved?.note || '',
                import_status: '',
                import_error: '',
            };
        },
        ensureFabricPricing(value, group) {
            if (! this.isFabricGroup(group)) {
                return;
            }
            const key = this.fabricPriceKey(value);
            if (! value.fabric_price_table || value.fabric_price_table.fabric_key !== key) {
                value.fabric_price_table = this.fabricPriceTableTemplate(value);
            }
            value.fabric_price_table.fabric_key = key;
            this.normalizeFabricPriceTable(value.fabric_price_table);
        },
        normalizeFabricPriceTable(table) {
            table.headers = Array.isArray(table.headers) && table.headers.length ? table.headers : ['Unit Price ('+this.marketActive+')'];
            table.rows = Array.isArray(table.rows) && table.rows.length ? table.rows : [{minimum_quantity: 1, maximum_quantity: '', maximum_quantity_auto: true, cells: []}];
            table.import_status = table.import_status || '';
            table.import_error = table.import_error || '';
            table.rows.forEach((row, index) => {
                row.minimum_quantity = row.minimum_quantity || (index === 0 ? 1 : '');
                row.maximum_quantity = row.maximum_quantity || '';
                row.maximum_quantity_auto = row.maximum_quantity_auto !== false;
                row.cells = Array.isArray(row.cells) ? row.cells : [];
                while (row.cells.length < table.headers.length) { row.cells.push(''); }
                if (row.cells.length > table.headers.length) { row.cells.splice(table.headers.length); }
            });
            this.recalculateFabricPriceMaximums(table);
        },
        addFabricPriceHeader(table) {
            table.headers.push('Extra fee');
            table.rows.forEach((row) => row.cells.push(''));
        },
        removeFabricPriceHeader(table, index) {
            if (table.headers.length <= 1) {
                return;
            }
            table.headers.splice(index, 1);
            table.rows.forEach((row) => row.cells.splice(index, 1));
            table.highlight_column = Math.min(Number(table.highlight_column || 1), table.headers.length);
        },
        addFabricPriceRow(table) {
            const previous = table.rows[table.rows.length - 1] || {minimum_quantity: 1};
            const nextMinimum = Math.max(Number(previous.maximum_quantity || previous.minimum_quantity || 0) + 1, 1);
            table.rows.push({minimum_quantity: nextMinimum, maximum_quantity: '', maximum_quantity_auto: true, cells: Array(table.headers.length).fill('')});
            this.recalculateFabricPriceMaximums(table);
        },
        removeFabricPriceRow(table, index) {
            if (table.rows.length <= 1) {
                return;
            }
            table.rows.splice(index, 1);
            this.recalculateFabricPriceMaximums(table);
        },
        recalculateFabricPriceMaximums(table) {
            table.rows.forEach((row, index) => {
                if (row.maximum_quantity_auto === false) {
                    return;
                }
                const next = table.rows[index + 1];
                row.maximum_quantity = next && Number(next.minimum_quantity) > 1 ? Number(next.minimum_quantity) - 1 : '';
            });
        },
        markFabricPriceMaximumManual(row) {
            row.maximum_quantity_auto = false;
        },
        selectMasterItem(item) {
            if (baseSelectMasterItem) {
                const group = this.activeMasterItemGroup();
                baseSelectMasterItem.call(this, item);
                if (group) {
                    const added = (group.values || []).find((value) => Number(value.jersey_customization_option_id || 0) === Number(item.id || 0));
                    if (added) { this.ensureFabricPricing(added, group); }
                }
                return;
            }
        },
        addOptionValue(group) {
            if (baseAddOptionValue) {
                baseAddOptionValue.call(this, group);
                const added = group.values?.[group.values.length - 1];
                if (added) { this.ensureFabricPricing(added, group); }
            }
        },
    });
};

window.productFaqSelector = function (initial = {}) {
    return {
        faqOptions: Array.isArray(initial.options) ? initial.options : [],
        selectedFaqIds: Array.isArray(initial.selected)
            ? [...new Set(initial.selected.map(id => Number(id)).filter(id => id > 0))]
            : [],
        faqPickerOpen: false,
        faqPickerSearch: '',
        openFaqPicker() {
            this.faqPickerSearch = '';
            this.faqPickerOpen = true;
            document.documentElement.classList.add('overflow-hidden');
        },
        closeFaqPicker() {
            this.faqPickerOpen = false;
            document.documentElement.classList.remove('overflow-hidden');
        },
        filteredFaqOptions() {
            const query = String(this.faqPickerSearch || '').trim().toLowerCase();
            return this.faqOptions.filter(faq => !query
                || String(faq.question || '').toLowerCase().includes(query)
                || String(faq.answer || '').toLowerCase().includes(query));
        },
        selectedFaqOptions() {
            const selected = new Set(this.selectedFaqIds.map(id => Number(id)));
            return this.faqOptions.filter(faq => selected.has(Number(faq.id)));
        },
        isFaqSelected(id) {
            return this.selectedFaqIds.some(selectedId => Number(selectedId) === Number(id));
        },
        toggleFaq(id) {
            const normalizedId = Number(id);
            if (!normalizedId) return;
            this.selectedFaqIds = this.isFaqSelected(normalizedId)
                ? this.selectedFaqIds.filter(selectedId => Number(selectedId) !== normalizedId)
                : [...this.selectedFaqIds, normalizedId];
        },
        removeFaq(id) {
            const normalizedId = Number(id);
            this.selectedFaqIds = this.selectedFaqIds.filter(selectedId => Number(selectedId) !== normalizedId);
        },
    };
};
</script>
@endonce


<form method="POST" enctype="multipart/form-data" action="{{ $isEdit ? route('admin.products.update', $product) : route('admin.products.store') }}" class="np-product-form{{ $isEdit ? '' : ' np-product-form--compact' }}" data-validation-errors='@json($validationErrorMessages)' data-validation-field-aliases='@json($validationFieldAliases)' x-data="adminProductFormFabric(@js($initial))" x-init="init()" @submit="submitProductForm($event)" @dragover.window="preventFileDropNavigation($event)" @drop.window="preventFileDropNavigation($event)" @input.debounce.300ms="handleProgressChange(false)" @change.debounce.300ms="handleProgressChange(false)" @admin-rich-editor-updated.window="if ($event.detail.name === 'description_html') { descriptionHtml = $event.detail.value; } handleProgressChange(false);">
    @csrf
    @if($isEdit) @method('PUT') @endif


    <input type="hidden" name="market_editor_present" value="1">
    <input type="hidden" name="market_charge_editor_present" value="1">
    <input type="hidden" name="market_books_revision" value="{{ $marketBooksRevision }}">
    <input type="hidden" name="market_keep_native_matrix" x-ref="marketKeepNative" value="0">
    <input type="hidden" name="market_books_json" x-ref="marketBooksPayload" value="">
    <input type="hidden" name="market_last_tab" x-ref="marketActivePayload" value="">
    <input type="hidden" name="market_form_currency" :value="marketActive">
    <input type="hidden" name="slug" x-model="slug">
    <input type="hidden" name="currency" value="{{ $marketEditor['native'] }}">
    <input type="hidden" name="product_profile" :value="productProfile">
    <input type="hidden" name="is_active" value="1">
    <input type="hidden" name="is_customizable" value="1">
    <input type="hidden" name="track_inventory" value="{{ old('track_inventory', (int) ($product->track_inventory ?? false)) }}">
    <input type="hidden" name="allow_backorder" value="{{ old('allow_backorder', (int) ($product->allow_backorder ?? false)) }}">
    <input type="hidden" name="robots_index" value="{{ old('robots_index', (int) ($product->robots_index ?? true)) }}">
    <input type="hidden" name="robots_follow" value="{{ old('robots_follow', (int) ($product->robots_follow ?? true)) }}">
    @foreach($selectedAttributeValueIds as $attributeValueId)
        <input type="hidden" name="attribute_value_ids[]" value="{{ $attributeValueId }}">
    @endforeach

    <div class="np-product-builder">
        <section class="np-product-builder__main">
            <div class="np-stepper" aria-label="Add product steps" :style="{ '--np-step-count': steps.length }">
                <template x-for="(step, index) in steps" :key="step.id">
                    <a :href="`#${step.id}`" class="np-stepper__item" :class="{ 'is-active': isStepActive(step.id), 'is-complete': isStepComplete(step.id) }" :aria-current="isStepActive(step.id) ? 'step' : null" @click="goToStep(step.id, $event)">
                        <span>
                            <template x-if="isStepComplete(step.id)"><em>✓</em></template>
                            <template x-if="!isStepComplete(step.id)"><b x-text="index + 1"></b></template>
                        </span>
                        <strong x-text="step.label"></strong>
                    </a>
                </template>
            </div>

            <section id="header" class="np-card">
                <header class="np-card__header">
                    <div>
                        <h2>1. Product Basics &amp; Gallery</h2>
                        <p>Add the basic information, category, tags, and product images.</p>
                    </div>
                </header>

                <div class="np-field-stack">
                    <label class="admin-label np-emphasis-label">Product title <span class="text-brand-red">*</span>
                        <input class="admin-input" name="name" x-model="productName" @input="updateSlug()" required maxlength="220" placeholder="e.g., Custom Baseball Jersey">
                    </label>

                    <label class="admin-label np-emphasis-label">Short product summary <span class="text-brand-red">*</span>
                        <textarea class="admin-textarea np-textarea-sm" name="short_description" maxlength="1500" x-model="shortDescription" placeholder="Describe your product in a few words..."></textarea>
                    </label>

                    <div class="np-product-highlights-card rounded-2xl border border-slate-200 bg-slate-50 p-4">
                        <div class="np-product-highlights-header">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <label class="admin-label np-emphasis-label mb-0">Product Highlights</label>
                                    <span class="np-highlight-count" x-text="`${storefrontHighlightCount()} / 4 shown`"></span>
                                </div>
                                <p class="mt-1 text-xs leading-5 text-slate-500">Add selling points and choose exactly which highlights appear on the storefront. You can show up to 4.</p>
                            </div>
                            <button type="button" class="np-secondary-button shrink-0" @click="addFeature()">＋ Add highlight</button>
                        </div>

                        <div class="np-product-highlight-list mt-4">
                            <div class="np-product-highlight-head" aria-hidden="true">
                                <span>Highlight</span>
                                <span>Icon</span>
                                <span>Storefront</span>
                                <span>Action</span>
                            </div>

                            <template x-for="(feature, index) in features" :key="index">
                                <div class="np-product-highlight-row">
                                    <div class="np-product-highlight-text-cell">
                                        <label class="np-product-highlight-mobile-label" :for="`product-highlight-${index}`">Highlight</label>
                                        <input class="admin-input !mt-0" :id="`product-highlight-${index}`" :name="`features[${index}]`" x-model="features[index]" maxlength="500" placeholder="e.g., Breathable mesh construction for airflow">
                                    </div>

                                    <div class="np-product-highlight-icon-cell">
                                        <span class="np-product-highlight-mobile-label">Icon</span>
                                        <input type="hidden" :name="`feature_icons[${index}]`" :value="featureIcons[index] || ''">
                                        <div class="np-product-highlight-icon-preview">
                                            <img x-show="featureIconPreview(index)" :src="featureIconPreview(index)" alt="" class="h-full w-full object-contain p-1">
                                            <span x-show="!featureIconPreview(index)" class="text-[length:var(--np-type-micro)] font-bold uppercase text-slate-400">Icon</span>
                                        </div>
                                        <div class="np-product-highlight-icon-actions">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <label class="np-secondary-button inline-flex cursor-pointer items-center justify-center !px-3 !py-2 text-xs" :for="`feature-icon-${index}`">Upload icon</label>
                                                <input class="sr-only" type="file" :id="`feature-icon-${index}`" :name="`feature_icon_files[${index}]`" accept=".jpg,.jpeg,.png,.webp,.avif,.svg,image/jpeg,image/png,image/webp,image/avif,image/svg+xml" @change="setFeatureIcon(index, $event)">
                                                <button x-show="featureIconPreview(index)" type="button" class="text-xs font-bold text-slate-500 hover:text-brand-red" @click="clearFeatureIcon(index)">Clear</button>
                                            </div>
                                            <p class="np-product-highlight-icon-help">PNG, JPG, WebP, AVIF or SVG · max 2 MB</p>
                                        </div>
                                    </div>

                                    <div class="np-product-highlight-storefront-cell">
                                        <span class="np-product-highlight-mobile-label">Storefront</span>
                                        <input type="hidden" :name="`feature_storefront[${index}]`" :value="featureStorefront[index] ? 1 : 0">
                                        <label class="np-highlight-toggle" :class="{ 'is-active': featureStorefront[index], 'is-disabled': !featureStorefront[index] && storefrontHighlightCount() >= 4 }">
                                            <input
                                                type="checkbox"
                                                class="sr-only"
                                                x-model="featureStorefront[index]"
                                                :disabled="!featureStorefront[index] && storefrontHighlightCount() >= 4"
                                                @change="normalizeFeatureStorefront()"
                                            >
                                            <span class="np-highlight-toggle-track" aria-hidden="true"><span></span></span>
                                            <span class="np-highlight-toggle-label" x-text="featureStorefront[index] ? 'Shown' : 'Hidden'"></span>
                                        </label>
                                    </div>

                                    <div class="np-product-highlight-action-cell">
                                        <span class="np-product-highlight-mobile-label">Action</span>
                                        <button type="button" class="np-danger-link px-2 py-2" @click="removeFeature(index)">Remove</button>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>

                    <div class="np-product-spec-card rounded-2xl border border-slate-200 bg-slate-50 p-4 shadow-sm" data-field-name="product_specification_text" x-data="productSpecificationEditor(@js($productSpecificationText), @js($productSpecificationAutoValues))" x-init="init()">
                        <div class="mb-4 flex items-center justify-between gap-3">
                            <label class="admin-label np-emphasis-label mb-0 text-base">Product Specification</label>
                            <button type="button" class="np-link-button" @click="resetTemplate()">Reset template</button>
                        </div>

                        <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(340px,.82fr)] lg:items-stretch">
                            <div class="np-product-spec-panel flex min-w-0 flex-col overflow-hidden rounded-2xl border border-slate-300 bg-white">
                                <div class="np-product-spec-toolbar flex flex-wrap gap-1.5 border-b border-slate-200 bg-slate-50 p-2">
                                    <button type="button" class="admin-editor-button" @click="command('formatBlock', 'h2')">H2</button>
                                    <button type="button" class="admin-editor-button" @click="command('formatBlock', 'h3')">H3</button>
                                    <button type="button" class="admin-editor-button font-black" aria-label="Bold" title="Bold" @click="command('bold')">B</button>
                                    <button type="button" class="admin-editor-button italic" aria-label="Italic" title="Italic" @click="command('italic')">I</button>
                                    <button type="button" class="admin-editor-button underline" aria-label="Underline" title="Underline" @click="command('underline')">U</button>
                                    <button type="button" class="admin-editor-button" @click="command('insertUnorderedList')">• List</button>
                                    <button type="button" class="admin-editor-button" @click="command('insertOrderedList')">1. List</button>
                                    <button type="button" class="admin-editor-button" @click="command('formatBlock', 'blockquote')">Quote</button>
                                    <button type="button" class="admin-editor-button" @click="createLink()">Link</button>
                                    <button type="button" class="admin-editor-button" @click="clearFormat()">Clear</button>
                                </div>
                                <div x-ref="editor" contenteditable="true" @input="sync()" @paste="handlePaste($event)" class="admin-rich-editor np-product-spec-editor min-h-[260px] flex-1 whitespace-pre-wrap p-4 text-[length:var(--nps-caption)] leading-6 text-slate-700" role="textbox" aria-multiline="true" data-field-name="product_specification_text" data-placeholder="SKU:
Product Type:
Fabric:
Fit:
Customization:
Size Range:
MOQ:
Lead Time:"></div>
                                <textarea name="product_specification_text" x-model="value" hidden></textarea>
                            </div>

                            <div class="np-product-spec-preview flex min-w-0 flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white">
                                <div class="border-b border-slate-200 bg-white px-4 py-3 text-sm font-black text-slate-800">Storefront specification preview</div>
                                <div class="min-h-[260px] flex-1 overflow-auto">
                                    <table class="w-full table-fixed border-collapse text-[length:var(--nps-caption)]">
                                        <thead>
                                            <tr class="bg-slate-50 text-left text-[length:var(--np-type-fine)] font-black uppercase tracking-[.04em] text-slate-500">
                                                <th class="w-[34%] border-b border-slate-200 px-4 py-2.5">Detail</th>
                                                <th class="border-b border-slate-200 px-4 py-2.5">Information</th>
                                            </tr>
                                        </thead>
                                        <tbody x-show="previewRows().length" x-cloak>
                                            <template x-for="row in previewRows()" :key="row.label">
                                                <tr class="border-b border-slate-100 last:border-b-0">
                                                    <th class="break-words px-4 py-2.5 text-left align-top font-semibold text-slate-700" x-text="row.label"></th>
                                                    <td class="break-words px-4 py-2.5 align-top text-slate-600" x-text="row.value"></td>
                                                </tr>
                                            </template>
                                        </tbody>
                                        <tbody x-show="!previewRows().length" x-cloak>
                                            <tr>
                                                <td colspan="2" class="px-4 py-8 text-center text-sm font-medium text-slate-400">No specification information yet.</td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="grid gap-4 md:grid-cols-[minmax(0,1.1fr)_minmax(0,.9fr)]">
                        <div class="admin-label np-category-field np-category-field--plain" data-field-name="primary_category_id" @click.outside="closeCategoryDropdown()">
                            <span class="np-emphasis-label">Category <span class="text-brand-red">*</span></span>
                            <input type="hidden" name="primary_category_id" x-model="categoryId" required>

                            {{-- Keep the dropdown anchored to the trigger itself. The help text below must not affect its top position. --}}
                            <div class="np-searchable-control">
                                <button type="button" class="np-searchable-trigger" :class="categoryDropdownOpen ? 'is-open' : ''" @click="toggleCategoryDropdown()" @keydown.enter.prevent="toggleCategoryDropdown()" @keydown.space.prevent="toggleCategoryDropdown()">
                                    <span x-text="selectedCategoryName() || 'Select a last-level category'"></span>
                                    <svg width="18" height="18" viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M5 7.5L10 12.5L15 7.5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                </button>
                                <div x-show="categoryDropdownOpen" x-cloak x-transition class="np-searchable-panel">
                                    <div class="np-searchable-panel__head">
                                        <strong>Select last-level category</strong>
                                        <button type="button" @click="closeCategoryDropdown()" aria-label="Close category dropdown">×</button>
                                    </div>
                                    <label class="np-searchable-search" aria-label="Search category">
                                        <span>⌕</span>
                                        <input x-ref="categorySearchInput" type="search" x-model="categorySearch" placeholder="Search last-level category..." @keydown.escape.prevent="closeCategoryDropdown()">
                                    </label>
                                    <div class="np-searchable-list" role="listbox">
                                        <button type="button" class="np-searchable-option" :class="!categoryId ? 'is-selected' : ''" @click="selectCategory('', '')">
                                            <span class="np-searchable-option__title">Select a last-level category</span>
                                            <small>Clear current selection</small>
                                        </button>
                                        <template x-for="category in filteredCategories()" :key="category.id">
                                            <button type="button" class="np-searchable-option" :class="String(categoryId) === String(category.id) ? 'is-selected' : ''" @click="selectCategory(category.id, category.label)">
                                                <span class="np-searchable-option__title" x-text="category.label"></span>
                                                <small x-text="category.slug ? `/${category.slug}` : 'Product category'"></small>
                                                <em x-show="String(categoryId) === String(category.id)">✓</em>
                                            </button>
                                        </template>
                                    </div>
                                    <p class="np-searchable-empty" x-show="filteredCategories().length === 0">No matching last-level category found.</p>
                                </div>
                            </div>

                            <small class="np-field-help">Only a category without child categories can hold products. Parent categories are used for grouping and storefront filtering.</small>
                        </div>

                        <label class="admin-label np-emphasis-label">Tags
                            <x-admin.tags-field name="tags_text" :value="old('tags_text',implode(', ',$product->tags ?? []))" />
                        </label>
                    </div>

                    <label class="admin-label np-emphasis-label">Gallery badge label <span class="text-xs font-bold text-slate-400">(optional)</span>
                        <input class="admin-input" name="badge_label" value="{{ old('badge_label',$product->badge_label) }}" maxlength="80" placeholder="New, Offer, Popular">
                    </label>

                    @if($isEdit)
                        <input type="hidden" name="image_gallery_revision" value="{{ old('image_gallery_revision', $product->imageGalleryRevision()) }}">
                    @endif
                    <input type="hidden" name="new_image_primary_index" :value="newImagePrimaryIndex()">
                    <div>
                        <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                            <label class="admin-label np-emphasis-label mb-0">Gallery images <span class="text-brand-red">*</span></label>
                            <div class="np-gallery-source-actions">
                                <button type="button" class="np-secondary-button" @click="chooseProductImages()">Upload from device</button>
                                <button type="button" class="np-secondary-button" @click="openMediaLibrary()">Choose from image gallery</button>
                                <button type="button" class="np-link-button" @click="addImageUrl()">↗ Add image URL</button>
                            </div>
                        </div>

                        <input x-ref="productImageInput" class="sr-only" type="file" name="images[]" multiple accept="image/jpeg,image/png,image/webp,image/avif" @change="previewProductImages($event)">
                        <div
                            class="np-upload-zone"
                            :class="productImageDragging ? 'is-dragging' : ''"
                            role="button"
                            tabindex="0"
                            aria-label="Upload product images"
                            @click="chooseProductImages()"
                            @keydown.enter.prevent="chooseProductImages()"
                            @keydown.space.prevent="chooseProductImages()"
                            @dragenter.stop.prevent="startProductImageDrag($event)"
                            @dragover.stop.prevent="productImageDragging = isFileDrag($event)"
                            @dragleave.stop.prevent="endProductImageDrag($event)"
                            @drop.stop.prevent="dropProductImages($event)"
                        >
                            <span class="np-upload-zone__icon">⇧</span>
                            <strong x-text="productImageDragging ? 'Drop images to attach them' : 'Drag and drop device images here'"></strong>
                            <small>Or click “Choose from image gallery” to reuse global gallery images. New device uploads are also saved to the gallery.</small>
                        </div>
                        <p class="np-media-alert np-media-alert--error mt-2" x-show="productImageUploadError" x-text="productImageUploadError" x-cloak></p>
                    </div>

                    <div class="np-image-grid" x-show="newImagePreviews.length" x-cloak>
                        <template x-for="(image, index) in newImagePreviews" :key="image.client_key">
                            <article class="np-thumb" :class="isNewImagePrimary(index) ? 'is-primary' : ''">
                                <img :src="image.url" :alt="image.name">
                                <button type="button" class="np-thumb__remove" @click="removeProductImage(index)" aria-label="Remove image">×</button>
                                <button type="button" class="np-thumb__primary" @click="setPrimaryUploadedImage(index)" x-text="isNewImagePrimary(index) ? 'Primary' : 'Make primary'"></button>
                            </article>
                        </template>
                    </div>

                    <div class="np-image-grid np-linked-image-grid" x-show="imageUrls.length" x-cloak>
                        <template x-for="(image, index) in imageUrls" :key="image.client_key || index">
                            <article class="np-linked-image">
                                <input type="hidden" :name="`image_urls[${index}][existing_id]`" x-model="image.existing_id">
                                <input type="hidden" :name="`image_urls[${index}][media_library_image_id]`" x-model="image.media_library_image_id">
                                <input type="hidden" :name="`image_urls[${index}][is_primary]`" :value="image.is_primary ? 1 : 0">
                                <div class="np-linked-image__preview">
                                    <img x-show="image.url || image.preview" :src="image.url || image.preview" :alt="image.name || productName" x-on:error="$el.classList.add('hidden')" x-on:load="$el.classList.remove('hidden')">
                                    <span x-show="!image.url && !image.preview">URL</span>
                                </div>
                                <div class="np-linked-image__fields">
                                    <input class="admin-input !mt-0" :name="`image_urls[${index}][name]`" x-model="image.name" placeholder="Image name">
                                    <input class="admin-input !mt-2" type="url" :name="`image_urls[${index}][url]`" x-model="image.url" :readonly="Boolean(image.media_library_image_id)" :placeholder="image.media_library_image_id ? 'Selected from global image gallery' : 'https://example.com/product-image.jpg'">
                                    <div class="np-linked-image__actions">
                                        <button type="button" class="np-linked-image__primary" @click="setPrimaryImage(index)" x-text="image.is_primary ? 'Primary image' : 'Make primary'"></button>
                                        <button type="button" class="np-linked-image__remove" @click="removeImageUrl(index)">Remove</button>
                                    </div>
                                </div>
                            </article>
                        </template>
                    </div>

                    <div class="np-media-modal" x-show="mediaLibraryOpen" x-cloak @keydown.escape.window="closeMediaLibrary()">
                        <div class="np-media-modal__backdrop" @click="closeMediaLibrary()"></div>
                        <section class="np-media-modal__panel" role="dialog" aria-modal="true" aria-label="Global image gallery">
                            <header class="np-media-modal__header">
                                <div>
                                    <h3>Global Image Gallery</h3>
                                    <p>Select existing images or upload new reusable gallery images.</p>
                                </div>
                                <button type="button" class="np-media-modal__close" @click="closeMediaLibrary()" aria-label="Close image gallery">×</button>
                            </header>

                            <div class="np-media-modal__tools">
                                <label class="np-media-search">
                                    <span>⌕</span>
                                    <input type="search" x-model="mediaLibrarySearch" @input.debounce.450ms="loadMediaLibrary(false)" placeholder="Search images...">
                                </label>
                                <input x-ref="mediaLibraryUploadInput" class="sr-only" type="file" multiple accept="image/jpeg,image/png,image/webp,image/avif" @change="uploadMediaLibraryFiles($event.target.files)">
                                <div
                                    class="np-media-upload"
                                    :class="mediaLibraryDragging ? 'is-dragging' : ''"
                                    role="button"
                                    tabindex="0"
                                    aria-label="Upload images to gallery"
                                    @click="$refs.mediaLibraryUploadInput?.click()"
                                    @keydown.enter.prevent="$refs.mediaLibraryUploadInput?.click()"
                                    @keydown.space.prevent="$refs.mediaLibraryUploadInput?.click()"
                                    @dragenter.stop.prevent="startMediaLibraryDrag($event)"
                                    @dragover.stop.prevent="mediaLibraryDragging = isFileDrag($event)"
                                    @dragleave.stop.prevent="endMediaLibraryDrag($event)"
                                    @drop.stop.prevent="dropMediaLibraryImages($event)"
                                >
                                    <strong x-text="mediaLibraryUploadBusy ? 'Uploading…' : (mediaLibraryDragging ? 'Drop images to upload' : 'Upload to gallery')"></strong>
                                    <small>Drag or select reusable images</small>
                                </div>
                            </div>

                            <div class="np-media-modal__body">
                                <p class="np-media-alert np-media-alert--error" x-show="mediaLibraryError" x-text="mediaLibraryError"></p>
                                <p class="np-media-alert np-media-alert--error" x-show="mediaLibraryUploadError" x-text="mediaLibraryUploadError"></p>

                                <div class="np-media-grid" x-ref="mediaLibraryScroller" x-show="mediaLibraryItems.length" @wheel.stop @touchmove.stop @scroll.passive="handleMediaLibraryScroll($event)">
                                    <template x-for="image in mediaLibraryItems" :key="image.id">
                                        <button type="button" class="np-media-card" :data-media-id="image.id" x-show="!image.broken" :class="isMediaLibrarySelected(image.id) ? 'is-selected' : ''" @click="toggleMediaLibrarySelection(image.id)">
                                            <img :src="image.url" :alt="image.alt_text || image.name" loading="lazy" x-on:error="image.broken = true">
                                            <span class="np-media-card__check">✓</span>
                                            <strong x-text="image.name || 'Gallery image'"></strong>
                                            <small x-text="image.size_label || image.created_at || 'Gallery image'"></small>
                                        </button>
                                    </template>
                                </div>

                                <div class="np-media-empty" x-show="!mediaLibraryLoading && !mediaLibraryItems.length">
                                    No gallery images found. Upload images above to start the global gallery.
                                </div>

                                <div class="np-media-loading" x-show="mediaLibraryLoading">Loading images…</div>
                            </div>

                            <footer class="np-media-modal__footer">
                                <span class="np-media-scroll-hint" x-show="mediaLibraryHasMore && !mediaLibraryLoading">Scroll inside the gallery or click Load more to show the next images</span>
                                <button type="button" class="np-secondary-button" x-show="mediaLibraryHasMore && !mediaLibraryLoading" @click="loadMediaLibrary(true, { scrollToNew: true })">Load more</button>
                                <span x-text="`${mediaLibrarySelectedIds.length} selected`"></span>
                                <button type="button" class="np-primary-button" @click="addSelectedMediaLibraryImages()" :disabled="mediaLibrarySelectedIds.length === 0">Add selected images</button>
                            </footer>
                        </section>
                    </div>
                </div>
            </section>

            @include('admin.products.partials._market-availability')
            <section id="pricing" class="np-card">
                <header class="np-card__header np-price-import-header">
                    <div>
                        <h2>2. Pricing &amp; Quantity Tiers</h2>
                        <p>Manage prices independently for each enabled currency.</p>
                    </div>
                    <div class="np-price-import-actions" x-show="!hasCompleteFabricPricing()" x-cloak>
                        <input x-ref="priceTableImportInput" class="hidden" hidden type="file" accept=".xlsx,.csv" @change="importPriceTable($event)">
                        <button type="button" class="np-secondary-button np-price-tier-action" :disabled="priceImportBusy" @click="$refs.priceTableImportInput.click()" x-text="priceImportBusy ? 'Importing…' : 'Import Excel'">Import Excel</button>
                    </div>
                </header>

                @include('admin.products.partials._market-tabs')
                <div x-show="marketActive !== marketNative" x-cloak class="mt-4">
                    <template x-if="marketBooks[marketActive]?.incomplete_reasons?.length">
                        <ul class="mb-3 text-sm text-amber-800" aria-label="Market pricing checks"><template x-for="reason in marketBooks[marketActive].incomplete_reasons" :key="reason"><li x-text="reason"></li></template></ul>
                    </template>
                    <label class="admin-label max-w-xs">Discount unit price (<span x-text="marketActive"></span>) · Optional
                        <input class="admin-input" type="number" min="0" step=".01" x-model="marketDiscount" placeholder="No discount">
                    </label>
                    <p class="mt-2 text-sm text-slate-600">Enter each enabled currency's additional charges next to the original option, size, sample, production or shipping field.</p>
                </div>
                <input type="hidden" name="price_table_headers[0]" value="Quantity">
                <input type="hidden" name="pricing_mode" value="standard">
                <div class="mt-4 max-w-xl">
                    <label class="admin-label">Pricing applies to
                        <select class="admin-input" x-model="mainPriceScopeKey">
                            <option value="">All sizes / unassigned</option>
                            <template x-if="mainPriceScopeKey && !availableSizePriceOptions().some(option => option.key === mainPriceScopeKey)">
                                <option :value="mainPriceScopeKey" x-text="`${mainPriceScopeLabel || mainPriceScopeKey} (not assigned)`"></option>
                            </template>
                            <template x-for="option in availableSizePriceOptions()" :key="option.key">
                                <option :value="option.key" :disabled="sizePriceTables.some(table => table.key === option.key)" x-text="option.label"></option>
                            </template>
                        </select>
                    </label>
                    <input type="hidden" name="main_price_scope_key" :value="mainPriceScopeKey">
                    <div x-show="mainPriceScopeKey && !availableSizePriceOptions().some(option => option.key === mainPriceScopeKey)" x-cloak class="mt-2 text-sm text-red-700">
                        The saved price scope is no longer assigned to this product. Choose an available size or category, or <button type="button" class="underline" @click="mainPriceScopeKey = ''">use all sizes</button>.
                    </div>
                    @error('main_price_scope_key')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                </div>

                <div
                    x-show="hasCompleteFabricPricing()"
                    x-cloak
                    class="mt-4 rounded-2xl border border-blue-200 bg-blue-50/70 px-4 py-3 text-sm text-slate-700"
                >
                    <strong class="font-black text-brand-ink">Fabric-based pricing is active.</strong>
                    The default/fallback product price table is maintained automatically from
                    <span class="font-black" x-text="defaultFabricPricingLabel()"></span>.
                    Edit the customer-facing tables under <strong>Product Options</strong>.
                </div>

                <div x-show="!hasCompleteFabricPricing()" x-cloak>
                <p x-show="priceImportStatus" x-cloak class="mt-3 rounded-xl bg-emerald-50 px-3 py-2 text-xs font-bold text-emerald-700" x-text="priceImportStatus"></p>
                <p x-show="priceImportError" x-cloak class="mt-3 rounded-xl bg-red-50 px-3 py-2 text-xs font-bold text-red-700" x-text="priceImportError"></p>

                <div class="np-table-wrap mt-4">
                    <table class="np-simple-table">
                        <thead>
                            <tr>
                                <th>Qty From</th>
                                <th>Qty To</th>
                                <template x-for="(header,hIndex) in priceHeaders" :key="hIndex">
                                    <th>
                                        <input class="np-table-input font-black" :name="`price_table_headers[${hIndex + 1}]`" x-model="priceHeaders[hIndex]">
                                    </th>
                                </template>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <template x-for="(row,rIndex) in priceRows" :key="rIndex">
                                <tr>
                                    <td>
                                        <input type="hidden" :name="`price_table_rows[${rIndex}][0]`" :value="row.minimum_quantity || ''">
                                        <input class="np-table-input" type="number" min="1" :name="`price_table_ranges[${rIndex}][minimum_quantity]`" x-model.number="row.minimum_quantity" @input.debounce.250ms="recalculatePriceMaximums()" @blur="recalculatePriceMaximums()">
                                    </td>
                                    <td>
                                        <input class="np-table-input" type="number" min="1" :name="`price_table_ranges[${rIndex}][maximum_quantity]`" x-model.number="row.maximum_quantity" @input.debounce.250ms="markPriceMaximumManual(row); recalculatePriceMaximums()" @blur="markPriceMaximumManual(row); recalculatePriceMaximums()" placeholder="Auto">
                                    </td>
                                    <template x-for="(cell,cIndex) in row.cells" :key="cIndex">
                                        <td><input class="np-table-input" :name="`price_table_rows[${rIndex}][${cIndex + 1}]`" x-model="row.cells[cIndex]" placeholder="0.00"></td>
                                    </template>
                                    <td><button type="button" class="np-icon-button" @click="removePriceRow(rIndex)" aria-label="Remove price tier">⌫</button></td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>

                <div class="np-price-tier-actions mt-4 flex flex-wrap items-end gap-3">
                    <button type="button" class="np-secondary-button np-price-tier-action" @click="addPriceRow()">＋ Add tier</button>
                    <button type="button" class="np-secondary-button np-price-tier-action" @click="addPriceHeader()">＋ Add price column</button>
                    <label class="admin-label max-w-[190px]">Highlight column
                        <input class="admin-input" type="number" min="1" name="price_table_highlight_column" x-model.number="priceHighlightColumn">
                    </label>
                </div>
                <label class="admin-label mt-4">Price table note
                    <textarea class="admin-textarea np-textarea-sm" name="price_table_note" x-model="marketNote" placeholder="Optional note shown under the price table.">{{ old('price_table_note',$product->price_table_note) }}</textarea>
                </label>
                </div>
                @include('admin.products.partials._size-price-tables')
            </section>

            <section id="options" class="np-card">
                <header class="np-card__header"><div><h2>3. Product Options</h2></div></header>
                <div class="grid gap-3">
                    {{-- Keep every option editor directly under the option that owns it. --}}
                    <div class="grid gap-3">
                        <div class="np-option-tiles">
                            <article><span class="np-option-tiles__icon purple">✦</span><div><strong>Customizable Features</strong><small>Add features customers can personalize.</small></div><button type="button" class="np-secondary-button" @click="openNewFeatureDialog()">＋ Add feature</button></article>
                        </div>

                        <details class="np-config-panel" open x-show="optionGroups.length > 0" x-cloak>
                    <summary>Customizable feature setup</summary>
                    <div class="mt-4 space-y-4">
                        <template x-for="(group,gIndex) in optionGroups" :key="group.client_key || gIndex">
                            <article class="np-nested-card" :class="optionGroupHasError(gIndex) ? 'border-red-400 bg-red-50/60 ring-2 ring-red-100' : ''" :data-option-group-key="group.client_key" :data-option-group-error="optionGroupHasError(gIndex) ? 'true' : 'false'">
                                <input type="hidden" :name="`option_groups[${gIndex}][name]`" :value="group.name"><input type="hidden" :name="`option_groups[${gIndex}][code]`" :value="group.code"><input type="hidden" :name="`option_groups[${gIndex}][jersey_customization_type]`" :value="group.jersey_customization_type || ''"><input type="hidden" :name="`option_groups[${gIndex}][section]`" value="product"><input type="hidden" :name="`option_groups[${gIndex}][display_mode]`" :value="isPhysicalFeature(group) && group.size_usage === 'quantity' ? 'quantity' : 'customer'"><input type="hidden" :name="`option_groups[${gIndex}][fixed_value_code]`" value=""><input type="hidden" :name="`option_groups[${gIndex}][fixed_text_value]`" value=""><input type="hidden" :name="`option_groups[${gIndex}][show_in_summary]`" value="1"><input type="hidden" :name="`option_groups[${gIndex}][use_as_filter]`" value="0"><input type="hidden" :name="`option_groups[${gIndex}][description]`" value=""><input type="hidden" :name="`option_groups[${gIndex}][placeholder]`" value=""><input type="hidden" :name="`option_groups[${gIndex}][is_required]`" value="0"><input type="hidden" :name="`option_groups[${gIndex}][minimum_selections]`" value=""><input type="hidden" :name="`option_groups[${gIndex}][maximum_selections]`" value=""><input type="hidden" :name="`option_groups[${gIndex}][accepted_file_types]`" value=""><input type="hidden" :name="`option_groups[${gIndex}][maximum_file_size_mb]`" value="15"><input type="hidden" :name="`option_groups[${gIndex}][is_active]`" value="1">
                                <div class="flex flex-wrap items-start justify-between gap-3"><div><p class="text-[length:var(--np-type-micro)] font-black uppercase tracking-[.14em] text-brand-blue">Feature <span x-text="gIndex + 1"></span></p><h3 class="mt-1 text-lg font-black text-brand-ink" x-text="group.name"></h3></div><button type="button" class="np-danger-link" @click="removeOptionGroup(gIndex)">Remove feature</button></div>
                                <div x-show="optionGroupHasError(gIndex)" x-cloak class="mt-4 rounded-2xl border border-red-200 bg-white px-4 py-3 text-sm text-red-800" role="alert"><strong class="block font-black">Fix this customization feature</strong><template x-for="message in optionGroupErrorMessages(gIndex)" :key="message"><p class="mt-1" x-text="message"></p></template></div>
                                <div x-show="isPhysicalFeature(group)" x-cloak class="mt-4 rounded-xl border border-slate-200 bg-slate-50/50 p-4">
                                    <label class="admin-label">Use this option as
                                        <select class="admin-input" :value="group.size_usage || 'feature'" @change="group.size_usage = $event.target.value">
                                            <option value="feature">Customizable Feature</option>
                                            <option value="quantity">Size &amp; Quantity</option>
                                        </select>
                                    </label>
                                    <p class="mt-2 text-xs text-slate-600" x-text="group.size_usage === 'quantity' ? 'Customers enter quantities for each selected size. Only included and per-piece charges can be applied.' : 'Customers select this feature for the whole order, as before.'"></p>
                                </div>
                                <div class="mt-4 grid gap-4 md:grid-cols-[260px_minmax(0,1fr)]"><label class="admin-label">Customer input style<select class="admin-input" :name="`option_groups[${gIndex}][type]`" x-model="group.type"><option value="image">Image choices</option><option value="swatch">Color swatches</option><option value="buttons">Buttons</option><option value="select">Dropdown</option><option value="checkbox">Checkboxes</option></select></label><div class="rounded-2xl border border-slate-200 bg-white p-4"><div class="flex flex-wrap items-center justify-between gap-3"><div><h4 class="font-black">Selected items</h4><p class="text-xs text-slate-500">Add reusable items available under <strong x-text="group.name"></strong>. Each selected item can have its own additional charge.</p></div><button type="button" class="np-secondary-button" @click="openMasterItemPicker(gIndex)">＋ Add item</button></div><div class="mt-4 space-y-4"><template x-for="(value,vIndex) in group.values" :key="value.client_key || vIndex">@include('admin.products.partials._selected-customization-option-item')</template><div x-show="group.values.length === 0" class="rounded-2xl border-2 border-dashed border-slate-200 p-7 text-center text-sm text-slate-500">No item selected. Choose <strong>+ Add Item</strong> to view available items.</div></div></div></div>
                            </article>
                        </template>
                        <div x-show="optionGroups.length === 0" class="rounded-2xl border-2 border-dashed border-slate-300 p-8 text-center"><p class="font-black text-brand-ink">No customizable feature has been added.</p><button type="button" class="np-primary-button mt-4" @click="openNewFeatureDialog()">＋ Add New Feature</button></div>
                    </div>
                        </details>
                    </div>

                    <div class="grid gap-3">
                        <input type="hidden" name="size_groups_present" value="1">
                        <div class="np-option-tiles">
                            <article><span class="np-option-tiles__icon amber">✎</span><div><strong>Sizes &amp; Quantities</strong><small>Define available sizes and quantity rules.</small></div><button type="button" class="np-secondary-button" @click="openSizeGroupPicker()">＋ Add size option</button></article>
                        </div>

                        <details class="np-config-panel" open x-show="sizeGroups.length > 0 || quantityFeatures().length > 0" x-cloak>
                    <summary>Sizes &amp; quantities setup</summary>
                    <div class="mt-4 space-y-4">
                        <template x-for="feature in quantityFeatures()" :key="feature.client_key || feature.jersey_customization_type">
                            <div class="np-nested-card">
                                <h3 class="text-base font-black text-brand-ink" x-text="feature.name"></h3>
                                <p class="mt-1 text-xs text-slate-600">Linked from Customizable Features. Edit sizes, charges or display mode in that feature.</p>
                                <div class="mt-2 flex flex-wrap gap-2"><template x-for="value in feature.values || []" :key="value.client_key || value.code"><span class="rounded-full bg-slate-100 px-2 py-1 text-xs" x-text="value.label"></span></template></div>
                            </div>
                        </template>
                        <template x-for="(group,index) in sizeGroups" :key="group.client_key || index">
                            <x-admin.product-size-group-card />
                        </template>
                        <div x-show="sizeGroups.length === 0 && quantityFeatures().length === 0" class="rounded-2xl border-2 border-dashed border-slate-300 p-8 text-center"><p class="font-black text-brand-ink">No size option has been added.</p><button type="button" class="np-secondary-button mt-4" @click="openSizeGroupPicker()">Add Size Option</button></div>
                    </div>
                        </details>
                    </div>

                    <x-admin.product-roster-fields :product="$product" />

                    <div class="np-option-tiles">
                        <x-admin.product-sample-settings :product="$product" />
                    </div>
                </div>

            </section>


            <section id="artwork" class="np-card"><header class="np-card__header"><div><h2>4. Custom Artwork Upload</h2><p>Allow customers to upload custom artwork for this product.</p></div></header>
                <div id="artwork-preferences" class="mb-5 rounded-xl border border-slate-200 bg-slate-50/50 p-4" aria-labelledby="artwork-preference-heading">
                    <div class="mb-4">
                        <h3 id="artwork-preference-heading" class="text-base font-bold text-brand-ink">Pantone Colors &amp; Design Styles</h3>
                        <p class="mt-1 text-sm text-slate-500">Select the choices customers can request for this product when they need artwork help. Leave either selection empty to hide those choices.</p>
                    </div>
                    @php
                        $selectedArtworkPreferences = collect(old('artwork_preference_ids', $product->relationLoaded('artworkPreferences') ? $product->artworkPreferences->pluck('id')->all() : []))->map(fn ($id) => (int) $id)->all();
                        $canViewArtworkMaster = auth('admin')->user()?->canAdmin('customization.view') ?? false;
                    @endphp
                    <div class="grid gap-4 lg:grid-cols-2">
                        @foreach(['pantone' => 'Pantone Colors', 'style' => 'Design Styles'] as $type => $label)
                            @php
                                $availablePreferenceOptions = $artworkPreferenceOptions->where('type', $type);
                            @endphp
                            <fieldset class="min-w-0 rounded-xl border border-slate-200 bg-white p-4">
                                <legend class="sr-only">{{ $label }}</legend>
                                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                                    <h4 class="text-sm font-bold text-brand-ink">{{ $label }} <span class="font-normal text-slate-500">(Optional)</span></h4>
                                    @if($canViewArtworkMaster)
                                        <a class="text-xs font-semibold text-brand-red hover:underline" href="{{ route('admin.artwork-preferences.index', $type) }}" target="_blank" rel="noopener">Manage in Master Data ↗</a>
                                    @endif
                                </div>
                                @if($availablePreferenceOptions->isNotEmpty())
                                    <p class="mb-3 text-xs text-slate-500">{{ $type === 'pantone' ? 'Choose the colors customers may request. Colors are previews; codes are production references.' : 'Choose which design directions are available for this product.' }}</p>
                                    <div class="grid max-h-64 grid-cols-1 gap-2 overflow-y-auto pr-1 sm:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2" aria-label="Available {{ strtolower($label) }}">
                                        @foreach($availablePreferenceOptions as $preference)
                                            <label class="relative flex min-w-0 cursor-pointer items-center gap-3 rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm transition hover:border-slate-400 has-[:checked]:border-brand-red has-[:checked]:bg-orange-50 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-brand-red">
                                                <input type="checkbox" class="h-4 w-4 shrink-0 accent-orange-600" name="artwork_preference_ids[]" value="{{ $preference->id }}" @checked(in_array((int) $preference->id, $selectedArtworkPreferences, true))>
                                                @if($type === 'pantone')
                                                    <span class="h-9 w-9 shrink-0 rounded-lg border border-slate-300 shadow-sm" style="background-color: {{ $preference->hex_color }}" role="img" aria-label="Color {{ $preference->hex_color }}"></span>
                                                @endif
                                                <span class="min-w-0">
                                                    <span class="block break-words font-semibold leading-5 text-brand-ink">{{ $preference->name }}</span>
                                                    @if($type === 'pantone')
                                                        <span class="block text-xs text-slate-500">{{ $preference->code }} · {{ $preference->hex_color }}</span>
                                                    @else
                                                        <span class="block text-xs text-slate-500">{{ $preference->code }}</span>
                                                    @endif
                                                </span>
                                            </label>
                                        @endforeach
                                    </div>
                                @else
                                    <p class="text-sm text-slate-500">No active {{ strtolower($label) }} have been configured yet.
                                        @if($canViewArtworkMaster)
                                            <a class="font-semibold text-brand-red hover:underline" href="{{ route('admin.artwork-preferences.create', $type) }}" target="_blank" rel="noopener">Add {{ $label }} in Master Data ↗</a>
                                        @else
                                            Ask an administrator to configure them in Master Data.
                                        @endif
                                    </p>
                                @endif
                            </fieldset>
                        @endforeach
                    </div>
                </div>
                <input type="hidden" name="artwork_template_ids_present" value="1">
                <template x-for="id in artworkTemplateIds" :key="id"><input type="hidden" name="artwork_template_ids[]" :value="id"></template>
                @include('admin.products.partials._artwork-template-selection')
                <div x-show="!hasUsableArtworkTemplate()" x-cloak data-legacy-artwork-settings class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(280px,.7fr)]"><div class="np-field-stack"><div class="grid gap-4 sm:grid-cols-2"><label class="flex items-center gap-3 rounded-2xl border border-slate-200 p-4"><input type="hidden" name="artwork_upload_enabled" :value="artworkUploadEnabled ? 1 : 0"><input type="checkbox" x-model="artworkUploadEnabled"><span><strong class="block text-sm">Show artwork upload step</strong><small class="text-xs text-slate-500">The section disappears when disabled.</small></span></label><label class="flex items-center gap-3 rounded-2xl border border-slate-200 p-4" :class="!artworkUploadEnabled && 'opacity-50'"><input type="hidden" name="artwork_upload_required" :value="artworkUploadRequired ? 1 : 0"><input type="checkbox" x-model="artworkUploadRequired" :disabled="!artworkUploadEnabled"><span><strong class="block text-sm">Artwork is required</strong><small class="text-xs text-slate-500">At least one file must be selected.</small></span></label></div><div x-show="artworkUploadEnabled" class="grid gap-4 sm:grid-cols-2"><label class="admin-label np-emphasis-label sm:col-span-2">Section title<input class="admin-input" name="artwork_upload_title" x-model="artworkUploadTitle" maxlength="180"></label><label class="admin-label np-emphasis-label sm:col-span-2">Upload instructions<textarea class="admin-textarea np-textarea-sm" name="artwork_upload_description" x-model="artworkUploadDescription" maxlength="3000"></textarea></label><label class="admin-label np-emphasis-label">Accepted extensions<input class="admin-input font-mono" name="artwork_upload_accepted_types" x-model="artworkUploadAcceptedTypes" placeholder="pdf,ai,png,jpg,jpeg,eps"></label><label class="admin-label">Maximum file size (MB)<input class="admin-input" type="number" min="1" max="25" name="artwork_upload_max_file_size_mb" x-model.number="artworkUploadMaxFileSizeMb"></label><label class="admin-label sm:col-span-2">Maximum files<input class="admin-input" type="number" min="1" max="12" name="artwork_upload_max_files" x-model.number="artworkUploadMaxFiles"></label></div></div><div x-show="artworkUploadEnabled" class="np-artwork-preview"><span>☁</span><strong>Upload area will appear on product page</strong><small>Drag &amp; drop or click to upload</small></div></div>
                @if(auth('admin')->user()?->canAdmin('media.view'))
                    <x-admin.existing-designs :product="$product" />
                @else
                    <div class="mt-5 flex flex-wrap items-center justify-between gap-3">
                        <div><strong class="block text-sm text-brand-ink">Existing Designs</strong><small class="text-xs text-slate-500">Hide the storefront design tab without removing assigned designs.</small></div>
                        @include('admin.products._existing-design-toggle', ['product' => $product])
                    </div>
                @endif
                @error('existing_design_enabled')<p class="text-sm text-red-700">{{ $message }}</p>@enderror
            </section>

            <section id="fulfillment" class="np-card">
                <header class="np-card__header">
                    <div>
                        <h2>5. Production &amp; Shipping</h2>
                        <p>Set production times and available shipping methods.</p>
                    </div>
                </header>
                <div class="space-y-4">
                    <details class="np-config-panel" open>
                        <summary>Production methods</summary>
                        <input type="hidden" name="production_methods_from_master" value="1">
                        <div class="np-production-methods-head">
                            <label class="np-production-methods-toggle">
                                <input type="hidden" name="production_methods_enabled" :value="productionMethodsEnabled ? 1 : 0">
                                <input type="checkbox" x-model="productionMethodsEnabled">
                                <span>
                                    <strong>Enable automatic production rules</strong>
                                    <small>The matching production rule is applied automatically from the customer's selected quantity.</small>
                                </span>
                            </label>
                            <div class="np-production-methods-help">
                                <p>Master Data supplies the method name, icon, and description. Set the quantity ranges, production working days, and optional extra charge for this product below. This is backend configuration only; customers do not choose a production method on the storefront. Different methods can share a quantity range; the default method takes priority, followed by the Master Data sort order.</p>
                                <a href="{{ route('admin.production-methods.index') }}" target="_blank" class="np-production-methods-link">Manage Production Methods ↗</a>
                            </div>
                        </div>

                        <div x-show="productionMethodsEnabled" class="mt-4" x-cloak>
                            @if(isset($productionMethodOptions) && $productionMethodOptions->isNotEmpty())
                                <div class="np-production-method-grid">
                                    @foreach($productionMethodOptions as $productionMethod)
                                        @php
                                            $normalizedProductionCode = \Illuminate\Support\Str::slug((string) $productionMethod->code);
                                            $isSelectedProduction = $selectedProductionCodes->contains($normalizedProductionCode);
                                            $methodRules = collect($productionMethodRuleValues->get($normalizedProductionCode, []))->values()->all();
                                        @endphp
                                        <article
                                            x-data="{
                                                selected: @js($isSelectedProduction),
                                                methodCode: @js($productionMethod->code),
                                                methodId: @js($productionMethod->id),
                                                rules: @js($methodRules),
                                                nextRuleKey: {{ count($methodRules) }},
                                                addRule() {
                                                    this.nextRuleKey += 1;
                                                    this.rules.push({
                                                        _key: `new-${this.nextRuleKey}`,
                                                        minimum_quantity: '',
                                                        maximum_quantity: '',
                                                        minimum_days: '',
                                                        maximum_days: '',
                                                        price_adjustment: '0.00',
                                                    });
                                                },
                                                removeRule(index) {
                                                    if (this.rules.length > 1) this.rules.splice(index, 1);
                                                },
                                            }"
                                            class="np-production-method-card"
                                            :class="selected ? 'is-selected' : ''"
                                        >
                                            <label class="np-production-method-select">
                                                <input type="checkbox" name="production_method_codes[]" value="{{ $productionMethod->code }}" x-model="selected" :disabled="!productionMethodsEnabled" @checked($isSelectedProduction)>
                                                <span class="np-production-method-copy">
                                                    <span class="np-production-method-title-row">
                                                        <strong>{{ $productionMethod->name }}</strong>
                                                        <span class="np-production-method-badges">
                                                            <span @class(['np-production-method-badge', 'is-active' => $productionMethod->is_active, 'is-inactive' => ! $productionMethod->is_active])>{{ $productionMethod->is_active ? 'Active' : 'Inactive' }}</span>
                                                            @if($productionMethod->is_default)<span class="np-production-method-badge is-default">Default</span>@endif
                                                        </span>
                                                    </span>
                                                    @if($productionMethod->description)
                                                        <span class="np-production-method-description">{{ $productionMethod->description }}</span>
                                                    @endif
                                                </span>
                                            </label>

                                            <div x-show="selected" x-cloak class="np-production-rules-panel">
                                                <div class="np-production-rules-heading">
                                                    <div>
                                                        <strong>Quantity-based production rules</strong>
                                                        <small>Example: 1–49 pieces = 7–10 days, 50–300 = 10–12 days, 301+ = 12–18 days.</small>
                                                    </div>
                                                    <button type="button" class="np-production-rule-add" @click="addRule()">+ Add range</button>
                                                </div>

                                                <div class="np-production-rule-list">
                                                    <template x-for="(rule, index) in rules" :key="rule._key || index">
                                                        <div class="np-production-rule-row">
                                                            <label>
                                                                <span>Quantity from</span>
                                                                <input
                                                                    type="number"
                                                                    min="1"
                                                                    max="1000000"
                                                                    step="1"
                                                                    inputmode="numeric"
                                                                    x-model="rule.minimum_quantity"
                                                                    :name="`production_method_rules[${methodCode}][${index}][minimum_quantity]`"
                                                                    :disabled="!productionMethodsEnabled || !selected"
                                                                    required
                                                                    placeholder="1"
                                                                >
                                                            </label>
                                                            <label>
                                                                <span>Quantity to</span>
                                                                <input
                                                                    type="number"
                                                                    min="1"
                                                                    max="1000000"
                                                                    step="1"
                                                                    inputmode="numeric"
                                                                    x-model="rule.maximum_quantity"
                                                                    :name="`production_method_rules[${methodCode}][${index}][maximum_quantity]`"
                                                                    :disabled="!productionMethodsEnabled || !selected"
                                                                    placeholder="No limit"
                                                                >
                                                            </label>
                                                            <label>
                                                                <span>Min working days</span>
                                                                <input
                                                                    type="number"
                                                                    min="1"
                                                                    max="3650"
                                                                    step="1"
                                                                    inputmode="numeric"
                                                                    x-model="rule.minimum_days"
                                                                    :name="`production_method_rules[${methodCode}][${index}][minimum_days]`"
                                                                    :disabled="!productionMethodsEnabled || !selected"
                                                                    required
                                                                    placeholder="3"
                                                                >
                                                            </label>
                                                            <label>
                                                                <span>Max working days</span>
                                                                <input
                                                                    type="number"
                                                                    min="1"
                                                                    max="3650"
                                                                    step="1"
                                                                    inputmode="numeric"
                                                                    x-model="rule.maximum_days"
                                                                    :name="`production_method_rules[${methodCode}][${index}][maximum_days]`"
                                                                    :disabled="!productionMethodsEnabled || !selected"
                                                                    required
                                                                    placeholder="4"
                                                                >
                                                            </label>
                                                            <div class="np-production-rule-charge np-market-inline-charges">
                                                            <label x-show.important="marketEnabled.includes(marketNative)">
                                                                <span>Extra charge / piece (<span x-text="marketNative"></span>)</span>
                                                                <span class="np-production-rule-money">
                                                                    <b aria-hidden="true" x-text="marketChargeSymbol(marketNative)"></b>
                                                                    <input
                                                                        type="number"
                                                                        min="0"
                                                                        max="999999999.99"
                                                                        step="0.01"
                                                                        inputmode="decimal"
                                                                        x-model="rule.price_adjustment"
                                                                        :name="`production_method_rules[${methodCode}][${index}][price_adjustment]`"
                                                                        :disabled="!productionMethodsEnabled || !selected"
                                                                        placeholder="0.00"
                                                                    >
                                                                </span>
                                                            </label>
                                                            <x-admin.market-charge-fields
                                                                key-expression="marketProductionChargeKey(methodId,rule)" old-expression="rule.market_price_adjustments"
                                                                editor-expression="'production-row:'+methodCode+':'+rule._key"
                                                                name-expression="`production_method_rules[${methodCode}][${index}][market_price_adjustments][${chargeCurrency}]`"
                                                                disabled-expression="!productionMethodsEnabled || !selected"
                                                                caption="Extra charge / piece" />
                                                            </div>
                                                            <button
                                                                type="button"
                                                                class="np-production-rule-remove"
                                                                @click="removeRule(index)"
                                                                :disabled="rules.length <= 1"
                                                                :aria-label="`Remove quantity rule ${index + 1}`"
                                                                title="Remove range"
                                                            >×</button>
                                                        </div>
                                                    </template>
                                                </div>

                                                <p class="np-production-rules-note">Leave <strong>Quantity to</strong> empty for the final open-ended range. Use <strong>0.00</strong> when there is no extra production charge.</p>
                                            </div>
                                        </article>
                                    @endforeach
                                </div>
                            @else
                                <div class="rounded-2xl border border-dashed border-slate-300 p-7 text-center text-sm text-slate-500">
                                    No production methods found. Add production methods from <strong>Master Data → Production Methods</strong> first.
                                </div>
                            @endif
                        </div>
                    </details>

                    <details class="np-config-panel" open>
                        <summary>Shipping methods</summary>
                        <div class="mt-4 flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                            <label class="inline-flex min-w-0 items-center gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm font-semibold text-slate-700">
                                <input type="hidden" name="shipping_methods_enabled" :value="shippingMethodsEnabled ? 1 : 0">
                                <input type="checkbox" x-model="shippingMethodsEnabled" class="h-4 w-4 rounded border-slate-300 text-brand-red">
                                <span>Show shipping methods on product page</span>
                            </label>
                            <p class="min-w-0 text-xs font-medium leading-5 text-slate-500 md:text-right">Select reusable shipping methods from Master Data. Names and days come from master data; the shipping price comes from this product price table and you can add an optional extra charge per piece below.</p>
                        </div>

                        <div x-show="shippingMethodsEnabled" class="mt-4" x-cloak>
                            @if($shippingMethodOptions->isNotEmpty())
                                <div class="grid items-stretch gap-3 xl:grid-cols-2">
                                    @foreach($shippingMethodOptions as $shippingMethod)
                                        <article @class([
                                            'flex h-full flex-col justify-between rounded-2xl border bg-white p-4 transition',
                                            'border-slate-300 bg-slate-50' => $selectedShippingCodes->contains($shippingMethod->code),
                                            'border-slate-200' => ! $selectedShippingCodes->contains($shippingMethod->code),
                                        ])>
                                            <div class="grid min-w-0 gap-3 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-start">
                                                <label class="grid min-w-0 cursor-pointer grid-cols-[auto_minmax(0,1fr)] gap-3">
                                                    <input type="checkbox" name="shipping_method_codes[]" value="{{ $shippingMethod->code }}" @checked($selectedShippingCodes->contains($shippingMethod->code)) class="mt-1 h-4 w-4 rounded border-slate-300 text-brand-red">
                                                    <span class="min-w-0">
                                                        <span class="block text-sm font-semibold leading-5 text-slate-900">{{ $shippingMethod->name }}</span>
                                                        <span class="mt-1 block text-xs font-medium leading-5 text-slate-500">Price from product price table</span>
                                                        @if($shippingMethod->description)
                                                            <span class="mt-2 block text-sm font-normal leading-6 text-slate-500">{{ $shippingMethod->description }}</span>
                                                        @endif
                                                    </span>
                                                </label>
                                                <label class="inline-flex w-max items-center gap-2 rounded-full border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-semibold text-slate-600">
                                                    <input type="radio" name="shipping_method_default_code" value="{{ $shippingMethod->code }}" @checked($defaultShippingCode === $shippingMethod->code) onclick="this.closest('article').querySelector('input[type=checkbox]').checked = true" class="h-3.5 w-3.5 border-slate-300 text-brand-red">
                                                    Default
                                                </label>
                                            </div>
                                            <div class="mt-4 np-market-inline-charges">
                                                <div x-show.important="marketEnabled.includes(marketNative)">
                                                <label class="block text-xs font-semibold text-slate-700" for="shipping-extra-{{ $shippingMethod->id }}">Extra charge / piece (<span x-text="marketNative"></span>) <span class="font-normal text-slate-400">(optional)</span></label>
                                                <div class="np-extra-charge-control mt-1 flex overflow-hidden rounded-lg border border-slate-200 bg-white focus-within:border-slate-400">
                                                    <span class="inline-flex items-center border-r border-slate-200 bg-slate-50 px-3 text-sm font-semibold text-slate-500" x-text="marketChargeSymbol(marketNative)"></span>
                                                    <input
                                                        id="shipping-extra-{{ $shippingMethod->id }}"
                                                        data-np-compact-control
                                                        type="number"
                                                        name="shipping_method_extra_charges[{{ $shippingMethod->code }}]"
                                                        value="{{ $shippingExtraChargeValues->get(\Illuminate\Support\Str::slug((string) $shippingMethod->code), '0.00') }}"
                                                        min="0"
                                                        max="999999999.99"
                                                        step="0.01"
                                                        inputmode="decimal"
                                                        class="min-w-0 flex-1 border-0 bg-transparent px-3 py-2 text-sm text-slate-900 outline-none"
                                                        placeholder="0.00"
                                                    >
                                                </div>
                                                </div>
                                                <x-admin.market-charge-fields
                                                    :key-expression="json_encode('shipping:'.$shippingMethod->code.':price_adjustment')"
                                                    :old-expression="json_encode(old('shipping_method_market_charges.'.$shippingMethod->code.'.price_adjustment'))"
                                                    :name-expression="'`shipping_method_market_charges['.$shippingMethod->code.'][price_adjustment][${chargeCurrency}]`'"
                                                    caption="Extra charge / piece" />
                                                <p class="mt-1 text-[length:var(--np-type-fine)] leading-4 text-slate-500">Added on top of the shipping price-table rate for each piece.</p>
                                                @error('shipping_method_extra_charges.'.$shippingMethod->code)
                                                    <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                                                @enderror
                                            </div>
                                            <div class="mt-4 flex flex-wrap gap-2 text-xs font-medium">
                                                <span class="rounded-full bg-slate-50 px-3 py-1.5 text-slate-600">{{ $shippingMethod->minimum_days }}–{{ $shippingMethod->maximum_days }} business days</span>
                                                <span class="rounded-full bg-slate-50 px-3 py-1.5 text-slate-500">{{ $shippingMethod->starts_after_artwork_approval ? 'After artwork approval' : 'After order placement' }}</span>
                                                <span @class(["rounded-full px-3 py-1.5 font-medium", "bg-emerald-50 text-emerald-700" => $shippingMethod->is_active, "bg-slate-50 text-slate-500" => ! $shippingMethod->is_active])>{{ $shippingMethod->is_active ? 'Active' : 'Inactive' }}</span>
                                            </div>
                                        </article>
                                    @endforeach
                                </div>
                            @else
                                <div class="rounded-2xl border border-dashed border-slate-300 p-7 text-center text-sm text-slate-500">
                                    No shipping methods found. Add shipping methods from <strong>Master Data → Shipping Methods</strong> first.
                                </div>
                            @endif
                        </div>
                    </details>
                </div>
            </section>

            <section id="description" class="np-card">
                <header class="np-card__header">
                    <div>
                        <h2>6. Product Content</h2>
                        <p>Write the description, customization / artwork guidance, and fulfillment content shown in the product tabs.</p>
                    </div>
                </header>
                <x-admin.tabbed-rich-editor
                    :description-value="$product->description_html"
                    :customization-value="$product->customization_artwork_html"
                    :fulfillment-value="$product->fulfillment_html"
                />
            </section>

            <section
                id="faq"
                class="np-card"
                x-data="productFaqSelector({
                    options: @js(collect($faqOptions)->map(fn ($faq) => [
                        'id' => (int) $faq->id,
                        'question' => (string) $faq->question,
                        'answer' => (string) $faq->answer,
                        'is_active' => (bool) $faq->is_active,
                    ])->values()->all()),
                    selected: @js($selectedFaqIds->all()),
                })"
            >
                <header class="np-card__header">
                    <div>
                        <h2>7. Product FAQs</h2>
                        <p>Add only the reusable FAQs that should appear on this product.</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-3">
                        <a class="np-secondary-button" href="{{ route('admin.faqs.index') }}">Manage FAQs</a>
                        @if($faqOptions->isNotEmpty())
                            <button type="button" class="np-secondary-button" @click="openFaqPicker()">＋ Add FAQs</button>
                        @endif
                    </div>
                </header>

                <template x-for="faqId in selectedFaqIds" :key="`faq-input-${faqId}`">
                    <input type="hidden" name="faq_ids[]" :value="faqId">
                </template>

                @if($faqOptions->isEmpty())
                    <div class="rounded-2xl border border-dashed border-slate-300 bg-slate-50 p-6 text-center">
                        <p class="font-black text-brand-ink">No FAQ master data is available.</p>
                        <p class="mt-2 text-sm text-slate-500">Create FAQs first, then return here to assign them to this product.</p>
                        <a class="btn btn-white mt-4" href="{{ route('admin.faqs.create') }}">Create FAQ</a>
                    </div>
                @else
                    <div x-show="selectedFaqOptions().length > 0" class="grid gap-3 lg:grid-cols-2">
                        <template x-for="faq in selectedFaqOptions()" :key="faq.id">
                            <article class="flex items-start gap-3 rounded-2xl border border-slate-200 bg-white p-4">
                                <span class="mt-0.5 grid h-8 w-8 shrink-0 place-items-center rounded-full bg-blue-50 text-sm font-black text-brand-blue">?</span>
                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-start justify-between gap-3">
                                        <div class="min-w-0">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <strong class="text-sm font-black leading-5 text-brand-ink" x-text="faq.question"></strong>
                                                <span x-show="!faq.is_active" class="rounded-full bg-slate-100 px-2 py-1 text-[length:calc(var(--np-type-unit)*0.5625)] font-black uppercase tracking-wide text-slate-500">Inactive</span>
                                            </div>
                                            <p class="mt-2 line-clamp-3 text-xs leading-5 text-slate-500" x-text="faq.answer"></p>
                                        </div>
                                        <button type="button" class="grid h-8 w-8 shrink-0 place-items-center rounded-lg border border-slate-200 text-lg leading-none text-slate-500 hover:border-red-200 hover:bg-red-50 hover:text-red-600" @click="removeFaq(faq.id)" :aria-label="`Remove ${faq.question}`">×</button>
                                    </div>
                                </div>
                            </article>
                        </template>
                    </div>

                    <div x-show="selectedFaqOptions().length === 0" class="rounded-2xl border-2 border-dashed border-slate-200 p-8 text-center">
                        <p class="font-black text-brand-ink">No FAQ has been added to this product.</p>
                        <p class="mt-2 text-sm text-slate-500">Choose <strong>Add FAQs</strong> to select reusable questions from Master Data.</p>
                        <button type="button" class="np-secondary-button mt-4" @click="openFaqPicker()">＋ Add FAQs</button>
                    </div>

                    @error('faq_ids')<p class="mt-3 text-xs font-bold text-red-600">{{ $message }}</p>@enderror
                    @error('faq_ids.*')<p class="mt-3 text-xs font-bold text-red-600">{{ $message }}</p>@enderror
                @endif

    <div x-cloak x-show="faqPickerOpen" x-transition.opacity class="fixed inset-0 z-[115] grid place-items-center bg-slate-950/65 p-4" role="dialog" aria-modal="true" aria-labelledby="faq-picker-title" @click.self="closeFaqPicker()" @keydown.escape.window="closeFaqPicker()">
        <div x-show="faqPickerOpen" x-transition class="flex max-h-[88vh] w-full max-w-4xl flex-col overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-2xl">
            <div class="flex items-start justify-between gap-4 border-b border-slate-200 p-5 sm:p-7">
                <div>
                    <p class="text-[length:var(--np-type-micro)] font-black uppercase tracking-[.14em] text-brand-blue">Master Data</p>
                    <h2 id="faq-picker-title" class="mt-2 text-2xl font-black text-brand-ink">Add Product FAQs</h2>
                    <p class="mt-2 text-sm text-slate-500">Check the FAQs that should be shown with this product. You can select more than one.</p>
                </div>
                <button type="button" class="grid h-10 w-10 shrink-0 place-items-center rounded-xl border border-slate-200 text-xl text-slate-500 hover:bg-slate-50" @click="closeFaqPicker()" aria-label="Close">×</button>
            </div>

            <div class="border-b border-slate-200 p-4 sm:px-7">
                <input class="admin-input mt-0" type="search" x-model.debounce.150ms="faqPickerSearch" placeholder="Search FAQ questions or answers">
            </div>

            <div class="min-h-0 flex-1 overflow-y-auto p-5 sm:p-7">
                <div class="grid gap-3 lg:grid-cols-2">
                    <template x-for="faq in filteredFaqOptions()" :key="faq.id">
                        <label class="flex cursor-pointer items-start gap-3 rounded-2xl border p-4 transition" :class="isFaqSelected(faq.id) ? 'border-brand-blue bg-blue-50/30' : 'border-slate-200 bg-white hover:border-brand-blue/40'">
                            <input
                                class="mt-1 h-5 w-5 shrink-0 rounded border-slate-300 text-brand-blue focus:ring-brand-blue"
                                type="checkbox"
                                :checked="isFaqSelected(faq.id)"
                                @change="toggleFaq(faq.id)"
                            >
                            <span class="min-w-0 flex-1">
                                <span class="flex flex-wrap items-center gap-2">
                                    <strong class="text-sm font-black leading-5 text-brand-ink" x-text="faq.question"></strong>
                                    <span x-show="!faq.is_active" class="rounded-full bg-slate-100 px-2 py-1 text-[length:calc(var(--np-type-unit)*0.5625)] font-black uppercase tracking-wide text-slate-500">Inactive</span>
                                </span>
                                <span class="mt-2 block text-xs leading-5 text-slate-500" x-text="faq.answer"></span>
                            </span>
                        </label>
                    </template>
                </div>

                <div x-show="filteredFaqOptions().length === 0" class="rounded-2xl border-2 border-dashed border-slate-200 p-10 text-center">
                    <p class="font-black text-brand-ink">No matching FAQ was found.</p>
                    <p class="mt-2 text-sm text-slate-500">Try another search or create a new FAQ in Master Data.</p>
                    <a href="{{ route('admin.faqs.create') }}" class="btn btn-white mt-5">Create FAQ</a>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 bg-slate-50 p-4 sm:px-7">
                <span class="text-sm font-bold text-slate-500"><strong class="text-brand-ink" x-text="selectedFaqIds.length"></strong> selected</span>
                <button type="button" class="btn btn-white" @click="closeFaqPicker()">Done</button>
            </div>
        </div>
    </div>
            </section>
        </section>

        <aside class="np-product-builder__aside">
            <section class="np-side-card">
                <div class="np-publish-heading">
                    <h3>Publish</h3>
                </div>
                <span class="np-publish-sku np-publish-sku--below" data-publish-sku-badge style="{{ trim((string) ($productSpecificationAutoValues['SKU'] ?? '')) === '' ? 'display:none' : '' }}">SKU: <strong data-publish-sku-value>{{ trim((string) ($productSpecificationAutoValues['SKU'] ?? '')) }}</strong></span>
                <label class="admin-label mt-4">Product status <span class="text-brand-red">*</span>
                    <select x-ref="productStatus" class="admin-input" name="status">
                        <option value="draft" @selected($currentProductStatus === 'draft')>Draft</option>
                        <option value="active" @selected($currentProductStatus === 'active')>Active</option>
                        <option value="archived" @selected($currentProductStatus === 'archived')>Archived</option>
                    </select>
                </label>
                <p class="mt-3 text-xs leading-5 text-slate-500">Only published products are visible on your storefront.</p>
                <div class="np-side-divider"></div>
                <p class="np-side-label">Categories</p>
                <div class="mt-2 flex flex-wrap gap-2">
                    <span class="np-chip" x-text="selectedCategoryName() || 'Select a last-level category'"></span>
                    <span class="np-chip is-primary" x-show="categoryId" x-cloak>Primary</span>
                </div>
                <div class="np-side-divider"></div>
                <label class="admin-label">
                    Gender
                    <select name="gender_id" class="admin-input mt-2">
                        <option value="">Not specified</option>
                        @foreach($genderOptions as $genderOption)
                            <option value="{{ $genderOption->id }}" @selected((string) old('gender_id', $product->gender_id) === (string) $genderOption->id)>
                                {{ $genderOption->name }}{{ ! $genderOption->is_active ? ' (Inactive)' : '' }}
                            </option>
                        @endforeach
                    </select>
                    <span class="mt-2 block text-xs font-medium leading-5 text-slate-500">Optional. <a href="{{ route('admin.genders.index') }}" target="_blank" class="font-black text-brand-blue hover:text-brand-red">Manage Gender ↗</a></span>
                </label>
                <div class="np-side-divider"></div>
                <p class="np-side-label">Product visibility</p>
                <div class="np-visibility-options">
                    <label class="np-visibility-option">
                        <input type="hidden" name="is_featured" value="0">
                        <input type="checkbox" name="is_featured" value="1" x-model="isFeatured">
                        <span>
                            <strong>Feature product on homepage</strong>
                            <small>Show this product inside the Featured Products section.</small>
                        </span>
                    </label>
                    <label class="np-visibility-option" :class="!categoryId ? 'is-disabled' : ''">
                        <input type="hidden" name="show_in_category_page" value="0">
                        <input type="checkbox" name="show_in_category_page" value="1" x-model="showInCategoryPage" :disabled="!categoryId">
                        <span>
                            <strong>Show on selected category page</strong>
                            <small x-text="categoryId ? `List it under ${selectedCategoryName()}` : 'Select a last-level category first to enable this option.'"></small>
                        </span>
                    </label>
                </div>
                <p class="mt-3 flex items-center gap-2 text-xs font-bold text-emerald-600">⊙ Visible on storefront when status is Active.</p>
                <div class="mt-5 grid gap-3">
                    <button type="submit" class="np-primary-button">{{ $isEdit ? 'Update Product' : 'Create Product' }}</button>
                    @if($isEdit)
                        <a href="{{ route('products.show',$product->slug) }}" target="_blank" class="np-secondary-button justify-center">Preview</a>
                    @else
                        <button type="button" class="np-secondary-button justify-center" disabled>Preview</button>
                    @endif
                    <button type="submit" class="np-secondary-button justify-center" @click="$refs.productStatus.value = 'draft'">Save Draft</button>
                </div>
            </section>
            <section class="np-side-card">
                <h3>Completion checklist</h3>
                <p class="mt-1 text-xs leading-5 text-slate-500">Complete the following to publish your product.</p>
                <ul class="np-checklist">
                    <template x-for="item in checklistItems" :key="item.key">
                        <li :class="checklistDone(item.key) ? 'is-complete' : ''">
                            <span class="np-checklist__mark" x-text="checklistDone(item.key) ? '✓' : ''"></span>
                            <span x-text="item.label"></span>
                        </li>
                    </template>
                </ul>
            </section>
        </aside>
    </div>

    <div class="np-bottom-bar"><a href="{{ route('admin.products.index') }}" class="np-secondary-button">Cancel</a><div class="ml-auto flex flex-wrap gap-3"><button type="submit" class="np-secondary-button" @click="$refs.productStatus.value = 'draft'">Save Draft</button><button type="submit" class="np-primary-button">{{ $isEdit ? 'Update Product' : 'Create Product' }}</button></div></div>
    <div x-cloak x-show="priceImportMappingOpen" x-transition.opacity class="fixed inset-0 z-[120] flex items-center justify-center bg-slate-950/65 p-3 sm:p-5" role="dialog" aria-modal="true" aria-labelledby="price-import-mapping-title" @keydown.escape.window="closePriceImportMapping()">
        <div x-show="priceImportMappingOpen" x-transition class="flex max-h-[94vh] w-full max-w-6xl flex-col overflow-hidden rounded-[28px] bg-white shadow-2xl" @click.outside="closePriceImportMapping()">
            <div class="flex items-start justify-between gap-4 border-b border-slate-200 px-5 py-5 sm:px-7">
                <div>
                    <p class="text-[length:var(--np-type-micro)] font-black uppercase tracking-[.14em] text-brand-blue">Flexible spreadsheet import</p>
                    <h2 id="price-import-mapping-title" class="mt-1 text-2xl font-black text-brand-ink" x-text="priceImportDialogTitle()">Map the uploaded price table</h2>
                    <p class="mt-2 text-sm leading-6 text-slate-500" x-text="priceImportDialogDescription()">No predefined Excel structure is required. Select how this spreadsheet should become the customer-visible price table.</p>
                    <p class="mt-1 text-xs font-bold text-slate-400" x-text="priceImportFileName"></p>
                </div>
                <button type="button" class="grid h-10 w-10 shrink-0 place-items-center rounded-full border border-slate-200 text-xl text-slate-500 hover:bg-slate-50" @click="closePriceImportMapping()" aria-label="Close">×</button>
            </div>

            <div class="overflow-y-auto px-5 py-5 sm:px-7">
                <div class="grid gap-5 lg:grid-cols-2">
                    <section class="rounded-2xl border border-slate-200 bg-slate-50 p-4 sm:p-5">
                        <h3 class="font-black text-brand-ink">1. Locate the table</h3>
                        <label class="admin-label mt-4">Header row
                            <select class="admin-input" x-model.number="priceImportHeaderRowIndex" @change="setupPriceImportMapping(priceImportHeaderRowIndex)">
                                <template x-for="rowIndex in priceImportHeaderRowChoices()" :key="rowIndex">
                                    <option :value="rowIndex" x-text="`Row ${rowIndex + 1}`"></option>
                                </template>
                            </select>
                            <small class="font-normal text-slate-500">The selected row becomes the storefront column headings.</small>
                        </label>
                    </section>

                    <section class="rounded-2xl border border-slate-200 bg-slate-50 p-4 sm:p-5">
                        <h3 class="font-black text-brand-ink">2. Map quantity ranges</h3>
                        <label class="admin-label mt-4">Quantity layout
                            <select class="admin-input" x-model="priceImportQuantityMode" @change="refreshPriceImportQuantityMapping()">
                                <option value="range">One quantity or range column</option>
                                <option value="split">Separate minimum and maximum columns</option>
                            </select>
                        </label>

                        <div x-show="priceImportQuantityMode === 'range'" class="mt-4">
                            <label class="admin-label">Quantity / range column
                                <select class="admin-input" x-model="priceImportQuantityColumn" @change="refreshPriceImportQuantityMapping()">
                                    <option value="">Select column</option>
                                    <template x-for="column in priceImportColumnOptions()" :key="column.index">
                                        <option :value="column.index" x-text="column.label"></option>
                                    </template>
                                </select>
                                <small class="font-normal text-slate-500">A cell may contain a starting value such as 1, 5, or 12, or an explicit range such as 1-4 or 5-11. Single values use the next row's starting quantity minus one as their maximum.</small>
                            </label>
                        </div>

                        <div x-show="priceImportQuantityMode === 'split'" class="mt-4 grid gap-3 sm:grid-cols-2">
                            <label class="admin-label">Minimum quantity column
                                <select class="admin-input" x-model="priceImportMinColumn" @change="refreshPriceImportQuantityMapping()">
                                    <option value="">Select column</option>
                                    <template x-for="column in priceImportColumnOptions()" :key="`min-${column.index}`">
                                        <option :value="column.index" x-text="column.label"></option>
                                    </template>
                                </select>
                            </label>
                            <label class="admin-label">Maximum quantity column
                                <select class="admin-input" x-model="priceImportMaxColumn" @change="refreshPriceImportQuantityMapping()">
                                    <option value="">No maximum column</option>
                                    <template x-for="column in priceImportColumnOptions()" :key="`max-${column.index}`">
                                        <option :value="column.index" x-text="column.label"></option>
                                    </template>
                                </select>
                                <small class="font-normal text-slate-500">When maximums leave gaps or overlaps, they are normalized from the next row's minimum quantity. A blank final maximum means no upper limit.</small>
                            </label>
                        </div>
                    </section>
                </div>

                <section class="mt-5 rounded-2xl border border-slate-200 p-4 sm:p-5">
                    <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                        <div>
                            <h3 class="font-black text-brand-ink">3. Choose storefront columns</h3>
                            <p class="mt-1 text-xs leading-5 text-slate-500">Checked columns are generated exactly with their spreadsheet headings. Uncheck internal cost, supplier, notes, or any column customers should not see.</p>
                        </div>
                        <span class="rounded-full bg-blue-50 px-3 py-1 text-xs font-black text-brand-blue" x-text="`${priceImportIncludedColumns.length} selected`"></span>
                    </div>

                    <div class="mt-4 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                        <template x-for="column in priceImportColumnOptions()" :key="`visible-${column.index}`">
                            <label class="flex items-center gap-3 rounded-xl border border-slate-200 px-3 py-3 text-sm font-bold" :class="isMappedQuantityColumn(column.index) ? 'bg-slate-100 text-slate-400' : 'bg-white text-slate-700'">
                                <input type="checkbox" :checked="priceImportIncludedColumns.includes(column.index)" :disabled="isMappedQuantityColumn(column.index)" @change="togglePriceImportColumn(column.index, $event.target.checked)">
                                <span class="min-w-0 truncate" x-text="column.label"></span>
                            </label>
                        </template>
                    </div>

                    <label class="admin-label mt-5 max-w-xl">Primary live-price column
                        <select class="admin-input" x-model="priceImportPrimaryPriceColumn">
                            <option value="">Select the price used for live calculations</option>
                            <template x-for="column in priceImportSelectedColumnOptions()" :key="`primary-${column.index}`">
                                <option :value="column.index" x-text="column.label"></option>
                            </template>
                        </select>
                        <small class="font-normal text-slate-500">This column is highlighted and supplies the product unit price for cart calculations.</small>
                    </label>
                </section>

                <section class="mt-5 overflow-hidden rounded-2xl border border-slate-200">
                    <div class="border-b border-slate-200 bg-slate-50 px-4 py-3">
                        <h3 class="font-black text-brand-ink">Spreadsheet preview</h3>
                        <p class="mt-1 text-xs text-slate-500">The first rows below help confirm the mapping before the current table is replaced.</p>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full border-collapse text-xs">
                            <thead>
                                <tr>
                                    <template x-for="(header,index) in priceImportHeaders" :key="`preview-header-${index}`">
                                        <th class="min-w-[150px] border-b border-r border-slate-200 bg-white p-3 text-left font-black text-slate-700">
                                            <span x-text="header"></span>
                                            <small class="mt-1 block font-normal text-slate-400" x-text="`Column ${spreadsheetColumnLetter(index)}`"></small>
                                        </th>
                                    </template>
                                </tr>
                            </thead>
                            <tbody>
                                <template x-for="(row,rowIndex) in priceImportPreviewRows" :key="`preview-row-${rowIndex}`">
                                    <tr>
                                        <template x-for="(cell,cellIndex) in row" :key="`preview-cell-${rowIndex}-${cellIndex}`">
                                            <td class="max-w-[260px] border-r border-t border-slate-200 p-3 text-slate-600"><span class="block truncate" x-text="cell || '—'"></span></td>
                                        </template>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </section>

                <p x-show="priceImportMappingError" x-text="priceImportMappingError" class="mt-4 rounded-xl border border-red-200 bg-red-50 p-3 text-sm font-bold text-red-700"></p>
            </div>

            <div class="flex flex-col-reverse gap-3 border-t border-slate-200 bg-slate-50 px-5 py-4 sm:flex-row sm:justify-end sm:px-7">
                <button type="button" class="btn btn-white" @click="closePriceImportMapping()">Cancel</button>
                <button type="button" class="btn btn-red" @click="applyPriceImportMapping()">Generate Price Table</button>
            </div>
        </div>
    </div>


    <div x-cloak x-show="newFeatureDialogOpen" x-transition.opacity class="fixed inset-0 z-[110] grid place-items-center bg-slate-950/65 p-4" role="dialog" aria-modal="true" aria-labelledby="new-feature-dialog-title" @click.self="closeNewFeatureDialog()" @keydown.escape.window="closeNewFeatureDialog()">
        <div x-show="newFeatureDialogOpen" x-transition class="w-full max-w-lg rounded-3xl border border-slate-200 bg-white p-5 shadow-2xl sm:p-7">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <p class="text-[length:var(--np-type-micro)] font-black uppercase tracking-[.14em] text-brand-red">New product feature</p>
                    <h2 id="new-feature-dialog-title" class="mt-2 text-2xl font-black text-brand-ink">Choose the feature name</h2>
                    <p class="mt-2 text-sm leading-6 text-slate-500">The selected name determines which matching master-data items are available.</p>
                </div>
                <button type="button" class="grid h-10 w-10 shrink-0 place-items-center rounded-xl border border-slate-200 text-xl text-slate-500 hover:bg-slate-50" @click="closeNewFeatureDialog()" aria-label="Close">×</button>
            </div>

            <label class="admin-label mt-6">Feature name
                <select x-ref="newFeatureNameInput" class="admin-input" x-model="newFeatureType" @change="newFeatureNameError = ''">
                    <option value="">Select a feature</option>
                    <template x-for="group in customizationTypeGroups" :key="group.label">
                        <optgroup :label="group.label">
                            <template x-for="feature in group.types" :key="feature.value">
                                <option :value="feature.value" x-text="feature.label"></option>
                            </template>
                            <template x-if="group.size_options_enabled">
                                <option :value="`__size_options__:${group.key}`">Size Options</option>
                            </template>
                        </optgroup>
                    </template>
                </select>
            </label>
            <p x-show="newFeatureNameError" x-text="newFeatureNameError" class="mt-2 text-sm font-bold text-red-700"></p>

            <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                <button type="button" class="btn btn-white" @click="closeNewFeatureDialog()">Cancel</button>
                <button type="button" class="btn btn-red" @click="confirmNewFeature()">Add Feature</button>
            </div>
        </div>
    </div>

    <div x-cloak x-show="masterItemPickerOpen" x-transition.opacity class="fixed inset-0 z-[115] grid place-items-center bg-slate-950/65 p-4" role="dialog" aria-modal="true" aria-labelledby="master-item-picker-title" @click.self="closeMasterItemPicker()" @keydown.escape.window="closeMasterItemPicker()">
        <div x-show="masterItemPickerOpen" x-transition class="flex max-h-[88vh] w-full max-w-4xl flex-col overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-2xl">
            <div class="flex items-start justify-between gap-4 border-b border-slate-200 p-5 sm:p-7">
                <div>
                    <p class="text-[length:var(--np-type-micro)] font-black uppercase tracking-[.14em] text-brand-blue">Product customization master data</p>
                    <h2 id="master-item-picker-title" class="mt-2 text-2xl font-black text-brand-ink">Add <span x-text="activeMasterItemGroup()?.name || 'item'"></span></h2>
                    <p class="mt-2 text-sm text-slate-500">Only active items matching this feature type are shown. Already selected items cannot be added twice.</p>
                </div>
                <button type="button" class="grid h-10 w-10 shrink-0 place-items-center rounded-xl border border-slate-200 text-xl text-slate-500 hover:bg-slate-50" @click="closeMasterItemPicker()" aria-label="Close">×</button>
            </div>

            <div class="overflow-y-auto p-5 sm:p-7">
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    <template x-for="item in availableMasterItems()" :key="item.id">
                        <article class="rounded-2xl border border-slate-200 p-4" :class="isMasterItemSelected(item) ? 'bg-slate-50 opacity-60' : 'bg-white'">
                            <div class="flex items-start gap-3">
                                <div class="grid h-16 w-16 shrink-0 place-items-center overflow-hidden rounded-xl border border-slate-200 bg-slate-100">
                                    <img x-show="masterItemPrimaryImage(item)" :src="masterItemPrimaryImage(item)" :alt="item.name" class="h-full w-full object-cover">
                                    <span x-show="!masterItemPrimaryImage(item) && item.color_hex" class="h-10 w-10 rounded-full border border-slate-300" :style="`background:${item.color_hex}`"></span>
                                    <span x-show="!masterItemPrimaryImage(item) && !item.color_hex" class="text-[length:calc(var(--np-type-unit)*0.5625)] font-black uppercase text-slate-400">No image</span>
                                </div>
                                <div class="min-w-0">
                                    <h3 class="truncate font-black text-brand-ink" x-text="item.name"></h3>
                                    <p x-show="item.description" class="mt-1 line-clamp-2 text-xs leading-5 text-slate-500" x-text="item.description"></p>
                                    <span x-show="item.color_hex" class="mt-2 inline-flex rounded-full border border-slate-200 px-2 py-1 font-mono text-[length:var(--np-type-micro)]" x-text="item.color_hex"></span>
                                </div>
                            </div>
                            <button type="button" class="btn btn-white mt-4 w-full" :disabled="isMasterItemSelected(item)" @click="selectMasterItem(item)" x-text="isMasterItemSelected(item) ? 'Already selected' : 'Add item'"></button>
                        </article>
                    </template>
                </div>

                <div x-show="availableMasterItems().length === 0" class="rounded-2xl border-2 border-dashed border-slate-200 p-10 text-center">
                    <p class="font-black text-brand-ink">No master-data item is available for this feature.</p>
                    <p class="mt-2 text-sm text-slate-500">Create an item under Master Data → Product Customization first.</p>
                    <a href="{{ route('admin.jersey-customization-options.index') }}" class="btn btn-white mt-5">Open Product Customization</a>
                </div>
            </div>

            <div class="flex justify-end border-t border-slate-200 bg-slate-50 p-4 sm:px-7">
                <button type="button" class="btn btn-white" @click="closeMasterItemPicker()">Done</button>
            </div>
        </div>
    </div>





        <div x-cloak x-show="sizeGroupPickerOpen" x-transition.opacity class="fixed inset-0 z-[100] flex items-center justify-center bg-slate-950/55 p-4" @keydown.escape.window="closeSizeGroupPicker()">
            <div class="flex max-h-[88vh] w-full max-w-5xl flex-col overflow-hidden rounded-[28px] bg-white shadow-2xl" @click.outside="closeSizeGroupPicker()">
                <div class="flex items-start justify-between gap-4 border-b border-slate-200 px-5 py-5 sm:px-7">
                    <div>
                        <p class="text-[length:var(--np-type-micro)] font-black uppercase tracking-[.14em] text-brand-blue">Master Data</p>
                        <h3 class="mt-1 text-xl font-black text-brand-ink">Add Size Option</h3>
                        <p class="mt-2 text-sm text-slate-500">Choose one or more reusable size groups. A group cannot be selected twice.</p>
                    </div>
                    <button type="button" class="grid h-10 w-10 place-items-center rounded-full border border-slate-200 text-xl text-slate-500" @click="closeSizeGroupPicker()" aria-label="Close">×</button>
                </div>

                <div class="grid gap-3 border-b border-slate-200 p-4 sm:grid-cols-[220px_minmax(0,1fr)] sm:px-7">
                    <select class="admin-input mt-0" x-model="sizeGroupPickerContext">
                        <option value="">All product sections</option>
                        <template x-for="group in sizePickerContexts()" :key="group.key">
                            <option :value="group.key" x-text="group.label"></option>
                        </template>
                    </select>
                    <input class="admin-input mt-0" x-model="sizeGroupPickerSearch" placeholder="Search by group, type, or size">
                </div>

                <div class="min-h-0 flex-1 overflow-y-auto p-4 sm:p-7">
                    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        <template x-for="master in filteredSizeOptionGroups()" :key="master.id">
                            <article class="rounded-2xl border border-slate-200 p-4">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <h4 class="truncate font-black text-brand-ink" x-text="master.name"></h4>
                                        <p class="mt-1 text-xs font-bold text-brand-blue" x-text="master.customization_group_label"></p>
                                        <p class="mt-1 text-[length:var(--np-type-fine)] font-semibold text-slate-500" x-text="master.audience_label"></p>
                                    </div>
                                    <span x-show="master.chart_enabled" class="rounded-full bg-emerald-50 px-2 py-1 text-[length:var(--np-type-micro)] font-black text-emerald-700">Chart</span>
                                </div>
                                <div class="mt-3 flex flex-wrap gap-1.5">
                                    <template x-if="!master.physical_type"><div class="flex flex-wrap gap-1.5"><template x-for="size in master.sizes" :key="size"><span class="rounded-full bg-slate-100 px-2 py-1 text-[length:var(--np-type-micro)] font-bold text-slate-600" x-text="size"></span></template></div></template>
                                    <template x-if="master.physical_type"><div class="grid gap-2 w-full"><template x-for="option in master.physical_options" :key="option.id"><label class="flex items-center gap-2 text-sm"><input type="checkbox" :checked="(physicalSizeSelections[master.id] || []).includes(option.id)" @change="togglePhysicalSize(master, option.id, $event.target.checked)" :disabled="isSizeGroupSelected(master.id) || ((physicalSizeSelections[master.id] || []).length >= 200 && !(physicalSizeSelections[master.id] || []).includes(option.id))"><span x-text="option.label"></span></label></template></div></template>
                                </div>
                                <p class="mt-2 text-xs text-slate-600" x-show="master.physical_type && optionGroups.some(group => group.jersey_customization_type === master.physical_type)">Already assigned as a feature. Change its mode there, or remove it before adding a separate size group.</p>
                                <button type="button" class="btn btn-white mt-4 w-full" :disabled="isSizeGroupSelected(master.id) || (master.physical_type && (!(physicalSizeSelections[master.id] || []).length || optionGroups.some(group => group.jersey_customization_type === master.physical_type)))" @click="selectSizeGroup(master)" x-text="isSizeGroupSelected(master.id) ? 'Already selected' : 'Add size option'"></button>
                            </article>
                        </template>
                    </div>

                    <div x-show="filteredSizeOptionGroups().length === 0" class="rounded-2xl border-2 border-dashed border-slate-200 p-10 text-center">
                        <p class="font-black text-brand-ink" x-text="sizeOptionGroups.length ? 'No size options match the selected section or search.' : 'No active size options are available.'"></p>
                        <p class="mt-2 text-sm text-slate-500" x-show="!sizeOptionGroups.length">Create an active size group with at least one active size under Master Data → Size Options.</p>
                        <button type="button" class="btn btn-white mt-5" x-show="sizeGroupPickerContext || sizeGroupPickerSearch" @click="sizeGroupPickerContext = ''; sizeGroupPickerSearch = ''">Show all size options</button>
                        <a href="{{ route('admin.size-option-groups.index') }}" :href="@js(route('admin.size-option-groups.index')) + '?customization=' + encodeURIComponent(sizeGroupPickerContext || sizePickerContexts()[0]?.key || '')" class="btn btn-white mt-5" target="_blank" rel="noopener">Open Size Options</a>
                    </div>
                </div>

                <div class="flex justify-end border-t border-slate-200 bg-slate-50 p-4 sm:px-7">
                    <button type="button" class="btn btn-white" @click="closeSizeGroupPicker()">Done</button>
                </div>
            </div>
        </div>

        {{-- Reuse the Add Size Option modal presentation for Master Data personalization. --}}
        <div x-cloak x-show="personalizationPickerOpen" x-transition.opacity
            class="np-personalization-template-modal fixed inset-0 z-[100] flex items-center justify-center bg-slate-950/55 p-4"
            @keydown.escape.window="if (!$refs.adminConfirmationDialog?.open) closePersonalizationPicker()" role="presentation">
            <div role="dialog" aria-modal="true" aria-labelledby="personalization-picker-title"
                class="flex max-h-[88vh] w-full max-w-5xl flex-col overflow-hidden bg-white shadow-2xl"
                style="border-radius: 20px;"
                @click.outside="if (!$refs.adminConfirmationDialog?.open && !$event.target.closest('.np-personalization-template-category-menu, [data-admin-confirmation]')) closePersonalizationPicker()">
                <div class="flex items-start justify-between gap-4 border-b border-slate-200 px-5 py-5 sm:px-7">
                    <div>
                        <p class="text-[length:var(--np-type-micro)] font-black uppercase tracking-[.14em] text-brand-blue">Master Data</p>
                        <h3 id="personalization-picker-title" class="mt-1 text-xl font-black text-brand-ink"><span x-show="personalizationPickerScope === 'individual'">Add Personalization Template</span><span x-show="personalizationPickerScope === 'artwork'">Choose Artwork &amp; Design Template</span></h3>
                        <p class="mt-2 text-sm text-slate-500"><span x-show="personalizationPickerScope === 'individual'">Choose the templates customers can complete for this product. Configured artwork fields are added automatically.</span><span x-show="personalizationPickerScope === 'artwork'">Choose the templates for shared artwork fields.</span></p>
                    </div>
                    <button type="button" class="grid h-10 w-10 place-items-center rounded-full border border-slate-200 text-xl text-slate-500"
                        @click="closePersonalizationPicker()" aria-label="Close">×</button>
                </div>

                <div class="grid gap-3 border-b border-slate-200 p-4 sm:grid-cols-[220px_minmax(0,1fr)] sm:px-7">
                    <div class="relative min-w-0"
                        x-data="{
                            open: false, search: '', dropdownStyle: {},
                            positionDropdown(trigger) {
                                if (!trigger) return;
                                const rect = trigger.getBoundingClientRect();
                                const below = window.innerHeight - rect.bottom - 10;
                                const above = rect.top - 10;
                                const flip = below < 220 && above > below;
                                const available = Math.max(100, flip ? above : below);
                                const height = Math.min(272, available);
                                this.dropdownStyle = {
                                    position: 'fixed',
                                    top: `${flip ? rect.top - height - 5 : rect.bottom + 5}px`,
                                    left: `${Math.max(8, Math.min(rect.left, window.innerWidth - rect.width - 8))}px`,
                                    width: `${Math.min(rect.width, window.innerWidth - 16)}px`,
                                    maxHeight: `${height}px`,
                                    zIndex: 9999
                                };
                            }
                        }"
                        @keydown.escape="open = false"
                        @click.window="if (open && !$event.target.closest('.np-personalization-category-display, .np-personalization-template-category-menu')) open = false"
                        @resize.window="if (open) positionDropdown($refs.categoryTrigger)"
                        @scroll.window.capture="if (open) positionDropdown($refs.categoryTrigger)">
                        <button type="button" x-ref="categoryTrigger" class="admin-input mt-0 flex w-full items-center justify-between gap-2 bg-white text-left text-sm np-personalization-category-display"
                            @click="open = !open; search = ''; if (open) $nextTick(() => positionDropdown($refs.categoryTrigger))"
                            aria-label="Choose template category" :aria-expanded="open.toString()" aria-haspopup="listbox">
                            <span class="min-w-0 truncate" x-text="personalizationPickerCategories().find(category => String(category.id) === String(personalizationPickerCategoryId))?.label || 'All template categories'"></span>
                            <span class="shrink-0 text-slate-500" aria-hidden="true">⌄</span>
                        </button>
                        {{-- Portal to body so the modal's clipped scrolling content cannot cover the category list. --}}
                        <template x-teleport="body">
                            <div x-show="open && personalizationPickerOpen" x-cloak
                                class="np-personalization-template-category-menu overflow-y-auto rounded-xl border border-slate-200 bg-white p-2 shadow-xl"
                                :style="dropdownStyle" role="listbox" aria-label="Template categories">
                                <input type="search" class="admin-input mt-0 mb-2 w-full text-sm" x-model="search" placeholder="Search categories" aria-label="Search template categories">
                                <button type="button" role="option" class="block w-full rounded-lg px-3 py-2 text-left text-sm hover:bg-slate-100"
                                    @click="personalizationPickerCategoryId = ''; open = false">All template categories</button>
                                <template x-for="category in personalizationPickerCategories().filter(category => category.label.toLowerCase().includes(search.toLowerCase()))" :key="category.id">
                                    <button type="button" role="option" class="block w-full rounded-lg px-3 py-2 text-left text-sm hover:bg-slate-100"
                                        :class="String(category.id) === String(personalizationPickerCategoryId) ? 'bg-slate-100 font-bold' : ''"
                                        @click="personalizationPickerCategoryId = String(category.id); open = false" x-text="category.label"></button>
                                </template>
                            </div>
                        </template>
                    </div>
                    <input class="admin-input mt-0" type="search" x-model="personalizationPickerSearch"
                        placeholder="Search by template, section title, or field" aria-label="Search templates">
                </div>

                <div class="min-h-0 flex-1 overflow-y-auto p-4 sm:p-7">
                    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        <template x-for="template in filteredPersonalizationTemplates()" :key="template.id">
                            <article class="flex flex-col rounded-2xl border border-slate-200 p-4">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <h4 class="font-black text-brand-ink" x-text="personalizationPickerScope === 'artwork' ? template.name : template.section_title"></h4>
                                        <p class="mt-1 text-xs font-bold text-brand-blue" x-show="personalizationPickerScope === 'individual'" x-text="template.name"></p>
                                    </div>
                                    <span class="rounded-full px-2 py-1 text-[length:var(--np-type-micro)] font-black"
                                        :class="template.available ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600'"
                                        x-text="template.status"></span>
                                </div>
                                <p class="mt-2 text-[length:var(--np-type-fine)] font-semibold text-slate-500" x-text="template.category_label"></p>
                                <div class="mt-3 flex flex-wrap gap-1.5">
                                    <template x-for="(field, fieldIndex) in template.fields" :key="fieldIndex">
                                        <span class="rounded-full bg-slate-100 px-2 py-1 text-[length:var(--np-type-micro)] font-bold text-slate-600" x-text="field"></span>
                                    </template>
                                </div>
                                <p class="mt-2 text-xs text-red-600" role="status" x-show="personalizationPickerScope === 'individual' && template.available && !pickerTemplateSelected(template.id) && artworkAssignmentBlocked(template)">The artwork template limit is reached. Remove an artwork template before adding this item template.</p>
                                <button type="button" class="btn btn-white mt-4 w-full"
                                    :disabled="!template.available || pickerTemplateSelected(template.id) || pickerSelectionLimitReached() || (personalizationPickerScope === 'individual' && artworkAssignmentBlocked(template))"
                                    @click="selectPickerTemplate(template)"
                                    x-text="!template.available ? 'Not available' : pickerTemplateSelected(template.id) ? 'Already selected' : 'Add template'"></button>
                            </article>
                        </template>
                    </div>
                    <div x-show="filteredPersonalizationTemplates().length === 0"
                        class="rounded-2xl border-2 border-dashed border-slate-200 p-10 text-center" x-cloak>
                        <p class="font-black text-brand-ink" x-text="!personalizationTemplates.length ? 'No personalization templates available.' : 'No templates found for this category or search.'"></p>
                        <p class="mt-2 text-sm text-slate-500" x-show="!personalizationTemplates.length">Create templates in Master Data first.</p>
                        <button type="button" class="btn btn-white mt-4" x-show="personalizationPickerSearch || personalizationPickerCategoryId"
                            @click="personalizationPickerSearch = ''; personalizationPickerCategoryId = ''">Clear filters</button>
                        <a href="{{ route('admin.personalization-templates.index') }}" class="btn btn-white mt-4" target="_blank" rel="noopener" x-show="!personalizationTemplates.length">Open Personalization Templates</a>
                    </div>
                </div>
                <div class="flex items-center justify-between gap-4 border-t border-slate-200 bg-slate-50 p-4 sm:px-7">
                    <span class="text-xs text-slate-500" x-text="`${pickerSelectionCount()} of 10 selected`"></span>
                    <button type="button" class="btn btn-white" @click="closePersonalizationPicker()">Done</button>
                </div>
            </div>
        </div>

    <x-admin.confirmation-dialog />

    @if($errors->any())
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const form = document.querySelector('.np-product-form[data-validation-errors]');
                if (! form) return;

                const parseJson = (value, fallback) => {
                    try { return value ? JSON.parse(value) : fallback; } catch (error) { return fallback; }
                };

                const errors = parseJson(form.dataset.validationErrors, {});
                const aliases = parseJson(form.dataset.validationFieldAliases, {});
                const escapeSelector = (value) => {
                    if (window.CSS && typeof window.CSS.escape === 'function') return window.CSS.escape(value);
                    return String(value).replace(/([ #;&,.+*~\':"!^$[\]()=>|\/@])/g, '\\$1');
                };
                const bracketName = (key) => {
                    const parts = String(key).split('.');
                    return parts.shift() + parts.map((part) => `[${part}]`).join('');
                };
                const baseArrayName = (key) => {
                    const parts = String(key).split('.');
                    if (parts.length > 1 && /^\d+$/.test(parts[parts.length - 1])) {
                        return parts.slice(0, -1).join('.') + '[]';
                    }
                    return null;
                };
                const fieldCandidates = (key) => {
                    const alias = aliases[key] || key;
                    const candidates = [alias, bracketName(alias)];
                    const arrayName = baseArrayName(alias);
                    if (arrayName) candidates.push(arrayName, bracketName(arrayName));

                    const priceRow = String(alias).match(/^price_table_rows\.(\d+)$/);
                    if (priceRow) {
                        candidates.push(`price_table_rows[${priceRow[1]}][1]`);
                        candidates.push(`price_table_ranges[${priceRow[1]}][minimum_quantity]`);
                    }

                    const imageRow = String(alias).match(/^images\.(\d+)$/);
                    if (imageRow) {
                        candidates.push('images[]');
                    }

                    if (alias.includes('.')) {
                        const parent = alias.split('.').slice(0, -1).join('.');
                        candidates.push(parent, bracketName(parent));
                    }
                    return [...new Set(candidates.filter(Boolean))];
                };
                const findField = (key) => {
                    for (const name of fieldCandidates(key)) {
                        const dataTarget = form.querySelector(`[data-field-name="${escapeSelector(name)}"]`);
                        if (dataTarget) return dataTarget;
                        const field = form.querySelector(`[name="${escapeSelector(name)}"]`);
                        if (field) return field;
                    }
                    return null;
                };
                const revealField = (field) => {
                    if (! field) return;
                    let node = field.parentElement;
                    while (node && node !== form) {
                        if (node.tagName === 'DETAILS') node.open = true;
                        node = node.parentElement;
                    }
                };
                const visibleTarget = (field) => {
                    if (!field) return null;
                    if (field.matches('[data-field-name="product_specification_text"]')) {
                        return field.closest('.np-product-spec-card')?.querySelector('[contenteditable="true"]') || field;
                    }
                    if (field.matches('[data-field-name="primary_category_id"]')) {
                        return field.querySelector('.np-searchable-trigger') || field;
                    }
                    if (field.type === 'hidden') {
                        return field.closest('[data-field-name]')?.querySelector('button, [contenteditable="true"], input:not([type="hidden"]), textarea:not([hidden]), select')
                            || field.closest('[data-field-name]')
                            || field.closest('td, th, .admin-label, .np-nested-card, .np-config-panel')
                            || field;
                    }
                    return field;
                };
                const holderFor = (field) => {
                    return field.closest('.admin-label, .np-product-spec-card, .np-category-field, .np-nested-card, .np-config-panel, td, th, .np-upload-zone') || field.parentElement;
                };
                const addMessage = (field, message) => {
                    const holder = holderFor(field);
                    if (!holder || holder.querySelector(':scope > .np-field-error-message')) return;
                    const note = document.createElement('p');
                    note.className = 'np-field-error-message';
                    note.textContent = message || 'Please check this field and try again.';
                    holder.appendChild(note);
                };
                const applyErrors = () => {
                    let first = null;
                    Object.entries(errors).forEach(([key, messages]) => {
                        const field = findField(key);
                        const target = visibleTarget(field);
                        if (!target) return;

                        revealField(target);
                        target.classList.add('np-field-invalid');
                        target.setAttribute('aria-invalid', 'true');
                        if (!first) first = target;
                        addMessage(target, Array.isArray(messages) ? messages[0] : messages);
                    });

                    if (first) {
                        const section = first.closest('.np-card[id]');
                        if (section && history.replaceState) {
                            history.replaceState(null, '', '#' + section.id);
                        }
                        setTimeout(function () {
                            first.scrollIntoView({ behavior: 'smooth', block: 'center' });
                            if (typeof first.focus === 'function') first.focus({ preventScroll: true });
                        }, 120);
                    }
                };

                setTimeout(applyErrors, 180);
                setTimeout(applyErrors, 650);
            });
        </script>
    @endif
</form>

<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.np-product-form').forEach(function (form) {
        const editor = form.querySelector('[data-field-name="product_specification_text"] [contenteditable="true"]');
        const badge = form.querySelector('[data-publish-sku-badge]');
        const output = form.querySelector('[data-publish-sku-value]');

        if (!editor || !badge || !output) return;

        const syncPublishSku = function () {
            const lines = String(editor.innerText || '').split(/\r?\n/);
            let sku = '';

            for (const line of lines) {
                const match = line.match(/^\s*(?:SKU|Style No|Style Number)\s*:\s*(.*?)\s*$/i);
                if (match) {
                    sku = String(match[1] || '').trim();
                    break;
                }
            }

            output.textContent = sku;
            badge.style.display = sku ? '' : 'none';
        };

        editor.addEventListener('input', syncPublishSku);
        new MutationObserver(syncPublishSku).observe(editor, {
            childList: true,
            subtree: true,
            characterData: true,
        });

        syncPublishSku();
        window.setTimeout(syncPublishSku, 250);
    });
});
</script>

