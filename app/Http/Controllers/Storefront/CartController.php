<?php

namespace App\Http\Controllers\Storefront;

use App\Support\ArtworkFieldSettings;
use App\Support\MarketContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Storefront\AddCartItemRequest;
use App\Http\Requests\Storefront\ApplyCouponRequest;
use App\Http\Requests\Storefront\UpdateCartItemOptionsRequest;
use App\Http\Requests\Storefront\UpdateCartItemRequest;
use App\Services\Cart\CartService;
use App\Services\Cart\PersonalizationUploadService;
use App\Services\Storefront\ProductCatalogService;
use App\Services\Rewards\RewardService;
use App\Support\OrderArtworkPreview;
use App\Support\PrivateFileType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class CartController extends Controller
{
    use \App\Http\Controllers\Storefront\Concerns\ChecksShoppingRegion;

    public function __construct(
        private readonly CartService $cart,
        private readonly ProductCatalogService $products,
        private readonly RewardService $rewards,
    ) {
    }

    public function index(Request $request): View
    {
        $isPreview = $request->boolean('preview') || ($request->has('id') && $this->cart->summary()['is_empty']);
        $cart = $this->cart->summary($isPreview);
        // Reuse this already-computed cart total in the header preview.
        // Prevent old snapshots from disagreeing with the cart page.
        \Illuminate\Support\Facades\View::share('npCurrentCartSummary', $cart);
        $view = (bool) data_get($cart, 'referral_offer.linked', false)
            ? 'storefront.referral.cart'
            : 'storefront.cart.index';

        return view($view, [
            'cart' => $cart,
            'seo' => [
                'title' => 'Shopping Cart | NextPlay Sportswear',
                'description' => 'Review your selected custom sportswear products, quantities, artwork notes, proof support, discounts, shipping estimate, and order total.',
                'robots' => 'noindex, nofollow',
            ],
        ]);
    }

    public function showArtwork(string $cartItem, int $artworkIndex): StreamedResponse
    {
        $item = $this->cart->findItem($cartItem);

        abort_if($item === null, 404, 'The cart artwork you requested is no longer available.');

        $artworkFiles = collect((array) data_get($item, 'customization.artwork_files', []))
            ->filter(fn ($file): bool => is_array($file) && filled($file['path'] ?? null))
            ->values()
            ->all();
        $artwork = $artworkFiles[$artworkIndex] ?? null;

        abort_unless(is_array($artwork) && filled($artwork['path'] ?? null), 404);

        $path = (string) $artwork['path'];
        $disk = Storage::disk('local');

        abort_unless(OrderArtworkPreview::underPrefix($path, 'customer-artwork/') && $disk->exists($path), 404);
        $originalName = basename((string) ($artwork['original_name'] ?? 'artwork-file'));
        $safeName = str_replace(["\r", "\n", '"'], '', $originalName);
        $type = PrivateFileType::detect($disk, $path);
        $inline = OrderArtworkPreview::allowsDetectedMime($type) || $type === 'application/pdf';

        $stream = $disk->readStream($path);

        abort_if($stream === false, 404);

        return response()->stream(function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }
        }, 200, [
            'Content-Type' => $inline ? $type : 'application/octet-stream',
            'Content-Disposition' => ($inline ? 'inline' : 'attachment').'; filename="'.$safeName.'"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Content-Security-Policy' => "sandbox; default-src 'none'; style-src 'unsafe-inline'; img-src data:",
        ]);
    }

    public function showPersonalizationFile(string $cartItem, int $fileIndex): StreamedResponse
    {
        $item = $this->cart->findItem($cartItem);
        abort_if($item === null, 404);
        $files = array_values((array) data_get($item, 'customization.personalization_files', []));
        $file = $files[$fileIndex] ?? null;
        abort_unless(is_array($file) && OrderArtworkPreview::underPrefix((string) ($file['path'] ?? ''), 'customer-personalization/'), 404);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($file['path']), 404);
        $name = str_replace(["\r", "\n", '"'], '', basename((string) ($file['original_name'] ?? 'personalization-file')));
        $mime = (string) ($file['mime_type'] ?? 'application/octet-stream');
        $stream = $disk->readStream($file['path']);
        abort_if($stream === false, 404);
        return response()->stream(function () use ($stream): void {
            try { fpassthru($stream); } finally { if (is_resource($stream)) fclose($stream); }
        }, 200, [
            'Content-Type' => in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true) ? $mime : 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => "sandbox; default-src 'none'",
        ]);
    }

    public function store(AddCartItemRequest $request): RedirectResponse
    {
        $this->assertMarket($request);
        $payload = $request->validated();
        $product = $this->products->findFullBySlug((string) $payload['product_slug']);

        abort_if($product === null, 404);

        $this->validateArtworkHelp($payload, $product);
        $artwork = $this->prepareArtworkPayload($request, $product);
        $payload['artwork_files'] = $artwork['files'];
        $payload['artwork_path'] = $artwork['files'][0]['path'] ?? null;
        $payload['artwork_original_name'] = $artwork['files'][0]['original_name'] ?? null;
        try {
            $personalization = app(PersonalizationUploadService::class)->prepare($request, $product);
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($artwork['new_paths']);
            throw $exception;
        }
        $payload['configuration_json'] = $personalization['configuration_json'];
        $payload['personalization_files'] = $personalization['files'];

        try {
            $this->cart->store($payload);
        } catch (Throwable $exception) {
            Storage::disk('local')->delete(array_merge($artwork['new_paths'], $personalization['new_paths']));
            if ($exception instanceof HttpExceptionInterface && $exception->getStatusCode() === 422) {
                return back()->withErrors(['configuration' => $exception->getMessage()])->withInput();
            }
            throw $exception;
        }

        return redirect()
            ->route('cart.index')
            ->with('toast', [
                'type' => 'success',
                'title' => 'Added',
                'message' => 'Your order has been added to your shopping cart.',
                'key' => 'cart-added',
                'duration' => 4200,
            ]);
    }

    public function updateOptions(UpdateCartItemOptionsRequest $request, string $cartItem): RedirectResponse
    {
        $this->assertMarket($request);
        $existingItem = $this->cart->findItem($cartItem);

        abort_if($existingItem === null, 404, 'The cart item you are trying to edit no longer exists.');

        $payload = $request->validated();
        $productSlug = (string) ($existingItem['product_slug'] ?? '');

        abort_unless(hash_equals($productSlug, (string) ($payload['product_slug'] ?? '')), 422, 'The selected product does not match this cart item.');

        $product = $this->products->findFullBySlug($productSlug);
        abort_if($product === null, 404);

        $existingArtwork = (array) data_get($existingItem, 'customization.artwork_files', []);
        $this->validateArtworkHelp($payload, $product);
        $artwork = $this->prepareArtworkPayload($request, $product, $existingArtwork);
        $payload['artwork_files'] = $artwork['files'];
        $payload['artwork_path'] = $artwork['files'][0]['path'] ?? null;
        $payload['artwork_original_name'] = $artwork['files'][0]['original_name'] ?? null;
        try {
            $personalization = app(PersonalizationUploadService::class)->prepare(
                $request, $product, (array) data_get($existingItem, 'customization.personalization_files', []),
                (array) data_get($existingItem, 'customization.configuration.roster', [])
            );
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($artwork['new_paths']);
            throw $exception;
        }
        $payload['configuration_json'] = $personalization['configuration_json'];
        $payload['personalization_files'] = $personalization['files'];

        try {
            $this->cart->replace($cartItem, $payload);
        } catch (Throwable $exception) {
            Storage::disk('local')->delete(array_merge($artwork['new_paths'], $personalization['new_paths']));
            if ($exception instanceof HttpExceptionInterface && $exception->getStatusCode() === 422) {
                return back()->withErrors(['configuration' => $exception->getMessage()])->withInput();
            }
            throw $exception;
        }

        return redirect()
            ->route('cart.index')
            ->with('toast', [
                'type' => 'success',
                'title' => 'Updated',
                'message' => 'Your product options have been updated in the cart.',
                'key' => 'cart-item-updated',
                'duration' => 4200,
            ]);
    }

    public function update(UpdateCartItemRequest $request, string $cartItem): RedirectResponse|JsonResponse
    {
        $this->assertMarket($request);
        $summary = $this->cart->update($cartItem, (int) $request->validated('quantity'));

        if ($request->expectsJson()) {
            $updatedItem = collect($summary['items'] ?? [])->firstWhere('key', $cartItem);

            return response()->json([
                'success' => true,
                'message' => 'Cart quantity updated.',
                'cart' => $summary,
                'item' => $updatedItem,
                'item_html' => $updatedItem
                    ? Blade::render('<x-storefront.cart.item-card :item="$item" />', ['item' => $updatedItem])
                    : null,
            ]);
        }

        return redirect()
            ->route('cart.index')
            ->with('status', 'Cart quantity updated.');
    }

    public function destroy(Request $request, string $cartItem): RedirectResponse|JsonResponse
    {
        $this->assertMarket($request);
        $summary = $this->cart->remove($cartItem);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Item removed from cart.',
                'cart' => $summary,
                'removed_key' => $cartItem,
            ]);
        }

        return redirect()
            ->route('cart.index')
            ->with('status', 'Item removed from cart.');
    }

    public function applyCoupon(ApplyCouponRequest $request): RedirectResponse|JsonResponse
    {
        $this->assertMarket($request);
        $summary = $this->cart->applyCoupon($request->validated('coupon_code'));
        $applied = filled($summary['coupon_code'] ?? null) && blank($summary['coupon_error'] ?? null);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => $applied,
                'message' => $applied
                    ? ($summary['coupon_message'] ?? 'Promo code applied successfully.')
                    : ($summary['coupon_error'] ?? 'This promo code is not valid for the current cart.'),
                'cart' => $summary,
            ], $applied ? 200 : 422);
        }

        return redirect()
            ->route('cart.index')
            ->with($applied ? 'status' : 'coupon_error', $applied
                ? ($summary['coupon_message'] ?? 'Promo code applied successfully.')
                : ($summary['coupon_error'] ?? 'This promo code is not valid for the current cart.'));
    }

    public function removeCoupon(Request $request): RedirectResponse|JsonResponse
    {
        $this->assertMarket($request);
        $summary = $this->cart->removeCoupon();

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Promo code removed.',
                'cart' => $summary,
            ]);
        }

        return redirect()
            ->route('cart.index')
            ->with('status', 'Promo code removed.');
    }

    public function applyRewards(Request $request): RedirectResponse|JsonResponse
    {
        $this->assertMarket($request);
        abort_unless(MarketContext::current() === 'USD', 422, 'Rewards are not available for this shopping region.');
        $this->rewards->requestCartRedemption($request->user());
        $summary = $this->cart->summary();

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Available rewards applied to this order.',
                'cart' => $summary,
            ]);
        }

        return redirect()->route('cart.index')->with('status', 'Available rewards applied to this order.');
    }

    public function removeRewards(Request $request): RedirectResponse|JsonResponse
    {
        $this->assertMarket($request);
        abort_unless(MarketContext::current() === 'USD', 422, 'Rewards are not available for this shopping region.');
        $this->rewards->clearCartRedemption();
        $summary = $this->cart->summary();

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Reward redemption removed from this order.',
                'cart' => $summary,
            ]);
        }

        return redirect()->route('cart.index')->with('status', 'Reward redemption removed from this order.');
    }

    /**
     * @param  array<int, array<string, mixed>>  $existingArtwork
     * @return array{files: array<int, array<string, mixed>>, new_paths: array<int, string>}
     */
    private function validateArtworkHelp(array $payload, array $product): void
    {
        $raw = json_decode((string) ($payload['configuration_json'] ?? '{}'), true);
        if (! is_array($raw) || ($raw['artwork_mode'] ?? null) !== 'help') {
            return;
        }

        $notes = trim((string) ($raw['artwork_help_notes'] ?? ''));
        if ($notes === '' || mb_strlen($notes) > 500) {
            throw ValidationException::withMessages([
                'artwork_help_notes' => 'Describe your design ideas (maximum 500 characters) before requesting artwork help.',
            ]);
        }

        foreach (['pantone' => 'artwork_help_color_id', 'style' => 'artwork_help_style_id'] as $type => $key) {
            if (blank($raw[$key] ?? null)) {
                continue;
            }
            $assigned = collect(data_get($product, 'artwork_preferences.'.$type, []))->pluck('id')->map(fn ($id) => (string) $id)->all();
            if (! in_array((string) $raw[$key], $assigned, true)) {
                throw ValidationException::withMessages([$key => 'This artwork preference is not available for the selected product.']);
            }
        }
    }

    private function prepareArtworkPayload(Request $request, array $product, array $existingArtwork = []): array
    {
        $settings = $product['artwork_upload'] ?? ['enabled' => false];
        $enabled = (bool) ($settings['enabled'] ?? false);
        $maximumFiles = max(1, min(12, (int) ($settings['max_files'] ?? 5)));
        $maximumSizeMb = max(1, min(25, (int) ($settings['max_file_size_mb'] ?? 15)));
        $acceptedTypes = collect($settings['accepted_types'] ?? ['pdf', 'svg', 'png', 'jpg', 'jpeg', 'webp'])
            ->map(fn ($type) => strtolower(ltrim(trim((string) $type), '.')))
            ->filter(fn ($type) => in_array($type, ['pdf', 'svg', 'png', 'jpg', 'jpeg', 'webp'], true))
            ->unique()
            ->values();

        $existingByPath = collect($existingArtwork)
            ->filter(fn ($file): bool => is_array($file) && filled($file['path'] ?? null))
            ->map(fn (array $file): array => [
                'path' => (string) $file['path'],
                'original_name' => mb_substr((string) ($file['original_name'] ?? 'Artwork file'), 0, 255),
                'size' => max(0, (int) ($file['size'] ?? 0)),
                'mime_type' => mb_substr((string) ($file['mime_type'] ?? 'application/octet-stream'), 0, 120),
                'purpose' => ($file['purpose'] ?? 'artwork') === 'reference' ? 'reference' : 'artwork',
                'gallery_design_id' => $file['gallery_design_id'] ?? null,
                ...(!empty($file['artwork_field_key']) ? ['artwork_field_key' => $file['artwork_field_key'], 'artwork_template_id' => $file['artwork_template_id'], 'artwork_field_label' => $file['artwork_field_label'] ?? $file['artwork_field_key']] : []),
            ])
            ->keyBy('path');

        if (! $enabled) {
            $retainedArtwork = $existingByPath->values();
        } elseif ($request->has('retained_artwork_json')) {
            $retainedPaths = json_decode((string) $request->input('retained_artwork_json', '[]'), true);
            $retainedArtwork = collect(is_array($retainedPaths) ? $retainedPaths : [])
                ->map(fn ($path) => $existingByPath->get((string) $path))
                ->filter()
                ->unique('path')
                ->values();
        } else {
            $retainedArtwork = $existingByPath->values();
        }

        $uploads = collect((array) $request->file('artwork_files', []));
        if ($request->hasFile('artwork_file')) {
            $uploads->push($request->file('artwork_file'));
        }
        $uploads = $uploads->filter()->values();
        $references = collect((array) $request->file('artwork_reference_files', []))->filter()->values();
        $configuration = json_decode((string) $request->input('configuration_json', '{}'), true);
        $configuration = is_array($configuration) ? $configuration : [];
        $helpMode = data_get($configuration, 'artwork_mode') === 'help';
        $existingMode = data_get($configuration, 'artwork_mode') === 'existing';
        $designId = data_get($configuration, 'existing_design_id');
        $design = null;
        if ($helpMode) $retainedArtwork = $retainedArtwork->reject(fn ($file) => !empty($file['artwork_field_key']))->values();
        if (!empty($product['artwork_template']) && $uploads->isNotEmpty()) {
            throw ValidationException::withMessages(['artwork_files' => 'Use the configured artwork fields. Reload the product page if needed.']);
        }
        $templateUploads = \App\Services\Cart\ArtworkFieldSubmission::prepare($request, $product, $configuration, $retainedArtwork);
        if (($product['existing_design_enabled'] ?? true) === false && ($existingMode || ($designId !== null && $designId !== ''))) {
            throw ValidationException::withMessages(['artwork_files' => 'Existing designs are disabled for this product. Choose another artwork option.']);
        }
        if ($designId !== null && $designId !== '') {
            if (!$enabled || !$existingMode || !is_scalar($designId) || !ctype_digit((string) $designId)) {
                throw ValidationException::withMessages(['artwork_files' => 'Invalid existing design selection.']);
            }
            $design = \App\Support\ExistingDesigns::available($product['existing_designs'] ?? [])->whereKey((int) $designId)->first();
            if (!$design) throw ValidationException::withMessages(['artwork_files'=>'This design is no longer available for the selected product.']);
            $retainedArtwork = $retainedArtwork->reject(fn ($file) => !empty($file['gallery_design_id']))->values();
            $designPath = \App\Support\PublicMedia::normalizePath((string) $design->path);
            if ($designPath === '' || !Storage::disk('public')->exists($designPath)) {
                throw ValidationException::withMessages(['artwork_files'=>'The selected design file is unavailable. Choose another design.']);
            }
        }
        if ($existingMode && !$design && $retainedArtwork->where('purpose','artwork')->filter(fn ($file) => empty($file['artwork_field_key']))->isEmpty()) {
            throw ValidationException::withMessages(['artwork_files'=>'Choose an existing design or use another artwork option.']);
        }

        if (! $enabled && ($uploads->isNotEmpty() || $references->isNotEmpty())) {
            throw ValidationException::withMessages(['artwork_files' => 'Artwork uploads are not enabled for this product.']);
        }

        $allArtworkCount = $retainedArtwork->where('purpose', 'artwork')->count() + $uploads->count() + $templateUploads->count() + ($design ? 1 : 0);
        $allReferenceCount = $retainedArtwork->where('purpose', 'reference')->count() + $references->count();
        if (! $helpMode && $allReferenceCount > 0) {
            throw ValidationException::withMessages(['artwork_reference_files' => 'Reference images are only available when requesting design help.']);
        }
        $totalFileLimit = $helpMode ? ArtworkFieldSettings::MAX_REFERENCE_FILES : ArtworkFieldSettings::MAX_FILES;
        if ($helpMode && ($allReferenceCount > ArtworkFieldSettings::MAX_REFERENCE_FILES || $allReferenceCount + $allArtworkCount > $totalFileLimit)) {
            throw ValidationException::withMessages(['artwork_reference_files' => "Choose no more than {$totalFileLimit} files for design help, including saved files."]);
        }
        if ($allArtworkCount > $maximumFiles || $allArtworkCount + $allReferenceCount > $totalFileLimit) {
            throw ValidationException::withMessages(['artwork_files' => "Choose no more than {$maximumFiles} artwork files for this product."]);
        }

        foreach ($uploads as $file) {
            $extension = strtolower((string) $file->getClientOriginalExtension());
            if (! $acceptedTypes->contains($extension)) {
                throw ValidationException::withMessages(['artwork_files' => 'One or more artwork files use an unsupported file type.']);
            }
            if ((int) $file->getSize() > ($maximumSizeMb * 1024 * 1024)) {
                throw ValidationException::withMessages(['artwork_files' => "Each artwork file must be no larger than {$maximumSizeMb} MB."]);
            }
        }

        if ($enabled && ($settings['required'] ?? false) && ! $helpMode && $allArtworkCount === 0) {
            throw ValidationException::withMessages(['artwork_files' => 'Upload or retain at least one custom artwork file for this product.']);
        }

        // Store reference images on the same private disk as artwork, but tag them
        // so downstream order/FlowTrack consumers can distinguish the two.
        $storedArtwork = collect();
        $newPaths = [];
        try {
            foreach ($uploads->map(fn ($file): array => [$file, 'artwork', []])->concat($references->map(fn ($file): array => [$file, 'reference', []]))->concat($templateUploads) as [$file, $purpose, $metadata]) {
                $path = $file->store('customer-artwork/'.hash('sha256', $request->session()->getId()), 'local');
                if (!$path) throw new \RuntimeException('Unable to store artwork.');
                $newPaths[] = $path;
                $storedArtwork->push([
                    'path' => $path,
                    'original_name' => mb_substr(basename((string) $file->getClientOriginalName()), 0, 255),
                    'size' => (int) $file->getSize(),
                    'mime_type' => mb_substr((string) ($file->getMimeType() ?: 'application/octet-stream'), 0, 120),
                    'purpose' => $purpose,
                    ...$metadata,
                ]);
            }
            // Snapshot the approved public design onto the existing private order-artwork disk.
            // Subsequent gallery edits or unpublishing cannot change a submitted order.
            if ($design) {
                $extension = match ($design->mime_type) {'image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'};
                $path = 'customer-artwork/'.hash('sha256', $request->session()->getId()).'/'.\Illuminate\Support\Str::uuid().'.'.$extension;
                $size = Storage::disk('public')->size($designPath);
                if ($size > 20 * 1024 * 1024 || $size <= 0) throw ValidationException::withMessages(['artwork_files'=>'The selected design exceeds the gallery file limit.']);
                $stream = Storage::disk('public')->readStream($designPath);
                if (!is_resource($stream)) throw new \RuntimeException('Unable to read selected design.');
                $newPaths[] = $path;
                try {
                    if (!Storage::disk('local')->put($path,$stream)) throw new \RuntimeException('Unable to store selected design.');
                } finally { if (is_resource($stream)) fclose($stream); }
                $storedArtwork->push(['path'=>$path,'original_name'=>mb_substr($design->name,0,240).'.'.$extension,'size'=>$size,'mime_type'=>$design->mime_type,'purpose'=>'artwork','gallery_design_id'=>$design->id]);
            }
        } catch (\Throwable $exception) {
            if ($newPaths) Storage::disk('local')->delete($newPaths);
            throw $exception;
        }

        $files = $retainedArtwork->concat($storedArtwork)->values()->all();

        return [
            'files' => $files,
            'new_paths' => $storedArtwork->pluck('path')->filter()->values()->all(),
        ];
    }
}
