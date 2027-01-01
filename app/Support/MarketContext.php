<?php

namespace App\Support;

use App\Models\Product;
use App\Models\InvoiceCurrency;
use App\Models\ProductMarketPrice;
use App\Services\Storefront\ProductCatalogCacheService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Shopper-selected price book, never a conversion or a payment credential. */
final class MarketContext
{
    public const SESSION_KEY = 'storefront.market.currency';
    public const DEFAULT = 'GBP';
    private const PUBLIC_LIST = 'catalog.markets.v2.published';
    private const PUBLIC_REVISION = 'catalog.markets.v2.generation';

    private const MASTER_DATA = 'catalog.markets.v2.master';

    /** Vetted two-decimal ISO 4217 denominations only; checkout has a narrower, explicit provider policy. */
    public static function supportedCurrencyCodes(): array
    {
        return explode(' ', 'AED AFN ALL AMD ANG AOA ARS AUD AWG AZN BAM BBD BDT BGN BMD BND BOB BRL BSD BTN BWP BYN BZD CAD CDF CHF CNY COP CRC CUP CVE CZK DKK DOP DZD EGP ERN ETB EUR FJD FKP GBP GEL GHS GIP GMD GTQ GYD HKD HNL HTG HUF IDR ILS INR IRR JMD KES KGS KHR KYD KZT LAK LBP LKR LRD LSL MAD MDL MGA MKD MMK MNT MOP MRU MUR MVR MWK MXN MYR MZN NAD NGN NIO NOK NPR NZD PAB PEN PGK PHP PKR PLN QAR RON RSD RUB SAR SBD SCR SDG SEK SGD SHP SLE SOS SRD SSP STN SVC SYP SZL THB TJS TMT TOP TRY TTD TWD TZS UAH USD UYU UZS VES WST YER ZAR ZMW ZWG');
    }

    /** All configured master records with storefront metadata, including temporarily disabled markets. */
    public static function configuredMarkets(): array
    {
        $request=request();
        if ($request->attributes->has('nextplay.market_master')) return $request->attributes->get('nextplay.market_master');
        $share=DB::transactionLevel()===0;
        $revision=null;
        if ($share) {
            $snapshot=Cache::many([self::MASTER_DATA,self::PUBLIC_REVISION]);
            $revision=$snapshot[self::PUBLIC_REVISION];
            $cached=$snapshot[self::MASTER_DATA];
            if (is_array($cached) && ($cached['revision'] ?? false)===$revision && is_array($cached['markets'] ?? null)) {
                $request->attributes->set('nextplay.market_master',$cached['markets']);
                return $cached['markets'];
            }
        }
        $markets=[];
        $hasMaster=Schema::hasColumn('invoice_currencies','storefront_region');
        if ($hasMaster) {
            foreach (InvoiceCurrency::query()->whereNotNull('storefront_region')->orderBy('storefront_sort_order')->orderBy('code')->get([
                'code','storefront_enabled','storefront_default','storefront_region','storefront_label','storefront_flag','storefront_flag_path','storefront_symbol'
            ]) as $row) {
                if (!in_array($row->code,self::supportedCurrencyCodes(),true)) continue;
                $markets[$row->code]=['region'=>$row->storefront_region,'label'=>$row->storefront_label,'flag'=>$row->storefront_flag,
                    'flag_image'=>$row->storefront_flag_path ? Storage::disk('public')->url($row->storefront_flag_path) : null,
                    'symbol'=>$row->storefront_symbol,'currency'=>$row->code,'enabled'=>$row->storefront_enabled,'default'=>$row->storefront_default];
            }
        }
        // Bootstrap before migrations; no unconfigured currency receives public product prices.
        if (!$markets) $markets = self::bootstrapMarkets();
        if ($share && $hasMaster) Cache::forever(self::MASTER_DATA,['markets'=>$markets,'revision'=>$revision]);
        $request->attributes->set('nextplay.market_master',$markets);
        return $markets;
    }

    /**
     * Cache cleanup requires only configured currency codes, not presentation
     * metadata. This also works from earlier migrations before later columns,
     * such as storefront_flag_path, exist.
     *
     * @return list<string>
     */
    public static function configuredCurrencyCodes(): array
    {
        $markets = request()->attributes->get('nextplay.market_master');
        if (is_array($markets) && $markets !== []) {
            return array_keys($markets);
        }

        // A background writer may have no request-local market metadata.
        // Reuse a current committed master snapshot if one already exists;
        // never make a full metadata/storage lookup just to retire cache keys.
        if (DB::transactionLevel() === 0) {
            $snapshot = Cache::many([self::MASTER_DATA, self::PUBLIC_REVISION]);
            $cached = $snapshot[self::MASTER_DATA];
            if (is_array($cached)
                && ($cached['revision'] ?? false) === $snapshot[self::PUBLIC_REVISION]
                && is_array($cached['markets'] ?? null) && $cached['markets'] !== []) {
                return array_keys($cached['markets']);
            }
        }

        $codes = Schema::hasColumn('invoice_currencies', 'storefront_region')
            ? InvoiceCurrency::query()->whereNotNull('storefront_region')->pluck('code')->all()
            : [];
        $codes = array_values(array_intersect($codes, self::supportedCurrencyCodes()));

        return $codes ?: array_keys(self::bootstrapMarkets());
    }

    private static function bootstrapMarkets(): array
    {
        $markets = [];
        foreach (['GBP'=>['UK','United Kingdom','🇬🇧','£'],'USD'=>['US','United States','🇺🇸','$'],
            'EUR'=>['EU','Euro market','🇪🇺','€'],'AUD'=>['AU','Australia','🇦🇺','A$']] as $code=>[$region,$label,$flag,$symbol]) {
            $markets[$code]=['region'=>$region,'label'=>$label,'flag'=>$flag,'symbol'=>$symbol,'currency'=>$code,'enabled'=>true,'default'=>$code===self::DEFAULT];
        }

        return $markets;
    }

    public static function markets(): array
    {
        return array_filter(self::configuredMarkets(),static fn ($record)=>$record['enabled']);
    }

    public static function isKnown(string $currency): bool
    {
        return isset(self::configuredMarkets()[$currency]);
    }

    public static function defaultCurrency(): string
    {
        $markets=self::markets();
        foreach ($markets as $code=>$record) if ($record['default']) return $code;
        return isset($markets[self::DEFAULT]) ? self::DEFAULT : (array_key_first($markets) ?? self::DEFAULT);
    }

    public static function current(): string
    {
        $override=request()->attributes->get('nextplay.working_currency');
        if (is_string($override) && self::isKnown($override)) return $override;
        $value=request()->hasSession() ? request()->session()->get(self::SESSION_KEY) : null;
        return is_string($value) && isset(self::markets()[$value])
            && in_array($value,self::availableCurrencies(),true) ? $value : self::defaultCurrency();
    }

    /** Internal scope for operations on an already-denominated cart/order; never changes the shopper session. */
    public static function runWith(string $currency, callable $operation): mixed
    {
        if (!self::isKnown($currency)) throw new \InvalidArgumentException('Unsupported market currency.');
        $attributes = request()->attributes;
        $previous = $attributes->get('nextplay.working_currency');
        $attributes->set('nextplay.working_currency', $currency);
        try {
            return $operation();
        } finally {
            $previous === null ? $attributes->remove('nextplay.working_currency') : $attributes->set('nextplay.working_currency', $previous);
        }
    }

    /** Call from a CSRF-protected endpoint only, after the chosen cart switch policy is checked. */
    public static function select(string $currency): void
    {
        if (!in_array($currency, self::availableCurrencies(), true)) {
            throw ValidationException::withMessages(['currency' => 'This shopping region is not currently available.']);
        }
        request()->session()->put(self::SESSION_KEY, $currency);
    }

    public static function symbol(?string $currency = null): string
    {
        $currency ??= self::current();
        return self::configuredMarkets()[$currency]['symbol'] ?? $currency.' ';
    }

    public static function format(float|int|string $amount, ?string $currency = null): string
    {
        return self::symbol($currency).number_format((float) $amount, 2, '.', ',');
    }

    /** A generation marker makes late writes from concurrent readers harmless. */
    public static function invalidateAvailability(): void
    {
        self::clearRuntime();
        DB::afterRollBack(static fn () => self::clearRuntime());
        DB::afterCommit(static function () {
            self::clearRuntime();
            Cache::forever(self::PUBLIC_REVISION, (string)Str::uuid());
        });
    }

    private static function clearRuntime(): void
    {
        request()->attributes->remove('nextplay.available_markets');
        request()->attributes->remove('nextplay.market_master');
    }

    /** Public region names only; personal region selection, carts and private data are never cached here. */
    public static function availableCurrencies(): array
    {
        $request = request();
        if ($request->attributes->has('nextplay.available_markets')) {
            return $request->attributes->get('nextplay.available_markets');
        }
        $share = DB::transactionLevel() === 0;
        $revision = null;
        if ($share) {
            $cache = Cache::many([self::PUBLIC_LIST, self::PUBLIC_REVISION, ProductCatalogCacheService::PRODUCT_VERSION_KEY]);
            // A missing generation may have been evicted separately from the
            // public-list payload. Reinitialise it safely; never reuse a null
            // or old default revision for a new catalogue generation.
            $productVersion = $cache[ProductCatalogCacheService::PRODUCT_VERSION_KEY];
            if (! ProductCatalogCacheService::validVersion($productVersion)) {
                $productVersion = app(ProductCatalogCacheService::class)->productVersion();
            }
            $revision = [$cache[self::PUBLIC_REVISION], (int) $productVersion];
            $cached = $cache[self::PUBLIC_LIST];
            if (is_array($cached) && ($cached['revision'] ?? false) === $revision && is_array($cached['currencies'] ?? null)) {
                $request->attributes->set('nextplay.available_markets', $cached['currencies']);
                return $cached['currencies'];
            }
        }
        if (!Schema::hasColumn('products','market_default_currency')) return [self::defaultCurrency()];
        $now=now();
        $published=Product::query()->where('status','active')->where('is_active',true)->where(
            static fn ($q) => $q->whereNull('published_at')->orWhere('published_at','<=',$now)
        );
        $legacy = (clone $published)->whereNull('market_default_currency')->select('currency')->toBase();
        // A market stays selectable once any published product enables it, even if that product's
        // book is still incomplete; individual products render view-only until priced.
        $ready = ProductMarketPrice::query()->where('enabled', true)
            ->whereIn('product_id', (clone $published)->select('id'))->select('currency')->toBase();
        $codes = $legacy->union($ready)->pluck('currency')->all();
        $value = array_values(array_intersect(array_keys(self::markets()), array_merge([self::defaultCurrency()], $codes)));
        if ($share) {
            // Only committed records enter shared cache. Scheduled products appear without needing manual edits.
            $next = Product::query()->where('status','active')->where('is_active',true)->where('published_at','>',$now)->min('published_at');
            $payload = ['currencies'=>$value,'revision'=>$revision];
            if ($next) Cache::put(self::PUBLIC_LIST, $payload, Carbon::parse($next));
            else Cache::forever(self::PUBLIC_LIST, $payload);
        }
        $request->attributes->set('nextplay.available_markets', $value);
        return $value;
    }
}
