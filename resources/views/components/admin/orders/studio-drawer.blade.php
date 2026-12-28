@props(['id','title','subtitle'=>null,'formId'=>null,'submit'=>null,'autoOpen'=>false])
<dialog id="{{ $id }}" class="np-os-drawer" aria-labelledby="{{ $id }}-heading" data-studio-drawer @if($autoOpen) data-studio-auto-open @endif>
    <div class="np-os-drawer-panel">
        <header class="np-os-drawer-head"><div><h2 id="{{ $id }}-heading">{{ $title }}</h2>@if($subtitle)<p>{{ $subtitle }}</p>@endif</div><button type="button" class="np-os-icon-button" data-studio-close aria-label="Close {{ $title }}">×</button></header>
        <div class="np-os-drawer-body">{{ $slot }}</div>
        <footer class="np-os-drawer-footer"><button class="btn btn-white" type="button" data-studio-close>Cancel</button>@if($formId && $submit)<button class="btn btn-red" type="submit" form="{{ $formId }}">{{ $submit }}</button>@endif</footer>
    </div>
</dialog>
