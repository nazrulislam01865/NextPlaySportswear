<?php

namespace App\Http\Requests\Admin;

use App\Rules\SafePublicUrl;
use App\Services\Storefront\StorefrontFooterService;
use App\Support\CountryCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StorefrontFooterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user('admin')?->canAdmin('header_topbar.manage');
    }

    protected function prepareForValidation(): void
    {
        if ($this->input('block') === 'bottom' && is_array($codes = $this->input('stripe_countries'))) {
            $this->merge(['stripe_countries' => array_values(array_filter(array_map(
                static fn ($code) => is_string($code) ? strtoupper(trim($code)) : $code,
                $codes,
            ), static fn ($code) => $code !== '' && $code !== null))]);
        }
    }

    public function rules(): array
    {
        $rules = ['block' => ['required', Rule::in(StorefrontFooterService::BLOCKS)]];
        $flag = ['required', 'boolean'];
        $url = ['nullable', 'string', 'max:500', new SafePublicUrl];
        $text = ['nullable', 'string', 'max:120'];

        return $rules + match ($this->input('block')) {
            'brand' => ['visible' => $flag, 'logo' => $flag, 'social' => $flag, 'wordmark' => $text, 'description' => ['nullable', 'string', 'max:300']],
            'columns' => [
                'items' => ['nullable', 'array', 'max:24'], 'items.*' => ['array:title,source,enabled,links'],
                'items.*.title' => $text, 'items.*.source' => ['nullable', Rule::in(array_keys(StorefrontFooterService::SOURCES))],
                'items.*.enabled' => $flag, 'items.*.links' => ['nullable', 'array', 'max:50'],
                'items.*.links.*' => ['array:label,url'], 'items.*.links.*.label' => ['nullable', 'required_with:items.*.links.*.url', 'string', 'max:120'],
                'items.*.links.*.url' => [...$url, 'required_with:items.*.links.*.label'],
                'support' => ['required', 'array:'.implode(',', array_keys(StorefrontFooterService::SUPPORT_ACTIONS)), 'required_array_keys:'.implode(',', array_keys(StorefrontFooterService::SUPPORT_ACTIONS))],
                'support.*' => ['array:label,enabled'], 'support.*.enabled' => $flag, 'support.*.label' => ['required', 'string', 'max:80'],
            ],
            'bottom' => [
                'copyright_visible' => $flag, 'owner' => $text, 'copyright' => $text, 'payments' => $flag,
                'legal' => ['nullable', 'array', 'max:50'], 'legal.*' => ['array:label,url,enabled'],
                'legal.*.label' => ['nullable', 'required_with:legal.*.url', 'string', 'max:120'],
                'legal.*.url' => [...$url, 'required_with:legal.*.label'], 'legal.*.enabled' => $flag,
                'stripe_countries' => ['nullable', 'array', 'max:250'],
                'stripe_countries.*' => ['nullable', 'distinct:strict', Rule::in(array_column(CountryCatalog::all(), 'code'))],
                'stripe_more_label' => ['nullable', 'required_with:stripe_more_url', 'string', 'max:80'],
                'stripe_more_url' => [...$url, 'required_with:stripe_more_label'],
            ],
            default => [],
        };
    }
}
