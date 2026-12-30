<x-admin.section-card title="Campaign cards" description="Edit the three cards in their homepage order. Select a category or use a custom destination.">
    @error('items')<p class="text-sm font-bold text-red-600">{{ $message }}</p>@enderror
    <input type="hidden" name="items_present" value="1">
    <div class="grid gap-4 lg:grid-cols-3">
        @foreach(\App\Support\HomepageSectionRegistry::PROMO_SLOTS as $index => $slot)
            @php($row = $viewSection['items'][$index] ?? [])
            <fieldset class="rounded-lg border border-slate-200 p-4 space-y-3">
                <legend class="px-1 font-bold">{{ $index + 1 }}. {{ ucfirst($slot) }}</legend>
                <input type="hidden" name="items[{{ $index }}][id]" value="{{ $slot }}">
                <label class="admin-label">Linked category
                    <select class="admin-input" name="items[{{ $index }}][category_id]">
                        <option value="">Automatic catalog match</option>
                        @php($activeId = (string) old("items.{$index}.category_id", $row['category_id'] ?? ''))
                        @if($activeId !== '' && !array_key_exists($activeId, $categoryOptions))
                            <option value="{{ $activeId }}" selected>Previously selected (not available)</option>
                        @endif
                        @foreach($categoryOptionRows as $option)
                            <option value="{{ $option['id'] }}" @selected((string) $option['id'] === $activeId)>{{ $option['path'] }}</option>
                        @endforeach
                    </select>
                    @error("items.{$index}.category_id")<span class="text-xs text-red-600">{{ $message }}</span>@enderror
                </label>
                @foreach(['title' => 'Heading', 'description' => 'Description', 'label' => 'Link label', 'url' => 'Destination override', 'image_url' => 'Image URL override', 'image_alt' => 'Image description'] as $field => $caption)
                    <label class="admin-label">{{ $caption }}
                        <input class="admin-input" name="items[{{ $index }}][{{ $field }}]" value="{{ old('items.'.$index.'.'.$field, $row[$field] ?? '') }}" maxlength="{{ ['url'=>2048,'image_url'=>2048,'label'=>160,'description'=>2000][$field] ?? 255 }}">
                        @error('items.'.$index.'.'.$field)<span class="text-xs text-red-600">{{ $message }}</span>@enderror
                    </label>
                @endforeach
            </fieldset>
        @endforeach
    </div>
</x-admin.section-card>
