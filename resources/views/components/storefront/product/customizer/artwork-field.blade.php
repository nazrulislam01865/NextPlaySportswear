@props(['field', 'ui'])
@php
    $type = $field['type'];
    $key = $field['key'];
    $id = 'np-artwork-field-'.$key;
@endphp
<div class="np-individual-field {{ ($field['width'] ?? 'full') === 'half' ? '' : 'np-individual-field--wide' }}">
    <label class="np-individual-label" for="{{ $id }}">{{ $field['label'] }} @if($field['required'] ?? false)<span class="np-field-required" aria-label="Required">*</span>@else<small>(Optional)</small>@endif</label>
    @if(in_array($type, ['image','file'], true))
        <label class="np-proto-upload-dropzone" @dragover.prevent @drop.prevent="selectSharedArtwork(@js($field),$event,true)">
            <x-storefront.product.customizer.upload-dropzone-content :ui="$ui" />
            <input type="file" id="{{ $id }}" name="shared_artwork_files[{{ $key }}][]" @if((int) $field['max_files'] > 1) multiple @endif accept="{{ implode(',', array_map(fn ($ext) => '.'.$ext, $field['accepted_types'])) }}" :disabled="!sharedArtworkVisible()" @change="selectSharedArtwork(@js($field),$event)">
        </label>
        <small class="np-shared-artwork-help">{{ strtoupper(implode(', ', $field['accepted_types'])) }} · {{ $field['max_file_size_mb'] }} MB / file · Up to {{ $field['max_files'] }} file(s)</small>
        <div class="np-shared-artwork-file-list" x-show="scopedArtworkFiles(@js($key)).length" x-cloak>
            <template x-for="file in scopedArtworkFiles(@js($key))" :key="file.key">
                <div class="np-shared-artwork-file">
                    <img class="np-personalization-preview-image" x-show="file.previewable && (file.previewUrl || file.url)" :src="file.previewable ? (file.previewUrl || file.url) : null" alt="Selected artwork">
                    <div><strong x-text="file.name"></strong><small x-text="file.sizeLabel"></small><a class="np-personalization-clear-file" x-show="file.url" :href="file.url || null" target="_blank" rel="noopener">View file</a></div>
                    <button type="button" class="np-personalization-clear-file" @click="removeSharedArtwork(@js($field),file,$event)">Remove</button>
                </div>
            </template>
        </div>
        <p class="np-shared-artwork-error" role="alert" x-show="sharedArtworkErrors[@js($key)]" x-text="sharedArtworkErrors[@js($key)]" x-cloak></p>
    @elseif($type === 'color')
        <div id="{{ $id }}" class="np-personalization-swatches" role="group" aria-label="{{ $field['label'] }}">
            @foreach($field['color_options'] ?? [] as $color)
                @if(preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($color['hex'] ?? '')))
                    @php $hex = strtoupper($color['hex']); $code = trim((string) ($color['code'] ?? '')); $colorName = $color['name'] ?? $hex; @endphp
                    <button type="button" class="np-personalization-swatch np-pantone-choice" style="--personalization-swatch:{{ $hex }}" :class="sharedArtworkValues[@js($key)] === @js($hex) ? 'is-selected' : ''" :aria-pressed="String(sharedArtworkValues[@js($key)] === @js($hex))" @click="sharedArtworkValues[@js($key)] = sharedArtworkValues[@js($key)] === @js($hex) ? '' : @js($hex); sync()" title="{{ $colorName }}{{ $code !== '' ? ' — Pantone '.$code : '' }}" aria-label="{{ $colorName }}{{ $code !== '' ? ' — Pantone '.$code : '' }}"><span class="np-pantone-code">{{ $code !== '' ? $code : $hex }}</span></button>
                @endif
            @endforeach
        </div>
    @elseif($type === 'textarea')
        <textarea class="np-individual-control" id="{{ $id }}" rows="4" maxlength="{{ $field['max_length'] }}" placeholder="{{ $field['placeholder'] ?? '' }}" :value="sharedArtworkValues[@js($key)] || ''" @input="sharedArtworkValues[@js($key)] = $event.target.value; sync()"></textarea>
    @else
        <input class="np-individual-control" id="{{ $id }}" type="text" @if($type === 'number') inputmode="numeric" @endif maxlength="{{ $field['max_length'] }}" placeholder="{{ $field['placeholder'] ?? '' }}" :value="sharedArtworkValues[@js($key)] || ''" @input="sharedArtworkValues[@js($key)] = $event.target.value; sync()">
    @endif
    @if(filled($field['help_text'] ?? null))<small class="np-shared-artwork-help">{{ $field['help_text'] }}</small>@endif
    @error('shared_artwork_values.'.$key)<p class="np-shared-artwork-error" role="alert">{{ $message }}</p>@enderror
    @error('shared_artwork_files.'.$key)<p class="np-shared-artwork-error" role="alert">{{ $message }}</p>@enderror
</div>
