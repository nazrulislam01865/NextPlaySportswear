<?php

namespace App\Rules;

use App\Services\Storefront\AddressGeography;
use App\Support\PhoneNumberPlan;
use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Arr;

final class CountryPhone implements ValidationRule, DataAwareRule
{
    private array $data = [];

    public function __construct(private readonly bool $quote = false, private readonly ?string $unchanged = null, private readonly bool $checkout = false) {}

    public function setData(array $data): static
    {
        $this->data = $data;
        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // Only profile/address edits may retain the exact value already owned in storage.
        if ($this->unchanged !== null && $value === $this->unchanged
            && (! isset($this->data['phone_country_code_id']) || $this->data['phone_country_code_id'] === 'keep')) return;
        $prefix = str_contains($attribute, '.') ? substr($attribute, 0, strrpos($attribute, '.') + 1) : '';
        $geography = $this->checkout ? app(AddressGeography::class) : null;
        $checkoutIso = $geography?->restrictedCheckoutIso();
        if ($this->quote || Arr::has($this->data, $prefix.'phone_country_code_id') || Arr::has($this->data, $prefix.'phone_national')) {
            $code = PhoneNumberPlan::selected(data_get($this->data, $prefix.'phone_country_code_id'));
            if (! $code || ($checkoutIso !== null && $code->iso_code !== $checkoutIso)) {
                $fail('Select an available country calling code.');
                return;
            }
            $national = $this->quote ? $value : data_get($this->data, $prefix.'phone_national');
            if (! PhoneNumberPlan::accepts($code, $national)) {
                $lengths = implode(' / ', PhoneNumberPlan::lengths($code->iso_code, $code->dial_code));
                $fail("For {$code->country_name}, enter {$lengths} digits after {$code->dial_code}.");
            }
        } elseif (! is_string($value) || ($checkoutIso !== null ? ! $geography->allowsCheckoutPhone($value) : ! PhoneNumberPlan::acceptsInternational($value))) {
            $fail('Select a country calling code and enter a national number with the correct number of digits.');
        }
    }
}
