@props(['code', 'name'])
@php
    $viewBox = match ($code) {
        'gb' => '0 0 60 30',
        'us' => '0 0 190 100',
        'ca', 'au' => '0 0 120 60',
        default => '0 0 30 20',
    };
    $star = static function (int $points, float $radius, float $innerRadius): string {
        $coordinates = [];
        for ($i = 0; $i < $points * 2; $i++) {
            $angle = -M_PI / 2 + $i * M_PI / $points;
            $r = $i % 2 === 0 ? $radius : $innerRadius;
            $coordinates[] = round(cos($angle) * $r, 3).','.round(sin($angle) * $r, 3);
        }

        return implode(' ', $coordinates);
    };
@endphp
<svg class="block h-4 w-6 shrink-0" viewBox="{{ $viewBox }}" role="img" aria-label="{{ $name }}" focusable="false" data-country-flag="{{ $code }}">
    <title>{{ $name }}</title>
    @switch($code)
        @case('gb')
            <x-storefront.union-jack />
            @break
        @case('us')
            <rect width="190" height="100" fill="#fff"/>
            @for($i = 0; $i < 13; $i += 2)
                <rect y="{{ $i * 100 / 13 }}" width="190" height="{{ 100 / 13 }}" fill="#B31942"/>
            @endfor
            <rect width="76" height="{{ 700/13 }}" fill="#0A3161"/>
            @php($starPoints = $star(5, 3.08, 1.176))
            @for($row = 0; $row < 9; $row++)
                @for($column = 0; $column < ($row % 2 === 0 ? 6 : 5); $column++)
                    <polygon points="{{ $starPoints }}" transform="translate({{ ($row % 2 === 0 ? 1 : 2) * 76 / 12 + $column * 76 / 6 }} {{ ($row+1) * 70 / 13 }})" fill="#fff"/>
                @endfor
            @endfor
            @break
        @case('ca')
            <rect width="120" height="60" fill="#fff"/>
            <path fill="#D80621" d="M0 0H30V60H0ZM90 0H120V60H90Z"/>
            <path fill="#D80621" d="M60 4 64.9 13.8 69.6 11 67.9 25.4 74.6 19 76.1 24.4 85 22.7 82.6 31.2 86 33 72.1 43.2 73.8 47.1 61.3 45.6 61.5 56H58.5L58.7 45.6 46.2 47.1 47.9 43.2 34 33 37.4 31.2 35 22.7 43.9 24.4 45.4 19 52.1 25.4 50.4 11 55.1 13.8Z"/>
            @break
        @case('au')
            <rect width="120" height="60" fill="#012169"/>
            <svg x="0" y="0" width="60" height="30" viewBox="0 0 60 30" overflow="hidden" aria-hidden="true"><x-storefront.union-jack /></svg>
            @foreach([[30,45,7,7.5],[90,10,7,4.3],[102,24,7,4.3],[80,27,7,4.3],[90,49,7,4.3],[95,33,5,2.5]] as [$x, $y, $points, $radius])
                <polygon points="{{ $star($points, $radius, $radius * ($points === 5 ? 0.382 : 0.445)) }}" transform="translate({{ $x }} {{ $y }})" fill="#fff"/>
            @endforeach
            @break
        @case('de')
            <rect width="30" height="20" fill="#FFCE00"/>
            <rect width="30" height="{{ 40/3 }}" fill="#DD0000"/>
            <rect width="30" height="{{ 20/3 }}" fill="#000"/>
            @break
        @case('fr')
            <rect width="30" height="20" fill="#fff"/>
            <rect width="10" height="20" fill="#002654"/>
            <rect x="20" width="10" height="20" fill="#ED2939"/>
            @break
    @endswitch
</svg>
