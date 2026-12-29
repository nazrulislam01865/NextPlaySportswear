@props(['group'])

<div class="explorer-directory-group">
    @if (filled($group['title'] ?? null))
        <h3 class="nps-type-h5">
            @if (filled($group['url'] ?? null))
                <a href="{{ $group['url'] }}">{{ $group['title'] }}</a>
            @else
                <span>{{ $group['title'] }}</span>
            @endif
        </h3>
    @endif

    <ul class="explorer-directory-entries">
        @foreach ($group['entries'] as $entry)
            <li>
                <a href="{{ $entry['url'] }}">
                    <span>
                        <strong class="nps-type-h6">{{ $entry['title'] }}</strong>
                        <small class="nps-type-caption">{{ number_format($entry['product_count']) }} {{ Str::plural('product', $entry['product_count']) }}</small>
                    </span>
                    <span aria-hidden="true">›</span>
                </a>
            </li>
        @endforeach
    </ul>
</div>
