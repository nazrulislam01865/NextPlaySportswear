@props(['item', 'order'])

@php
    $customization = (array) $item->customization;
    $fulfillment = (array) ($customization['fulfillment'] ?? []);
    $selectedSizes = collect($item->selectedSizes());
    $rosterRows = collect($item->rosterRows());
    $rosterFields = collect($item->rosterFields());
    $personalizationFiles = collect((array) ($customization['personalization_files'] ?? []))->values()->mapWithKeys(fn ($file, $index) => [($file['row'] ?? '').':'.($file['key'] ?? '') => ['index' => $index, 'name' => $file['original_name'] ?? 'File']]);
    $hasRosterSizes = $rosterRows->contains(fn (array $row): bool => filled($row['size_label'] ?? null) || filled($row['size_group_label'] ?? null));
    $artworkFiles = collect($item->artworkFiles());
    $artworkHelp = (array) data_get($customization, 'configuration.artwork_help', []);
    $rosterEnabled = (bool) data_get($customization, 'configuration.roster_enabled', false);
@endphp

<article class="np-os-item">
    <div class="np-os-product-summary">
        <img class="np-os-thumb" src="{{ \App\Support\PublicMedia::url(null,$item->image_url,'/images/product-placeholder.svg') }}" alt="{{ $item->product_name }}" loading="lazy">
        <div class="np-os-product-info">
            <strong class="np-os-product-name">{{ $item->product_name }}</strong>
            <div class="np-os-code">{{ $item->sku ?: 'Custom product' }}</div>
            <div class="np-os-item-meta">
                @if(!empty($customization['design_option']))<span>{{ $customization['design_option'] }}</span>@endif
                @if(is_array($fulfillment['production'] ?? null))<span>{{ data_get($fulfillment,'production.label','Standard production') }}</span>@endif
                @if(is_array($fulfillment['shipping'] ?? null))<span>{{ data_get($fulfillment,'shipping.label','Selected shipping') }}</span>@endif
                @if(data_get($customization,'item_type'))<span>{{ str(data_get($customization,'item_type'))->headline() }}</span>@endif
            </div>
        </div>
        <div class="np-os-product-amount">
            <strong>{{ $order->currency }} {{ number_format((float)$item->line_total,2) }}</strong>
            <span>{{ $item->quantity }} × {{ $order->currency }} {{ number_format((float)$item->unit_price,2) }}</span>
        </div>
    </div>
    <div class="np-os-line"></div>
    <details class="np-os-specifications" open>
        <summary><h3>Product specifications</h3><span class="np-os-toggle"><span data-expanded>Hide details</span><span data-collapsed>Show details</span> <span aria-hidden="true">⌄</span></span></summary>
        @php
            $specifications = collect($item->selectedOptions())->map(function ($option) {
                return ['label'=>$option['group_label']??'Option','value'=>collect($option['selected_values']??[])->pluck('label')->push($option['input_value']??null)->filter(fn($value)=>filled($value))->implode(', ')];
            })->filter(fn($spec)=>filled($spec['value']));
            if($specifications->isEmpty()){
                $specifications=collect((array) data_get($customization,'specifications',[]))->filter(fn($spec)=>is_array($spec)&&filled($spec['value']??null));
            }
        @endphp
        @if($specifications->isNotEmpty() || data_get($customization,'sample.requested'))
            <dl class="np-os-spec-grid">
                @foreach($specifications as $spec)<div><dt>{{ $spec['label'] ?? 'Specification' }}</dt><dd>{{ $spec['value'] ?? '' }}</dd></div>@endforeach
                @if(data_get($customization,'sample.requested'))<div><dt>Sample</dt><dd>Requested</dd></div>@endif
            </dl>
        @else<p class="np-os-muted">No saved product specifications.</p>@endif
        @if(filled($customization['notes']??null))<div class="np-os-soft np-os-customer-notes"><div class="np-os-muted">Customer notes</div><p class="whitespace-pre-wrap break-words">{{ $customization['notes'] }}</p></div>@endif
    </details>
    <div class="np-os-cols2 np-os-section-gap">
        <section class="np-os-soft">
            <div class="np-os-subhead"><h3>Selected sizes</h3><span>{{ $selectedSizes->sum('quantity') ?: $item->quantity }} pcs</span></div>
            @forelse($selectedSizes as $size)
                <div class="np-os-size-row"><span class="np-os-size-chip">{{ $size['size_code'] ?? $size['size_label'] ?? 'Size' }}</span><div><strong>{{ $size['size_label'] ?? 'Size' }}</strong><small>{{ $size['group_label'] ?? '' }}</small></div><b>× {{ $size['quantity'] ?? 0 }}</b></div>
            @empty
                <p class="np-os-muted">{{ $customization['size_summary'] ?? 'No size selection was captured for this item.' }}</p>
            @endforelse
        </section>
        <section class="np-os-soft"><div class="np-os-subhead"><h3>Personalisation</h3></div>
            @if($rosterEnabled || $rosterRows->isNotEmpty())
                <p class="np-os-muted">{{ $rosterRows->count() }} roster row(s) saved.</p>
            @else<p class="np-os-muted">No individual personalisation.</p>@endif
        </section>
    </div>
    @if($rosterEnabled || $rosterRows->isNotEmpty())
        <div class="np-os-section-gap">
    @if($rosterEnabled || $rosterRows->isNotEmpty())
        <section class="np-os-roster">
            <div class="flex flex-col justify-between gap-2 sm:flex-row sm:items-center">
                <div>
                    <h5 class="font-black text-brand-ink">Roster Details</h5>
                    <p class="text-xs text-slate-500">Per-item roster fields captured at checkout. Size is shown only when the product uses size quantities.</p>
                </div>
                <span class="w-fit rounded-full bg-brand-dark px-3 py-1.5 text-xs font-black text-white">{{ $rosterRows->count() }} roster row(s)</span>
            </div>

            @if($rosterRows->isNotEmpty())
                <div class="mt-3 overflow-x-auto rounded-lg border border-slate-200">
                    <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                        <thead class="bg-slate-50 text-xs font-black uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="px-4 py-3">#</th>
                                @if($hasRosterSizes)<th class="px-4 py-3">Size</th>@endif
                                @foreach($rosterFields as $field)
                                    <th class="px-4 py-3">{{ data_get($field, 'label', 'Field') }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 bg-white">
                            @foreach($rosterRows as $row)
                                <tr>
                                    @php($personalizationRowIndex = $loop->index)
                                    <td class="px-4 py-3 font-black text-slate-500">{{ $loop->iteration }}</td>
                                    @if($hasRosterSizes)
                                        <td class="whitespace-nowrap px-4 py-3">
                                            <b>{{ data_get($row, 'size_label') ?: data_get($row, 'size_code') ?: '—' }}</b>
                                            @if(data_get($row, 'size_group_label'))<span class="block text-xs text-slate-500">{{ data_get($row, 'size_group_label') }}</span>@endif
                                        </td>
                                    @endif
                                    @foreach($rosterFields as $field)
                                        @php($value = $row['values'][$field['key']] ?? null)
                                        @php($personalizationUpload = $personalizationFiles->get($personalizationRowIndex.':'.data_get($field, 'key')) ?? $personalizationFiles->get('-1:'.data_get($field, 'key')))
                                        <td class="px-4 py-3 font-semibold text-slate-700 whitespace-pre-wrap break-words">
                                            @if($personalizationUpload)
                                                <a class="text-brand-blue underline" href="{{ route('admin.orders.personalization.show', ['order' => $order, 'orderItem' => $item, 'fileIndex' => $personalizationUpload['index']]) }}">{{ $personalizationUpload['name'] }}</a>
                                            @elseif(data_get($field, 'type') === 'color' && preg_match('/^#[0-9a-fA-F]{6}$/', (string) $value))
                                                <span class="inline-flex items-center gap-2"><span class="h-4 w-4 border border-slate-300" style="background-color: {{ $value }}"></span>{{ $value }}</span>
                                            @else
                                                {{ filled($value) ? $value : '—' }}
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="mt-4 rounded-xl bg-amber-50 p-3 text-sm text-amber-800">Roster was enabled, but no roster rows were captured for this item.</p>
            @endif
        </section>
    @elseif($rosterFields->isNotEmpty())
        <section class="np-os-roster">
            <h5 class="font-black text-brand-ink">Individual Item Personalisation</h5>
            <p class="mt-2 text-sm text-slate-500">No individual personalisation.</p>
        </section>
    @endif

        </div>
    @endif
    <section class="np-os-section-gap">
        <div class="np-os-subhead"><h3>Artwork instructions</h3><span>{{ $artworkFiles->count() }} {{ \Illuminate\Support\Str::plural('file',$artworkFiles->count()) }}</span></div>
        <div class="np-os-subhead np-os-art-instruction"><strong>{{ ($artworkHelp['mode']??null)==='existing' ? 'Use existing design' : (($artworkHelp['mode']??null)==='help' ? 'Artwork design assistance requested' : ($customization['artwork_status']??($artworkFiles->isNotEmpty()?'Artwork provided':'No artwork uploaded'))) }}</strong><a href="#order-artwork-proofs">Review artwork</a></div>
        @if(($artworkHelp['mode']??null)==='help')
            <div class="np-os-soft">
                @if(filled($artworkHelp['notes']??null))<p>{{ $artworkHelp['notes'] }}</p>@endif
                @if(filled(data_get($artworkHelp,'pantone.code')))<p>Pantone: {{ data_get($artworkHelp,'pantone.code') }} — {{ data_get($artworkHelp,'pantone.name') }}</p>@endif
                @if(filled(data_get($artworkHelp,'style.name')))<p>Style: {{ data_get($artworkHelp,'style.name') }}</p>@endif
            </div>
        @endif
        <x-shared.artwork-field-values :fields="data_get($customization,'configuration.shared_artwork.fields',[])" />
        <x-admin.orders.artwork-files :item="$item" :order="$order" />
    </section>
</article>
