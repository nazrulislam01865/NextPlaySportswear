@props(['template', 'ui'])
@php($rows = \App\Support\ArtworkFieldSettings::layoutRows($template['fields']))
<fieldset class="np-individual-fieldset np-shared-artwork-fields" :disabled="!sharedArtworkVisible()">
    <div class="np-artwork-group-grid">
        @foreach($rows as $row)
            @php($hasHeading = collect($row)->contains(fn ($cell) => filled($cell['heading'])))
            <div class="np-individual-grid np-artwork-layout-row {{ $hasHeading ? 'np-artwork-layout-row--heading' : '' }}">
                @foreach($row as $cell)
                    <div class="np-artwork-layout-cell {{ ($cell['field']['width'] ?? 'full') !== 'half' ? 'np-individual-field--wide' : '' }}">
                        @if($hasHeading)<h4 class="np-artwork-layout-heading {{ filled($cell['heading']) ? '' : 'np-artwork-layout-heading--empty' }}">{{ $cell['heading'] }}</h4>@endif
                        <x-storefront.product.customizer.artwork-field :field="$cell['field']" :ui="$ui" />
                    </div>
                @endforeach
            </div>
        @endforeach
    </div>
    <small class="np-shared-artwork-help">Up to {{ \App\Support\ArtworkFieldSettings::MAX_FILES }} artwork files per product configuration, including any selected existing design.</small>
</fieldset>
