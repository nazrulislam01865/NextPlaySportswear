<svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
    @switch($icon)
        @case('lock') <rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4M12 15v2"/> @break
        @case('print') <path d="M6 9V3h12v6M6 17H4a2 2 0 0 1-2-2v-4a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v4a2 2 0 0 1-2 2h-2M6 14h12v7H6zM18 12h1"/> @break
        @case('search') <circle cx="10.8" cy="10.8" r="6.8"/><path d="m16 16 5 5"/> @break
        @case('check') <path d="m5 12 4 4 10-10"/> @break
        @case('alert') <path d="M12 3 2 20h20L12 3Z M12 9v5M12 17h.01"/> @break
        @default <circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>
    @endswitch
</svg>
