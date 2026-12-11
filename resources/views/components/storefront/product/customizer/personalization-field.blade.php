@props(['field', 'ui', 'shared' => 'rosterSameForAll'])
@php $type = $field['type'] ?? 'text'; @endphp
<div class="np-individual-field {{ ($field['width'] ?? (in_array($type, ['image','file','textarea'], true) ? 'full' : 'half')) === 'full' ? 'np-individual-field--wide' : '' }}">
    <label class="np-individual-label" :for="`np-personal-${rowIndex}-{{ $field['key'] }}`">{{ $field['label'] }} @if($field['required'] ?? false)<span class="np-field-required" aria-label="Required">*</span>@else<small>(Optional)</small>@endif</label>
    @if($type === 'color')
        <div class="np-personalization-swatches" role="group" aria-label="{{ $field['label'] }}">
            @foreach(($field['color_options'] ?? []) as $option)
                @php $hex = is_array($option) ? ($option['hex'] ?? '') : $option; $colorName = is_array($option) ? ($option['name'] ?? $hex) : $hex; $code = is_array($option) ? trim((string) ($option['code'] ?? '')) : ''; @endphp
                @if(preg_match('/^#[0-9a-fA-F]{6}$/', (string) $hex))
                    <button type="button" class="np-personalization-swatch np-pantone-choice" style="--personalization-swatch:{{ strtoupper($hex) }}" :class="row.values[@js($field['key'])] === @js(strtoupper($hex)) ? 'is-selected' : ''" :aria-pressed="String(row.values[@js($field['key'])] === @js(strtoupper($hex)))" :disabled="{{ $shared }}" @click="row.values[@js($field['key'])] = row.values[@js($field['key'])] === @js(strtoupper($hex)) ? '' : @js(strtoupper($hex)); sync()" title="{{ $colorName }}{{ $code !== '' ? ' — Pantone '.$code : '' }}" aria-label="{{ $colorName }}{{ $code !== '' ? ' — Pantone '.$code : '' }}"><span class="np-pantone-code">{{ $code !== '' ? $code : strtoupper($hex) }}</span></button>
                @endif
            @endforeach
            @if(empty($field['color_options']))<small>No colors available</small>@endif
        </div>
    @elseif(in_array($type, ['image','file'], true))
        <div class="np-personalization-upload-input">
            <label class="np-proto-upload-dropzone" @dragover.prevent @drop.prevent="dropPersonalizationUpload(rowIndex, @js($field), $event)">
                <x-storefront.product.customizer.upload-dropzone-content :ui="$ui" />
                <input type="file" :id="`np-personal-${rowIndex}-{{ $field['key'] }}`" :name="`personalization_files[${rowIndex}][{{ $field['key'] }}]`" :disabled="!rosterEnabled || ({{ $shared }})" accept="{{ $type === 'image' ? '.png,.jpg,.jpeg,.webp' : '.pdf,.doc,.docx,.txt,.csv,.png,.jpg,.jpeg,.webp' }}" @change="setPersonalizationUpload(rowIndex, @js($field), $event)">
            </label>
            <small x-show="row.values[@js($field['key'])]" x-text="row.values[@js($field['key'])]"></small>
            <a class="np-personalization-clear-file" x-show="row.values[@js($field['key'])] && personalizationPreview(rowIndex, @js($field['key'])) && !personalizationPreview(rowIndex, @js($field['key'])).startsWith('blob:')" :href="personalizationPreview(rowIndex, @js($field['key']))" target="_blank" rel="noopener">Open saved file</a>
            @if($type === 'image')<img x-show="personalizationPreview(rowIndex, @js($field['key']))" :src="personalizationPreview(rowIndex, @js($field['key']))" alt="Selected image" class="np-personalization-preview-image">@endif
            <button type="button" class="np-personalization-clear-file" x-show="row.values[@js($field['key'])] && !({{ $shared }})" @click="clearPersonalizationUpload(rowIndex, @js($field), $event)">Clear file</button>
            @if($field['additional'] ?? false)<small>Only if different from shared artwork</small>@endif
        </div>
    @elseif($type === 'textarea')
        <textarea class="np-individual-control" :id="`np-personal-${rowIndex}-{{ $field['key'] }}`" rows="2" maxlength="{{ max(1, (int) ($field['max_length'] ?? 250)) }}" :value="row.values[@js($field['key'])] || ''" :disabled="{{ $shared }}" @input="row.values[@js($field['key'])] = $event.target.value; sync()" placeholder="{{ $field['placeholder'] ?? $field['label'] }}"></textarea>
    @else
        <input class="np-individual-control" :id="`np-personal-${rowIndex}-{{ $field['key'] }}`" type="text" @if($type === 'number') inputmode="numeric" @endif maxlength="{{ max(1, (int) ($field['max_length'] ?? 60)) }}" :value="row.values[@js($field['key'])] || ''" :disabled="{{ $shared }}" @input="row.values[@js($field['key'])] = $event.target.value; sync()" placeholder="{{ $field['placeholder'] ?? $field['label'] }}">
    @endif
</div>
