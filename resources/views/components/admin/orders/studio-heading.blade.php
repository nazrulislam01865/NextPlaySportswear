@props(['title','icon'=>null,'subtitle'=>null])
<header class="np-os-card-head">
    <div class="np-os-heading-copy">
        <h2>@if($icon)<x-admin.dashboard-icon :name="$icon" :size="18" />@endif {{ $title }}</h2>
        @if($subtitle)<p>{{ $subtitle }}</p>@endif
    </div>
    @isset($actions)<div class="np-os-actions">{{ $actions }}</div>@endisset
</header>
