@props(['product' => []])

@php
    $fabricLikeSummaryLabels = ['Fabric', 'Material', 'Materials', 'Metarial', 'Metarials', 'Meterial', 'Meterials'];
    $summaryRows = collect($product['summary_detail_information'] ?? []);
    $fullRows = collect($product['detail_information'] ?? []);
    $fabricSummaryLabel = collect($fabricLikeSummaryLabels)
        ->first(fn ($label) => filled($summaryRows->get($label)) || filled($fullRows->get($label))) ?: 'Fabric';
    $summaryLabels = ['SKU', 'Product Type', 'Gender', $fabricSummaryLabel, 'Fit', 'Size Range', 'MOQ', 'Lead Time'];
    $detailInformation = $summaryRows
        ->only($summaryLabels)
        ->filter(fn ($value, $label) => filled($label) && filled($value));

    if ($detailInformation->isEmpty()) {
        $detailInformation = $fullRows
            ->only($summaryLabels)
            ->filter(fn ($value, $label) => filled($label) && filled($value));
    }

    if ($detailInformation->isEmpty()) {
        $detailInformation = collect([
            'SKU' => $product['sku'] ?? null,
            'Product Type' => $product['product_type'] ?? null,
            'Gender' => $product['gender'] ?? null,
            'MOQ' => isset($product['minimum_quantity'])
                ? number_format((int) $product['minimum_quantity']).' '.((int) $product['minimum_quantity'] === 1 ? 'Piece' : 'Pieces')
                : null,
        ])->filter();
    }

    $tags = collect($product['tags'] ?? [])->filter()->values();
    $categories = collect([
        [
            'name' => $product['category'] ?? null,
            'slug' => $product['category_slug'] ?? null,
        ],
        [
            'name' => $product['subcategory'] ?? null,
            'slug' => $product['subcategory_slug'] ?? null,
        ],
    ])->filter(fn ($category) => filled($category['name'] ?? null))
        ->unique(fn ($category) => ($category['slug'] ?? null) ?: ($category['name'] ?? null))
        ->values();

    if ($categories->isEmpty()) {
        $fallbackCategory = collect($product['categories'] ?? [])
            ->filter(fn ($category) => filled($category['name'] ?? null))
            ->sortByDesc(fn ($category) => (bool) ($category['primary'] ?? false))
            ->first();

        $categories = $fallbackCategory ? collect([$fallbackCategory]) : collect();
    }
@endphp

<div class="np-detail-information mt-5">
    @if($detailInformation->isNotEmpty())
        <div class="overflow-hidden border-y border-slate-200">
            <table class="w-full table-fixed border-collapse text-left">
                <thead>
                    <tr class="border-b border-slate-200 text-[length:var(--np-type-fine)] font-black uppercase tracking-[.04em] text-slate-700 sm:text-xs">
                        <th class="w-[34%] px-0 py-2 pr-4 sm:w-[31%]">Detail</th>
                        <th class="px-0 py-2">Information</th>
                    </tr>
                </thead>
                <tbody class="text-[length:var(--nps-caption)] leading-5 text-slate-600 sm:text-sm">
                    @foreach($detailInformation as $label => $value)
                        <tr class="border-b border-slate-200 last:border-b-0">
                            <th class="break-words px-0 py-2 pr-4 text-left align-top font-medium text-slate-600">{{ $label }}</th>
                            <td class="break-words px-0 py-2 align-top font-medium text-slate-600">{{ $value }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <div class="np-product-meta mt-4 divide-y divide-dotted divide-slate-300 border-y border-dotted border-slate-300 text-slate-700">
        <div class="py-2">
            <span class="font-semibold text-slate-800">Category:</span>
            @if($categories->isNotEmpty())
                @foreach($categories as $category)
                    @if(! $loop->first)<span class="text-slate-400">,</span>@endif
                    @if(filled($category['slug'] ?? null))
                        <a href="{{ route('categories.show', $category['slug']) }}" class="font-medium text-blue-800 hover:text-brand-red hover:underline">
                            {{ $category['name'] }}
                        </a>
                    @else
                        <span class="font-medium text-blue-800">{{ $category['name'] }}</span>
                    @endif
                @endforeach
            @else
                <span>Custom Sportswear</span>
            @endif
        </div>

        @if($tags->isNotEmpty())
            <div class="py-2">
                <span class="font-semibold text-slate-800">Tags:</span>
                <span class="text-blue-800">
                    @foreach($tags as $tag)
                        <a href="{{ route('products.index', ['tag' => $tag]) }}" class="font-medium text-blue-800 hover:text-brand-red hover:underline">{{ $tag }}</a>@if(! $loop->last)<span class="text-slate-400">,</span>@endif
                    @endforeach
                </span>
            </div>
        @endif

    </div>
</div>
