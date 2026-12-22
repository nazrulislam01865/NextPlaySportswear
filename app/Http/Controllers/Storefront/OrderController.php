<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Artwork\ArtworkProofService;
use App\Http\Requests\Storefront\Order\TrackOrderRequest;
use App\Services\Order\OrderExperienceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function __construct(private readonly OrderExperienceService $orders)
    {
    }

    public function confirmation(Request $request): View
    {
        // Resolve only this authenticated customer's order and refresh payment status
        // from the database. Never trust a success URL or a stale session snapshot.
        $number = $request->query('order');
        $order = is_string($number) && trim($number) !== ''
            ? $this->orders->ownedOrder(number: trim($number))
            : $this->orders->currentOrder();

        if (($order['payment_status'] ?? null) !== 'paid') {
            return $this->paymentVerificationView();
        }

        $view = (bool) data_get($order, 'information.referral_offer.applied', false)
            ? 'storefront.referral.confirmation'
            : 'storefront.orders.confirmation';

        return $this->view($view, $order, [
            'title' => 'Order Confirmation | NextPlay Sportswear',
            'description' => 'Order confirmation and next steps for your custom sportswear order.',
            'robots' => 'noindex, nofollow',
        ]);
    }

    public function paymentSuccess(Request $request): View
    {
        $order = $this->orders->currentOrder();
        if (($order['payment_status'] ?? null) !== 'paid') {
            return $this->paymentVerificationView();
        }

        return $this->view('storefront.orders.payment-success', $order, [
            'title' => 'Payment Success | NextPlay Sportswear',
            'description' => 'Secure payment return page for custom sportswear checkout.',
            'robots' => 'noindex, nofollow',
        ]);
    }

    public function paymentFailed(Request $request): View
    {
        $order = $this->orders->currentOrder();
        if (($order['payment_status'] ?? null) !== 'failed') {
            return $this->paymentVerificationView();
        }

        return $this->view('storefront.orders.payment-failed', $order, [
            'title' => 'Payment Failed | NextPlay Sportswear',
            'description' => 'Payment issue recovery page for custom sportswear checkout.',
            'robots' => 'noindex, nofollow',
        ]);
    }

    public function details(?string $orderNumber = null): View|RedirectResponse
    {
        $order = $this->orders->orderForNumber($orderNumber, allowDemo: false);

        if (! is_array($order)) {
            return redirect()->route('orders.track')->withErrors([
                'order_number' => 'Sign in to the account that placed this order to view its private details.',
            ]);
        }

        return $this->view('storefront.orders.details', $order, [
            'title' => 'Order Details | NextPlay Sportswear',
            'description' => 'Detailed order page for custom sportswear order information, production status, and invoice access.',
            'robots' => 'noindex, nofollow',
        ]);
    }

    public function tracking(Request $request, ArtworkProofService $artwork): View
    {
        $order = $this->orders->trackedOrder();
        $customer = $request->user('web');
        // Number and email verify tracking only. Never expose proof metadata or a
        // private proof link until the verified customer also owns this exact order.
        $isOwner = $order && $customer?->isCustomer() && $customer->is_active && $customer->hasVerifiedEmail()
            && Order::query()->whereKey($order['id'])->where('user_id', $customer->id)->exists();
        $proofs = $isOwner ? $artwork->currentForCustomerOrder($customer->id, $order['id']) : collect();

        $detailsUrl = $isOwner ? route('account.orders.show', ['order' => $order['order_number']]) : null;
        $order = $order && ! $isOwner ? $this->orders->guestTrackingSummary($order) : $order;

        return $this->view('storefront.orders.tracking', $order, [
            'title' => 'Track Order | NextPlay Sportswear',
            'description' => 'Track custom sportswear production, design review, shipping, and delivery status.',
            'robots' => 'noindex, nofollow',
        ], allowDemo: false)->with([
            'reviewProofs' => $proofs,
            'reviewOwner' => (bool) $isOwner,
            'detailsUrl' => $detailsUrl,
        ]);
    }

    public function lookup(TrackOrderRequest $request): RedirectResponse
    {
        $order = $this->orders->lookupForTracking($request->validated());

        if (! is_array($order)) {
            return back()
                ->withInput($request->safe()->only(['order_number', 'email']))
                ->withErrors(['order_number' => 'We could not verify that order. Check the order number and email, then try again.']);
        }

        return redirect()->route('orders.track')->with('status', 'Order verified securely.');
    }

    public function invoice(?string $orderNumber = null): View|RedirectResponse
    {
        $order = $this->orders->orderForNumber($orderNumber, allowDemo: false);

        if (! is_array($order)) {
            return redirect()->route('orders.track')->withErrors([
                'order_number' => 'Sign in to the account that placed this order to view its invoice.',
            ]);
        }

        return $this->view('storefront.orders.invoice', $order, [
            'title' => 'Invoice | NextPlay Sportswear',
            'description' => 'Invoice preview and print page for custom sportswear orders.',
            'robots' => 'noindex, nofollow',
        ]);
    }

    private function paymentVerificationView(): View
    {
        return view('storefront.payments.verifying', [
            'provider' => 'your payment provider',
            'message' => 'Open your account to review your orders and their current payment status.',
            'seo' => [
                'title' => 'Payment Verification | NextPlay Sportswear',
                'description' => 'Secure payment verification status.',
                'robots' => 'noindex, nofollow',
            ],
        ]);
    }

    private function view(string $view, ?array $order, array $seo, bool $allowDemo = true): View
    {
        return view($view, array_merge($this->orders->pageData($order, $allowDemo), [
            'seo' => $seo,
        ]));
    }
}
