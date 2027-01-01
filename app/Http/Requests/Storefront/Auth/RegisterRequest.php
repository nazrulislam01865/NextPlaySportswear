<?php

namespace App\Http\Requests\Storefront\Auth;

use App\Services\Referrals\ReferralOfferService;
use App\Support\MarketContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegisterRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $referralRegistration = app(ReferralOfferService::class)->sessionOffer() !== null;
        $firstName = trim((string) $this->input('first_name'));
        $lastName = trim((string) $this->input('last_name'));
        $name = trim((string) $this->input('name'));

        if ($referralRegistration && ($firstName !== '' || $lastName !== '')) {
            $name = trim($firstName.' '.$lastName);
        }

        $merge = [
            'name' => $name,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => strtolower(trim((string) $this->input('email'))),
        ];

        // The approved referral prototype has one password field. Confirmation
        // remains part of normal registration, while referral registration uses
        // the same strong server-side password validation without adding a field
        // that is not present in the approved design.
        if ($referralRegistration) {
            $merge['password_confirmation'] = (string) $this->input('password');
        }

        $this->merge($merge);
    }

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $referralRegistration = app(ReferralOfferService::class)->sessionOffer() !== null;
        return [
            'market_currency' => ['sometimes', 'string', Rule::in([MarketContext::current()])],
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'first_name' => [Rule::requiredIf($referralRegistration), 'nullable', 'string', 'min:2', 'max:60'],
            'last_name' => [Rule::requiredIf($referralRegistration), 'nullable', 'string', 'min:2', 'max:60'],
            // Verification proves ownership/deliverability, so registration
            // avoids network-dependent DNS validation on the request path.
            'email' => ['required', 'email:rfc', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'regex:/^(?=.*[A-Za-z])(?=.*[0-9])(?=.*[^A-Za-z0-9]).+$/'],
            'website' => ['nullable', 'max:0'],
            'terms' => ['accepted'],
            'redirect' => ['nullable', 'string', 'max:2048'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'password.regex' => 'Password must include at least one letter, one number, and one special character.',
            'password.min' => 'Password must contain at least 8 characters.',
            'terms.accepted' => 'Please accept the Terms & Conditions and Privacy Policy before creating an account.',
            'website.max' => 'The registration request could not be accepted.',
        ];
    }
}
