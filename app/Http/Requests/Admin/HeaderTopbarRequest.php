<?php

namespace App\Http\Requests\Admin;

use App\Rules\SafePublicUrl;
use App\Services\Storefront\HeaderTopbarService;
use App\Services\Storefront\HeaderChromeFields;
use Illuminate\Validation\Rule;
use Illuminate\Foundation\Http\FormRequest;

class HeaderTopbarRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user('admin')?->canAdmin('header_topbar.manage');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        if ($this->has('section')) {
            $section = $this->input('section');
            return ['section' => ['bail', 'required', 'string', Rule::in(array_keys(HeaderChromeFields::sections()))]]
                + (is_string($section) ? HeaderChromeFields::rules($section) : []);
        }

        // Keep accepting the previous release's full-form payload.
        $rules = [
            'announcement_text' => ['required', 'string', 'max:180'],
            'announcement_marquee_speed' => ['nullable', 'integer', 'between:'.HeaderTopbarService::MIN_MARQUEE_SPEED.','.HeaderTopbarService::MAX_MARQUEE_SPEED],
            'track_order_label' => ['required', 'string', 'max:50'],
            'whatsapp_label' => ['required', 'string', 'max:50'],
            'whatsapp_number' => ['nullable', 'string', 'max:60', 'regex:/^[0-9+().\s-]*$/'],
            'whatsapp_url' => ['nullable', 'string', 'max:500', new SafePublicUrl()],
            'follow_label' => ['required', 'string', 'max:50'],
            'background_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'text_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'links_gap_px' => ['nullable', 'integer', 'between:4,40'],
            'header_search_placeholder' => ['nullable', 'string', 'max:80'],
            'drawer_search_placeholder' => ['nullable', 'string', 'max:80'],
            'footer_description' => ['nullable', 'string', 'max:300'],
            'footer_copyright' => ['nullable', 'string', 'max:120'],
            'footer_legal_links' => ['nullable', 'array', 'max:'.HeaderTopbarService::LEGAL_LINK_SLOTS],
            'footer_legal_links.*.label' => ['nullable', 'string', 'max:40'],
            'footer_legal_links.*.url' => ['nullable', 'string', 'max:500', new SafePublicUrl()],
            'footer_legal_links.*.enabled' => ['nullable', 'boolean'],
        ];

        foreach (['title_shop', 'title_sports', 'title_support', 'title_company', 'track_quote_label', 'payment_link_label', 'artwork_guidelines_label'] as $field) {
            $rules['footer_'.$field] = ['nullable', 'string', 'max:40'];
        }
        foreach (array_keys(HeaderTopbarService::ACCOUNT_LINKS) as $key) {
            $rules[$key.'_label'] = ['nullable', 'string', 'max:40'];
            $rules[$key.'_enabled'] = ['nullable', 'boolean'];
        }
        foreach (['track_quote', 'payment_link', 'artwork_guidelines'] as $toggle) {
            $rules['footer_'.$toggle.'_enabled'] = ['nullable', 'boolean'];
        }

        foreach (['bar', 'announcement', 'announcement_marquee', 'track_order', 'whatsapp', 'instagram', 'facebook', 'tiktok', 'youtube'] as $item) {
            $rules[$item.'_enabled'] = ['required', 'boolean'];
        }

        foreach (['instagram', 'facebook', 'tiktok', 'youtube'] as $network) {
            $rules[$network.'_url'] = ['nullable', 'string', 'max:500', new SafePublicUrl()];
        }

        return $rules;
    }
}
