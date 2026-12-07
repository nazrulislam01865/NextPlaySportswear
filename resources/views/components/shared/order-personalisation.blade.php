@props(['rows' => [], 'fields' => [], 'files' => [], 'enabled' => false, 'order' => null, 'item' => null])
@php
    $rows = collect($rows)->values();
    $fields = collect($fields)->filter(fn ($field) => is_array($field) && filled($field['key'] ?? null))->keyBy('key');
    // Include historical keys even when the template or its field definitions have changed.
    foreach ($rows as $row) {
        foreach (array_keys((array) ($row['values'] ?? [])) as $key) {
            if (!$fields->has($key)) $fields->put($key, ['key' => $key, 'label' => \Illuminate\Support\Str::headline($key)]);
        }
    }
    $fileLookup = collect(array_values($files))->mapWithKeys(fn ($file, $index) => is_array($file) && isset($file['row'], $file['key']) ? [$file['row'].':'.$file['key'] => ['index' => $index, 'name' => $file['original_name'] ?? 'File']] : []);
@endphp
@if($enabled || $rows->isNotEmpty() || $fields->isNotEmpty())
    <section class="mt-4 min-w-0 rounded-xl border border-slate-200 p-3">
        <h5 class="font-black text-brand-ink">Individual Item Personalisation <span class="text-xs text-slate-500">(Roster Details)</span></h5>
        @if($rows->isNotEmpty())
            <div class="mt-3 grid gap-3">
                @foreach($rows as $row)
                    @php($rowIndex = $loop->index)
                    <div class="min-w-0 rounded-lg border border-slate-200 bg-white p-3">
                        <div class="flex flex-wrap justify-between gap-2 text-sm font-bold text-brand-ink">
                            <span>Item #{{ $loop->iteration }}</span>
                            @if(filled($row['size_group_label'] ?? null) || filled($row['size_label'] ?? $row['size_code'] ?? null))
                                <span>{{ implode(' · ', array_filter([$row['size_group_label'] ?? '', $row['size_label'] ?? $row['size_code'] ?? ''])) }}</span>
                            @endif
                        </div>
                        <dl class="mt-2 grid gap-2 text-sm sm:grid-cols-2">
                            @foreach($fields as $key => $field)
                                @php
                                    $value = $row['values'][$key] ?? null;
                                    $upload = $fileLookup->get($rowIndex.':'.$key) ?? $fileLookup->get('-1:'.$key);
                                @endphp
                                @if($upload || filled($value))
                                    <div class="min-w-0 break-words">
                                        <dt class="font-bold">{{ $field['label'] ?? $key }}</dt>
                                        <dd class="whitespace-pre-wrap">@if($upload && $order && $item)<a class="text-brand-blue underline" href="{{ route('account.orders.configuration-file', [$order, $item, 'personalisation', $upload['index']]) }}">{{ $upload['name'] }}</a>@elseif($upload){{ $upload['name'] }}@else{{ $value }}@endif</dd>
                                    </div>
                                @endif
                            @endforeach
                        </dl>
                        @if(!collect($row['values'] ?? [])->contains(fn ($value) => filled($value)) && !$fileLookup->keys()->contains(fn ($key) => str_starts_with($key, $rowIndex.':') || str_starts_with($key, '-1:')))
                            <p class="mt-2 text-xs text-slate-500">No individual details entered.</p>
                        @endif
                    </div>
                @endforeach
            </div>
        @else
            <p class="mt-2 text-sm text-slate-500">{{ $enabled ? 'No individual details were captured.' : 'No individual personalisation.' }}</p>
        @endif
    </section>
@endif
