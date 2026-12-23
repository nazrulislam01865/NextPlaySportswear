<?php

namespace App\Http\Requests\Storefront;

use App\Support\ArtworkFieldSettings;
use Illuminate\Foundation\Http\FormRequest;

class AddCartItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'product_slug' => ['required', 'string', 'max:180'],
            'quantity' => ['required', 'integer', 'min:1', 'max:999'],
            // The storefront submits the complete human-readable option summary here.
            // CartService safely condenses the stored/display value to 80 characters, but
            // validation must accept the full summary first or valid configurations with
            // several selected options are rejected before they reach the cart service.
            'design_option' => ['nullable', 'string', 'max:1000'],
            'delivery_preference' => ['nullable', 'string', 'max:80'],
            'size_summary' => ['nullable', 'string', 'max:600'],
            'artwork_status' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'configuration_json' => ['nullable', 'json', 'max:1000000'],
            'personalization_files' => ['nullable', 'array', 'max:250'],
            'personalization_files.*' => ['array'],
            'personalization_files.*.*' => ['file', 'max:10240'],
            'personalization_shared_files' => ['nullable', 'array', 'max:20'],
            'personalization_shared_files.*' => ['file', 'max:10240'],
            'shared_artwork_files' => ['nullable', 'array', 'max:20'],
            'shared_artwork_files.*' => ['array', 'max:12'],
            'shared_artwork_files.*.*' => ['file', 'max:25600'],
            'artwork_files' => ['nullable', 'array', 'max:12'],
            'artwork_files.*' => ['file', 'mimes:pdf,svg,png,jpg,jpeg,webp', 'max:25600'],
            'artwork_reference_files' => ['nullable', 'array', 'max:'.ArtworkFieldSettings::MAX_REFERENCE_FILES],
            'artwork_reference_files.*' => ['file', 'mimes:png,jpg,jpeg,webp', 'max:10240'],
            // Kept for backward compatibility with older cached product forms.
            'artwork_file' => ['nullable', 'file', 'mimes:pdf,svg,png,jpg,jpeg,webp', 'max:25600'],
        ];
    }
}
