<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ArtworkProof;
use App\Services\Email\TransactionalEmailManager;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\Artwork\ArtworkProofService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ArtworkProofController extends Controller
{
    public function __construct(
        private readonly ArtworkProofService $proofs,
        private readonly TransactionalEmailManager $emails,
    )
    {
    }

    public function index(Request $request): View
    {
        abort_unless($request->user('admin')?->canAdmin('orders.view'), 403);

        // Latest proof per order item: a review queue, not a history dump.
        $query = ArtworkProof::query()->current()
            ->with([
                'order:id,order_number,customer_name,customer_email,status,payment_status',
                'orderItem:id,order_id,product_name,quantity',
            ]);

        $status = (string) $request->query('status', '');
        if (in_array($status, [ArtworkProof::PENDING, ArtworkProof::REVISION, ArtworkProof::APPROVED, ArtworkProof::REJECTED], true)) {
            $query->where('artwork_proofs.status', $status);
        }

        $search = trim((string) $request->query('q', ''));
        if ($search !== '') {
            $query->where(function ($query) use ($search): void {
                $query->where('artwork_proofs.design_name', 'like', '%'.$search.'%')
                    ->orWhereHas('order', fn ($orders) => $orders
                        ->where('order_number', 'like', '%'.$search.'%')
                        ->orWhere('customer_name', 'like', '%'.$search.'%')
                        ->orWhere('customer_email', 'like', '%'.$search.'%'))
                    ->orWhereHas('orderItem', fn ($items) => $items
                        ->where('product_name', 'like', '%'.$search.'%'));
            });
        }

        $canManageOrders = (bool) $request->user('admin')?->canManageOrders();
        // An item without a first proof cannot appear in the review queue yet.
        $awaitingFirstProof = $canManageOrders ? Order::query()
            ->select(['id', 'order_number'])
            ->whereNotNull('user_id')->whereNull('flowtrack_job_id')
            ->whereNotIn('status', ['cancelled', 'completed', 'shipped', 'delivered', 'refunded'])
            ->whereHas('items', fn ($items) => $items->whereDoesntHave('artworkProofs'))
            ->when($search !== '', fn ($orders) => $orders->where(function ($match) use ($search) {
                $match->where('order_number', 'like', '%'.$search.'%')
                    ->orWhere('customer_name', 'like', '%'.$search.'%')
                    ->orWhere('customer_email', 'like', '%'.$search.'%')
                    ->orWhereHas('items', fn ($items) => $items->where('product_name', 'like', '%'.$search.'%'));
            }))
            ->latest('id')->limit(8)->get() : collect();

        return view('admin.artwork-approvals.index', [
            'proofs' => $query->orderByDesc('artwork_proofs.created_at')
                ->orderByDesc('artwork_proofs.id')
                ->paginate($this->adminPerPage(20))->withQueryString(),
            'canManageOrders' => $canManageOrders,
            'awaitingFirstProof' => $awaitingFirstProof,
        ]);
    }

    public function store(Request $request, Order $order): RedirectResponse
    {
        $this->checkPermission($request);
        try {
            $data = $request->validate([
                'order_item_id' => ['required', 'integer', 'exists:order_items,id'],
                'design_name' => ['nullable', 'string', 'max:190'],
                'designer_notes' => ['nullable', 'string', 'max:3000'],
                'proof_source' => ['nullable', 'in:upload,invoice,saved'],
                'artwork_file_index' => ['required_if:proof_source,saved', 'nullable', 'integer', 'min:0', 'max:1000'],
                'proof_file' => ['required_unless:proof_source,invoice,saved', 'prohibited_if:proof_source,invoice,saved', 'file', 'mimes:jpeg,jpg,png,webp,pdf', 'max:20480'],
            ]);
            abort_if(filled($order->flowtrack_job_id), 422, 'Publish artwork from FlowTracker for linked orders.');
            $item = OrderItem::query()->where('order_id', $order->id)->findOrFail($data['order_item_id']);
            if (in_array($data['proof_source'] ?? 'upload', ['saved', 'invoice'], true)) {
                $result = $data['proof_source'] === 'invoice'
                    ? $this->proofs->publishInvoiceArtwork($order, $item, $data['design_name'] ?? null, $data['designer_notes'] ?? null)
                    : $this->proofs->publishSavedArtwork($order, $item, (int) $data['artwork_file_index'], $data['design_name'] ?? null, $data['designer_notes'] ?? null);
                $proof = $result['proof'];
                if (! $result['created']) {
                    return redirect()->route('admin.orders.show', $order)->withFragment('order-artwork-proofs')
                        ->with('status', 'The original artwork has already been published. Upload the revised file for a new version.');
                }
                try {
                    $this->emails->artworkProofPublished($proof);
                } catch (\Throwable $error) {
                    \Illuminate\Support\Facades\Log::warning('Invoice artwork proof notification needs attention.', ['proof_id' => $proof->id, 'type' => class_basename($error)]);
                    return redirect()->route('admin.orders.show', $order)->withFragment('order-artwork-proofs')
                        ->with('status', 'Artwork proof published. Email delivery requires attention; the customer can review it in their account.');
                }
            } else {
                $proof = $this->proofs->publish($order, $item, $request->file('proof_file'), $data['design_name'] ?? null, $data['designer_notes'] ?? null);
                $this->emails->artworkProofPublished($proof);
            }

            return redirect()->route('admin.orders.show', $order)->withFragment('order-artwork-proofs')
                ->with('status', 'Artwork proof v'.$proof->version.' published to the customer account.');
        } catch (ValidationException $error) {
            // Private admin responses omit Referer; a background JSON feed
            // must never replace the artwork drawer's return location.
            throw $error->redirectTo(route('admin.orders.show', $order).'#order-artwork-proofs');
        }
    }

    public function file(Request $request, Order $order, ArtworkProof $proof): StreamedResponse
    {
        abort_unless($request->user('admin')?->canAdmin('orders.view'), 403);
        abort_unless($proof->order_id === $order->id, 404);
        return $this->proofs->stream($proof, $request->query('type') === 'reference' ? 'reference' : 'proof', $request->boolean('download'));
    }

    public function reply(Request $request, Order $order, ArtworkProof $proof): RedirectResponse
    {
        $this->checkPermission($request);
        abort_unless($proof->order_id === $order->id, 404);
        abort_if(filled($order->flowtrack_job_id), 422, 'Reply from FlowTracker for linked orders.');
        // Each product can have a different artwork conversation. Bind the
        // validation state to the authorized route, not the last page visited
        // (a private thumbnail, for example) or a client-provided proof ID.
        $conversation = route('admin.orders.show', $order).'#order-artwork-conversation';
        try {
            $data = $request->validate(['message' => ['required', 'string', 'min:5', 'max:2000']]);
        } catch (ValidationException $error) {
            if ($request->expectsJson()) {
                throw $error;
            }
            $attempt = $request->input('message');

            return redirect()->to($conversation)
                ->withErrors($error->validator)
                ->withInput([
                    'artwork_reply_proof_id' => $proof->getKey(),
                    'message' => is_string($attempt) ? mb_substr($attempt, 0, 2000) : '',
                ]);
        }
        $proof->messages()->create(['sender_role' => 'designer', 'message' => $data['message']]);
        $this->emails->artworkProofMessage($proof, false);

        return redirect()->to($conversation)->with('status', 'Reply saved for the customer.');
    }

    private function checkPermission(Request $request): void
    {
        abort_unless($request->user('admin')?->canManageOrders(), 403, 'Order management permission is required.');
    }
}
