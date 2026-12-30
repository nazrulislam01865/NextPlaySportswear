@props(['name'])
<svg {{ $attributes }} viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
    @switch($name)
        @case('ruler')
        @case('shirt')
            <path d="m8 3-6 4 3 5 3-2v11h8V10l3 2 3-5-6-4a4 4 0 0 1-8 0Z"/>
            @break
        @case('package')
        @case('bag')
            <path d="M5 7h14l2 14H3L5 7Z M8 8V5a4 4 0 0 1 8 0v3"/>
            @break
        @case('chat')
        @case('users')
            <circle cx="9" cy="7" r="3"/><path d="M2 21v-2a7 7 0 0 1 14 0v2M17 4a3 3 0 0 1 0 6M18 14a5 5 0 0 1 4 5v2"/>
            @break
        @case('truck')
            <path d="M2 5h13v13H2Z M15 10h4l3 4v4h-7"/><circle cx="6" cy="19" r="2"/><circle cx="18" cy="19" r="2"/>
            @break
        @default
            <path d="M5 3h10l4 4v14H5Z M14 3v5h5 M8 14l3 3 5-6"/>
    @endswitch
</svg>
