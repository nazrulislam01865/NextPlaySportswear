<?php

namespace App\Services\Invoices;

use App\Jobs\SendDirectInvoiceEmail;
use App\Models\DirectInvoice;
use App\Models\CountryCallingCode;
use App\Models\InvoiceCurrency;
use App\Models\DirectInvoiceEmail;
use App\Models\Product;
use App\Models\User;
use App\Payments\Money;
use App\Support\ProductOrderQuantity;
use App\Services\DirectInvoices\DirectInvoicePaymentService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

final class DirectInvoiceService
{
    public function __construct(
        private readonly DirectInvoiceTokenService $tokens,
        private readonly DirectInvoicePdfService $pdf,
        private readonly DirectInvoicePaymentService $payments,
    ) {}

    /** Drafts are mutable; financial figures and catalog identity always come from validated server input. */
    public function saveDraft(array $input, User $admin, ?DirectInvoice $existing = null): DirectInvoice
    {
        $newFiles = [];
        $obsoleteFiles = [];
        try {
            return DB::transaction(function () use ($input, $admin, $existing, &$newFiles, &$obsoleteFiles) {
                $invoice = $existing ? DirectInvoice::query()->lockForUpdate()->findOrFail($existing->id) : new DirectInvoice;
                if ($existing && ($invoice->status !== 'draft' || $invoice->issued_at)) {
                    throw ValidationException::withMessages(['invoice' => 'Issued invoices cannot be edited.']);
                }
                if ($existing && (int) ($input['revision'] ?? 0) !== $invoice->revision) {
                    throw ValidationException::withMessages(['invoice' => 'This draft was changed in another tab. Reopen it before editing.']);
                }
                // Recheck the selected Master Data rows in the write transaction
                // so a just-retired option cannot be saved as a new draft.
                if (!($country = CountryCallingCode::query()->active()->where('iso_code',$input['country'])->lockForUpdate()->first(['id','iso_code','country_name']))) {
                    throw ValidationException::withMessages(['country'=>'Choose an active country from Master Data.']);
                }
                if (!InvoiceCurrency::query()->active()->whereKey($input['currency'])->lockForUpdate()->first(['code'])) {
                    throw ValidationException::withMessages(['currency'=>'Choose an active invoice currency from Master Data.']);
                }
                // Legacy edit callers may omit the new fields. Do not erase a valid postcode
                // on an unrelated edit, and never reuse it after the delivery address changes.
                $address = $input['shipping_address'] ?? null;
                $addressChanged = $invoice->exists && ($invoice->country !== $input['country'] || $invoice->shipping_address !== $address);
                $postal = array_key_exists('postal_code',$input) ? $this->optionalLocation($input['postal_code'])
                    : ($addressChanged ? null : $invoice->postal_code);
                $postcodeChanged = $addressChanged || $postal !== $invoice->postal_code;
                $state = array_key_exists('state',$input) ? $this->optionalLocation($input['state']) : ($postcodeChanged ? null : $invoice->state);
                $city = array_key_exists('city',$input) ? $this->optionalLocation($input['city']) : ($postcodeChanged ? null : $invoice->city);
                $remote=app(InvoiceDeliveryAreaService::class)->classify($postal,$country,$state,$city);
                $customer = $this->customer($input);
                $currency = $input['currency'];
                $itemData = [];
                $oldItems = $invoice->exists ? $invoice->items()->get()->keyBy('id') : collect();
                $processed = [];

                foreach (array_values($input['items']) as $position => $row) {
                    $key = 'items.'.$position;
                    $old = null;
                    if (filled($row['id'] ?? null)) {
                        $old = $oldItems->get((int) $row['id']);
                        if (! $old || isset($processed[$old->id])) {
                            throw ValidationException::withMessages([$key.'.id' => 'Invalid or duplicate invoice line.']);
                        }
                        $processed[$old->id] = true;
                    }
                    $product = null;
                    if ($row['source_type'] === 'catalogue') {
                        $product = Product::query()->published()->with(['category:id,name', 'subcategory:id,name', 'images'])->find($row['product_id'] ?? 0);
                        if (! $product) {
                            throw ValidationException::withMessages([$key.'.product_id' => 'Choose an active, published catalogue product.']);
                        }
                        $this->assertProductQuantity($product, $row['item_type'], (int) $row['quantity'], $key);
                    } elseif (! filled($row['name'] ?? null)) {
                        throw ValidationException::withMessages([$key.'.name' => 'Enter a custom item name.']);
                    }
                    $name = $product?->name ?? trim($row['name']);
                    $sku = $product ? $product->sku : (filled($row['sku'] ?? null) ? trim($row['sku']) : null);
                    $category = $product ? ($product->category?->name ?? $product->subcategory?->name) : ($row['category'] ?? null);
                    $price = Money::toMinor((string) $row['unit_price'], $currency);
                    $attachment = $old?->attachment;
                    if (($row['remove_artwork'] ?? false) || ($row['artwork'] ?? null) instanceof UploadedFile) {
                        if ($attachment) $obsoleteFiles[] = $attachment['path'];
                        $attachment = null;
                    }
                    $specifications = collect($row['specifications'] ?? [])->filter(fn ($spec) => filled($spec['label'] ?? null) && filled($spec['value'] ?? null))
                        ->map(fn ($spec) => ['label' => trim($spec['label']), 'value' => trim($spec['value'])])->values()->all();
                    $itemData[] = [
                        'old' => $old, 'file' => $row['artwork'] ?? null, 'position' => $position,
                        'attributes' => [
                            'product_id' => $product?->id, 'source_type' => $row['source_type'], 'item_type' => $row['item_type'],
                            'name' => $name, 'sku' => $sku, 'category' => $category, 'quantity' => (int) $row['quantity'],
                            'unit_price_minor' => $price, 'line_total_minor' => $price * (int) $row['quantity'],
                            'specifications' => $specifications, 'product_snapshot' => $this->snapshot($product),
                            'attachment' => $attachment, 'position' => $position,
                        ],
                    ];
                }
                $this->assertAggregateQuantities(collect($itemData)->pluck('attributes')->all());
                $totals = $this->totals(collect($itemData)->pluck('attributes')->all(), $input);
                $invoice->fill([
                    ...$customer, ...$totals,
                    'created_by' => $invoice->exists ? $invoice->created_by : $admin->id,
                    'number' => $invoice->exists ? $invoice->number : 'NPS-PI-'.strtoupper(bin2hex(random_bytes(8))),
                    'currency' => $currency, 'reference' => $input['reference'] ?? null,
                    'country' => $input['country'], 'billing_address' => $input['billing_address'] ?? null,
                    'shipping_address' => $address, 'postal_code'=>$postal, 'state'=>$state, 'city'=>$city, 'is_remote_area'=>$remote,
                    'issue_date' => $input['issue_date'], 'due_date' => $input['due_date'] ?? null,
                    'terms' => $input['terms'] ?? null, 'status' => 'draft',
                    'revision' => $invoice->exists ? $invoice->revision + 1 : 1,
                ])->save();
                foreach ($itemData as $data) {
                    $attributes = $data['attributes'];
                    if ($data['file'] instanceof UploadedFile) {
                        $attributes['attachment'] = $this->storeAttachment($invoice, $data['file']);
                        $newFiles[] = $attributes['attachment']['path'];
                    }
                    if ($data['old']) {
                        $data['old']->fill($attributes)->save();
                    } else {
                        $invoice->items()->create($attributes);
                    }
                }
                foreach ($oldItems as $id => $item) {
                    if (! isset($processed[$id])) {
                        if ($item->attachment) $obsoleteFiles[] = $item->attachment['path'];
                        $item->delete();
                    }
                }
                DB::afterCommit(fn () => $this->cleanup($obsoleteFiles));
                return $invoice->fresh();
            });
        } catch (Throwable $error) {
            $this->cleanup($newFiles);
            throw $error;
        }
    }

    private function optionalLocation(mixed $value): ?string
    {
        $value=trim((string)$value);
        return $value==='' ? null : $value;
    }

    /** Freeze the agreed lines, date, totals and PDF before sending a link. */
    public function issue(DirectInvoice $invoice, int $revision, ?User $admin = null): DirectInvoice
    {
        $this->ensureEnabled();
        $file = null;
        try {
            return DB::transaction(function () use ($invoice, $revision, $admin, &$file) {
                $locked = DirectInvoice::query()->lockForUpdate()->findOrFail($invoice->id);
                if ($locked->status !== 'draft' || $locked->issued_at) {
                    throw ValidationException::withMessages(['invoice' => 'This invoice has already been issued or is no longer editable.']);
                }
                if ($revision !== $locked->revision) {
                    throw ValidationException::withMessages(['invoice' => 'This draft was changed in another tab. Review the latest version before issuing.']);
                }
                if ($locked->total_minor <= 0 || $locked->required_minor <= 0 || ! $locked->items()->exists()) {
                    throw ValidationException::withMessages(['invoice' => 'An issued invoice must contain payable items and a positive payment amount.']);
                }
                // The draft may have been saved before a product was unpublished or MOQ changed.
                $items = $locked->items()->get();
                foreach ($items as $index => $item) {
                    if ($item->source_type === 'catalogue') {
                        $product = Product::query()->published()->with(['category:id,name', 'subcategory:id,name', 'images'])->find($item->product_id);
                        if (! $product) throw ValidationException::withMessages(['invoice' => 'A catalogue product became unavailable. Edit the draft before issuing.']);
                        $this->assertProductQuantity($product, $item->item_type, $item->quantity, 'items.'.$index);
                        $item->update(['sku' => $product->sku, 'name' => $product->name, 'category' => $product->category?->name ?? $product->subcategory?->name, 'product_snapshot' => $this->snapshot($product)]);
                    }
                }
                $this->assertAggregateQuantities($locked->items()->get()->map(fn ($item) => [
                    'product_id' => $item->product_id, 'quantity' => $item->quantity, 'product_snapshot' => $item->product_snapshot,
                ])->all());
                $locked->setRelation('items', $locked->items()->get());
                if ($message = $this->issuanceMessage($locked, lockMasterData: true)) {
                    throw ValidationException::withMessages(['invoice' => $message]);
                }
                // Re-evaluate the structured destination just before freezing the invoice.
                // The agreed fee is intentionally not recalculated from today's remote-area list.
                if (filled($locked->postal_code)) {
                    $country=CountryCallingCode::query()->active()->where('iso_code',$locked->country)->lockForUpdate()->firstOrFail(['id','iso_code','country_name']);
                    $locked->is_remote_area=app(InvoiceDeliveryAreaService::class)->classify($locked->postal_code,$country,$locked->state,$locked->city);
                }
                app(DirectInvoiceCustomerProvisioner::class)->linkForIssuance($locked);
                $bytes = $this->pdf->render($locked, issuing: true);
                $file = 'direct-invoices/'.$locked->id.'/'.strtolower($locked->number).'.pdf';
                if (! Storage::disk('local')->put($file, $bytes)) {
                    throw ValidationException::withMessages(['invoice' => 'Unable to generate the invoice document. Please retry.']);
                }
                $this->tokens->renew($locked);
                $locked->fill(['status' => 'awaiting_payment', 'issued_at' => now(), 'issued_by' => $admin?->id, 'pdf_path' => $file, 'pdf_sha256' => hash('sha256', $bytes)])->save();
                $this->queueEmail($locked, $admin);
                return $locked;
            });
        } catch (Throwable $error) {
            // Do not delete a committed document if the only failure was post-commit delivery dispatch.
            if ($file && ! DirectInvoice::query()->whereKey($invoice->id)->where('pdf_path', $file)->exists()) {
                Storage::disk('local')->delete($file);
            }
            throw $error;
        }
    }

    public function resend(DirectInvoice $invoice, ?User $admin = null): DirectInvoiceEmail
    {
        $this->ensureEnabled();
        return DB::transaction(function () use ($invoice, $admin) {
            $locked = DirectInvoice::query()->lockForUpdate()->findOrFail($invoice->id);
            if (! $locked->issued_at || $locked->cancelled_at || in_array($locked->status, ['draft','cancelled','paid'], true)) {
                throw ValidationException::withMessages(['invoice' => 'This invoice cannot be resent.']);
            }
            if (! $this->mayResend($locked)) {
                throw ValidationException::withMessages(['invoice' => 'Online payment is not currently available for this invoice; restore payment readiness before resending.']);
            }
            if ($locked->emails()->where('created_at', '>', now()->subMinutes(2))->exists()) {
                throw ValidationException::withMessages(['invoice' => 'An invoice email was just queued; wait before resending.']);
            }
            try {
                app(DirectInvoiceEmailAttachments::class)->assertValid($locked);
            } catch (\RuntimeException $error) {
                throw ValidationException::withMessages(['invoice'=>$error->getMessage()]);
            }
            // Supersede still-unclaimed deliveries before the deliberate resend.
            // A previous in-flight delivery is never automatically attempted again.
            $locked->emails()->where('status', 'queued')->update(['status' => 'failed']);
            if (! $this->tokens->url($locked)) {
                $this->tokens->renew($locked);
                $locked->save();
            }
            return $this->queueEmail($locked, $admin);
        });
    }

    /** Only a draft or issued invoice with no unresolved/confirmed payment can be cancelled. */
    public function cancel(DirectInvoice $invoice, ?User $admin = null): void
    {
        DB::transaction(function () use ($invoice, $admin) {
            $locked = DirectInvoice::query()->lockForUpdate()->findOrFail($invoice->id);
            if ($locked->cancelled_at || $locked->order()->exists()
                || $locked->payments()->where(fn ($query) => $query->whereIn('status', ['pending','processing','review','paid'])->orWhere('review_required', true))->exists()) {
                throw ValidationException::withMessages(['invoice' => 'Invoice cannot be cancelled while a payment or linked order exists. Contact Finance for a controlled correction.']);
            }
            $locked->fill(['status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by' => $admin?->id, 'token_hash' => null, 'token_cipher' => null, 'token_expires_at' => null])->save();
        });
    }

    /** Readiness hint for admin preview; authoritative on the locked issue path. */
    public function issuanceMessage(DirectInvoice $invoice, bool $lockMasterData = false): ?string
    {
        if (!$invoice->due_date || !$invoice->issue_date || $invoice->due_date->lt($invoice->issue_date)) {
            return 'Set a valid due date on or after the issue date before issuing this invoice.';
        }
        $country = CountryCallingCode::query()->active()->where('iso_code',$invoice->country);
        $currency = InvoiceCurrency::query()->active()->whereKey($invoice->currency);
        if (!$country->when($lockMasterData, fn ($query) => $query->lockForUpdate())->first(['id'])) {
            return 'The invoice country is no longer active in Master Data. Edit the draft before issuing.';
        }
        if (!$currency->when($lockMasterData, fn ($query) => $query->lockForUpdate())->first(['code'])) {
            return 'The invoice currency is no longer active in Master Data. Edit the draft before issuing.';
        }
        if ($message = app(DirectInvoiceCustomerProvisioner::class)->readinessMessage($invoice, $lockMasterData)) return $message;
        $invoice->loadMissing('items');
        try {
            app(DirectInvoiceEmailAttachments::class)->assertValid($invoice, verifyHash:$lockMasterData);
        } catch (\RuntimeException $error) {
            return $error->getMessage();
        }
        if ($message = $this->payments->issuanceIssue($invoice)) return $message;
        return null;
    }

    public function mayResend(DirectInvoice $invoice): bool
    {
        if ($this->payments->canPay($invoice)) return true;

        // A newly provisioned customer must be able to receive a fresh
        // verification link. Never treat this as payment authorization: only
        // untouched issued invoices are eligible for this narrow email path.
        return $invoice->status === 'awaiting_payment' && $invoice->issued_at && !$invoice->cancelled_at
            && app(DirectInvoiceCustomerProvisioner::class)->awaitsVerification($invoice)
            && !$invoice->payments()->exists() && !$invoice->order()->exists()
            && $this->payments->issuanceIssue($invoice) === null;
    }

    public function document(DirectInvoice $invoice): string
    {
        if (! $invoice->issued_at) return $this->pdf->render($invoice);
        $file = $invoice->pdf_path;
        abort_unless(is_string($file) && str_starts_with($file, 'direct-invoices/'.$invoice->id.'/') && Storage::disk('local')->exists($file), 404);
        $bytes = Storage::disk('local')->get($file);
        abort_unless(is_string($bytes) && hash_equals($invoice->pdf_sha256 ?? '', hash('sha256', $bytes)), 409, 'The archived document needs review.');
        return $bytes;
    }

    private function queueEmail(DirectInvoice $invoice, ?User $admin = null): DirectInvoiceEmail
    {
        $email = $invoice->emails()->create([
            'queued_by' => $admin?->id, 'recipient_name' => $invoice->customer_name, 'recipient_email' => $invoice->customer_email,
            'subject' => 'Your NextPlay proforma invoice '.$invoice->number, 'status' => 'queued',
        ]);
        DB::afterCommit(function () use ($email) {
            // Match the centralized transactional email delivery policy. The
            // standard after_response mode must not need a separate worker.
            // Always execute the durable ID-only, atomically claimed job,
            // never serialize the secure invoice link or PDF into a queue.
            $job = new SendDirectInvoiceEmail($email->id);
            $deliver = static function () use ($job): void {
                try {
                    app()->call([$job,'handle']);
                } catch (Throwable $error) {
                    $job->failed($error);
                }
            };
            try {
                $mode = strtolower(trim((string) config('transactional_email.delivery.mode','after_response')));
                if ($mode === 'sync' || ($mode === 'queue' && !config('transactional_email.queue.enabled',true))) {
                    $deliver();
                } elseif ($mode === 'after_response') {
                    if (app()->runningInConsole()) {
                        $deliver();
                    } else {
                        app()->terminating($deliver);
                    }
                } elseif ($mode === 'queue') {
                    $pending = SendDirectInvoiceEmail::dispatch($email->id);
                    if ($queue = config('transactional_email.queue.name')) $pending->onQueue($queue);
                    if ($connection = config('transactional_email.queue.connection')) $pending->onConnection($connection);
                    unset($pending);
                } else {
                    $job->failed(null);
                }
            } catch (Throwable $error) {
                $job->failed($error);
            }
        });
        return $email;
    }

    private function ensureEnabled(): void
    {
        if (! config('direct-invoices.enabled', false)) {
            throw ValidationException::withMessages(['invoice' => 'Direct invoice issuance is disabled. Drafts can be saved, but payment links and emails cannot be issued until the feature is enabled.']);
        }
    }

    private function customer(array $input): array
    {
        $user = null;
        if (filled($input['user_id'] ?? null)) {
            $user = User::query()->where('role','customer')->where('is_active',true)->find($input['user_id']);
            if (! $user || strcasecmp(trim($input['customer_email']), $user->email) !== 0) {
                throw ValidationException::withMessages(['user_id' => 'The selected active customer and email must match.']);
            }
        }
        return [
            'user_id' => $user?->id, 'customer_name' => trim($input['customer_name']), 'customer_email' => trim($input['customer_email']),
            'company' => $input['company'] ?? null, 'customer_phone' => $input['customer_phone'] ?? null,
        ];
    }

    private function totals(array $items, array $input): array
    {
        $currency = $input['currency'];
        $subtotal = (int) array_sum(array_column($items, 'line_total_minor'));
        $shipping = Money::toMinor((string) ($input['shipping'] ?? 0), $currency);
        $remote = Money::toMinor((string) ($input['remote_fee'] ?? 0), $currency);
        $discount = Money::toMinor((string) ($input['discount'] ?? 0), $currency);
        if ($discount > $subtotal + $shipping + $remote) {
            throw ValidationException::withMessages(['discount' => 'Discount cannot exceed the total before tax.']);
        }
        $base = $subtotal + $shipping + $remote - $discount;
        $taxBasisPoints = Money::toMinor((string) ($input['tax_rate'] ?? 0), 'USD');
        $tax = intdiv($base * $taxBasisPoints + 5000, 10000);
        $total = $base + $tax;
        if ($total > 99999999) {
            throw ValidationException::withMessages(['invoice' => 'Invoice exceeds the maximum supported payment amount.']);
        }
        $deposit = (int) $input['deposit_percent'];
        return [
            'subtotal_minor' => $subtotal, 'shipping_minor' => $shipping, 'remote_fee_minor' => $remote,
            'discount_minor' => $discount, 'tax_minor' => $tax, 'tax_basis_points' => $taxBasisPoints,
            'total_minor' => $total, 'deposit_percent' => $deposit, 'required_minor' => intdiv($total * $deposit + 99, 100),
        ];
    }

    private function assertProductQuantity(Product $product, string $type, int $quantity, string $key): void
    {
        if ($type === 'sample' && ! $product->sample_available) {
            throw ValidationException::withMessages([$key.'.item_type' => 'Samples are not enabled for this product.']);
        }
        $rules = $product->only(['minimum_quantity','maximum_quantity','track_inventory','allow_backorder','stock_quantity']);
        if ($type === 'sample') $rules['minimum_quantity'] = 1;
        if ($message = ProductOrderQuantity::issue($quantity, $rules)) {
            throw ValidationException::withMessages([$key.'.quantity' => $message]);
        }
    }

    private function assertAggregateQuantities(array $items): void
    {
        foreach (collect($items)->whereNotNull('product_id')->groupBy('product_id') as $lines) {
            $snapshot = $lines->first()['product_snapshot'];
            $quantity = (int) $lines->sum('quantity');
            $rules = array_replace($snapshot ?? [], ['minimum_quantity' => 1]);
            if ($quantity > ProductOrderQuantity::maximum($rules)) {
                throw ValidationException::withMessages(['items' => 'Combined quantity for the same catalogue product exceeds its available maximum.']);
            }
        }
    }

    private function snapshot(?Product $product): ?array
    {
        if (! $product) return null;
        $image = $product->images->firstWhere('is_primary', true) ?? $product->images->first();
        return [
            ...$product->only(['slug','name','sku','currency','base_price','specifications','minimum_quantity','maximum_quantity','track_inventory','stock_quantity','allow_backorder','sample_available','sample_charge','artwork_upload_required','artwork_upload_enabled']),
            'category' => $product->category?->name ?? $product->subcategory?->name,
            'image_url' => $image?->publicUrl(),
        ];
    }

    private function storeAttachment(DirectInvoice $invoice, UploadedFile $file): array
    {
        $hash = hash_file('sha256',$file->getRealPath());
        if (!is_string($hash)) throw ValidationException::withMessages(['items'=>'Artwork could not be verified.']);
        $path = $file->store('customer-artwork/direct-invoices/'.$invoice->id, 'local');
        if (! $path) throw ValidationException::withMessages(['items' => 'Artwork could not be uploaded.']);
        return ['path' => $path, 'original_name' => basename(str_replace('\\','/', $file->getClientOriginalName())), 'size' => $file->getSize(), 'mime_type' => $file->getMimeType(), 'sha256'=>$hash];
    }

    private function cleanup(array $paths): void
    {
        foreach ($paths as $path) if (is_string($path) && str_starts_with($path,'customer-artwork/direct-invoices/')) {
            try { Storage::disk('local')->delete($path); } catch (Throwable) {}
        }
    }
}
