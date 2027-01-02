<?php

namespace App\Services\Storefront;

use App\Models\CountryCallingCode;
use App\Models\CountryRegion;
use App\Support\MarketContext;
use App\Support\PhoneNumberPlan;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Support\Collection;

/** One country source shared by checkout, addresses, referrals and bulk quotes. */
class AddressGeography
{
    private ?Collection $countries = null;

    private ?Collection $countriesByIso = null;

    public function countries(): Collection
    {
        return $this->countries ??= CountryCallingCode::query()
            ->active()
            ->withExists(['regions as has_regions' => fn ($query) => $query->where('is_active', true)])
            ->ordered()
            ->get(['id', 'iso_code', 'country_name', 'dial_code', 'region_label']);
    }

    /** Country policy follows the chosen storefront region, not a currency symbol or the account profile. */
    private function regionIso(): string
    {
        $region = strtoupper(trim((string) (MarketContext::markets()[MarketContext::current()]['region'] ?? '')));

        return $region === 'UK' ? 'GB' : $region;
    }

    public function restrictedCheckoutIso(): ?string
    {
        $iso = $this->regionIso();

        return in_array($iso, ['GB', 'US'], true) ? $iso : null;
    }

    public function marketCountry(): ?CountryCallingCode
    {
        $this->countriesByIso ??= $this->countries()->keyBy(fn ($country) => strtoupper($country->iso_code));

        return $this->countriesByIso->get($this->regionIso());
    }

    public function checkoutCountries(bool $delivery = true): Collection
    {
        $country = $this->marketCountry();
        if ($this->restrictedCheckoutIso() !== null || ($delivery && $country)) {
            // Do not fall back to a foreign country if the UK/US master has been disabled.
            return collect($country ? [$country] : []);
        }

        return $this->countries();
    }

    public function checkoutCountryRule(bool $delivery = false): Exists
    {
        $rule = Rule::exists('country_calling_codes', 'country_name')->where('is_active', true);
        $iso = $this->restrictedCheckoutIso() ?? ($delivery ? $this->marketCountry()?->iso_code : null);

        return $iso === null ? $rule : $rule->where('iso_code', $iso);
    }

    public function allowsCheckoutCountry(mixed $name): bool
    {
        return $this->restrictedCheckoutIso() === null
            || (is_string($name) && $name !== '' && $this->marketCountry()?->country_name === $name);
    }

    /** Accepted legacy spellings on already-saved addresses, never additional picker options. */
    public function savedCountryNames(): array
    {
        $country = $this->marketCountry();
        if (! $country) {
            return [];
        }

        return array_unique(array_map('strtoupper', array_merge([$country->country_name, $country->iso_code], match ($country->iso_code) {
            'GB' => ['UK', 'Great Britain', 'United Kingdom'],
            'US' => ['USA', 'United States', 'United States of America'],
            default => [],
        })));
    }

    public function savedCountryName(?string $value): ?string
    {
        if ($this->restrictedCheckoutIso() === null) {
            return $value;
        }

        return in_array(strtoupper(trim($value ?? '')), $this->savedCountryNames(), true)
            ? $this->marketCountry()?->country_name : null;
    }

    public function allowsCheckoutPhone(mixed $value): bool
    {
        if ($this->restrictedCheckoutIso() === null) {
            return true;
        }
        $country = $this->marketCountry();

        return $country && is_string($value) && PhoneNumberPlan::acceptsInternational($value, $country);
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
