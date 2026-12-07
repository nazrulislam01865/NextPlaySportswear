@props(['options' => [], 'sample' => []])
@if(!empty($options) || ($sample['requested'] ?? false))
    <div class="mt-3 min-w-0 text-sm text-slate-600">
        <h5 class="font-bold text-brand-ink">Product options</h5>
        <dl class="mt-2 grid gap-2 sm:grid-cols-2">
            @foreach($options as $option)
                @php($values = collect($option['selected_values'] ?? [])->pluck('label')->filter()->merge([$option['input_value'] ?? null])->filter(fn ($value) => filled($value))->all())
                @if($values)
                    <div class="min-w-0 break-words"><dt class="font-bold">{{ $option['group_label'] ?? 'Option' }}</dt><dd class="whitespace-pre-wrap">{{ implode(', ', $values) }}</dd></div>
                @endif
            @endforeach
            @if($sample['requested'] ?? false)<div><dt class="font-bold">Sample</dt><dd>Requested</dd></div>@endif
        </dl>
    </div>
@endif
