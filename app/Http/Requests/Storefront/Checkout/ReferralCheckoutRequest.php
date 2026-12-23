<?php

namespace App\Http\Requests\Storefront\Checkout;

use App\Rules\CountryPhone;
use App\Support\PhoneNumberPlan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ReferralCheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isCustomer() === true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['phone' => PhoneNumberPlan::joinFields($this->all())]);
        $this->merge([
            'email' => strtolower(trim((string) $this->input('email'))),
            'first_name' => trim((string) $this->input('first_name')),
            'last_name' => trim((string) $this->input('last_name')),
            'address_line_1' => trim((string) $this->input('address_line_1')),
            'address_line_2' => trim((string) $this->input('address_line_2')),
            'city' => trim((string) $this->input('city')),
            'state' => trim((string) $this->input('state')),
            'postal_code' => trim((string) $this->input('postal_code')),
            'country' => trim((string) $this->input('country', 'United Kingdom')),
            'phone' => $this->input('phone'),
            'billing_same_as_shipping' => $this->boolean('billing_same_as_shipping'),
        ]);
    }

    public function rules(): array
    {
        
        
        $sameBilling = $this->boolean('billing_same_as_shipping');
        $accountEmail = strtolower(trim((string) $this->user()?->email));

        return [
            'email' => ['required', 'email:rfc', 'max:255', Rule::in([$accountEmail])],
            'first_name' => ['required', 'string', 'min:2', 'max:120'],
            'last_name' => ['required', 'string', 'min:2', 'max:120'],
            'address_line_1' => ['required', 'string', 'min:4', 'max:190'],
            'address_line_2' => ['nullable', 'string', 'max:190'],
            'city' => ['required', 'string', 'min:2', 'max:120'],
            'state' => ['nullable', 'string', 'max:120'],
            'postal_code' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9\-\s]{3,30}$/'],
            'country' => ['required', 'string', 'max:120', Rule::exists('country_calling_codes', 'country_name')->where('is_active', true)],
            'phone' => ['required', 'string', 'max:40', new CountryPhone()],
            'delivery_preference' => ['required', Rule::in(['standard', 'express'])],
            'payment_method' => ['required', 'string', 'max:160', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'billing_same_as_shipping' => ['nullable', 'boolean'],
            'billing_first_name' => [$sameBilling ? 'exclude' : 'required', 'string', 'min:2', 'max:120'],
            'billing_last_name' => [$sameBilling ? 'exclude' : 'required', 'string', 'min:2', 'max:120'],
            'billing_address_line_1' => [$sameBilling ? 'exclude' : 'required', 'string', 'min:4', 'max:190'],
            'billing_address_line_2' => [$sameBilling ? 'exclude' : 'nullable', 'string', 'max:190'],
            'billing_city' => [$sameBilling ? 'exclude' : 'required', 'string', 'min:2', 'max:120'],
            'billing_state' => [$sameBilling ? 'exclude' : 'nullable', 'string', 'max:120'],
            'billing_postal_code' => [$sameBilling ? 'exclude' : 'required', 'string', 'max:30', 'regex:/^[A-Za-z0-9\-\s]{3,30}$/'],
            'billing_country' => [$sameBilling ? 'exclude' : 'required', 'string', 'max:120', Rule::exists('country_calling_codes', 'country_name')->where('is_active', true)],
            'terms' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'email.in' => 'Use the email address of the new account that claimed this referral offer.',
            'phone.required' => 'Enter a phone number so we can complete your checkout details.',
            'postal_code.regex' => 'Enter a valid postcode or ZIP code.',
            'billing_postal_code.regex' => 'Enter a valid billing postcode or ZIP code.',
            'terms.accepted' => 'Please accept the Terms & Conditions before continuing to review.',
        ];
    }
}
