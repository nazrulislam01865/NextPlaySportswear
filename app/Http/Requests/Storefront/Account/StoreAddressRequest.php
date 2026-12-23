<?php

namespace App\Http\Requests\Storefront\Account;

use App\Rules\CountryPhone;
use App\Support\PhoneNumberPlan;
use App\Models\CustomerAddress;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAddressRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    private function storedPhone(): ?string
    {
        $address = $this->route('address');
        return $address instanceof CustomerAddress && $address->user_id === $this->user()?->id ? $address->phone : null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['phone' => PhoneNumberPlan::joinFields($this->all(), $this->storedPhone())]);
        // The dialog presents one name; legacy clients may still submit two parts.
        if (! is_string($this->input('recipient_name'))) {
            return;
        }

        $name = trim((string) preg_replace('/\s+/u', ' ', strip_tags($this->input('recipient_name'))));
        $address = $this->route('address');
        if ($address instanceof CustomerAddress && $address->user_id === $this->user()?->id && $address->formattedName() === $name) {
            $parts = [$address->first_name, $address->last_name];
        } else {
            $parts = explode(' ', $name, 2);
        }

        $this->merge(['first_name' => $parts[0], 'last_name' => $parts[1] ?? '', 'recipient_name' => $name]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'recipient_name' => ['sometimes', 'required', 'string', 'max:241'],
            'nickname' => ['required_with:recipient_name', 'nullable', 'string', 'max:80'],
            'premises_type' => ['required_with:recipient_name', 'nullable', Rule::in(['business', 'residential'])],
            'type' => ['required', Rule::in(['shipping', 'billing', 'both'])],
            'first_name' => ['required', 'string', 'min:2', 'max:120'],
            'last_name' => ['required', 'string', 'min:2', 'max:120'],
            'company_name' => ['nullable', 'string', 'max:160'],
            'address_line_1' => ['required', 'string', 'min:4', 'max:190'],
            'address_line_2' => ['nullable', 'string', 'max:190'],
            'city' => ['required', 'string', 'min:2', 'max:120'],
            'state' => ['nullable', 'string', 'max:120'],
            'country' => ['required', 'string', 'max:120', Rule::exists('country_calling_codes', 'country_name')->where('is_active', true)],
            'postal_code' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9\-\s]{3,30}$/'],
            'phone' => ['nullable', 'string', 'max:40', new CountryPhone(unchanged: $this->storedPhone())],
            'email' => ['nullable', 'email:rfc', 'max:255'],
            'delivery_instruction' => ['nullable', 'string', 'max:'.CustomerAddress::MAX_DELIVERY_NOTE_CHARACTERS],
            'is_default' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'postal_code.regex' => 'Enter a valid zip or postal code.',
        ];
    }
}
