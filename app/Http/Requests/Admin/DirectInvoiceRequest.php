<?php

namespace App\Http\Requests\Admin;


use App\Models\DirectInvoice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class DirectInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        $admin = $this->user('admin');
        return $admin?->canAdmin('direct_invoices.manage') && $admin->canAdmin('direct_invoices.view');
    }

    public function rules(): array
    {
        // Decimals are submitted as strings; the domain performs integer arithmetic.
        $money = ['nullable', 'numeric', 'min:0', 'max:999999.99', 'regex:/^\d+(?:\.\d{1,2})?$/D'];
        return [
            'user_id' => ['nullable','integer','min:1'],
            'customer_name' => ['required','string','max:200'],
            'customer_email' => ['required','email:rfc','max:254'],
            'company' => ['nullable','string','max:200'],
            'customer_phone' => ['nullable','string','max:60'],
            'country' => ['required', 'string', 'size:2', 'regex:/^[A-Z]{2}$/D', Rule::exists('country_calling_codes','iso_code')->where('is_active',true)],
            'reference' => ['nullable','string','max:160'],
            'billing_address' => ['nullable','string','max:1200'],
            'shipping_address' => ['nullable','string','max:1200'],
            'postal_code' => ['nullable','string','min:3','max:30','regex:/^(?=(?:[^A-Za-z0-9]*[A-Za-z0-9]){3})[A-Za-z0-9\-\s]+$/D'],
            'state' => ['nullable','string','max:120'],
            'city' => ['nullable','string','max:120'],
            'currency' => ['required', 'string', 'size:3', Rule::exists('invoice_currencies','code')->where('storefront_enabled', true)],
            'issue_date' => ['required','date_format:Y-m-d'],
            'due_date' => ['required','date_format:Y-m-d','after_or_equal:issue_date'],
            'terms' => ['nullable','string','max:3000'],
            'shipping' => $money, 'remote_fee' => $money, 'discount' => $money,
            'tax_rate' => ['nullable','numeric','min:0','max:100','regex:/^\d+(?:\.\d{1,2})?$/D'],
            'deposit_percent' => ['required','integer','min:1','max:100'],
            'revision' => [$this->isMethod('PUT') || $this->isMethod('PATCH') ? 'required' : 'nullable','integer','min:1'],
            'items' => ['required','array','min:1','max:30'],
            'items.*.id' => ['nullable','integer','min:1'],
            'items.*.source_type' => ['required',Rule::in(['catalogue','custom'])],
            'items.*.item_type' => ['required',Rule::in(['sample','regular'])],
            'items.*.product_id' => ['nullable','required_if:items.*.source_type,catalogue','integer','min:1'],
            'items.*.name' => ['nullable','required_if:items.*.source_type,custom','string','max:255'],
            'items.*.sku' => ['nullable','string','max:160'],
            'items.*.category' => ['nullable','string','max:150'],
            'items.*.quantity' => ['required','integer','min:1','max:9999'],
            'items.*.unit_price' => ['required','numeric','min:0','max:999999.99','regex:/^\d+(?:\.\d{1,2})?$/D'],
            'items.*.specifications' => ['nullable','array','max:35'],
            'items.*.specifications.*' => ['array:label,value'],
            'items.*.specifications.*.label' => ['nullable','string','max:100'],
            'items.*.specifications.*.value' => ['nullable','string','max:1500'],
            'items.*.artwork' => ['nullable','file','mimes:pdf,jpg,jpeg,png,webp','max:25600'],
            'items.*.remove_artwork' => ['nullable','boolean'],
        ];
    }

    protected function getRedirectUrl()
    {
        // Admin pages intentionally suppress Referer. A polling GET must not
        // turn an invalid form submission into navigation to a JSON endpoint.
        $invoice = $this->route('invoice');
        return $invoice instanceof DirectInvoice
            ? route($invoice->status === 'draft' && ! $invoice->issued_at ? 'admin.direct-invoices.edit' : 'admin.direct-invoices.show', $invoice)
            : route('admin.direct-invoices.create');
    }

    public function attributes(): array
    {
        return [
            'user_id' => 'customer',
            'customer_email' => 'email address',
            'customer_phone' => 'phone number',
            'reference' => 'external reference',
            'shipping_address' => 'delivery address',
            'postal_code' => 'delivery postcode',
            'state' => 'delivery state or region',
            'city' => 'delivery city',
            'currency' => 'invoice currency',
            'shipping' => 'shipping charge',
            'remote_fee' => 'remote area fee',
            'deposit_percent' => 'deposit percentage',
            'items' => 'invoice items',
            'items.*.id' => 'invoice item',
            'items.*.source_type' => 'product source',
            'items.*.item_type' => 'order type',
            'items.*.product_id' => 'product',
            'items.*.name' => 'item name',
            'items.*.sku' => 'item reference',
            'items.*.category' => 'category',
            'items.*.quantity' => 'quantity',
            'items.*.unit_price' => 'unit price',
            'items.*.specifications' => 'specifications',
            'items.*.specifications.*.label' => 'specification name',
            'items.*.specifications.*.value' => 'specification value',
            'items.*.artwork' => 'artwork file',
        ];
    }

    public function messages(): array
    {
        return [
            'country.exists' => 'Choose an active country from Master Data.',
            'currency.exists' => 'Choose an active invoice currency from Master Data.',
            'due_date.required' => 'Choose a due date.',
            'due_date.after_or_equal' => 'The due date must be on or after the issue date.',
            'items.*.product_id.required_if' => 'Choose an active, published catalogue product.',
            'items.*.name.required_if' => 'Enter a custom item name.',
            'items.*.unit_price.regex' => 'Enter a unit price with no more than two decimal places.',
            'items.*.artwork.mimes' => 'Upload a PDF, JPG, JPEG, PNG or WebP artwork file.',
            'items.*.artwork.max' => 'Artwork files cannot exceed 25 MB each.',
        ];
    }

    public function after(): array
    {
        return [function ($validator) {
            if ($validator->errors()->isNotEmpty()) return;
            $bytes = collect($this->file('items', []))->sum(fn ($item) => isset($item['artwork']) ? (int) $item['artwork']->getSize() : 0);
            if ($bytes > 52_428_800) $validator->errors()->add('items', 'Total invoice artwork uploads cannot exceed 50 MB per submission.');
        }];
    }
}
