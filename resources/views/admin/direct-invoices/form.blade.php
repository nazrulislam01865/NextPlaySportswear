@include('admin.direct-invoices._assets')
@push('admin-page-styles')
    <link rel="stylesheet" href="{{ asset('css/admin-media-upload.css') }}?v={{ filemtime(public_path('css/admin-media-upload.css')) }}">
@endpush
<x-layouts.admin title="Sales Management" eyebrow="Commerce" :compact-header="true">
    @php
        $formInitial = $initial;
        $oldInput = session()->getOldInput();
        if (array_key_exists('customer_name', $oldInput)) {
            $formInitial = array_replace($formInitial, array_intersect_key($oldInput, array_flip(['user_id','customer_name','customer_email','company','customer_phone','country','reference','billing_address','shipping_address','postal_code','city','state','currency','issue_date','due_date','terms','shipping','remote_fee','discount','tax_rate','deposit_percent','revision'])));
            $savedItems = collect($initial['items'] ?? [])->keyBy('id');
            $formInitial['items'] = [];
            foreach (array_slice(is_array($oldInput['items'] ?? null) ? $oldInput['items'] : [], 0, 30, true) as $submittedIndex => $oldItem) {
                if (!is_array($oldItem)) continue;
                $oldItem = array_intersect_key($oldItem, array_flip(['id','source_type','item_type','product_id','name','sku','category','quantity','unit_price','specifications','remove_artwork']));
                $previousItem = $savedItems->get(is_scalar($oldItem['id'] ?? null) ? $oldItem['id'] : '') ?: [];
                $attachment = array_intersect_key($previousItem, array_flip(['artwork_name','artwork_size']));
                $oldItem = array_replace($attachment, $oldItem);
                if (($oldItem['source_type'] ?? '') === 'catalogue' && !empty($oldItem['product_id']) && is_scalar($oldItem['product_id'])) {
                    $product = ($oldItemCatalog ?? [])[(string)$oldItem['product_id']] ?? null;
                    if (is_array($product)) {
                        // Display and pricing suggestions come from the real selected product.
                        // Keep the submitted agreed quantity, price and specifications verbatim.
                        $display = array_intersect_key($product, array_flip(['name','sku','category','currency','base_price','sample_available','sample_charge','minimum_quantity','maximum_quantity','track_inventory','stock_quantity','allow_backorder','catalogue_specifications','image_url']));
                        $oldItem = array_replace($oldItem, $display);
                    } elseif ((string)($previousItem['product_id'] ?? '') === (string)$oldItem['product_id'] && !isset($oldItemCatalog)) {
                        $oldItem = array_replace($previousItem, $oldItem);
                    } else {
                        // An unavailable selection must be chosen again, not presented as active.
                        $oldItem['product_id'] = $oldItem['name'] = $oldItem['sku'] = $oldItem['category'] = '';
                    }
                }
                $oldItem['validation_index'] = $submittedIndex;
                if (is_array($oldItem['specifications'] ?? null)) {
                    $oldItem['specifications'] = array_slice($oldItem['specifications'], 0, 35, true);
                    foreach ($oldItem['specifications'] as $specIndex => &$spec) {
                        if (is_array($spec)) $spec['validation_index'] = $specIndex;
                    }
                    unset($spec);
                }
                $formInitial['items'][] = $oldItem;
            }
        }
        $inlineErrorKeys = ['user_id','customer_name','customer_email','company','customer_phone','country','reference','billing_address','shipping_address','postal_code','city','state','currency','issue_date','due_date','terms','shipping','remote_fee','discount','tax_rate','deposit_percent','revision','invoice','items'];
        foreach ($formInitial['items'] ?? [] as $lineIndex => $line) {
            $lineKey = 'items.'.($line['validation_index'] ?? $lineIndex);
            $inlineErrorKeys[] = $lineKey;
            foreach (['id','source_type','item_type','product_id','name','sku','category','quantity','unit_price','specifications','artwork','remove_artwork'] as $field) $inlineErrorKeys[] = $lineKey.'.'.$field;
            foreach (is_array($line['specifications'] ?? null) ? $line['specifications'] : [] as $specIndex => $spec) {
                $specKey = $lineKey.'.specifications.'.(is_array($spec) ? ($spec['validation_index'] ?? $specIndex) : $specIndex);
                $inlineErrorKeys = [...$inlineErrorKeys, $specKey, $specKey.'.label', $specKey.'.value'];
            }
        }
        $unmappedErrors = array_diff_key($errors->getMessages(), array_flip($inlineErrorKeys));
        $editorConfig = [
            'selectedCountry' => $selectedCountry ?? null,
            'selectedCurrency' => $selectedCurrency ?? null,
            'remoteAreaStatusUrl' => route('admin.direct-invoices.remote-area-status'),
            'csrfToken' => csrf_token(),
            'errors' => $errors->toArray(),
            'maxItems' => 30,
            'maxSpecs' => 35,
            'maxQuantity' => 9999,
        ];
    @endphp
    <div class="np-commerce-form np-direct-invoice" x-data="directInvoiceEditor(@js($formInitial), @js($editorConfig))">
        <div class="np-di-breadcrumb">Sales Management / Invoices / {{ $invoice ? 'Edit draft' : 'New invoice' }}</div>
        <div class="np-di-page-head"><div><h1>{{ $invoice ? 'Edit invoice' : 'Create invoice' }}</h1><p>Build a proforma invoice for any product, sample or regular order.</p></div><a class="btn btn-white" href="{{ route('admin.direct-invoices.index') }}">Back to invoices</a></div>
        @foreach(['invoice','revision'] as $contextKey)
            @error($contextKey)<div class="mb-4 rounded border border-red-200 bg-red-50 p-3 text-sm text-red-700" role="alert">{{ $message }}</div>@enderror
        @endforeach
        <noscript><div class="np-di-card mb-4" role="alert">Please enable JavaScript to build invoice items. No invoice has been saved.</div></noscript>
        <form action="{{ $invoice ? route('admin.direct-invoices.update', $invoice) : route('admin.direct-invoices.store') }}" method="POST" enctype="multipart/form-data" novalidate>
            @csrf
            @if($invoice)
                @method('PUT')
                <input type="hidden" name="revision" value="{{ is_scalar($formInitial['revision'] ?? null) ? $formInitial['revision'] : $invoice->revision }}">
            @endif
            <div class="np-di-split" x-cloak>
                <div class="np-di-stack">
                    <section class="np-di-card" aria-labelledby="invoice-contact-heading">
                        <div class="np-di-card-header"><h2 id="invoice-contact-heading">Customer &amp; invoice details</h2>@include('admin.direct-invoices._status', ['status'=>'draft'])</div>
                        <div class="np-di-fieldset">
                            <div class="np-di-field np-di-span">
                                <label for="invoice-customer-select" class="admin-label">Select customer (optional)</label>
                                <input type="hidden" name="user_id" :value="customerId">
                                <x-admin.searchable-select id="invoice-customer-select" label="Select customer"
                                    :remote-url="route('admin.direct-invoices.customers')" :remote-allow-empty="true"
                                    search-placeholder="Search by name or email"
                                    x-bind:data-np-select-value="customerId" x-bind:data-np-select-caption="customerLabel"
                                    x-on:np-admin-select-picked="$event.detail.id ? chooseCustomer($event.detail) : (!$event.detail.value && clearCustomer())" :aria-invalid="$errors->has('user_id') ? 'true' : 'false'" :aria-describedby="$errors->has('user_id') ? 'invoice-customer-select-error' : null">
                                    <option value="">Enter customer manually</option>
                                </x-admin.searchable-select>
                                @error('user_id')<p id="invoice-customer-select-error" class="np-di-error mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
                                <p class="np-di-muted" x-show="!customerId">Saving a draft does not create an account. On issue, an eligible existing customer is linked or a new customer account is created. New customers receive a secure, expiring setup link by email; no password is emailed.</p>
                            </div>
                            <div class="np-di-field">
                                <label for="invoice-customer-name" class="admin-label">Customer name *</label>
                                <input class="admin-input" id="invoice-customer-name" name="customer_name" type="text" required maxlength="200" x-model="customerName" autocomplete="name" @error('customer_name') aria-invalid="true" aria-describedby="invoice-customer-name-error" @enderror>
                                @error('customer_name')<p id="invoice-customer-name-error" class="np-di-error mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
                            </div>
                            <div class="np-di-field">
                                <label for="invoice-customer-email" class="admin-label">Email address *</label>
                                <input class="admin-input" id="invoice-customer-email" name="customer_email" type="email" required maxlength="254" x-model="customerEmail" autocomplete="email" @error('customer_email') aria-invalid="true" aria-describedby="invoice-customer-email-error" @enderror>
                                @error('customer_email')<p id="invoice-customer-email-error" class="np-di-error mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
                            </div>
                            <div class="np-di-field">
                                <label for="invoice-company" class="admin-label">Company / club</label>
                                <input class="admin-input" id="invoice-company" name="company" maxlength="200" x-model="company" autocomplete="organization" @error('company') aria-invalid="true" aria-describedby="invoice-company-error" @enderror>
                                @error('company')<p id="invoice-company-error" class="np-di-error mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
                            </div>
                            <div class="np-di-field">
                                <label for="invoice-phone" class="admin-label">Phone number</label>
                                <input class="admin-input" id="invoice-phone" name="customer_phone" type="tel" maxlength="60" x-model="phone" autocomplete="tel" @error('customer_phone') aria-invalid="true" aria-describedby="invoice-phone-error" @enderror>
                                @error('customer_phone')<p id="invoice-phone-error" class="np-di-error mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
                            </div>
                            <div class="np-di-field">
                                <label for="invoice-country" class="admin-label">Country *</label>
                                <x-admin.searchable-select id="invoice-country" name="country" label="Country"
                                    :remote-url="route('admin.direct-invoices.countries')"
                                    search-placeholder="Search country name or code" required
                                    x-bind:data-np-select-value="country" x-bind:data-np-select-caption="countryLabel"
                                    x-on:np-admin-select-picked="chooseCountry($event.detail)" :aria-invalid="$errors->has('country') ? 'true' : 'false'" :aria-describedby="$errors->has('country') ? 'invoice-country-error' : null">
                                    <option value="">Select a country</option>
                                </x-admin.searchable-select>
                                @error('country')<p id="invoice-country-error" class="np-di-error mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
                            </div>
                            <div class="np-di-field">
                                <label for="invoice-reference" class="admin-label">External reference (optional)</label>
                                <input class="admin-input" id="invoice-reference" name="reference" maxlength="160" placeholder="Quotation / PO reference" value="{{ is_scalar($formInitial['reference'] ?? null) ? $formInitial['reference'] : '' }}" @error('reference') aria-invalid="true" aria-describedby="invoice-reference-error" @enderror>
                                @error('reference')<p id="invoice-reference-error" class="np-di-error mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
                            </div>
                            <div class="np-di-field">
                                <label for="invoice-billing" class="admin-label">Billing address</label>
                                <textarea class="admin-textarea np-commerce-single-line" id="invoice-billing" placeholder="Street, city, postcode" name="billing_address" rows="1" maxlength="1200" x-model="billingAddress" @error('billing_address') aria-invalid="true" aria-describedby="invoice-billing-error" @enderror></textarea>
                                @error('billing_address')<p id="invoice-billing-error" class="np-di-error mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
                            </div>
                            <div class="np-di-field">
                                <label for="invoice-shipping-address" class="admin-label">Delivery address</label>
                                <textarea class="admin-textarea np-commerce-single-line" id="invoice-shipping-address" placeholder="Street, city, postcode" name="shipping_address" rows="1" maxlength="1200" x-model="shippingAddress" @error('shipping_address') aria-invalid="true" aria-describedby="invoice-shipping-address-error" @enderror></textarea>
                                @error('shipping_address')<p id="invoice-shipping-address-error" class="np-di-error mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
                            </div>
                            </div>
                        <div class="np-di-fieldset np-di-cols3">
                            <div class="np-di-field">
                                <label for="invoice-delivery-postal" class="admin-label">Delivery postcode</label>
                                <input class="admin-input" id="invoice-delivery-postal" name="postal_code" maxlength="30"
                                    x-model="postalCode" autocomplete="shipping postal-code" placeholder="Postcode"
                                    @input="postalCode=$event.target.value;queueRemoteAreaCheck()"
                                    @error('postal_code') aria-invalid="true" aria-describedby="invoice-delivery-postal-error" @enderror>
                                @error('postal_code')<p id="invoice-delivery-postal-error" class="np-di-error mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
                                <div class="mt-1" role="status" aria-live="polite" data-invoice-remote-area-status>
                                    <span class="np-di-pill" x-cloak x-show="remoteAreaStatus === 'pending'">Checking postcode…</span>
                                    <span class="np-di-pill np-di-pill--awaiting" x-cloak x-show="remoteAreaStatus === 'remote'">Remote area</span>
                                    <span class="np-di-muted" x-cloak x-show="remoteAreaStatus === 'standard'">Checked · Not a remote area</span>
                                    <span class="np-di-muted text-red-700" x-cloak x-show="remoteAreaStatus === 'error'">Could not check this postcode. <button type="button" class="underline" @click="queueRemoteAreaCheck(true)">Retry</button></span>
                                    <span class="np-di-muted" x-cloak x-show="remoteAreaStatus === 'idle'">Select the country and enter the delivery postcode to check.</span>
                                </div>
                            </div>
                            <div class="np-di-field">
                                <label for="invoice-delivery-city" class="admin-label">Delivery city (optional)</label>
                                <input class="admin-input" id="invoice-delivery-city" name="city" maxlength="120" x-model="deliveryCity" autocomplete="shipping address-level2" @input="deliveryCity=$event.target.value;queueRemoteAreaCheck()" @error('city') aria-invalid="true" aria-describedby="invoice-delivery-city-error" @enderror>
                                @error('city')<p id="invoice-delivery-city-error" class="np-di-error mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
                            </div>
                            <div class="np-di-field">
                                <label for="invoice-delivery-state" class="admin-label">State / province (optional)</label>
                                <input class="admin-input" id="invoice-delivery-state" name="state" maxlength="120" x-model="deliveryState" autocomplete="shipping address-level1" @input="deliveryState=$event.target.value;queueRemoteAreaCheck()" @error('state') aria-invalid="true" aria-describedby="invoice-delivery-state-error" @enderror>
                                @error('state')<p id="invoice-delivery-state-error" class="np-di-error mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
                            </div>
                        </div>
                        <p class="np-di-muted mt-2">Remote-area classification uses the delivery postcode and country. Review the remote-area fee separately in the pricing summary.</p>
                        <div class="np-di-fieldset np-di-cols3 np-di-dates">
                            <div class="np-di-field">
                                <label for="invoice-currency" class="admin-label">Invoice currency *</label>
                                <x-admin.searchable-select id="invoice-currency" name="currency" label="Invoice currency"
                                    :remote-url="route('admin.direct-invoices.currencies')"
                                    search-placeholder="Search currency name or code" required
                                    x-bind:data-np-select-value="currency" x-bind:data-np-select-caption="currencyLabel"
                                    x-on:np-admin-select-picked="changeCurrency($event.detail)" :aria-invalid="$errors->has('currency') ? 'true' : 'false'" :aria-describedby="$errors->has('currency') ? 'invoice-currency-error' : null">
                                    <option value="">Select a currency</option>
                                </x-admin.searchable-select>
                                <p class="np-di-muted mt-1">Changing currency resets amounts for review. The invoice is paid in the selected currency without conversion.</p>
                                @error('currency')<p id="invoice-currency-error" class="np-di-error mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
                            </div>
                            <div class="np-di-field">
                                <label for="invoice-issue-date" class="admin-label">Issue date *</label>
                                <input class="admin-input" id="invoice-issue-date" type="date" name="issue_date" x-model="issueDate" value="{{ is_scalar($formInitial['issue_date'] ?? null) ? $formInitial['issue_date'] : '' }}" required @error('issue_date') aria-invalid="true" aria-describedby="invoice-issue-date-error" @enderror>
                                @error('issue_date')<p id="invoice-issue-date-error" class="np-di-error mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
                            </div>
                            <div class="np-di-field">
                                <label for="invoice-due-date" class="admin-label">Due date *</label>
                                <input class="admin-input" id="invoice-due-date" name="due_date" type="date" :min="issueDate" value="{{ is_scalar($formInitial['due_date'] ?? null) ? $formInitial['due_date'] : '' }}" required @error('due_date') aria-invalid="true" aria-describedby="invoice-due-date-error" @enderror>
                                <p class="np-di-muted">On or after the issue date.</p>
                                @error('due_date')<p id="invoice-due-date-error" class="np-di-error mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
                            </div>
                        </div>
                    </section>
                    <section class="np-di-card" aria-labelledby="invoice-products-heading">
                        <div class="np-di-card-header"><div><h2 id="invoice-products-heading">Products &amp; specifications</h2><p class="np-di-muted">Catalogue NPS codes are retained on the invoice and order.</p></div><span class="np-di-badge" x-text="rows.length + (rows.length === 1 ? ' item' : ' items')"></span></div>
                        @foreach($unmappedErrors as $messages)
                            @foreach($messages as $message)<p class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@endforeach
                        @endforeach
                        @error('items')<p class="np-di-error mb-3 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
                        <template x-for="(row, index) in rows" :key="row.key">
                            <div class="np-di-line">
                                <div class="np-di-line-header">
                                    <div class="np-di-row"><h3 x-text="'Item ' + (index + 1)"></h3><span class="np-di-pill" x-text="row.source_type === 'catalogue' ? 'Catalogue product' : 'Custom item'"></span></div>
                                    <button class="btn np-danger-link np-di-remove-line" type="button" @click="removeRow(index)" :disabled="rows.length === 1" :aria-label="'Remove item ' + (index + 1)">Remove</button>
                                </div>
                                <template x-for="contextKey in ['','id']" :key="contextKey">
                                    <p class="np-di-error text-sm text-red-700" role="alert" x-show="fieldError('items.'+index+(contextKey ? '.'+contextKey : ''))" x-text="fieldError('items.'+index+(contextKey ? '.'+contextKey : ''))"></p>
                                </template>
                                <input type="hidden" :name="'items['+index+'][id]'" :value="row.id">
                                <input type="hidden" :name="'items['+index+'][source_type]'" :value="row.source_type">
                                <input type="hidden" :name="'items['+index+'][item_type]'" :value="row.item_type">
                                <input type="hidden" :name="'items['+index+'][product_id]'" :value="row.product_id">
                                <div class="np-di-fieldset">
                                    <div class="np-di-span np-di-toggle" role="group" :aria-label="'Item '+(index+1)+' source type'" :aria-invalid="Boolean(fieldError('items.'+index+'.source_type'))" :aria-describedby="'invoice-source-'+row.key+'-error'">
                                        <button type="button" class="btn" :aria-pressed="row.source_type === 'catalogue'" @click="setSource(row,'catalogue')">Catalogue product</button>
                                        <button type="button" class="btn" :aria-pressed="row.source_type === 'custom'" @click="setSource(row,'custom')">Custom / non-catalogue</button>
                                    </div>
                                    <p class="np-di-error text-sm text-red-700 np-di-span" role="alert" :id="'invoice-source-'+row.key+'-error'" x-text="fieldError('items.'+index+'.source_type')" x-show="fieldError('items.'+index+'.source_type')"></p>
                                    <div class="np-di-span np-di-product-picker" x-show="row.source_type === 'catalogue' || fieldError('items.'+index+'.product_id')">
                                        <div class="np-di-product-thumb"><template x-if="row.image_url"><img :src="row.image_url" alt="" loading="lazy" x-on:error="row.image_url = ''"></template><template x-if="!row.image_url"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="m3 7.5 9-5 9 5v9l-9 5-9-5z M3 7.5l9 5 9-5 M12 13v8.5 M7.5 5l9 5"/></svg></template></div>
                                        <div class="np-di-field">
                                            <label class="admin-label" :for="'invoice-product-select-'+row.key">Select NPS product</label>
                                            <x-admin.searchable-select id="" label="Select NPS product"
                                                :remote-url="route('admin.direct-invoices.catalog')"
                                                search-placeholder="Search by product name or NPS code"
                                                x-bind:id="'invoice-product-select-'+row.key"
                                                x-bind:data-np-select-value="row.product_id"
                                                x-bind:data-np-select-caption="row.name + (row.sku ? ' · ' + row.sku : '')"
                                                x-bind:required="row.source_type === 'catalogue'"
                                                x-bind:aria-invalid="Boolean(fieldError('items.'+index+'.product_id'))"
                                                x-bind:aria-describedby="'invoice-product-select-'+row.key+'-error'"
                                                x-bind:disabled="row.source_type !== 'catalogue'"
                                                x-on:np-admin-select-picked="chooseProduct(row, $event.detail)">
                                                <option value="">Choose a catalogue product</option>
                                            </x-admin.searchable-select>
                                        <p class="np-di-error text-sm text-red-700" role="alert" :id="'invoice-product-select-'+row.key+'-error'" x-text="fieldError('items.'+index+'.product_id')" x-show="fieldError('items.'+index+'.product_id')"></p>
                                        </div>
                                    </div>
                                    <div class="np-di-field" x-show="row.source_type === 'custom' || fieldError('items.'+index+'.name')">
                                        <label class="admin-label" :for="'invoice-item-name-'+row.key">Product description *</label>
                                        <input class="admin-input" :id="'invoice-item-name-'+row.key" :name="'items['+index+'][name]'" :required="row.source_type === 'custom'" :readonly="row.source_type === 'catalogue'" x-model="row.name" maxlength="255" placeholder="Describe the product" :aria-invalid="Boolean(fieldError('items.'+index+'.name'))" :aria-describedby="'invoice-item-name-'+row.key+'-error'">
                                        <p class="np-di-error text-sm text-red-700" role="alert" :id="'invoice-item-name-'+row.key+'-error'" x-text="fieldError('items.'+index+'.name')" x-show="fieldError('items.'+index+'.name')"></p>
                                    </div>
                                    <div class="np-di-field">
                                        <label class="admin-label" :for="'invoice-item-sku-'+row.key" x-text="row.source_type === 'catalogue' ? 'NPS product code' : 'Custom item reference (optional)'"></label>
                                        <input class="admin-input" :id="'invoice-item-sku-'+row.key" :name="'items['+index+'][sku]'" :readonly="row.source_type === 'catalogue'" x-model="row.sku" maxlength="160" :aria-invalid="Boolean(fieldError('items.'+index+'.sku'))" :aria-describedby="'invoice-item-sku-'+row.key+'-error'">
                                        <p class="np-di-error text-sm text-red-700" role="alert" :id="'invoice-item-sku-'+row.key+'-error'" x-text="fieldError('items.'+index+'.sku')" x-show="fieldError('items.'+index+'.sku')"></p>
                                    </div>
                                    <div class="np-di-field" x-show="row.source_type === 'catalogue' || fieldError('items.'+index+'.category')">
                                        <label class="admin-label" :for="'invoice-item-category-'+row.key">Category</label>
                                        <input class="admin-input" :id="'invoice-item-category-'+row.key" :name="'items['+index+'][category]'" :readonly="row.source_type === 'catalogue'" x-model="row.category" maxlength="150" :aria-invalid="Boolean(fieldError('items.'+index+'.category'))" :aria-describedby="'invoice-item-category-'+row.key+'-error'">
                                        <p class="np-di-error text-sm text-red-700" role="alert" :id="'invoice-item-category-'+row.key+'-error'" x-text="fieldError('items.'+index+'.category')" x-show="fieldError('items.'+index+'.category')"></p>
                                    </div>
                                    <div class="np-di-span">
                                        <span class="admin-label">Item type</span>
                                        <div class="np-di-toggle" role="group" :aria-label="'Item '+(index+1)+' type'" :aria-invalid="Boolean(fieldError('items.'+index+'.item_type'))" :aria-describedby="'invoice-item-type-'+row.key+'-error'">
                                            <button type="button" class="btn" :disabled="row.source_type === 'catalogue' && row.sample_available === false" :aria-pressed="row.item_type === 'sample'" @click="setItemType(row,'sample')">Sample</button>
                                            <button type="button" class="btn" :aria-pressed="row.item_type === 'regular'" @click="setItemType(row,'regular')">Regular</button>
                                        </div>
                                        <p class="np-di-error text-sm text-red-700" role="alert" :id="'invoice-item-type-'+row.key+'-error'" x-text="fieldError('items.'+index+'.item_type')" x-show="fieldError('items.'+index+'.item_type')"></p>
                                        <p class="np-di-muted mt-2" x-show="row.source_type === 'catalogue' && row.sample_available === false">This catalogue product does not offer a sample.</p>
                                        <p class="np-di-muted mt-2" x-text="(row.item_type === 'sample' ? 'Sample price · ' : '') + 'Minimum quantity ' + minimum(row)"></p>
                                    </div>
                                    <div class="np-di-span np-di-fieldset np-di-cols3">
                                    <div class="np-di-field">
                                        <label class="admin-label" :for="'invoice-item-quantity-'+row.key">Quantity *</label>
                                        <input class="admin-input" type="number" :id="'invoice-item-quantity-'+row.key" :name="'items['+index+'][quantity]'" step="1" :min="minimum(row)" :max="maximum(row)" x-model="row.quantity" required inputmode="numeric" :aria-invalid="Boolean(fieldError('items.'+index+'.quantity'))" :aria-describedby="'invoice-item-quantity-'+row.key+'-error'">
                                        <p class="np-di-error text-sm text-red-700" role="alert" :id="'invoice-item-quantity-'+row.key+'-error'" x-text="fieldError('items.'+index+'.quantity')" x-show="fieldError('items.'+index+'.quantity')"></p>
                                    </div>
                                    <div class="np-di-field">
                                        <label class="admin-label" :for="'invoice-item-price-'+row.key" x-text="(row.item_type === 'sample' ? 'Sample' : 'Agreed') + ' unit price (' + currency + ') *'"></label>
                                        <input class="admin-input" type="number" :id="'invoice-item-price-'+row.key" :name="'items['+index+'][unit_price]'" min="0" max="999999.99" step="0.01" x-model="row.unit_price" required inputmode="decimal" :aria-invalid="Boolean(fieldError('items.'+index+'.unit_price'))" :aria-describedby="'invoice-item-price-'+row.key+'-error'">
                                        <p class="np-di-muted" x-show="row.source_type === 'catalogue' && row.product_id && row.currency !== currency">Product catalogue currency differs; confirm the agreed unit price in the invoice currency.</p>
                                        <p class="np-di-error text-sm text-red-700" role="alert" :id="'invoice-item-price-'+row.key+'-error'" x-text="fieldError('items.'+index+'.unit_price')" x-show="fieldError('items.'+index+'.unit_price')"></p>
                                    </div>
                                    <div class="np-di-line-total"><span class="admin-label">Line total</span><p class="font-bold" x-text="format(lineTotal(row))"></p></div>
                                    </div><div class="np-di-divider np-di-span"></div>
                                    <button type="button" class="btn btn-white np-di-span" :aria-expanded="row.expanded" :aria-controls="'invoice-specs-'+row.key" @click="row.expanded = !row.expanded" x-text="row.expanded ? 'Hide specifications' : 'Configure product details'"></button>
                                    <div class="np-di-span np-di-details" x-show="row.expanded" :id="'invoice-specs-'+row.key">
                                        <section class="np-di-address-box mb-3" x-show="row.catalogue_specifications.length">
                                            <p class="font-bold text-sm">Catalogue specifications</p>
                                            <p class="np-di-muted mb-2">Reference only. Confirm the specifications agreed with the customer below.</p>
                                            <dl class="np-di-totals">
                                                <template x-for="(ref, refIndex) in row.catalogue_specifications" :key="refIndex">
                                                    <div><dt x-text="ref.label"></dt><dd x-text="ref.value"></dd></div>
                                                </template>
                                            </dl>
                                        </section>

                                        <p class="np-di-error text-sm text-red-700" role="alert" x-text="fieldError('items.'+index+'.specifications')" x-show="fieldError('items.'+index+'.specifications')"></p>
                                        <div class="np-di-standard-specs">
                                            <template x-for="(spec, specIndex) in row.specifications" :key="specIndex">
                                                <div :class="!spec.fixed || spec.label === 'Product details / size breakdown' ? 'np-di-span' : ''">
                                                    <p class="np-di-error text-sm text-red-700" role="alert" x-text="fieldError('items.'+index+'.specifications.'+specIndex)" x-show="fieldError('items.'+index+'.specifications.'+specIndex)"></p>
                                                    <template x-if="spec.fixed">
                                                        <div class="np-di-field">
                                                            <input type="hidden" :name="'items['+index+'][specifications]['+specIndex+'][label]'" :value="spec.label">
                                                            <label :for="'invoice-spec-value-'+row.key+'-'+specIndex" class="admin-label" x-text="spec.label"></label>
                                                            <template x-if="spec.label !== 'Product details / size breakdown'"><input class="admin-input" :id="'invoice-spec-value-'+row.key+'-'+specIndex" :name="'items['+index+'][specifications]['+specIndex+'][value]'" x-model="spec.value" maxlength="1500" :aria-invalid="Boolean(fieldError('items.'+index+'.specifications.'+specIndex+'.value'))" :aria-describedby="'invoice-spec-value-'+row.key+'-'+specIndex+'-error'"></template>
                                                            <template x-if="spec.label === 'Product details / size breakdown'"><textarea class="admin-textarea" :id="'invoice-spec-value-'+row.key+'-'+specIndex" :name="'items['+index+'][specifications]['+specIndex+'][value]'" x-model="spec.value" maxlength="1500" :aria-invalid="Boolean(fieldError('items.'+index+'.specifications.'+specIndex+'.value'))" :aria-describedby="'invoice-spec-value-'+row.key+'-'+specIndex+'-error'" rows="3"></textarea></template>
                                                            <p class="np-di-error text-sm text-red-700" role="alert" :id="'invoice-spec-value-'+row.key+'-'+specIndex+'-error'" x-text="fieldError('items.'+index+'.specifications.'+specIndex+'.value')" x-show="fieldError('items.'+index+'.specifications.'+specIndex+'.value')"></p>
                                                            <p class="np-di-error text-sm text-red-700" role="alert" :id="'invoice-spec-label-'+row.key+'-'+specIndex+'-error'" x-text="fieldError('items.'+index+'.specifications.'+specIndex+'.label')" x-show="fieldError('items.'+index+'.specifications.'+specIndex+'.label')"></p>
                                                        </div>
                                                    </template>
                                                    <template x-if="!spec.fixed">
                                                        <div class="np-di-specs">
                                                            <div class="np-di-field">
                                                                <label :for="'invoice-spec-label-'+row.key+'-'+specIndex" class="admin-label">Specification name</label>
                                                                <input class="admin-input" :id="'invoice-spec-label-'+row.key+'-'+specIndex" :name="'items['+index+'][specifications]['+specIndex+'][label]'" x-model="spec.label" maxlength="100" :aria-invalid="Boolean(fieldError('items.'+index+'.specifications.'+specIndex+'.label'))" :aria-describedby="'invoice-spec-label-'+row.key+'-'+specIndex+'-error'">
                                                                <p class="np-di-error text-sm text-red-700" role="alert" :id="'invoice-spec-label-'+row.key+'-'+specIndex+'-error'" x-text="fieldError('items.'+index+'.specifications.'+specIndex+'.label')" x-show="fieldError('items.'+index+'.specifications.'+specIndex+'.label')"></p>
                                                            </div>
                                                            <div class="np-di-field">
                                                                <label :for="'invoice-spec-value-'+row.key+'-'+specIndex" class="admin-label">Value</label>
                                                                <input class="admin-input" :id="'invoice-spec-value-'+row.key+'-'+specIndex" :name="'items['+index+'][specifications]['+specIndex+'][value]'" x-model="spec.value" maxlength="1500" :aria-invalid="Boolean(fieldError('items.'+index+'.specifications.'+specIndex+'.value'))" :aria-describedby="'invoice-spec-value-'+row.key+'-'+specIndex+'-error'">
                                                            <p class="np-di-error text-sm text-red-700" role="alert" :id="'invoice-spec-value-'+row.key+'-'+specIndex+'-error'" x-text="fieldError('items.'+index+'.specifications.'+specIndex+'.value')" x-show="fieldError('items.'+index+'.specifications.'+specIndex+'.value')"></p>
                                                            </div>
                                                            <button type="button" class="btn btn-white np-di-remove" :aria-label="'Remove specification ' + (specIndex + 1)" @click="removeSpec(row,specIndex)">×</button>
                                                        </div>
                                                    </template>
                                                </div>
                                            </template>
                                        </div>
                                        <button type="button" class="btn btn-white" @click="addSpec(row)" :disabled="row.specifications.length >= 35">Add specification</button>
                                        @include('admin.direct-invoices.partials.artwork')
                                    </div>
                                </div>
                            </div>
                        </template>
                        <div class="np-di-actions">
                            <button type="button" class="btn btn-white" @click="addRow('catalogue')" :disabled="rows.length >= 30">+ Add catalogue product</button>
                            <button type="button" class="btn btn-white" @click="addRow('custom')" :disabled="rows.length >= 30">+ Add custom item</button>
                        </div>
                    </section>
                    <section class="np-di-card" aria-labelledby="invoice-charges-heading">
                        <div class="np-di-card-header"><h2 id="invoice-charges-heading">Charges &amp; payment terms</h2></div>
                        <div class="np-di-fieldset">
                            @foreach(['shipping'=>['Shipping cost','shipping'], 'remote_fee'=>['Remote / private area fee','remoteFee'], 'discount'=>['Discount amount','discount'], 'tax_rate'=>['Tax rate (%)','taxRate']] as $field => [$label,$property])
                                <div class="np-di-field">
                                    <label class="admin-label" for="invoice-{{ $field }}">{{ $label }}</label>
                                    <input class="admin-input" type="number" id="invoice-{{ $field }}" name="{{ $field }}" x-model="{{ $property }}" min="0" max="{{ $field === 'tax_rate' ? '100' : '999999.99' }}" step="0.01" inputmode="decimal" required @error($field) aria-invalid="true" aria-describedby="invoice-{{ $field }}-error" @enderror>
                                    @error($field)<p id="invoice-{{ $field }}-error" class="np-di-error mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
                                </div>
                            @endforeach
                            <div class="np-di-span">
                                <span class="admin-label">Payment required to create order</span>
                                <div class="np-di-toggle" role="group" aria-label="Payment requirement presets">
                                    @foreach([100=>'100% full payment',50=>'50% advance',30=>'30% advance'] as $percent => $label)
                                        <button type="button" class="btn" :aria-pressed="Number(depositPercent) === {{ $percent }}" @click="depositPercent = '{{ $percent }}'">{{ $label }}</button>
                                    @endforeach
                                </div>
                            </div>
                            <div class="np-di-field np-di-span">
                                <label for="invoice-deposit" class="admin-label">Custom required percentage *</label>
                                <input class="admin-input" id="invoice-deposit" type="number" name="deposit_percent" x-model="depositPercent" required min="1" max="100" step="1" @error('deposit_percent') aria-invalid="true" aria-describedby="invoice-deposit-error" @enderror>
                                @error('deposit_percent')<p id="invoice-deposit-error" class="np-di-error mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
                            </div>
                            <div class="np-di-span np-di-field">
                                <label for="invoice-terms" class="admin-label">Terms &amp; remarks</label>
                                <textarea class="admin-textarea" id="invoice-terms" name="terms" rows="4" maxlength="3000" x-model="terms" @error('terms') aria-invalid="true" aria-describedby="invoice-terms-error" @enderror></textarea>
                                @error('terms')<p id="invoice-terms-error" class="np-di-error mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
                            </div>
                            <p class="np-di-muted np-di-span">Final tax, shipping, duty and payment terms must be confirmed by Sales before issuing. The server validates and recalculates the invoice; no automatic currency conversion is assumed.</p>
                        </div>
                    </section>
                </div>
                <aside class="np-di-summary" aria-labelledby="invoice-summary-heading">
                <section class="np-di-card np-di-summary-card">
                    <div class="np-di-card-header"><h2 id="invoice-summary-heading">Invoice summary</h2></div>
                    <dl class="np-di-totals" aria-live="polite">
                        <div><dt>Order type</dt><dd x-text="orderType"></dd></div>
                        <div><dt>Total quantity</dt><dd x-text="totalQuantity + ' pcs'"></dd></div>
                        <div class="np-di-divider"></div><div><dt>Subtotal</dt><dd x-text="format(subtotal)"></dd></div>
                        <div><dt>Shipping</dt><dd x-text="format(shippingMinor)"></dd></div>
                        <div x-show="remoteMinor"><dt>Additional delivery fee</dt><dd x-text="format(remoteMinor)"></dd></div>
                        <div><dt>Discount</dt><dd x-text="'−' + format(discountMinor)"></dd></div>
                        <div><dt x-text="'Tax (' + taxRate + '%)'"></dt><dd x-text="format(taxMinor)"></dd></div>
                        <div class="np-di-total"><dt>Invoice total</dt><dd x-text="format(totalMinor)"></dd></div>
                    </dl>
                    <div class="np-di-required">
                        <p class="np-di-muted" x-text="'Required payment (' + depositPercent + '%)'"></p>
                        <strong x-text="format(requiredMinor)"></strong>
                        <p class="np-di-muted mt-1" x-text="'Remaining balance: ' + format(totalMinor-requiredMinor)"></p>
                    </div>
                    <div class="np-di-summary-actions">
                        <button type="submit" class="btn btn-navy" name="intent" value="preview">Preview invoice</button>
                        <button type="submit" class="btn btn-white" name="intent" value="save">Save draft</button>
                    </div>
                    </section>
                    <p class="np-di-muted mt-3">No order is created until the required payment is confirmed.</p>
                </aside>
            </div>
        </form>
    </div>
</x-layouts.admin>
