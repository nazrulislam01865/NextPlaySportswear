<?php

namespace App\Services\Wishlist;

use App\Models\Product;
use App\Models\ProductWishlist;
use App\Models\User;
use App\Services\Storefront\ProductCatalogService;
use App\Support\MarketContext;
use App\Support\PriceTableUnitPrice;

class WishlistHeaderService
{
    public function __construct(private readonly ProductCatalogService $catalog)
    {
    }

    /** Keep existing browser saves in USD while preventing snapshots from another market leaking. */
    public static function guestStorageKey(): string
    {
        $currency = MarketContext::current();

        return 'nextplay:guest-wishlist:v1'.($currency === 'USD' ? '' : ':'.$currency);
    }

    /**
     * Build the compact, read-only wishlist data used by the global header.
     *
     * @return array{
     *     items: array<int, array<string, mixed>>,
     *     total_items: int,
     *     remaining_items: int,
     *     is_empty: bool
     * }
     */
    public function summary(?User $customer, int $limit = 4): array
    {
        $limit = max(1, min($limit, 8));

        if (! $customer?->isCustomer()) {
            return $this->emptySummary();
        }

        $baseQuery = ProductWishlist::query()
            ->where('user_id', $customer->getKey())
            ->whereHas('product', fn ($query) => $query->published());

        $totalItems = (clone $baseQuery)->count();

        $items = $baseQuery
            ->with([
                'product' => fn ($query) => $query
                    ->published()->with($this->catalog->listingRelations()),
            ])
            ->latest()
            ->limit($limit)
            ->get()
            ->map(function (ProductWishlist $wishlist): ?array {
                $product = $wishlist->product;

                return $product instanceof Product ? $this->productItem($product) : null;
            })
            ->filter()
            ->values()
            ->all();

        return [
            'items' => $items,
            'total_items' => $totalItems,
            'remaining_items' => max(0, $totalItems - count($items)),
            'is_empty' => $totalItems === 0,
        ];
    }

    /** @return array<string, mixed> */
    public function productItem(Product $product, ?string $savedAt = null, ?string $removeEndpoint = null): array
    {
        $card = $this->catalog->applySaleCampaignPricing($this->catalog->fromListingModel($product));
        $price = max(0.0, (float) ($card['display_unit_price'] ?? 0));
        $original = max(0.0, (float) ($card['original_price'] ?? 0));
        // The listing mapper already projects the authored market price. A partial
        // book may advertise a genuine positive starting price, but never a blank 0.
        $available = ! ($card['market_unpriced'] ?? false)
            && ($price > 0 || $original > 0 || ! ($card['market_price_incomplete'] ?? false));
        if ($available && $price === 0.0 && $original === 0.0 && $product->market_default_currency === null
            && strtoupper((string) $product->currency) === MarketContext::current()) {
            // Legacy blank base_price=0 is not evidence of an authored free price.
            $available = PriceTableUnitPrice::startingPrice([
                'rows' => (array) ($product->price_table_rows ?? []),
                'highlight_column' => $product->price_table_highlight_column ?? 1,
            ]) !== null || $product->priceTiers->contains(fn ($tier) => is_numeric($tier->unit_price));
        }

        return [
            'id' => (int) $product->getKey(),
            'slug' => (string) $product->slug,
            'title' => (string) ($card['title'] ?? $product->name),
            'url' => (string) ($card['url'] ?? route('products.show', ['slug' => $product->slug])),
            'image' => (string) ($card['image'] ?? asset('images/product-placeholder.svg')),
            'alt' => (string) ($card['alt'] ?? $product->name),
            'category' => trim((string) ($product->subcategory?->name ?: ($card['category'] ?? ''))),
            'price' => $available ? $price : null,
            'original_price' => $available && $original > $price ? $original : null,
            'offer_label' => $available && $original > $price ? 'Sale' : null,
            'price_available' => $available,
            'currency' => (string) ($card['currency'] ?? MarketContext::current()),
            'saved_at' => $savedAt,
            'remove_endpoint' => $removeEndpoint,
        ];
    }

    /** @return array{items: array<int, array<string, mixed>>, total_items: int, remaining_items: int, is_empty: bool} */
    private function emptySummary(): array
    {
        return [
            'items' => [],
            'total_items' => 0,
            'remaining_items' => 0,
            'is_empty' => true,
        ];
    }
}
