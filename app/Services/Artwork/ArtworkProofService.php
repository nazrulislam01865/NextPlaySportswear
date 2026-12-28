<?php

namespace App\Services\Artwork;

use App\Models\ArtworkProof;
use App\Models\DirectInvoice;
use App\Services\Invoices\DirectInvoiceEmailAttachments;
use Illuminate\Support\Str;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use App\Jobs\Shipping\RefreshHolidayOrderEta;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ArtworkProofService
{
    public function currentForCustomer(int $userId): Builder
    {
        return ArtworkProof::query()->current()->whereHas('order', fn (Builder $query) => $query->where('user_id', $userId));
    }

    /** Current private proof links for one order and one authenticated owner. */
    public function currentForCustomerOrder(int $userId, int $orderId): \Illuminate\Database\Eloquent\Collection
    {
        return $this->currentForCustomer($userId)
            ->where('artwork_proofs.order_id', $orderId)
            ->with('orderItem:id,product_name')->orderBy('artwork_proofs.order_item_id')
            ->orderBy('artwork_proofs.flowtrack_slot')->get();
    }

    public function latestForItem(int $orderItemId): ?ArtworkProof
    {
        return ArtworkProof::query()->where('order_item_id', $orderItemId)->latest('version')->first();
    }

    /**
     * Read-only source choices for the existing review drawer. The index is
     * the same server-owned order-item file index as its private download.
     */
    public function savedArtworkAvailability(Order $order, OrderItem $item): array
    {
        $result = ['available' => false, 'can_publish' => false, 'message' => null, 'files' => []];
        if ((int) $item->order_id !== (int) $order->id) {
            return $result;
        }
        $invoice = null;
        // The direct invoice gate also applies to newly uploaded revisions.
        // Ordinary upload policy remains the established existing one.
        if ($order->direct_invoice_id !== null) {
            try {
                $invoice = $this->assertLocalInvoiceReviewAllowed($order);
            } catch (ValidationException $error) {
                $result['message'] = $this->artworkValidationMessage($error);
                return $result;
            }
        } elseif ($order->trashed() || in_array($order->status, ['cancelled', 'completed'], true) || filled($order->flowtrack_job_id)) {
            $result['message'] = 'This order is closed or its artwork is managed by FlowTracker.';
            return $result;
        }
        $result['can_publish'] = true;
        $hasProofHistory = $order->relationLoaded('artworkProofs')
            ? $order->artworkProofs->contains(fn ($proof) => (int) $proof->order_item_id === (int) $item->id)
            : $item->artworkProofs()->exists();
        if ($hasProofHistory || $item->artworkFiles() === []) {
            return $result;
        }
        if (! $invoice) {
            try {
                $this->assertSavedArtworkReviewAllowed($order);
            } catch (ValidationException $error) {
                $result['message'] = $this->artworkValidationMessage($error);
                return $result;
            }
        }
        foreach ($item->artworkFiles() as $index => $artwork) {
            try {
                $source = $this->savedArtworkSource($order, $invoice, $item, $index, false);
                $result['files'][] = ['index' => $index, 'name' => $source['name'], 'size' => $source['size'], 'mime' => $source['mime']];
            } catch (ValidationException $error) {
                $result['message'] ??= $this->artworkValidationMessage($error);
            }
        }
        $result['available'] = $result['files'] !== [];
        if ($result['available']) $result['message'] = null;
        return $result;
    }

    public function invoiceArtworkAvailability(Order $order, OrderItem $item): array
    {
        return $this->savedArtworkAvailability($order, $item);
    }

    public function canUseInvoiceArtwork(Order $order, OrderItem $item): bool
    {
        return $order->direct_invoice_id !== null && $this->savedArtworkAvailability($order, $item)['available'];
    }

    /** Retain the earlier invoice-only form contract for stale admin tabs. */
    public function publishInvoiceArtwork(Order $order, OrderItem $item, ?string $designName, ?string $notes): array
    {
        if ($order->direct_invoice_id === null) {
            throw ValidationException::withMessages(['proof_file' => 'This order is not linked to a direct invoice.']);
        }
        return $this->publishSavedArtwork($order, $item, 0, $designName, $notes);
    }

    /**
     * Publish the first non-reference saved artwork file of each order item as a
     * first pending proof so the customer sees Review Artwork / Request Revision.
     * Best-effort and idempotent: per-item guards decide eligibility and any
     * already-published, FlowTrack-managed or ineligible item is skipped without
     * raising. Used at direct-invoice settlement and by the backfill command.
     *
     * @return array{published:int,skipped:int}
     */
    public function publishSavedArtworkForOrder(Order $order): array
    {
        $result = ['published' => 0, 'skipped' => 0];
        foreach ($order->items()->get() as $item) {
            $index = null;
            foreach ($item->artworkFiles() as $fileIndex => $file) {
                if (($file['purpose'] ?? 'artwork') !== 'reference') {
                    $index = $fileIndex;
                    break;
                }
            }
            if ($index === null) {
                continue;
            }
            try {
                $outcome = $this->publishSavedArtwork($order, $item, $index, null, null);
                $outcome['created'] ? $result['published']++ : $result['skipped']++;
            } catch (\Throwable) {
                $result['skipped']++;
            }
        }

        return $result;
    }

    /** Explicit first publication of an original, never an automatic approval. */
    public function publishSavedArtwork(Order $order, OrderItem $item, int $index, ?string $designName, ?string $notes): array
    {
        $storedPath = null;
        try {
            return DB::transaction(function () use ($order, $item, $index, $designName, $notes, &$storedPath): array {
                $lockedOrder = Order::query()->lockForUpdate()->findOrFail($order->id);
                $invoice = $this->assertSavedArtworkReviewAllowed($lockedOrder);
                $lockedItem = OrderItem::query()->where('order_id', $lockedOrder->id)->whereKey($item->id)->lockForUpdate()->firstOrFail();
                $source = $this->savedArtworkSource($lockedOrder, $invoice, $lockedItem, $index, true);
                $identity = $invoice ? 'invoice-source-'.$source['source_id'] : 'order-source-'.$index;
                $prefix = 'artwork-proofs/'.$lockedOrder->id.'/'.$lockedItem->id.'/'.$identity.'-'.$source['sha256'].'-';
                $prior = ArtworkProof::query()->where('order_item_id', $lockedItem->id)->orderBy('version')->first();
                if ($prior) {
                    // Repeated requests return the same already-published source;
                    // they can never manufacture a second artwork version or mail.
                    if ($prior->version === 1 && str_starts_with($prior->file_path, $prefix)) {
                        return ['proof' => $prior, 'created' => false];
                    }
                    throw ValidationException::withMessages(['proof_file' => 'This item already has artwork review history. Upload the actual revised artwork to publish another version.']);
                }

                $storedPath = $prefix.Str::uuid().'.'.pathinfo($source['name'], PATHINFO_EXTENSION);
                $disk = Storage::disk('local');
                try {
                    $copied = $disk->copy($source['path'], $storedPath)
                        && $disk->size($storedPath) === $source['size']
                        && hash_equals($source['sha256'], (string) @hash_file('sha256', $disk->path($storedPath)));
                } catch (\Throwable) {
                    $copied = false;
                }
                if (! $copied) {
                    throw ValidationException::withMessages(['proof_file' => 'The saved artwork could not be copied safely. Upload a valid artwork file instead.']);
                }

                $proof = ArtworkProof::create([
                    'order_id' => $lockedOrder->id,
                    'order_item_id' => $lockedItem->id,
                    'version' => 1,
                    'status' => ArtworkProof::PENDING,
                    'design_name' => $designName ?: $lockedItem->product_name,
                    'file_path' => $storedPath,
                    'original_name' => $source['name'],
                    'mime_type' => $source['mime'],
                    'file_size' => $source['size'],
                    'designer_notes' => $notes,
                ]);
                $this->queueHolidayEtaRefreshAfterCommit((int) $lockedOrder->id);
                return ['proof' => $proof, 'created' => true];
            });
        } catch (\Throwable $exception) {
            if ($storedPath && ! ArtworkProof::query()->where('file_path', $storedPath)->exists()) {
                Storage::disk('local')->delete($storedPath);
            }
            throw $exception;
        }
    }

    private function assertSavedArtworkReviewAllowed(Order $order): ?DirectInvoice
    {
        if ($order->direct_invoice_id !== null) {
            return $this->assertLocalInvoiceReviewAllowed($order);
        }
        $customer = $order->user()->first();
        if (! $customer || ! $customer->is_active || ! $customer->isCustomer() || ! $customer->hasVerifiedEmail()) {
            throw ValidationException::withMessages(['proof_file' => 'A linked active customer must be able to review the artwork.']);
        }
        if (! in_array($order->payment_status, ['paid', 'partially_paid'], true)
            || $order->trashed() || in_array($order->status, ['cancelled', 'completed', 'shipped', 'delivered', 'refunded', 'on_hold'], true)
            || $order->refunds()->whereIn('status', ['pending', 'processing', 'issued'])->exists()) {
            throw ValidationException::withMessages(['proof_file' => 'The order must have a confirmed payment without a financial or closed-order hold to reuse saved artwork.']);
        }
        $this->assertLocalArtworkOwnership($order);
        return null;
    }

    private function assertLocalInvoiceReviewAllowed(Order $order): DirectInvoice
    {
        $invoice = $order->direct_invoice_id ? DirectInvoice::query()->find($order->direct_invoice_id) : null;
        if (! $invoice || ! $invoice->issued_at || $invoice->cancelled_at
            || ! $invoice->user_id || (int) $order->user_id !== (int) $invoice->user_id
            || ! $invoice->user()->where('role', 'customer')->where('is_active', true)->whereNotNull('email_verified_at')->exists()) {
            throw ValidationException::withMessages(['proof_file' => 'This direct invoice requires a linked verified customer before artwork review.']);
        }
        if (! in_array($order->payment_status, ['paid', 'partially_paid'], true)
            || $invoice->required_minor <= 0 || $invoice->paidMinor() < $invoice->required_minor
            || $invoice->refundMinor() > 0 || $order->invoiceFinanceHold()
            || $order->trashed() || in_array($order->status, ['cancelled', 'completed', 'shipped', 'delivered', 'refunded', 'on_hold'], true)) {
            throw ValidationException::withMessages(['proof_file' => 'The agreed verified payment without a financial hold is required before publishing invoice artwork.']);
        }
        $this->assertLocalArtworkOwnership($order);
        return $invoice;
    }

    private function assertLocalArtworkOwnership(Order $order): void
    {
        $sync = $order->flowtrack_sync_status;
        $managedMessage = 'Artwork review is managed by FlowTracker for linked or synchronizing orders. Publish from FlowTracker.';
        // Hard ownership: the order is actually attached to a FlowTrack job or an
        // active/complete sync. FlowTracker owns artwork for these regardless of
        // order type; it must be published from FlowTracker.
        if (filled($order->flowtrack_job_id) || filled($order->flowtrack_order_id)
            || filled($order->flowtrack_order_number) || in_array($sync, ['syncing', 'synced'], true)) {
            throw ValidationException::withMessages(['proof_file' => $managedMessage]);
        }
        // Direct-invoice orders that never attached to FlowTracker — including a
        // failed send attempt while the integration is unreachable — fall back to
        // local artwork review so Sales/admins (and settlement auto-publish) are
        // not blocked. A later successful sync re-binds ownership above.
        if ($order->direct_invoice_id !== null) {
            return;
        }
        // Standard orders keep the established strict behavior: a "pending" sync
        // is the legacy DB default and only counts as local when the integration
        // is disabled and nothing was ever attempted or attached.
        $untouchedLocalDefault = ! config('flowtrack.enabled', false) && $sync === 'pending'
            && (int) $order->flowtrack_sync_attempts === 0 && ! $order->flowtrack_last_attempt_at
            && ! $order->flowtrack_synced_at && blank($order->flowtrack_sync_error);
        if (($sync === 'failed' && (int) $order->flowtrack_sync_attempts > 0)
            || ($sync === 'pending' && ! $untouchedLocalDefault)
            || config('flowtrack.enabled', false)) {
            throw ValidationException::withMessages(['proof_file' => $managedMessage]);
        }
    }

    private function savedArtworkSource(Order $order, ?DirectInvoice $invoice, OrderItem $item, int $index, bool $verifyHash): array
    {
        $artwork = $item->artworkFiles()[$index] ?? null;
        if (! is_array($artwork) || ($artwork['purpose'] ?? 'artwork') === 'reference') {
            throw ValidationException::withMessages(['proof_file' => 'Choose an existing actual artwork file for this order item, not a reference attachment.']);
        }
        if ($invoice) {
            return $this->invoiceArtworkSource($order, $invoice, $item, $artwork, $verifyHash);
        }
        return $this->privateOrderArtwork($artwork, $verifyHash);
    }

    /** Link an immutable invoice line; only an unambiguous legacy path may replace a missing ID. */
    private function invoiceArtworkSource(Order $order, DirectInvoice $invoice, OrderItem $item, array $artwork, bool $verifyHash): array
    {
        $sourceId = data_get($item->customization, 'direct_invoice_item_id');
        $path = $artwork['path'] ?? null;
        if ($sourceId === null || $sourceId === '') {
            $matches = $invoice->items()->get()->filter(fn ($line) => data_get($line->attachment, 'path') === $path);
            $sourceItem = $matches->count() === 1 ? $matches->first() : null;
        } else {
            $sourceItem = (is_int($sourceId) || (is_string($sourceId) && ctype_digit($sourceId))) && (int) $sourceId > 0
                ? $invoice->items()->whereKey((int) $sourceId)->first() : null;
        }
        if (! $sourceItem || ! $sourceItem->attachment || $path !== data_get($sourceItem->attachment, 'path')) {
            throw ValidationException::withMessages(['proof_file' => 'This saved artwork does not match exactly one issued invoice line. Upload a verified artwork file or contact Sales.']);
        }
        $siblings = $order->relationLoaded('items') ? $order->items : $order->items()->get(['id', 'order_id', 'customization']);
        if ($siblings->contains(fn (OrderItem $sibling) => (int) $sibling->id !== (int) $item->id
            && ((int) data_get($sibling->customization, 'direct_invoice_item_id') === (int) $sourceItem->id
                || collect($sibling->artworkFiles())->contains(fn ($saved) => ($saved['path'] ?? null) === $path)))) {
            throw ValidationException::withMessages(['proof_file' => 'This original artwork is linked to more than one invoice order item. Confirm the correct item before publishing.']);
        }
        try {
            $file = app(DirectInvoiceEmailAttachments::class)->privateArtwork($invoice, $sourceItem, $verifyHash);
        } catch (\RuntimeException) {
            throw ValidationException::withMessages(['proof_file' => 'The uploaded invoice artwork is missing or no longer matches its saved file. Upload a valid artwork file.']);
        }
        if ($file['size'] > 20 * 1024 * 1024) {
            throw ValidationException::withMessages(['proof_file' => 'The uploaded invoice artwork exceeds the 20 MB artwork review limit. Upload an eligible proof file.']);
        }
        return [...$file, 'source_id' => $sourceItem->id];
    }

    /**
     * Standard checkout's immutable private upload path is scoped to the
     * stored item. Do not accept arbitrary saved paths or quote references.
     */
    private function privateOrderArtwork(array $artwork, bool $verifyHash): array
    {
        $path = $artwork['path'] ?? null;
        if (! is_string($path) || ! preg_match('#^customer-artwork/[a-f0-9]{64}/[A-Za-z0-9][A-Za-z0-9._-]{0,100}\.(pdf|jpe?g|png|webp)$#Di', $path)) {
            throw ValidationException::withMessages(['proof_file' => 'This saved file is not a reusable private checkout artwork. Upload a review artwork file instead.']);
        }
        try {
            $disk = Storage::disk('local');
            $root = realpath($disk->path(''));
            $diskPath = $disk->path($path);
            $resolved = realpath($diskPath);
            if (! $root || ! $resolved || is_link($diskPath) || $resolved !== $root.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $path)
                || ! is_file($resolved) || ! $disk->exists($path)) {
                throw new \RuntimeException('Unavailable');
            }
            $size = $disk->size($path);
            $mime = @(new \finfo(FILEINFO_MIME_TYPE))->file($resolved);
            $sha256 = $verifyHash ? @hash_file('sha256', $resolved) : null;
        } catch (\Throwable) {
            throw ValidationException::withMessages(['proof_file' => 'The saved artwork file is unavailable. Upload a valid review artwork.']);
        }
        $extensions = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        $savedMime = $artwork['mime_type'] ?? null;
        if (! isset($extensions[$mime]) || $size <= 0 || $size > 20 * 1024 * 1024
            || ((int) ($artwork['size'] ?? 0) > 0 && (int) $artwork['size'] !== $size)
            || (! in_array($savedMime, [null, '', 'application/octet-stream'], true) && $savedMime !== $mime)
            || ($verifyHash && ! is_string($sha256))) {
            throw ValidationException::withMessages(['proof_file' => 'The saved artwork is unsupported, exceeds 20 MB, or no longer matches its stored metadata.']);
        }
        $stem = preg_replace('/[^A-Za-z0-9 ._-]/', '_', pathinfo((string) ($artwork['original_name'] ?? 'artwork'), PATHINFO_FILENAME));
        $name = (trim(substr((string) $stem, 0, 100), " ._") ?: 'artwork').'.'.$extensions[$mime];
        return compact('path', 'name', 'mime', 'size', 'sha256');
    }

    private function artworkValidationMessage(ValidationException $error): string
    {
        return (string) ($error->errors()['proof_file'][0] ?? 'The saved artwork is not available for review.');
    }

    public function publish(Order $order, OrderItem $item, UploadedFile $file, ?string $designName, ?string $notes): ArtworkProof
    {
        if ((int) $item->order_id !== (int) $order->id) {
            abort(404);
        }
        if (in_array($order->status, ['cancelled', 'completed'], true)) {
            throw ValidationException::withMessages(['proof' => 'New proofs cannot be issued for a closed order.']);
        }

        if ($order->direct_invoice_id !== null) {
            $this->assertLocalInvoiceReviewAllowed($order);
        }

        $path = $file->store('artwork-proofs/'.$order->id.'/'.$item->id, 'local');
        if ($path === false) {
            throw ValidationException::withMessages(['proof_file' => 'Unable to save the proof. Please try again.']);
        }

        try {
            return DB::transaction(function () use ($order, $item, $file, $path, $designName, $notes): ArtworkProof {
                // Direct invoice admission is rechecked after taking the order
                // lock, before allocating a new version for this order item.
                if ($order->direct_invoice_id !== null) {
                    $this->assertLocalInvoiceReviewAllowed(Order::query()->lockForUpdate()->findOrFail($order->id));
                }
                // Serialize version allocation per order item, including the first upload.
                OrderItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
                $version = (int) ArtworkProof::query()->where('order_item_id', $item->id)->max('version') + 1;

                $proof = ArtworkProof::create([
                    'order_id' => $order->id,
                    'order_item_id' => $item->id,
                    'version' => $version,
                    'status' => ArtworkProof::PENDING,
                    'design_name' => $designName ?: $item->product_name,
                    'file_path' => $path,
                    'original_name' => basename($file->getClientOriginalName()),
                    'mime_type' => $file->getMimeType(),
                    'file_size' => (int) $file->getSize(),
                    'designer_notes' => $notes,
                ]);
                $this->queueHolidayEtaRefreshAfterCommit((int) $order->id);
                return $proof;
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }
    }

    /**
     * Atomic, idempotent proof publication from the paired FlowTracker order.
     * Locks the order item before version allocation and saves source linkage in
     * the same transaction as the proof, including when two send retries race.
     *
     * @return array{proof:ArtworkProof,created:bool}
     */
    public function publishFromFlowTrack(Order $order, OrderItem $item, UploadedFile $file, int $jobId, int $documentId, int $revisionId, string $name, int $slot): array
    {
        $storedPath = null;
        try {
            return DB::transaction(function () use ($order, $item, $file, $jobId, $documentId, $revisionId, $name, $slot, &$storedPath): array {
                OrderItem::query()->where('order_id', $order->id)->whereKey($item->id)->lockForUpdate()->firstOrFail();
                $existing = ArtworkProof::query()->where('order_id', $order->id)
                    ->where('flowtrack_document_id', $documentId)
                    ->where('flowtrack_revision_id', $revisionId)->first();
                if ($existing) {
                    abort_unless((int) $existing->flowtrack_job_id === $jobId && (int) $existing->order_item_id === (int) $item->id && (int) $existing->flowtrack_slot === $slot, 409);
                    return ['proof' => $existing, 'created' => false];
                }
                $storedPath = $file->store('artwork-proofs/'.$order->id.'/'.$item->id, 'local');
                if (! $storedPath) {
                    throw ValidationException::withMessages(['files' => 'The proof file could not be stored.']);
                }
                // The existing artwork_proofs schema has UNIQUE(order_item_id, version).
                // Allocate versions across all slots for this order item, not per
                // slot, so front/back proofs may coexist without a unique-key error.
                $version = (int) ArtworkProof::query()->where('order_item_id', $item->id)->max('version') + 1;
                $proof = ArtworkProof::create([
                    'order_id' => $order->id,
                    'order_item_id' => $item->id,
                    'flowtrack_job_id' => $jobId,
                    'flowtrack_slot' => $slot,
                    'flowtrack_document_id' => $documentId,
                    'flowtrack_revision_id' => $revisionId,
                    'version' => $version,
                    'status' => ArtworkProof::PENDING,
                    'design_name' => $name,
                    'file_path' => $storedPath,
                    'original_name' => basename($file->getClientOriginalName()),
                    'mime_type' => $file->getMimeType(),
                    'file_size' => (int) $file->getSize(),
                    'designer_notes' => 'Artwork from FlowTracker. Please review and approve or request changes.',
                ]);
                $this->queueHolidayEtaRefreshAfterCommit((int) $order->id);
                return ['proof' => $proof, 'created' => true];
            }, 3);
        } catch (\Throwable $exception) {
            if ($storedPath) Storage::disk('local')->delete($storedPath);
            throw $exception;
        }
    }

    public function decide(ArtworkProof $proof, string $decision, array $data = [], ?UploadedFile $reference = null): ArtworkProof
    {
        $referencePath = null;
        if ($reference) {
            $referencePath = $reference->store('artwork-revisions/'.$proof->id, 'local');
            if ($referencePath === false) {
                throw ValidationException::withMessages(['reference_file' => 'Unable to upload the reference file.']);
            }
        }

        try {
            return DB::transaction(function () use ($proof, $decision, $data, $reference, $referencePath): ArtworkProof {
                // Lock the item before the proof to prevent a decision racing an admin upload.
                OrderItem::query()->whereKey($proof->order_item_id)->lockForUpdate()->firstOrFail();
                $locked = ArtworkProof::query()->whereKey($proof->id)->lockForUpdate()->firstOrFail();
                if ($locked->status !== ArtworkProof::PENDING || ! $locked->isCurrentReviewVersion()) {
                    throw ValidationException::withMessages(['proof' => 'This proof is no longer awaiting review. Refresh the page to see the latest version.']);
                }

                $order = Order::query()->findOrFail($locked->order_id);
                if (in_array($order->status, ['cancelled', 'completed', 'shipped', 'delivered'], true)) {
                    throw ValidationException::withMessages(['proof' => 'This order can no longer be reviewed.']);
                }
                if ($decision === ArtworkProof::APPROVED && $order->direct_invoice_id !== null
                    && ($order->payment_status !== 'paid' || $order->invoiceFinanceHold())) {
                    throw ValidationException::withMessages(['proof' => 'The direct invoice must be fully paid without a financial hold before artwork approval.']);
                }
                if ($decision === ArtworkProof::APPROVED && $order->payment_status !== 'paid' && ! $locked->flowtrack_job_id) {
                    throw ValidationException::withMessages(['proof' => 'Artwork can be approved for production after payment is confirmed.']);
                }
                if ($decision === ArtworkProof::REVISION && ! $locked->flowtrack_job_id) {
                    $requested = ArtworkProof::query()->where('order_item_id', $locked->order_item_id)
                        ->where('status', ArtworkProof::REVISION)->count();
                    $max = max(0, (int) config('storefront.artwork.max_revisions', 2));
                    if ($max !== 0 && $requested >= $max) {
                        throw ValidationException::withMessages(['proof' => 'The included revision limit has been reached. Please contact support.']);
                    }
                }

                $attributes = match ($decision) {
                    ArtworkProof::APPROVED => ['status' => ArtworkProof::APPROVED, 'approved_at' => now()],
                    ArtworkProof::REVISION => [
                        'status' => ArtworkProof::REVISION,
                        'customer_feedback' => $data['feedback'],
                        'change_types' => $data['change_types'] ?? [],
                        'priority' => $data['priority'] ?? 'normal',
                        'reference_path' => $referencePath,
                        'reference_name' => $reference ? basename($reference->getClientOriginalName()) : null,
                        'reference_mime_type' => $reference?->getMimeType(),
                        'revision_requested_at' => now(),
                    ],
                    ArtworkProof::REJECTED => [
                        'status' => ArtworkProof::REJECTED,
                        'customer_feedback' => $data['feedback'],
                        'rejected_at' => now(),
                    ],
                    default => throw new \InvalidArgumentException('Unsupported artwork decision.'),
                };
                $locked->update($attributes);
                if ($decision === ArtworkProof::APPROVED) {
                    // Only the current set of approved proofs may anchor the ETA;
                    // pending siblings keep it provisional. Dispatch after commit.
                    $this->queueHolidayEtaRefreshAfterCommit((int) $locked->order_id);
                }
                if ($locked->flowtrack_job_id && in_array($decision, [ArtworkProof::REVISION, ArtworkProof::REJECTED], true)) {
                    // The next FlowTracker artwork cycle replaces the review
                    // round. Suppress decisions on siblings from the older round
                    // while retaining their files and full message history.
                    ArtworkProof::query()
                        ->where('order_id', $locked->order_id)
                        ->where('flowtrack_job_id', $locked->flowtrack_job_id)
                        ->where('flowtrack_revision_id', $locked->flowtrack_revision_id)
                        ->whereKeyNot($locked->id)
                        ->where('status', ArtworkProof::PENDING)
                        ->update(['status' => ArtworkProof::REVISION,
                            'customer_feedback' => 'This review round was reopened for artwork changes.']);
                }
                return $locked;
            });
        } catch (\Throwable $exception) {
            if ($referencePath) {
                Storage::disk('local')->delete($referencePath);
            }
            throw $exception;
        }
    }

    private function queueHolidayEtaRefreshAfterCommit(int $orderId): void
    {
        DB::afterCommit(function () use ($orderId): void {
            RefreshHolidayOrderEta::dispatch($orderId)
                ->onQueue(config('nextplay_shipping.holiday_queue', 'default'));
        });
    }

    public function stream(ArtworkProof $proof, string $type, bool $download): StreamedResponse
    {
        if ($type === 'reference') {
            abort_unless(filled($proof->reference_path), 404);
            $path = $proof->reference_path;
            $name = $proof->reference_name;
            $mime = $proof->reference_mime_type;
        } else {
            $path = $proof->file_path;
            $name = $proof->original_name;
            $mime = $proof->mime_type;
        }

        $prefix = $type === 'reference' ? 'artwork-revisions/' : 'artwork-proofs/';
        abort_unless(is_string($path) && \App\Support\OrderArtworkPreview::underPrefix($path, $prefix), 404);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404, 'The requested proof file is unavailable.');
        $allowed = ['image/png', 'image/jpeg', 'image/webp', 'application/pdf'];
        $detected = $download ? null : \App\Support\PrivateFileType::detect($disk, $path);
        $inline = ! $download && in_array($detected, $allowed, true);
        $stream = $disk->readStream($path);
        abort_unless(is_resource($stream), 404);
        $safeName = str_replace(["\r", "\n", '"', '\\'], '', basename((string) ($name ?: 'artwork-proof')));
        $mime = $inline ? $detected : ($download && in_array($mime, $allowed, true) ? $mime : 'application/octet-stream');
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
            'Content-Type' => $mime,
            'Content-Disposition' => $disposition.'; filename="'.$safeName.'"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "sandbox; default-src 'none'",
        ]);
    }
}
