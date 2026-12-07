@props(['fields', 'ui', 'itemLabel' => 'Item', 'dimensionLabel' => 'Size', 'widthGroup' => null, 'sections' => []])
@php
    $groups = count($sections) > 1 ? $sections : [['fields' => $fields, 'id' => null]];
@endphp
<div class="np-individual-cards">
    <template x-for="(row, rowIndex) in rosterRows" :key="row.personalizationKey">
        <article class="np-individual-card" :data-personalization-row="rowIndex">
            <div class="np-individual-card__heading">
                <strong x-text="@js($itemLabel) + ' #' + String(rowIndex + 1).padStart(2, '0')"></strong>
                @if($widthGroup)
                    <span class="np-individual-card__size" x-text="'Width: ' + (optionValue(@js($widthGroup), selections[@js($widthGroup['id'])])?.label || 'One Size') + ' · Item ' + row.itemIndex"></span>
                @else
                    <span class="np-individual-card__size" x-text="'Size: ' + ([row.size_group_label, row.size_label].filter(Boolean).join(' ') || 'One Size') + ' · Item ' + row.itemIndex"></span>
                @endif
            </div>
            <div class="np-individual-card__body">
                @foreach($groups as $group)
                    @php
                        $shared = $group['id'] === null ? 'rosterSameForAll' : 'rosterSectionShared['.\Illuminate\Support\Js::from((string) $group['id']).']';
                        $mainFields = collect($group['fields'])->filter(fn ($field) => (bool) ($field['required'] ?? false));
                        $additionalFields = collect($group['fields'])->reject(fn ($field) => (bool) ($field['required'] ?? false));
                    @endphp
                    <div class="np-individual-field-group">
                        @if(count($groups) > 1)<h4>{{ $group['title'] }}</h4>@endif
                        @if($mainFields->isNotEmpty())<div class="np-individual-grid">
                            @foreach($mainFields as $field)
                                <x-storefront.product.customizer.personalization-field :field="$field" :shared="$shared" :ui="$ui" />
                            @endforeach
                        </div>@endif
                        @if($additionalFields->isNotEmpty())
                            <details class="np-individual-additional">
                                <summary>Additional personalisation (optional)</summary>
                                <div class="np-individual-grid np-individual-grid--additional">
                                    @foreach($additionalFields as $field)
                                        <x-storefront.product.customizer.personalization-field :field="$field" :shared="$shared" :ui="$ui" />
                                    @endforeach
                                </div>
                            </details>
                        @endif
                    </div>
                @endforeach
            </div>
        </article>
    </template>
</div>
