@props(['ui'])
<div x-show="artworkMode === 'help'" x-cloak class="np-design-help" aria-labelledby="np-design-help-heading">
    <h4 id="np-design-help-heading">Tell Us About Your Design</h4>
    <p class="np-design-help__intro">Have an idea but don't have artwork ready? Our design team can help.</p>

    <label class="np-design-help__label" for="np-design-help-brief">Describe Your Design</label>
    <textarea id="np-design-help-brief" class="np-design-help__brief" maxlength="500" aria-required="true"
        x-model="artworkHelpNotes" @input="sync()"
        placeholder="Tell us about your preferred colours, team name, logo, style or any ideas you have in mind."></textarea>

    {{-- Existing cart items can have preferences saved with the former help form. --}}
    <div class="np-design-help__saved" x-show="config.edit_mode && (selectedArtworkColor() || selectedArtworkStyle())" x-cloak>
        <strong>Saved design preferences</strong>
        <p x-show="selectedArtworkColor()" x-text="selectedArtworkColor() ? 'Colour: ' + selectedArtworkColor().name + ' (' + selectedArtworkColor().code + ')' : ''"></p>
        <p x-show="selectedArtworkStyle()" x-text="selectedArtworkStyle() ? 'Style: ' + selectedArtworkStyle().name : ''"></p>
    </div>

    <label class="np-design-help__label" id="np-design-help-reference-label" for="np-design-help-references">Add Reference Files <span>(Optional)</span></label>
    <label class="np-proto-upload-dropzone np-design-help__drop"
        @dragover.prevent="$el.classList.add('is-dragging')" @dragleave="$el.classList.remove('is-dragging')"
        @drop.prevent="$el.classList.remove('is-dragging'); dropArtworkFiles($event, 'reference')">
        <x-storefront.product.customizer.upload-dropzone-content :ui="$ui" />
        <input x-ref="referenceInput" type="file" id="np-design-help-references" name="artwork_reference_files[]" multiple
            accept="image/png,image/jpeg,image/webp" aria-labelledby="np-design-help-reference-label"
            aria-describedby="np-design-help-file-rules np-design-help-file-hint" @change="handleArtworkFiles($event, 'reference')">
    </label>
    <p class="np-design-help__hint" id="np-design-help-file-rules">PNG, JPG, JPEG, WEBP · Up to 10 MB per file · Maximum {{ \App\Support\ArtworkFieldSettings::MAX_REFERENCE_FILES }} reference files</p>
    <p class="np-design-help__hint" id="np-design-help-file-hint">Upload logos, sketches, sample designs or inspiration images, if available.</p>

    <ul class="np-design-help__files" aria-label="Selected reference files" x-show="artworkFiles.some(file => file.purpose === 'reference')" x-cloak>
        <template x-for="file in artworkFiles.filter(file => file.purpose === 'reference')" :key="file.key">
            <li><span x-text="file.sizeLabel ? file.name + ' (' + file.sizeLabel + ')' : file.name"></span>
                <button type="button" :aria-label="'Remove ' + file.name" @click="removeArtworkFile(artworkFiles.findIndex(item => item.key === file.key))">Remove</button>
            </li>
        </template>
    </ul>
    <div class="np-design-help__next">
        @if(filled($ui['artwork_info_icon']))
            <x-storefront.product.ui-icon :src="$ui['artwork_info_icon']" name="info" />
        @else
            <span aria-hidden="true">✓</span>
        @endif
        <div><strong>{{ $ui['artwork_help_next_title'] }}</strong>
            @foreach(\App\Support\ProductStorefrontUi::lines($ui['artwork_help_next_lines']) as $line)<p>{{ $line }}</p>@endforeach
        </div>
    </div>
</div>
