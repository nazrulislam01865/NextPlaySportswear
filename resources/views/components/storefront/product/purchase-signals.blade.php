@props(['product' => []])

@php
    $rating = $product['rating'] ?? null;
    $reviewsCount = $product['reviews_count'] ?? null;
    $hasReviews = (bool) ($product['has_reviews'] ?? false) && is_numeric($rating) && is_numeric($reviewsCount) && (int) $reviewsCount > 0;
    $ratingLabel = $hasReviews ? number_format((float) $rating, 1) : '';
    $ratingStars = $hasReviews ? str_repeat('★', max(1, min(5, (int) round((float) $rating)))) : '';
    $activityLabel = trim((string) ($product['shopper_activity'] ?? ''));
    $sampleAvailable = (bool) data_get($product, 'sample.available', false);
    $ui = \App\Support\ProductStorefrontUi::settings($product['storefront_ui'] ?? []);
@endphp

<div class="np-product-signals" aria-label="Product rating and customer actions">
    <div class="np-product-signals__meta">
        @if($hasReviews)
            <a class="np-product-signals__rating" href="#product-reviews" aria-label="Rated {{ $ratingLabel }} out of 5 from {{ $reviewsCount }} reviews">
                <span class="np-product-signals__stars" aria-hidden="true">{{ $ratingStars }}</span>
                <strong>{{ $ratingLabel }}</strong>
                <span>({{ number_format((int) $reviewsCount) }} review{{ (int) $reviewsCount === 1 ? '' : 's' }})</span>
            </a>
        @endif

        <div
            class="np-product-signal-activity"
            data-product-detail-activity
            data-product-id="{{ $product['id'] ?? '' }}"
            @if($activityLabel === '') hidden @endif
        >
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5c5.2 0 9.4 4.4 10.7 6.1.4.5.4 1.2 0 1.8C21.4 14.6 17.2 19 12 19S2.6 14.6 1.3 12.9a1.5 1.5 0 0 1 0-1.8C2.6 9.4 6.8 5 12 5Zm0 2C7.8 7 4.3 10.4 3.2 12c1.1 1.6 4.6 5 8.8 5s7.7-3.4 8.8-5C19.7 10.4 16.2 7 12 7Zm0 2.2a2.8 2.8 0 1 1 0 5.6 2.8 2.8 0 0 1 0-5.6Z" /></svg>
            <span data-product-detail-activity-label>{{ $activityLabel }}</span>
        </div>

        @if(filled($product['sku'] ?? null))
            <div class="np-product-sku-inline" aria-label="Product SKU">
                <strong>SKU: {{ $product['sku'] }}</strong>
                <button type="button" @click="copySku(@js($product['sku']))" :title="skuCopied ? 'SKU copied' : 'Copy SKU'" :aria-label="skuCopied ? 'SKU copied' : 'Copy SKU'" aria-label="Copy SKU">
                    <svg x-show="!skuCopied" viewBox="0 0 24 24" aria-hidden="true"><rect x="8" y="8" width="11" height="11" rx="2"/><path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2"/></svg>
                    <svg x-cloak x-show="skuCopied" viewBox="0 0 24 24" aria-hidden="true"><path d="m5 12 4 4L19 6"/></svg>
                </button>
                <span class="sr-only" role="status" x-text="skuCopied ? 'SKU copied to clipboard.' : ''"></span>
            </div>
        @endif
    </div>

    <div class="np-product-signals__actions">
        @if($ui['save_enabled'])
            <button
                type="button"
                class="np-product-signal-button"
                :class="wishlisted ? 'is-saved' : ''"
                @click="toggleWishlist()"
                :aria-label="wishlistLabel()"
                :title="wishlistLabel()"
                :aria-pressed="wishlisted ? 'true' : 'false'"
                :disabled="wishlistBusy"
            >
                <x-storefront.product.ui-icon :src="$ui['save_icon']" name="heart" />
                <span x-text="wishlisted ? 'Saved' : @js($ui['save_label'])">{{ $ui['save_label'] }}</span>
            </button>
        @endif

        @if($ui['share_enabled'])
        <div class="np-product-share-wrapper">
            <button
                type="button"
                class="np-product-signal-button"
                @click="shareProduct()"
                :aria-expanded="shareOpen ? 'true' : 'false'"
                :aria-controls="shareMenuId()"
                aria-haspopup="dialog"
                aria-label="Share this product"
                :disabled="shareBusy"
            >
                <x-storefront.product.ui-icon :src="$ui['share_icon']" name="share" />
                <span>{{ $ui['share_label'] }}</span>
            </button>

            <template x-teleport="body">
                <div
                    x-cloak
                    x-show="shareOpen"
                    x-effect="shareOpen; $nextTick(() => syncShareModal(shareOpen))"
                    class="np-product-share-modal"
                    @keydown.escape.window="if (shareOpen) closeShare()"
                    @click.self="closeShare()"
                >
                    <div
                        :id="shareMenuId()"
                        class="np-product-share-modal__dialog"
                        role="dialog"
                        aria-modal="true"
                        :aria-labelledby="shareMenuId() + '-title'"
                        :aria-describedby="shareMenuId() + '-description'"
                        @keydown.tab="trapShareFocus($event)"
                    >
                        <button type="button" class="np-product-share-modal__close" :id="shareMenuId() + '-close'" aria-label="Close share dialog" @click="closeShare()">
                            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false" class="np-product-share-modal__icon-stroke"><path d="M6 6l12 12M18 6 6 18"></path></svg>
                        </button>
                        <h2 class="np-product-share-modal__title" :id="shareMenuId() + '-title'">Share</h2>
                        <p class="np-product-share-modal__description" :id="shareMenuId() + '-description'">Share this page with your network.</p>

                        <div class="np-product-share-modal__grid">
                        <button type="button" class="np-product-share-modal__tile" @click="shareThrough('facebook')">
                            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="#1877F2" d="M24 12.07C24 5.4 18.63 0 12 0S0 5.4 0 12.07C0 18.1 4.39 23.1 10.13 24v-8.44H7.08v-3.49h3.05V9.41c0-3.02 1.79-4.7 4.53-4.7 1.31 0 2.68.24 2.68.24v2.97h-1.51c-1.49 0-1.96.93-1.96 1.89v2.26h3.33l-.53 3.49h-2.8V24C19.61 23.1 24 18.1 24 12.07Z"/></svg>
                            <span>Facebook</span>
                        </button>
                        <button type="button" class="np-product-share-modal__tile" @click="shareThrough('linkedin')">
                            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="#0A66C2" d="M20.45 20.45h-3.56v-5.57c0-1.33-.03-3.04-1.85-3.04-1.86 0-2.14 1.45-2.14 2.95v5.66H9.35V9h3.41v1.56h.05c.48-.9 1.64-1.85 3.37-1.85 3.6 0 4.27 2.37 4.27 5.46v6.28ZM5.34 7.43a2.06 2.06 0 1 1 0-4.13 2.06 2.06 0 0 1 0 4.13ZM7.12 20.45H3.56V9h3.56v11.45ZM22.22 0H1.77C.79 0 0 .77 0 1.73v20.54C0 23.23.79 24 1.77 24h20.45c.98 0 1.78-.77 1.78-1.73V1.73C24 .77 23.2 0 22.22 0Z"/></svg>
                            <span>LinkedIn</span>
                        </button>
                        <button type="button" class="np-product-share-modal__tile" @click="shareThrough('x')">
                            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="#000" d="M18.9 1.15h3.68l-8.04 9.19L24 22.85h-7.41l-5.8-7.58-6.64 7.58H.47l8.6-9.83L0 1.15h7.6l5.24 6.93 6.06-6.93Zm-1.29 19.5h2.04L6.49 3.24H4.3l13.31 17.41Z"/></svg>
                            <span>X</span>
                        </button>
                        <button type="button" class="np-product-share-modal__tile" @click="shareThrough('whatsapp')">
                            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="#25D366" d="M17.47 14.38c-.3-.15-1.76-.87-2.03-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.94 1.17-.17.2-.35.22-.65.07-.3-.15-1.26-.46-2.4-1.48-.89-.79-1.49-1.77-1.66-2.07-.17-.3-.02-.46.13-.61.13-.13.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.02-.52-.08-.15-.67-1.61-.92-2.2-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.79.37-.27.3-1.04 1.02-1.04 2.48 0 1.46 1.07 2.88 1.21 3.08.15.2 2.1 3.2 5.08 4.49.71.31 1.26.49 1.69.63.71.23 1.36.2 1.87.12.57-.08 1.76-.72 2.01-1.41.25-.69.25-1.29.17-1.41-.07-.13-.27-.2-.57-.35ZM12.05 21.78h-.01a9.87 9.87 0 0 1-5.03-1.38l-.36-.21-3.74.98 1-3.65-.24-.37a9.86 9.86 0 0 1-1.51-5.26c0-5.45 4.44-9.88 9.89-9.88a9.82 9.82 0 0 1 6.99 2.9 9.82 9.82 0 0 1 2.89 6.99c0 5.45-4.44 9.88-9.88 9.88ZM20.52 3.45A11.82 11.82 0 0 0 12.05 0C5.5 0 .16 5.34.16 11.89c0 2.1.55 4.14 1.59 5.95L.06 24l6.3-1.65a11.88 11.88 0 0 0 5.68 1.45h.01c6.55 0 11.89-5.34 11.89-11.89 0-3.18-1.24-6.17-3.42-8.46Z"/></svg>
                            <span>WhatsApp</span>
                        </button>
                        <button type="button" class="np-product-share-modal__tile" @click="shareThrough('telegram')">
                            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="#26A5E4" d="M11.94 0A12 12 0 1 0 24 12 12 12 0 0 0 11.94 0Zm5.53 8.2-1.83 8.64c-.14.61-.5.76-1.01.47l-2.79-2.06-1.34 1.3c-.15.15-.27.27-.56.27l.2-2.85 5.18-4.68c.23-.2-.05-.31-.35-.11l-6.4 4.03-2.76-.86c-.6-.19-.61-.6.12-.89l10.78-4.16c.5-.18.93.12.76.9Z"/></svg>
                            <span>Telegram</span>
                        </button>
                        <button type="button" class="np-product-share-modal__tile" @click="copyProductLink()">
                                <svg x-show="!shareCopied" viewBox="0 0 24 24" aria-hidden="true" focusable="false" class="np-product-share-modal__icon-stroke"><rect x="9" y="9" width="13" height="13" rx="2"></rect><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path></svg>
                                <svg x-cloak x-show="shareCopied" viewBox="0 0 24 24" aria-hidden="true" focusable="false" class="np-product-share-modal__icon-stroke"><path d="m5 12 4 4L19 6"></path></svg>
                                <span x-text="shareCopied ? 'Copied' : 'Copy link'">Copy link</span>
                            </button>
                        <button type="button" class="np-product-share-modal__tile" @click="shareThrough('email')">
                            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false" class="np-product-share-modal__icon-stroke"><rect width="20" height="16" x="2" y="4" rx="2"></rect><path d="m22 7-10 5L2 7"></path></svg>
                            <span>Email</span>
                        </button>
                            <button type="button" class="np-product-share-modal__tile" x-show="nativeShareAvailable()" x-cloak @click="shareWithDevice()" :disabled="shareBusy">
                                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false" class="np-product-share-modal__icon-stroke"><path d="M12 16V3m0 0L7 8m5-5 5 5M5 14v5a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-5"></path></svg>
                                <span>More sharing options</span>
                            </button>
                        </div>
                        <span class="sr-only" role="status" aria-live="polite" x-text="shareCopied ? 'Product link copied to clipboard.' : ''"></span>

                        <label class="np-product-share-modal__label" :for="shareMenuId() + '-url'">Page link</label>
                        <input
                            type="text"
                            class="np-product-share-modal__input"
                            :id="shareMenuId() + '-url'"
                            readonly
                            :value="sharePayload().url"
                            @focus="$event.target.select()"
                            @click="$event.target.select()"
                        >
                    </div>
                </div>
            </template>
        </div>
        @endif

        @if($sampleAvailable)
            <button
                type="button"
                class="np-product-signal-button"
                @click="startCustomizing(); $nextTick(() => document.getElementById('sample-order')?.scrollIntoView({ behavior: 'smooth', block: 'center' }))"
            >
                <x-storefront.product.ui-icon :src="$ui['sample_icon']" name="sample" />
                <span>{{ $ui['sample_label'] }}</span>
            </button>
        @endif
    </div>

    <p
        x-cloak
        x-show="!socialConfig.authenticated && wishlisted"
        class="np-product-saved-note"
    >
        Saved on this browser. <a :href="socialConfig.login_url">Sign in to keep it across devices.</a>
    </p>
</div>
