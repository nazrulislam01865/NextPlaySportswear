<?php

namespace App\Http\Requests\Admin;

use App\Services\Storefront\FooterSocialLinksService;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class StorefrontBrandingRequest extends FormRequest
{
    // The admin notifications poll can change the previous URL. Keep invalid
    // branding submissions on the actual form so inline errors remain visible.
    protected $redirectRoute = 'admin.storefront-branding.edit';

    public function authorize(): bool
    {
        return (bool) $this->user('admin')?->canAdmin('storefront_branding.manage');
    }

    /** @return array<string, array<int, string|Closure>> */
    public function rules(): array
    {
        $rules = [
            'logo' => [
                'nullable',
                'file',
                'mimes:jpg,jpeg,png,webp,avif',
                'mimetypes:image/jpeg,image/png,image/webp,image/avif',
                'max:5120',
            ],
            'remove_logo' => ['nullable', 'boolean'],
            'footer_logo' => [
                'nullable',
                'file',
                'mimes:jpg,jpeg,png,webp,avif',
                'mimetypes:image/jpeg,image/png,image/webp,image/avif',
                'max:5120',
            ],
            'remove_footer_logo' => ['nullable', 'boolean'],
            'favicon' => [
                'nullable',
                'file',
                'mimes:ico,png,jpg,jpeg,webp,avif',
                'mimetypes:image/x-icon,image/vnd.microsoft.icon,image/png,image/jpeg,image/webp,image/avif',
                'max:2048',
            ],
            'remove_favicon' => ['nullable', 'boolean'],
        ];

        foreach (FooterSocialLinksService::NETWORKS as $network => $label) {
            $rules['footer_'.$network.'_url'] = ['nullable', 'string', 'max:500', static function (string $attribute, mixed $value, Closure $fail) use ($network, $label): void {
                if (! FooterSocialLinksService::allowsUrl($network, $value)) {
                    $fail('Enter a valid HTTPS '.$label.' profile or page URL.');
                }
            }];
        }

        return $rules;
    }
}
