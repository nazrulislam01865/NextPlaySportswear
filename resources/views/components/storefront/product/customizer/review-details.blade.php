{{-- Read-only summaries of the parent customizer. Never reconstruct a URL from a retained file's storage path. --}}
@if($showRosterStep)
<section class="np-review-group" data-review-group="personalisation"
    x-data="{
        get personalRows() {
            if (!this.rosterEnabled) return [];
            const fields = (this.config.roster?.fields || []).filter(f => f.enabled !== false);
            return this.rosterRows.map((row, index) => ({
                row, index,
                entries: fields.flatMap(field => {
                    const value = String(row.values?.[field.key] ?? '').trim();
                    if (!value) return [];
                    const swatch = field.type === 'color' ? (field.color_options || []).find(c => String(c.hex || c).toUpperCase() === value.toUpperCase()) : null;
                    const group = (this.config.roster?.sections || []).length > 1 ? this.config.roster.sections.find(s => (s.fields || []).some(f => f.key === field.key)) : null;
                    return [{ key: field.key, label: [group?.title, field.label].filter(Boolean).join(' · '), value: swatch?.name ? [swatch.name, swatch.code || value].join(' · ') : value }];
                })
            })).filter(entry => entry.entries.length);
        }
    }">
    <div class="np-review-group-head">
        <h3>Individual Personalisation</h3>
        <button type="button" class="np-review-edit" @click="openCustomizerStep({{ $rosterStep }})" aria-label="Edit individual personalisation">Edit</button>
    </div>
    <p class="np-review-small" x-show="!personalRows.length" x-cloak>Not added</p>
    <template x-for="entry in personalRows" :key="entry.row.personalizationKey || entry.index">
        <div class="np-review-personal-row">
            <strong x-text="[@js($personalizationItemLabel) + ' #' + (entry.index + 1), entry.row.size_group_label, entry.row.size_label].filter(Boolean).join(' · ')"></strong>
            <template x-for="field in entry.entries" :key="field.key">
                <div class="np-review-small"><span x-text="field.label"></span>: <span x-text="field.value"></span></div>
            </template>
        </div>
    </template>
</section>
@endif

<section class="np-review-group" data-review-group="artwork"
    x-data="{
        get reviewFiles() {
            return this.currentArtworkFiles().filter(file => this.artworkMode === 'help' ? file.purpose === 'reference' : file.purpose !== 'reference');
        },
        get reviewFields() {
            if (!this.sharedArtworkVisible()) return [];
            return (this.config.artwork_template?.fields || []).flatMap(field => {
                if (['image', 'file'].includes(field.type)) return [];
                const value = String(this.sharedArtworkValues[field.key] ?? '').trim();
                if (!value) return [];
                const swatch = field.type === 'color' ? (field.color_options || []).find(c => String(c.hex || c).toUpperCase() === value.toUpperCase()) : null;
                return [{ key: field.key, label: field.label, value: swatch?.name ? [swatch.name, swatch.code || value].join(' · ') : value }];
            });
        },
        fileFieldLabel(file) {
            return (this.config.artwork_template?.fields || []).find(field => field.key === file.artwork_field_key)?.label || '';
        },
        get reviewDesign() { return this.artworkMode === 'existing' ? this.chosenDesign : null; },
        get reviewImage() {
            if (this.reviewDesign?.url) return this.reviewDesign.url;
            const file = this.reviewFiles.find(f => this.artworkCanPreview(f) && this.artworkCanOpen(f));
            return file ? this.artworkFileUrl(file) : '';
        },
        get hasArtworkSelection() {
            return !!(this.reviewDesign || this.reviewFiles.length || this.reviewFields.length ||
                (this.artworkMode === 'help' && (this.artworkHelpNotes.trim() || this.selectedArtworkStyle() || this.selectedArtworkColor())));
        }
    }">
    <div class="np-review-group-head">
        <h3>Design &amp; Artwork</h3>
        <button type="button" class="np-review-edit" @click="openCustomizerStep({{ $artworkStep }})" aria-label="Edit design and artwork">Edit</button>
    </div>
    <div class="np-review-inline-detail">
        <template x-if="reviewImage">
            <div class="np-review-design-thumb"><img :src="reviewImage" alt="Selected artwork preview"></div>
        </template>
        <div class="np-review-design-info">
            <strong x-text="artworkMode === 'existing' ? @js($ui['artwork_existing_tab_title']) : (artworkMode === 'help' ? @js($ui['artwork_help_tab_title']) : @js($ui['artwork_upload_tab_title']))"></strong>
            <div class="np-review-small" x-show="reviewDesign" x-text="reviewDesign?.name"></div>
            <template x-for="file in reviewFiles" :key="file.key || file.name">
                <div class="np-review-small" x-text="[fileFieldLabel(file), file.name].filter(Boolean).join(': ')"></div>
            </template>
            <template x-for="field in reviewFields" :key="field.key">
                <div class="np-review-small"><span x-text="field.label"></span>: <span x-text="field.value"></span></div>
            </template>
            <template x-if="artworkMode === 'help'">
                <div>
                    <div class="np-review-small" x-show="artworkHelpNotes.trim()" x-text="artworkHelpNotes"></div>
                    <div class="np-review-small" x-show="selectedArtworkStyle()" x-text="selectedArtworkStyle() ? 'Design style: ' + selectedArtworkStyle().name : ''"></div>
                    <div class="np-review-small" x-show="selectedArtworkColor()" x-text="selectedArtworkColor() ? 'Color preference: ' + [selectedArtworkColor().name, selectedArtworkColor().code].filter(Boolean).join(' · ') : ''"></div>
                </div>
            </template>
            <p class="np-review-artwork-status" x-text="hasArtworkSelection ? (artworkMode === 'help' ? 'Design assistance selected' : 'Selected for artwork review') : (artworkMode === 'existing' ? 'No design selected' : (artworkMode === 'help' ? 'No design brief added' : 'No artwork selected'))"></p>
        </div>
    </div>
    <div class="np-review-approval" x-show="hasArtworkSelection" x-cloak>
        <span class="np-review-check" aria-hidden="true">✓</span>
        <span>Production will only begin once you approve the final artwork.</span>
    </div>
</section>

<section class="np-review-group" data-review-group="shipping"
    x-data="{
        get reviewMethod() { return (this.config.shipping_methods || []).find(method => String(method.id) === String(this.shippingMethod)) || null; },
        get reviewLeadTime() {
            const speed = this.currentProductionSpeed();
            return (speed?.minimum_days || speed?.maximum_days) && (this.reviewMethod?.minimum_days || this.reviewMethod?.maximum_days)
                ? this.totalDeliveryDaysLabel(this.reviewMethod) : 'To be confirmed';
        }
    }">
    <div class="np-review-group-head">
        <h3>Production &amp; Shipping</h3>
        <button type="button" class="np-review-edit" @click="openCustomizerStep({{ $productionStep }})" aria-label="Edit production and shipping">Edit</button>
    </div>
    <div class="np-review-fields">
        <div class="np-review-field"><span>Production time</span><strong x-text="productionDaysOnlyLabel()"></strong></div>
        <div class="np-review-field"><span>Shipping method</span><strong x-text="reviewMethod?.label || 'To be confirmed'"></strong></div>
        <div class="np-review-field"><span>Transit time</span><strong x-text="reviewMethod ? shippingDaysOnlyLabel(reviewMethod) : 'To be confirmed'"></strong></div>
        <div class="np-review-field"><span>Estimated total lead time</span><strong x-text="reviewLeadTime"></strong></div>
    </div>
    <p class="np-review-bottom-note">Estimated lead time starts after artwork approval and any required order confirmation. Times may vary.</p>
</section>
