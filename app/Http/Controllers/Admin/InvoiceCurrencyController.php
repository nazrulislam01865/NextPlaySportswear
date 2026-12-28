<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\InvoiceCurrency;
use App\Models\DirectInvoice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Validation\ValidationException;

final class InvoiceCurrencyController extends Controller
{
    public function index(): View
    {
        abort_unless(auth('admin')->user()?->canAdmin('invoice_currencies.view'), 403);
        return view('admin.invoice-currencies.index', [
            'currencies'=>InvoiceCurrency::query()->whereIn('code',DirectInvoice::CURRENCIES)->ordered()->get(),
            'canManage'=>(bool) auth('admin')->user()?->canAdmin('invoice_currencies.manage'),
            'settlementCurrency'=>strtoupper((string) config('payments.gateways.stripe.currency')),
        ]);
    }

    public function update(Request $request, InvoiceCurrency $invoiceCurrency): RedirectResponse
    {
        abort_unless(auth('admin')->user()?->canAdmin('invoice_currencies.view') && auth('admin')->user()?->canAdmin('invoice_currencies.manage'), 403);
        abort_unless(in_array($invoiceCurrency->code, DirectInvoice::CURRENCIES,true),404);
        try {
            $data = $request->validate(['is_active'=>['required','boolean'], 'sort_order'=>['required','integer','min:0','max:9999']]);
        } catch (ValidationException $error) {
            return redirect()->route('admin.invoice-currencies.index')->withErrors($error->errors())
                ->withInput([...$request->only('is_active','sort_order'), '_currency_row'=>$invoiceCurrency->code]);
        }
        $invoiceCurrency->update($data);

        return redirect()->route('admin.invoice-currencies.index')->with('status', 'Invoice currency updated. Issued invoices and payment gateway settings are unchanged.');
    }
}
