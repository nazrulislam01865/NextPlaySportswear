<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PaymentMethod;
use App\Models\InvoiceCurrency;
use App\Payments\PaymentGatewayManager;
use App\Payments\StripeIdentity;
use App\Payments\StripePresentmentCurrencies;
use Illuminate\View\View;

class PaymentMethodController extends Controller
{
    public function __construct(private readonly PaymentGatewayManager $gateways)
    {
    }

    public function index(): View
    {
        return view('admin.payment-methods.index', [
            'methods' => PaymentMethod::query()->orderBy('sort_order')->latest()->paginate($this->adminPerPage(20))->withQueryString(),
            'gatewayStatuses' => $this->gateways->statuses(),
            'stripeCurrencies' => StripePresentmentCurrencies::allowed(),
            'enabledMasterCurrencies' => InvoiceCurrency::query()->active()->orderBy('storefront_sort_order')->pluck('code')->all(),
            'stripeMode' => StripeIdentity::apiMode(),
            'storefrontCheckoutEnabled' => (bool) config('storefront.checkout_enabled', false),
            'directInvoiceEnabled' => (bool) config('direct-invoices.enabled', false),
        ]);
    }

    // Retain the route names for compatibility, but deny all administrator
    // configuration writes and editing screens including super-admin access.
    public function create(): never
    {
        abort(403, 'Payment method configuration is read-only for NextPlay administrators.');
    }

    public function store(): never
    {
        abort(403, 'Payment method configuration is read-only for NextPlay administrators.');
    }

    public function edit(PaymentMethod $paymentMethod): never
    {
        abort(403, 'Payment method configuration is read-only for NextPlay administrators.');
    }

    public function update(PaymentMethod $paymentMethod): never
    {
        abort(403, 'Payment method configuration is read-only for NextPlay administrators.');
    }

    public function destroy(PaymentMethod $paymentMethod): never
    {
        abort(403, 'Payment method configuration is read-only for NextPlay administrators.');
    }
}
