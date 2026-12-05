@props(['covers', 'count'])
<div {{ $attributes->class('np-design-group-cover') }} :class="'has-'+({{ $covers }} || []).length">
    <template x-for="cover in ({{ $covers }} || [])" :key="cover.id">
        <x-shared.loading-image src="cover.thumbnail_url || cover.url" alt="cover.alt_text || cover.name" />
    </template>
    <span x-show="!({{ $covers }} || []).length" class="np-design-empty"><x-admin.dashboard-icon name="grid" size="24" /> No images</span>
    <span class="np-design-cover-more" x-show="({{ $count }} || 0)>({{ $covers }} || []).length" x-text="'+'+(({{ $count }} || 0)-({{ $covers }} || []).length)"></span>
</div>
