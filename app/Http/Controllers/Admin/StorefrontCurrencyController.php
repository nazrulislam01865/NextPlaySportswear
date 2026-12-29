<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\InvoiceCurrency;
use App\Models\Product;
use App\Models\ProductMarketPrice;
use App\Services\Catalog\ProductMarketPricing;
use App\Services\Catalog\StoredPublicImage;
use App\Support\MarketContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class StorefrontCurrencyController extends Controller
{
    public function index(): View
    {
        abort_unless(auth('admin')->user()?->canAdmin('storefront_currencies.view'), 403);

        return view('admin.storefront-currencies.index', [
            'storefrontCurrencies' => InvoiceCurrency::query()->orderBy('storefront_sort_order')->orderBy('code')->get(),
            'canManage' => (bool) auth('admin')->user()?->canAdmin('storefront_currencies.manage'),
        ]);
    }

    public function create(): View
    {
        $this->authorizeMasterManage();

        return view('admin.storefront-currencies.form', [
            'currency' => new InvoiceCurrency(['storefront_enabled' => false, 'storefront_default' => false, 'storefront_sort_order' => 100]),
            'availableCodes' => array_values(array_diff(MarketContext::supportedCurrencyCodes(), InvoiceCurrency::query()->pluck('code')->all())),
        ]);
    }

    public function edit(InvoiceCurrency $invoiceCurrency): View
    {
        $this->authorizeMasterManage();

        return view('admin.storefront-currencies.form', ['currency' => $invoiceCurrency, 'availableCodes' => []]);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->saveStorefront($request);
    }

    public function update(Request $request, InvoiceCurrency $invoiceCurrency): RedirectResponse
    {
        return $this->saveStorefront($request, $invoiceCurrency);
    }

    /**
     * Permanently remove a storefront currency's master record, along with any blank price
     * books for it. This is only allowed for a currency with no saved prices or order history;
     * otherwise the admin is told to disable it,
     * which preserves prices, invoices and order history exactly as the page promises.
     */
    public function destroy(InvoiceCurrency $invoiceCurrency): RedirectResponse
    {
        $this->authorizeMasterManage();

        $redirect = redirect()->route('admin.storefront-currencies.index');

        try {
            $message = DB::transaction(function () use ($invoiceCurrency): string {
                $record = InvoiceCurrency::query()->whereKey($invoiceCurrency->code)->lockForUpdate()->first();
                abort_if($record === null, 404);
                $code = $record->code;

                if ($code === MarketContext::DEFAULT) {
                    throw ValidationException::withMessages(['currency' => $code.' is the native catalogue currency and cannot be deleted.']);
                }
                if ($record->storefront_default) {
                    throw ValidationException::withMessages(['currency' => 'Make a different enabled currency the default before deleting '.$code.'.']);
                }
                $books = Schema::hasTable('product_market_prices')
                    ? ProductMarketPrice::query()->where('currency', $code)->lockForUpdate()->get()
                    : collect();
                if ($books->contains(fn (ProductMarketPrice $book): bool => $book->hasPrices())) {
                    throw ValidationException::withMessages(['currency' => $code.' still has saved product prices. Disable it instead so they are kept.']);
                }
                if (Product::query()->where('currency', $code)->exists()
                    || (Schema::hasColumn('products', 'market_default_currency') && Product::query()->where('market_default_currency', $code)->exists())) {
                    throw ValidationException::withMessages(['currency' => $code.' is still the base or default currency of at least one product. Change those products first, or disable it instead.']);
                }
                if (Schema::hasTable('direct_invoices') && DB::table('direct_invoices')->where('currency', $code)->exists()) {
                    throw ValidationException::withMessages(['currency' => $code.' has been used on direct invoices and cannot be deleted. Disable it instead.']);
                }
                if (Schema::hasTable('orders') && DB::table('orders')->where('currency', $code)->exists()) {
                    throw ValidationException::withMessages(['currency' => $code.' has order history and cannot be deleted. Disable it instead.']);
                }

                // Only blank books reach this point; they hold nothing worth keeping.
                $books->each->delete();
                StoredPublicImage::retire($record->storefront_flag_path);
                $record->delete();
                MarketContext::invalidateAvailability();

                return $code.' deleted. No prices, invoices or orders were affected.';
            });
        } catch (ValidationException $e) {
            return $redirect->withErrors($e->errors());
        }

        return $redirect->with('status', $message);
    }

    private function authorizeMasterManage(): void
    {
        $admin = auth('admin')->user();
        abort_unless($admin?->canAdmin('storefront_currencies.view') && $admin?->canAdmin('storefront_currencies.manage'), 403);
    }

    private function saveStorefront(Request $request, ?InvoiceCurrency $currency = null): RedirectResponse
    {
        $this->authorizeMasterManage();
        if (! $currency) {
            // The ISO code is a free-text field; normalise before validating against supported codes.
            $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        }
        $rules = [
            'storefront_region' => ['required', 'string', 'regex:/\A[A-Z0-9]{2,12}\z/D'],
            'storefront_label' => ['required', 'string', 'max:100'],
            'storefront_flag' => ['nullable', 'string', 'max:12', 'regex:/\A(?:[\x{1F1E6}-\x{1F1FF}]{2}|\x{1F310})\z/u'],
            'storefront_flag_file' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:512', 'dimensions:max_width=512,max_height=512'],
            'storefront_flag_remove' => ['nullable', 'boolean'],
            'storefront_symbol' => ['required', 'string', 'max:12', 'regex:/\A[^<>\x00-\x1F\x7F]+\z/u'],
            'storefront_sort_order' => ['required', 'integer', 'min:0', 'max:9999'],
            'storefront_enabled' => ['required', 'boolean'],
            'storefront_default' => ['required', 'boolean'],
        ];
        if (! $currency) {
            $rules['code'] = ['required', 'string', Rule::in(MarketContext::supportedCurrencyCodes()), Rule::unique('invoice_currencies', 'code')];
            $rules['name'] = ['required', 'string', 'max:80'];
        } else {
            $rules['code'] = ['prohibited'];
            $rules['name'] = ['prohibited'];
        }
        $data = $request->validate($rules);
        if ((bool) $data['storefront_default'] && ! (bool) $data['storefront_enabled']) {
            throw ValidationException::withMessages(['storefront_default' => 'Enable this currency before making it the default.']);
        }

        DB::transaction(function () use ($data, $currency, $request): void {
            // Serialize changes to the small master table so two admins cannot produce two defaults.
            $rows = InvoiceCurrency::query()->orderBy('code')->lockForUpdate()->get();
            $existing = $currency ? $rows->firstWhere('code', $currency->code) : null;
            abort_if($currency && ! $existing, 404);
            $code = $existing?->code ?? $data['code'];
            if ($code === 'GBP' && ! (bool) $data['storefront_enabled']) {
                throw ValidationException::withMessages(['storefront_enabled' => 'GBP is the native catalogue currency and must remain enabled.']);
            }
            if (! $existing && $rows->contains('code', $code)) {
                throw ValidationException::withMessages(['code' => 'That currency is already registered. Edit the existing record instead.']);
            }
            if ($existing?->storefront_default && ! (bool) $data['storefront_default']) {
                throw ValidationException::withMessages(['storefront_default' => 'Make a different enabled currency the default first.']);
            }
            if ((bool) $data['storefront_default']) {
                if ($code !== 'GBP' && ! ProductMarketPricing::forMarket(Product::query()->published(), $code)->exists()) {
                    throw ValidationException::withMessages(['storefront_default' => 'Set up at least one published product with complete pricing in this currency before making it the default.']);
                }
                InvoiceCurrency::query()->where('code', '!=', $code)->where('storefront_default', true)->update(['storefront_default' => false]);
            }
            $record = $existing ?: (new InvoiceCurrency)->forceFill(['code' => $code, 'name' => $data['name'], 'is_active' => false, 'sort_order' => 100]);
            $record->fill(collect($data)->only([
                'storefront_region', 'storefront_label', 'storefront_flag', 'storefront_symbol', 'storefront_sort_order', 'storefront_enabled', 'storefront_default',
            ])->all());
            // Optional uploaded flag image replaces the emoji; the emoji stays as the fallback.
            if ($request->hasFile('storefront_flag_file')) {
                $record->storefront_flag_path = StoredPublicImage::replace($request->file('storefront_flag_file'), 'storefront/currency-flags', $record->storefront_flag_path);
            } elseif (! empty($data['storefront_flag_remove'])) {
                StoredPublicImage::retire($record->storefront_flag_path);
                $record->storefront_flag_path = null;
            }
            $record->save();
            MarketContext::invalidateAvailability();
        });

        return redirect()->route('admin.storefront-currencies.index')->with('status', 'Storefront currency saved. Product prices, issued invoices and payment settings are unchanged.');
    }
}
