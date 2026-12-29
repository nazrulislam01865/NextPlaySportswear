<?php

namespace App\Http\Controllers\Storefront\Concerns;

use App\Support\MarketContext;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

trait ChecksShoppingRegion
{
    private function assertMarket(Request $request): void
    {
        $displayed = $request->input('market_currency', $request->header('X-Storefront-Currency', 'USD'));
        if (! is_string($displayed) || $displayed !== MarketContext::current()) {
            throw ValidationException::withMessages(['market_currency' => 'Your shopping region changed. Refresh this page before continuing.']);
        }
    }
}
