<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\Catalog\ProductMarketPricing;
use App\Support\MarketContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class ShoppingRegionController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $currency = $request->input('currency');
        if (! is_string($currency) || ! array_key_exists($currency, MarketContext::markets())) {
            return $this->unavailable();
        }

        try {
            MarketContext::select($currency);
        } catch (ValidationException) {
            // Availability may change after the shopper opened the selector.
            return $this->unavailable();
        }

        // Neither a user-supplied URL nor Referer is used as a redirect target.
        // Never return a browser to a stale payment review after switching carts.
        $page = $request->input('page');
        $slug = $request->input('slug');
        $validSlug = is_string($slug) && preg_match('/\A[a-zA-Z0-9_-]{1,220}\z/D', $slug);
        if ($validSlug && in_array($page, ['products.show', 'products.show.legacy'], true)) {
            if (ProductMarketPricing::forMarket(Product::query()->published(), $currency)->where('slug', $slug)->exists()) {
                return redirect()->route('products.show', ['slug' => $slug], 303);
            }
            return redirect()->route('products.index', [], 303)->with('toast', [
                'type' => 'info', 'title' => 'Shopping region changed',
                'message' => 'That product is not available here. These products are available in your selected region.',
            ]);
        }

        if ($validSlug && $page === 'categories.show') {
            return redirect()->route('categories.show', ['slug' => $slug], 303);
        }
        $target = match ($page) {
            'home', 'products.index', 'categories.index', 'sale.index', 'wishlist.index',
            'cart.index', 'quote.request', 'faq', 'contact', 'about', 'shipping',
            'sustainability', 'size-guide', 'artwork-guidelines', 'payment-information' => $page,
            default => is_string($page) && str_starts_with($page, 'checkout.') ? 'cart.index' : 'home',
        };
        $query = $request->input('q');
        $parameters = $target === 'products.index' && is_string($query) && mb_strlen($query) <= 200
            && trim($query) !== '' ? ['q' => trim($query)] : [];

        if ($target === 'categories.index' && $request->input('view') === 'directory') {
            $parameters = ['view'=>'directory'];
        }

        return redirect()->route($target, $parameters, 303);
    }

    private function unavailable(): RedirectResponse
    {
        return redirect()->route('home', [], 303)
            ->withErrors(['currency' => 'This shopping region is not currently available.'])
            ->with('toast', ['type' => 'warning', 'title' => 'Region unavailable',
                'message' => 'Your shopping region was not changed.']);
    }
}
