<?php

namespace App\Services\Storefront;

use App\Models\CountryCallingCode;
use App\Models\CountryRegion;
use Illuminate\Support\Collection;

/** One country source shared by checkout, addresses, referrals and bulk quotes. */
class AddressGeography
{
    private ?Collection $countries = null;

    public function countries(): Collection
    {
        return $this->countries ??= CountryCallingCode::query()
            ->active()
            ->withExists(['regions as has_regions' => fn ($query) => $query->where('is_active', true)])
            ->ordered()
            ->get(['id', 'iso_code', 'country_name', 'dial_code', 'region_label']);
    }

    /**
     * Country the shopper's selected shopping region maps to, or null when the region
     * spans several countries (e.g. the Euro market) and every country stays selectable.
     */
    public function marketCountry(): ?CountryCallingCode
    {
        $region = strtoupper(trim((string) (\App\Support\MarketContext::markets()[\App\Support\MarketContext::current()]['region'] ?? '')));
        $iso = $region === 'UK' ? 'GB' : $region;

        return strlen($iso) === 2 ? $this->countries()->first(fn ($country) => strtoupper($country->iso_code) === $iso) : null;
    }

    /** Delivery countries offered at checkout: only the region's country when it maps to one. */
    public function checkoutCountries(): Collection
    {
        $country = $this->marketCountry();

        return $country ? collect([$country]) : $this->countries();
    }

    public function regions(string $iso): Collection
    {
        $country = CountryCallingCode::query()->active()->where('iso_code', strtoupper($iso))->first(['id']);
        if (! $country) {
            return collect();
        }

        return CountryRegion::query()->where('country_calling_code_id', $country->id)
            ->where('is_active', true)->orderBy('sort_order')->orderBy('name')
            ->get(['name', 'code']);
    }
}
