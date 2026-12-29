<?php

namespace App\Http\Controllers\Storefront\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Storefront\Orders\CancelOrderRequest;
use App\Http\Requests\Storefront\Orders\ChangeOrderRequest;
use App\Http\Requests\Storefront\Orders\PayOrderRequest;
use App\Http\Requests\Storefront\Orders\ReorderRequest;
use App\Models\ArtworkProof;
use App\Models\Order;
use App\Models\OrderDownload;
use App\Models\OrderItem;
use App\Models\OrderShipment;
use App\Services\Order\OrderPdfService;
use App\Services\Order\OrderWorkflowService;
use App\Services\Payments\PaymentOrchestrator;
use App\Services\Payments\PaymentMethodService;
use App\Payments\Exceptions\PaymentGatewayException;
use App\Services\Storefront\CustomerAccountService;
use App\Services\Storefront\CustomerOrderActions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpFoundation\Response;

class OrderCenterController extends Controller
{
    public function __construct(
        private readonly CustomerAccountService $accounts,
        private readonly OrderWorkflowService $workflow,
        private readonly OrderPdfService $pdf,
        private readonly PaymentOrchestrator $payments,
        private readonly PaymentMethodService $paymentMethods,
    ) {
    }

    public function dashboard(Request $request): View
    {
        return $this->index($request);
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $owned = $user->orders()->reorder();
        $delivered = ['completed', 'delivered'];
        $closed = [...$delivered, 'cancelled'];
        $metrics = [
            'all' => (clone $owned)->count(),
            'open' => (clone $owned)->whereNotIn('status', $closed)->count(),
            'actions' => CustomerOrderActions::countFor($user),
            'delivered' => (clone $owned)->whereIn('status', $delivered)->count(),
        ];
        // The storefront has one current shopping cart, not a separate draft-order database.
        $draft = $user->activeShoppingCart()->withCount('items')->first();
        $draftCount = $draft && $draft->items_count > 0 ? 1 : 0;
        $tab = $request->query('tab');
        $tab = in_array($tab, ['open', 'actions', 'delivered', 'drafts'], true) ? $tab : 'all';
        $orders = (clone $owned)->with(['items', 'artworkProofs' => fn ($q) => $q->current()
            ->where('artwork_proofs.status', ArtworkProof::PENDING)->orderBy('artwork_proofs.id')]);
        match ($tab) {
            'open' => $orders->whereNotIn('status', $closed),
            'actions' => $orders->where(fn ($q) => CustomerOrderActions::apply($q, (int) $user->id)),
            'delivered' => $orders->whereIn('status', $delivered),
            'drafts' => $orders->whereRaw('1 = 0'),
            default => null,
        };
        if ($search = trim($request->string('q')->toString())) {
            $orders->where(function ($query) use ($search): void {
                $query->where('order_number', 'like', '%'.$search.'%')
                    ->orWhereHas('items', fn ($items) => $items->where('product_name', 'like', '%'.$search.'%'));
            });
        }
        if ($status = $request->string('status')->toString()) {
            if (array_key_exists($status, config('commerce.order_statuses', []))) {
                $orders->where('status', $status);
            }
        }
        if ($payment = $request->string('payment_status')->toString()) {
            if (array_key_exists($payment, config('commerce.payment_statuses', []))) {
                $orders->where('payment_status', $payment);
            }
        }

        $period = (string) $request->query('period', '');
        if ($period === '30') {
            $orders->where('placed_at', '>=', now()->subDays(30));
        } elseif ($period === '90') {
            $orders->where('placed_at', '>=', now()->subDays(90));
        } elseif ($period === 'year') {
            $orders->where('placed_at', '>=', now()->startOfYear());
        }

        $sort = (string) $request->query('sort', 'recent');
        match ($sort) {
            'oldest' => $orders->orderBy('placed_at')->orderBy('id'),
            'total_high' => $orders->orderByDesc('grand_total')->orderByDesc('id'),
            'total_low' => $orders->orderBy('grand_total')->orderByDesc('id'),
            default => $orders->orderByDesc('placed_at')->orderByDesc('id'),
        };

        return $this->view('storefront.account.orders.index', $request, [
            'orders' => $orders->paginate(10)->withQueryString(),
            'metrics' => $metrics, 'tab' => $tab, 'draftCount' => $draftCount,
            'orderStatuses' => config('commerce.order_statuses', []),
            'paymentStatuses' => config('commerce.payment_statuses', []),
            'periodOptions' => [
                '30' => 'Last 30 Days',
                '90' => 'Last 90 Days',
                'year' => 'This Year',
            ],
            'sortOptions' => [
                'recent' => 'Most Recent',
                'oldest' => 'Oldest',
                'total_high' => 'Highest Total',
                'total_low' => 'Lowest Total',
            ],
        ], 'My Orders');
    }

    public function show(Request $request, Order $order, \App\Services\Artwork\ArtworkProofService $artwork): View
    {
        $this->authorize('view', $order);
        $order->load(['items','histories','shipments.items.orderItem','changeRequests','returnRequests.items.orderItem','refunds.creditNote','creditNotes','downloads']);

        $reviewProofs = $artwork->currentForCustomerOrder($request->user()->id, $order->id);
        // Direct invoices carry the originally uploaded artwork in the immutable
        // order-item snapshot. It is distinct from a published designer proof.
        $uploadedArtworkItems = $order->direct_invoice_id
            ? $order->items->filter(fn (OrderItem $item) => $item->artworkFiles() !== [])
            : collect();
        $directInvoiceUrl = null;
        $customer = $request->user();
        if ($order->direct_invoice_id && $customer?->hasVerifiedEmail()) {
            $number = \App\Models\DirectInvoice::query()->whereKey($order->direct_invoice_id)
                ->where('user_id', $customer->id)->whereNotNull('issued_at')->whereNull('cancelled_at')->value('number');
            if ($number) {
                $directInvoiceUrl = route('direct-invoices.show', ['number' => $number]);
            }
        }
        return $this->view('storefront.account.orders.show', $request, compact('order', 'reviewProofs', 'directInvoiceUrl', 'uploadedArtworkItems'), 'Order '.$order->order_number);
    }

    public function configurationFile(Order $order, OrderItem $orderItem, string $kind, int $fileIndex): StreamedResponse
    {
        [$path, $file] = $this->resolveConfigurationFile($order, $orderItem, $kind, $fileIndex);

        $name = str_replace(["\r", "\n", '"'], '', basename((string) ($file['original_name'] ?? 'attachment')));
        return Storage::disk('local')->download($path, $name ?: 'attachment', [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Inline thumbnail for uploaded order artwork. Repeats every ownership and
     * storage check of the download, then serves the file only when its real
     * content is an allow-listed raster image (never SVG, PDF, HTML or unknown).
     */
    public function configurationFilePreview(Order $order, OrderItem $orderItem, int $fileIndex): StreamedResponse
    {
        [$path] = $this->resolveConfigurationFile($order, $orderItem, 'artwork', $fileIndex);

        $disk = Storage::disk('local');
        $mime = \App\Support\PrivateFileType::detect($disk, $path);
        abort_unless(\App\Support\OrderArtworkPreview::allowsDetectedMime($mime), 404);

        return $disk->response($path, 'preview', [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function resolveConfigurationFile(Order $order, OrderItem $orderItem, string $kind, int $fileIndex): array
    {
        $this->authorize('view', $order);
        abort_unless((int) $orderItem->order_id === (int) $order->id, 404);
        abort_unless(in_array($kind, ['artwork', 'personalisation'], true), 404);

        $files = $kind === 'artwork'
            ? $orderItem->artworkFiles()
            : array_values((array) data_get($orderItem->customization, 'personalization_files', []));
        $file = $files[$fileIndex] ?? null;
        $prefix = $kind === 'artwork' ? 'customer-artwork/' : 'customer-personalization/';
        $path = is_array($file) ? (string) ($file['path'] ?? '') : '';
        abort_unless(\App\Support\OrderArtworkPreview::underPrefix($path, $prefix), 404);
        abort_unless(Storage::disk('local')->exists($path), 404);

        return [$path, $file];
    }

    public function pay(Request $request, Order $order): View|RedirectResponse
    {
        $this->authorize('view', $order);
        if (! $order->canPay()) return redirect()->route('account.orders.show', $order)->with('status', 'This order does not currently require payment.');
        try {
            $installment = null;
            if (config('payments.installments.enabled', false)) {
                app(\App\Services\Payments\ApprovedInstallmentService::class)->ensureForOrder($order);
                $installment = app(\App\Services\Payments\ApprovedInstallmentService::class)->nextDue($order);
            }
            $dueAmount = $installment
                ? \App\Payments\Money::fromMinor((int) $installment->amount_minor, (string) $order->currency)
                : $order->outstandingAmount();
        } catch (PaymentGatewayException $exception) {
            return redirect()->route('account.orders.show', $order)->withErrors(['payment_method' => $exception->getMessage()]);
        }
        return $this->view('storefront.account.orders.pay', $request, [
            'order' => $order->load('items'),
            'installment' => $installment,
            'paymentOptions' => $installment
                ? collect($this->paymentMethods->availableMethods(['total' => $dueAmount, 'currency' => $order->currency], $request->user(), existingOrder: true))->where('provider', 'stripe')->values()->all()
                : $this->paymentMethods->availableMethods(['total' => $dueAmount, 'currency' => $order->currency], $request->user(), existingOrder: true),
            'retryMode' => false,
        ], 'Pay for Order');
    }

    public function retry(Request $request, Order $order): View|RedirectResponse
    {
        $this->authorize('view', $order);
        if (! $order->canPay()) return redirect()->route('account.orders.show', $order)->with('status', 'This order is not eligible for another payment attempt.');
        try {
            $installment = null;
            if (config('payments.installments.enabled', false)) {
                app(\App\Services\Payments\ApprovedInstallmentService::class)->ensureForOrder($order);
                $installment = app(\App\Services\Payments\ApprovedInstallmentService::class)->nextDue($order);
            }
            $dueAmount = $installment
                ? \App\Payments\Money::fromMinor((int) $installment->amount_minor, (string) $order->currency)
                : $order->outstandingAmount();
        } catch (PaymentGatewayException $exception) {
            return redirect()->route('account.orders.show', $order)->withErrors(['payment_method' => $exception->getMessage()]);
        }
        return $this->view('storefront.account.orders.retry-payment', $request, [
            'order' => $order->load(['items','payments' => fn ($q) => $q->latest()]),
            'installment' => $installment,
            'paymentOptions' => $installment
                ? collect($this->paymentMethods->availableMethods(['total' => $dueAmount, 'currency' => $order->currency], $request->user(), existingOrder: true))->where('provider', 'stripe')->values()->all()
                : $this->paymentMethods->availableMethods(['total' => $dueAmount, 'currency' => $order->currency], $request->user(), existingOrder: true),
            'retryMode' => true,
        ], 'Retry Failed Payment');
    }

    public function storePayment(PayOrderRequest $request, Order $order): RedirectResponse
    {
        $data = $request->validated();

        try {
            $handoff = $this->payments->initiateOrderPayment(
                $order,
                (string) $data['payment_method'],
                (string) $data['idempotency_key'],
            );
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors())->withInput();
        } catch (PaymentGatewayException $exception) {
            return back()->withErrors(['payment_method' => $exception->getMessage()])->withInput();
        }

        if ($handoff->requiresRedirect()) {
            return redirect()->away((string) $handoff->url);
        }

        return redirect()->route('account.orders.show', $order)
            ->with('status', 'Payment request recorded and waiting for manual review.');
    }

    public function reorder(Request $request, Order $order): View
    {
        $this->authorize('view', $order);
        return $this->view('storefront.account.orders.reorder', $request, ['order' => $order->load('items')], 'Order Again');
    }

    public function storeReorder(ReorderRequest $request, Order $order): RedirectResponse
    {
        $count = $this->workflow->reorder($order, $request->validated());
        return redirect()->route('cart.index')->with('status', $count.' product selection(s) were added. Review current pricing, availability, sizes, roster, and artwork before checkout.');
    }

    public function cancel(Request $request, Order $order): View|RedirectResponse
    {
        $this->authorize('view', $order);
        if (! $order->canRequestCancellation()) return redirect()->route('account.orders.show', $order)->withErrors(['order' => 'Cancellation is no longer available or a request is already pending.']);
        return $this->view('storefront.account.orders.cancel', $request, ['order' => $order->load('items')], 'Cancel Order Request');
    }

    public function storeCancel(CancelOrderRequest $request, Order $order): RedirectResponse
    {
        $change = $this->workflow->createCancellationRequest($order, $request->user(), $request->validated());
        return redirect()->route('account.orders.show', $order)->with('status', 'Cancellation request '.$change->request_number.' was submitted for review.');
    }

    public function change(Request $request, Order $order): View|RedirectResponse
    {
        $this->authorize('view', $order);
        if (! $order->canRequestChange()) return redirect()->route('account.orders.show', $order)->withErrors(['order' => 'Changes are no longer available or a request is already pending.']);
        return $this->view('storefront.account.orders.change', $request, ['order' => $order->load('items')], 'Change Order Request');
    }

    public function storeChange(ChangeOrderRequest $request, Order $order): RedirectResponse
    {
        $change = $this->workflow->createChangeRequest($order, $request->user(), $request->validated());
        return redirect()->route('account.orders.show', $order)->with('status', 'Change request '.$change->request_number.' was submitted. Production details are unchanged until approval.');
    }

    public function shipments(Request $request, Order $order): View
    {
        $this->authorize('view', $order);
        return $this->view('storefront.account.orders.shipments', $request, ['order' => $order->load(['items','shipments.items.orderItem'])], 'Partial & Split Shipments');
    }

    public function shipment(Request $request, Order $order, OrderShipment $shipment): View
    {
        $this->authorize('view', $order);
        abort_unless($shipment->order_id === $order->id, 404);
        $this->authorize('view', $shipment);
        return $this->view('storefront.account.orders.shipment', $request, ['order' => $order, 'shipment' => $shipment->load('items.orderItem')], 'Shipment Details');
    }

    public function invoice(Request $request, Order $order): View
    {
        $this->authorize('view', $order);
        abort_if($order->awaitingQuotePrice(), 409, 'The final invoice has not been issued yet.');
        return $this->view('storefront.account.orders.invoice', $request, [
            'order' => $order->load('items'),
            'downloadUrl' => URL::temporarySignedRoute('account.orders.invoice.download', now()->addMinutes(10), ['order' => $order]),
        ], 'Secure Invoice');
    }

    public function downloadInvoice(Request $request, Order $order): Response
    {
        $this->authorize('view', $order);
        abort_if($order->awaitingQuotePrice(), 409, 'The final invoice has not been issued yet.');
        return response($this->pdf->invoice($order), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="invoice-'.$order->order_number.'.pdf"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function downloads(Request $request): View
    {
        $downloads = OrderDownload::query()
            ->with('order')
            ->whereHas('order', fn ($query) => $query->where('user_id', $request->user()->id))
            ->latest()->paginate(20);

        return $this->view('storefront.account.orders.downloads', $request, compact('downloads'), 'Order Downloads');
    }

    public function download(Request $request, OrderDownload $download): StreamedResponse
    {
        $this->authorize('download', $download);

        $locked = DB::transaction(function () use ($download): OrderDownload {
            $record = OrderDownload::query()->lockForUpdate()->findOrFail($download->id);
            abort_unless($record->isAvailable(), 410, 'This download is no longer available.');
            abort_unless(Storage::disk('local')->exists($record->file_path), 404);
            $record->increment('download_count');

            return $record;
        });

        return Storage::disk('local')->download($locked->file_path, $locked->original_name, [
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function view(string $view, Request $request, array $data, string $title): View
    {
        return view($view, array_merge($data, [
            'account' => $this->accounts->dashboard($request->user()),
            'navigation' => $this->accounts->accountNavigation(),
            'seo' => ['title' => $title.' | NextPlay Sportswear', 'description' => 'Secure customer order management for payments, shipments, returns, refunds, invoices, and downloads.', 'robots' => 'noindex, nofollow'],
        ]));
    }
}
