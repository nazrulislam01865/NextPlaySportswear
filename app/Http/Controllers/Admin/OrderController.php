<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Orders\UpdateOrderRequest;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\Integrations\FlowTrack\FlowTrackOrderSyncManager;
use App\Services\Order\OrderWorkflowService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderController extends Controller
{
    public function __construct(
        private readonly OrderWorkflowService $workflow,
        private readonly FlowTrackOrderSyncManager $flowTrackSync,
    ) {
    }

    public function index(Request $request): View
    {
        $orders = Order::query()->with('user');
        $hasFlowTrackSync = Schema::hasColumn('orders', 'flowtrack_sync_status');
        $hasDirectInvoice = Schema::hasColumn('orders', 'direct_invoice_id');

        $directSales = $request->query('source') === 'direct_invoice';
        if ($directSales) {
            abort_unless($hasDirectInvoice, 404);
            $orders->whereNotNull('direct_invoice_id');
        }


        if ($search = trim((string) $request->query('q'))) {
            $orders->where(function ($query) use ($search): void {
                $query->where('order_number', 'like', '%'.$search.'%')
                    ->orWhere('customer_email', 'like', '%'.$search.'%')
                    ->orWhere('customer_name', 'like', '%'.$search.'%');
            });
        }

        if ($status = $request->query('status')) {
            if (array_key_exists($status, config('commerce.order_statuses', []))) {
                $orders->where('status', $status);
            }
        }

        if ($paymentStatus = $request->query('payment_status')) {
            if (array_key_exists($paymentStatus, config('commerce.payment_statuses', []))) {
                $orders->where('payment_status', $paymentStatus);
            }
        }

        if ($hasFlowTrackSync && ($syncStatus = trim((string) $request->query('flowtrack_sync_status')))) {
            if (array_key_exists($syncStatus, FlowTrackOrderSyncManager::statuses())) {
                $orders->where('flowtrack_sync_status', $syncStatus);
            }
        }

        return view($directSales ? 'admin.orders.direct-index' : 'admin.orders.index', [
            'orders' => $orders->latest('placed_at')->paginate($this->adminPerPage(25))->withQueryString(),
            'orderStatuses' => config('commerce.order_statuses', []),
            'paymentStatuses' => config('commerce.payment_statuses', []),
            'flowTrackSyncStatuses' => FlowTrackOrderSyncManager::statuses(),
            'hasFlowTrackSync' => $hasFlowTrackSync,
            'hasDirectInvoice' => $hasDirectInvoice,
        ]);
    }

    public function show(Order $order, Request $request): View
    {
        if ($request->query('view') === 'direct') {
            abort_unless($order->direct_invoice_id !== null, 404);
        }

        $currentArtworkProofs = \App\Models\ArtworkProof::query()->current()
            ->where('artwork_proofs.order_id', $order->id)->with(['messages'])->get();
        try {
            $financial = $order->financialState();
        } catch (\App\Payments\Exceptions\PaymentGatewayException) {
            $financial = null; // preserve operations access; financial inconsistency needs review.
        }

        return view('admin.orders.show', [
            'currentArtworkProofs' => $currentArtworkProofs,
            'financial' => $financial,
            'order' => $order->load([
                'user',
                'items',
                'payments',
                'histories.actor',
                'shipments.items.orderItem',
                'changeRequests.user',
                'returnRequests.items.orderItem',
                'returnRequests.refunds.creditNote',
                'downloads',
                'artworkProofs.orderItem',
                'artworkProofs.messages',
            ]),
            'orderStatuses' => collect(config('commerce.order_statuses', []))
                ->reject(fn (string $label, string $status): bool => $status !== $order->status
                    && in_array($status, ['pending_payment', 'payment_review', 'payment_failed', 'quote_invoice_requested'], true))
                ->all(),
            'fulfillmentStatuses' => config('commerce.fulfillment_statuses', []),
            'shipmentStatuses' => config('commerce.shipment_statuses', []),
            'hasFlowTrackSync' => Schema::hasColumn('orders', 'flowtrack_sync_status'),
        ]);
    }

    public function artwork(Request $request, Order $order, OrderItem $orderItem, int $artworkIndex): StreamedResponse
    {
        abort_unless((int) $orderItem->order_id === (int) $order->id, 404);

        $artwork = $orderItem->artworkFiles()[$artworkIndex] ?? null;
        abort_unless(is_array($artwork) && filled($artwork['path'] ?? null), 404);

        $path = (string) $artwork['path'];
        abort_unless(\App\Support\OrderArtworkPreview::underPrefix($path, 'customer-artwork/'), 404);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404, 'The uploaded artwork file could not be found.');

        $originalName = basename((string) ($artwork['original_name'] ?? 'artwork-file'));
        $safeName = str_replace(["\r", "\n", '"'], '', $originalName);
        $type = \App\Support\PrivateFileType::detect($disk, $path);
        $inline = ! $request->boolean('download')
            && (\App\Support\OrderArtworkPreview::allowsDetectedMime($type) || $type === 'application/pdf');
        $mimeType = $inline ? $type : 'application/octet-stream';

        $stream = $disk->readStream($path);
        abort_if($stream === false, 404);

        $disposition = $inline ? 'inline' : 'attachment';

        return response()->stream(function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }
        }, 200, [
            'Content-Type' => $mimeType,
            'Content-Disposition' => $disposition.'; filename="'.$safeName.'"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Content-Security-Policy' => "sandbox; default-src 'none'; style-src 'unsafe-inline'; img-src data:",
        ]);
    }

    public function personalizationFile(Order $order, OrderItem $orderItem, int $fileIndex): StreamedResponse
    {
        abort_unless((int) $orderItem->order_id === (int) $order->id, 404);
        $files = array_values((array) data_get($orderItem->customization, 'personalization_files', []));
        $file = $files[$fileIndex] ?? null;
        abort_unless(is_array($file) && \App\Support\OrderArtworkPreview::underPrefix((string) ($file['path'] ?? ''), 'customer-personalization/'), 404);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($file['path']), 404);
        $stream = $disk->readStream($file['path']);
        abort_if($stream === false, 404);
        $name = str_replace(["\r", "\n", '"'], '', basename((string) ($file['original_name'] ?? 'personalization-file')));
        return response()->stream(function () use ($stream): void {
            try { fpassthru($stream); } finally { if (is_resource($stream)) fclose($stream); }
        }, 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function approve(Request $request, Order $order): RedirectResponse
    {
        $admin = $request->user('admin');
        abort_unless($admin?->canManageOrders(), 403, 'Order management access is required.');

        $this->workflow->approveAfterPayment($order, $admin);

        return back()->with('status', 'Order approved and moved to Design Review.');
    }

    public function retryFlowTrackSync(Request $request, Order $order): RedirectResponse
    {
        abort_unless($request->user('admin')?->canManageOrders(), 403, 'Order management access is required.');

        if (! Schema::hasColumn('orders', 'flowtrack_sync_status')) {
            return back()->withErrors([
                'flowtrack' => 'FlowTrack sync tracking is not installed yet. Run the pending database migrations first.',
            ]);
        }

        if ($order->flowtrack_sync_status === FlowTrackOrderSyncManager::STATUS_SYNCING) {
            return back()->with('status', 'FlowTrack synchronization is already in progress.');
        }

        $this->flowTrackSync->dispatch($order);
        $order->refresh();

        if ($order->flowtrack_sync_status === FlowTrackOrderSyncManager::STATUS_FAILED) {
            return back()->withErrors([
                'flowtrack' => $order->flowtrack_sync_error ?: 'FlowTrack synchronization could not be started.',
            ]);
        }

        if ($order->flowtrack_sync_status === FlowTrackOrderSyncManager::STATUS_DISABLED) {
            return back()->with('status', 'FlowTrack integration is disabled. The order remains safely stored in NextPlay.');
        }

        return back()->with('status', 'FlowTrack synchronization has been queued or completed successfully.');
    }

    public function updateNote(Request $request, Order $order): RedirectResponse
    {
        $admin = $request->user('admin');
        abort_unless($admin?->canAdmin('orders.view') && $admin->canAdmin('orders.manage'), 403);
        $redirect = redirect()->route('admin.orders.show',$order);
        try {
            $data = $request->validate([
                'admin_note' => ['present','nullable','string','max:3000'],
                ...\App\Support\Payments\AdminFinancialWriteGuard::requestRules(),
            ]);
        } catch (ValidationException $error) {
            // Admin background JSON requests can replace the session's previous
            // URL; always return to the actual order and retain only note input.
            $oldNote = $request->input('admin_note');
            $oldInput = $request->has('admin_note') && (is_string($oldNote) || $oldNote === null)
                ? ['admin_note'=>$oldNote] : [];
            return $redirect->withErrors($error->errors())->withInput($oldInput);
        }

        DB::transaction(function () use ($order,$data): void {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            // No status, quantity, payment, fulfillment, notification email or
            // integration workflow may run on this note-only operation.
            $locked->update(['admin_note'=>$data['admin_note']]);
        });

        return $redirect->with('status','Internal note updated.');
    }

    public function update(UpdateOrderRequest $request, Order $order): RedirectResponse
    {
        $this->workflow->updateOrder(
            $order,
            $request->user('admin'),
            $request->validated(),
        );

        // Admin pages send Referrer-Policy: no-referrer, so back() cannot use the
        // Referer header and falls back to the session's stored previous URL, which
        // a background/new-tab GET (e.g. viewing an artwork proof file) can replace.
        // Redirect to the order explicitly so Save always returns here.
        return redirect()
            ->route('admin.orders.show', $order)
            ->with('status', 'Order status updated.');
    }
}
