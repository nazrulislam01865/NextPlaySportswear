@props(['customization' => [], 'files' => [], 'order' => null, 'item' => null])
@php($help = (array) data_get($customization, 'configuration.artwork_help', []))
@php($fields = (array) data_get($customization, 'configuration.shared_artwork.fields', []))
@if($files || $fields || !empty($customization['artwork_status']) || !empty($help['mode']))
    <section class="mt-4 min-w-0 rounded-xl border border-slate-200 p-3 text-sm text-slate-600">
        <h5 class="font-black text-brand-ink">{{ \App\Support\ArtworkFieldSettings::SECTION_TITLE }}</h5>
        @if(!empty($customization['artwork_status']))<p class="mt-2">{{ $customization['artwork_status'] }}</p>@endif
        @if(($help['mode'] ?? null) === 'existing')<p class="mt-2 font-bold">Use Existing Design</p>@endif
        @if(($help['mode'] ?? null) === 'help')
            <p class="mt-2 font-bold">Artwork design assistance requested</p>
            @if(filled($help['notes'] ?? null))<p class="whitespace-pre-wrap break-words">{{ $help['notes'] }}</p>@endif
            @if(filled(data_get($help, 'pantone.code')))<p>Pantone: {{ data_get($help, 'pantone.code') }} — {{ data_get($help, 'pantone.name') }}</p>@endif
            @if(filled(data_get($help, 'style.name')))<p>Style: {{ data_get($help, 'style.name') }}</p>@endif
        @endif
        <x-shared.artwork-field-values :fields="$fields" />
        @if($files)
            <ul class="mt-3 grid gap-2">
                @foreach($files as $index => $file)
                    <li class="min-w-0 break-words rounded-lg border border-slate-200 p-2">
                        <span class="font-bold">{{ $file['artwork_field_label'] ?? (!empty($file['gallery_design_id']) ? 'Existing design' : (($file['purpose'] ?? '') === 'reference' ? 'Reference image' : 'Artwork')) }}:</span>
                        @if($order && $item)
                            <a class="text-brand-blue underline" href="{{ route('account.orders.configuration-file', [$order, $item, 'artwork', $index]) }}">{{ $file['original_name'] ?? 'Artwork file' }}</a>
                        @else
                            {{ $file['original_name'] ?? 'Artwork file' }}
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
@endif
