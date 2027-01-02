<?php

namespace App\Http\Requests\Storefront\Checkout;

use App\Rules\CountryPhone;
use App\Support\PhoneNumberPlan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CheckoutInformationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isCustomer() === true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['phone' => PhoneNumberPlan::joinFields($this->all())]);
        $choice = (string) $this->input('contact_choice', 'new');

        $this->merge([
            'contact_choice' => in_array($choice, ['saved', 'new'], true) ? $choice : 'new',
            'email' => strtolower(trim((string) $this->input('email'))),
            'phone' => $this->input('phone'),
            'first_name' => trim((string) $this->input('first_name')),
            'last_name' => trim((string) $this->input('last_name')),
            'order_note' => trim((string) $this->input('order_note')),
            'save_to_account' => $this->boolean('save_to_account'),
            'shipment_plan' => (string) $this->input('shipment_plan', 'separate'),
        ]);
    }

    public function rules(): array
    {
        $usingSaved = $this->input('contact_choice') === 'saved';

        return [
            'contact_choice' => ['required', Rule::in(['saved', 'new'])],
            'shipment_plan' => ['required', Rule::in(['separate', 'together'])],
            'email' => [$usingSaved ? 'nullable' : 'required', 'email:rfc,dns', 'max:255'],
            'phone' => [$usingSaved ? 'nullable' : 'required', 'string', 'max:40', new CountryPhone(checkout: true)],
            'first_name' => [$usingSaved ? 'nullable' : 'required', 'string', 'min:2', 'max:120'],
            'last_name' => [$usingSaved ? 'nullable' : 'required', 'string', 'min:2', 'max:120'],
            'order_note' => ['nullable', 'string', 'max:1200'],
            'save_to_account' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
        ];
    }
}
