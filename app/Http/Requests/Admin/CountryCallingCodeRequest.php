<?php

namespace App\Http\Requests\Admin;

use App\Support\PhoneNumberPlan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CountryCallingCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $iso = strtoupper(trim((string) $this->input('iso_code', '')));
        $dial = trim((string) $this->input('dial_code', ''));
        $this->merge([
            'country_name' => trim((string) $this->input('country_name', '')),
            'iso_code' => $iso,
            'dial_code' => $dial !== '' ? $dial : (PhoneNumberPlan::metadata($iso)['dial'] ?? ''),
            'is_active' => $this->boolean('is_active'),
            'sort_order' => $this->input('sort_order') ?: 0,
            'region_label' => trim((string) $this->input('region_label', 'State / Province')),
        ]);
    }

    public function rules(): array
    {
        $countryCallingCode = $this->route('countryCallingCode');
        $id = is_object($countryCallingCode) ? $countryCallingCode->getKey() : null;

        return [
            'country_name' => ['required', 'string', 'max:120'],
            'region_label' => ['required', 'string', 'max:30'],
            'iso_code' => ['required', 'string', 'size:2', 'regex:/^[A-Z]{2}$/', Rule::unique('country_calling_codes', 'iso_code')->ignore($id)],
            'dial_code' => ['required', 'string', 'max:12', 'regex:/^\+[0-9]{1,10}$/', function ($attribute, $value, $fail) {
                if (! PhoneNumberPlan::lengths((string) $this->input('iso_code'), (string) $value)) {
                    $fail('Select a supported ISO country and use its international calling code.');
                }
            }],
            'is_active' => ['required', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999999'],
        ];
    }

    public function messages(): array
    {
        return [
            'iso_code.regex' => 'Use a two-letter country code, for example US, GB, or BD.',
            'dial_code.regex' => 'Use an international calling code beginning with +, for example +1 or +880.',
        ];
    }
}
