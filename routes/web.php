<?php

use App\Http\Controllers\Storefront\Account\AccountController;
use App\Http\Controllers\Storefront\Account\AddressController;
use App\Http\Controllers\Storefront\Account\PaymentMethodController;
use App\Http\Controllers\Storefront\Account\ProfileController;
use App\Http\Controllers\Storefront\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Storefront\Auth\EmailVerificationController;
use App\Http\Controllers\Storefront\Auth\GoogleAuthenticationController;
use App\Http\Controllers\Storefront\Auth\NewPasswordController;
use App\Http\Controllers\Storefront\Auth\PasswordResetLinkController;
use App\Http\Controllers\Storefront\Auth\RegisteredUserController;
use App\Http\Controllers\Storefront\BulkQuoteController;
use App\Http\Controllers\Storefront\CartController;
use App\Http\Controllers\Storefront\ContactController;
use App\Http\Controllers\Storefront\ContentPageController;
use App\Http\Controllers\Storefront\CategoryController;
use App\Http\Controllers\Storefront\Checkout\CheckoutController;
use App\Http\Controllers\Storefront\HomeController;
use App\Http\Controllers\Storefront\NewsletterController;
use App\Http\Controllers\Storefront\OrderController;
use App\Http\Controllers\Storefront\ProductController;
use App\Http\Controllers\Storefront\ProductActivityController;
use App\Http\Controllers\Storefront\ProductWishlistController;
use App\Http\Controllers\Storefront\ReferralOfferController;
use App\Http\Controllers\Payments\PaymentReturnController;
use App\Http\Controllers\Webhooks\StripeWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('/webhooks/stripe', StripeWebhookController::class)->name('webhooks.stripe');
Route::get('/payments/{provider}/return', PaymentReturnController::class)
    ->where('provider', '[a-z0-9-]+')
    ->name('payments.return');

Route::get('/', HomeController::class)->name('home');
// Homepage discovery reads have independent budgets; browsing must not consume
// the newsletter write quota or another homepage endpoint's allowance.
Route::get('/home/gear', [HomeController::class, 'gear'])->middleware('throttle:90,1,home-gear:')->name('home.gear');
Route::get('/home/category-preview/{slug}', [HomeController::class, 'categoryPreview'])
    ->where('slug', '[^/]{1,220}')->middleware('throttle:60,1,home-category-preview:')->name('home.category-preview');
Route::post('/shopping-region', \App\Http\Controllers\Storefront\ShoppingRegionController::class)
    ->middleware('throttle:30,1')->name('shopping-region.select');
Route::get('/referral/{token}', [ReferralOfferController::class, 'show'])
    ->where('token', '[A-Za-z0-9_-]+')
    ->middleware('throttle:60,1')
    ->name('referral.offer');
Route::post('/referral/{token}/shopping-region', [ReferralOfferController::class, 'switchRegion'])
    ->where('token', '[A-Za-z0-9_-]+')
    ->middleware('throttle:30,1')
    ->name('referral.switch-region');
Route::get('/homepage/latest-products', [HomeController::class, 'latestProducts'])
    ->middleware('throttle:120,1')
    ->name('home.latest-products');
Route::get('/address-regions/{iso}', \App\Http\Controllers\Storefront\AddressRegionsController::class)
    ->middleware('throttle:90,1')->name('address.regions');
Route::get('/sitemap.xml', \App\Http\Controllers\Storefront\SitemapController::class)->name('sitemap');
Route::post('/products/visitor-activity', [ProductActivityController::class, 'track'])
    ->middleware('throttle:120,1')
    ->name('products.visitor-activity');


Route::get('/media/{path}', [\App\Http\Controllers\PublicMediaController::class, 'show'])->where('path', '.*')->name('media.public');

Route::get('/about-us', [ContentPageController::class, 'about'])->name('about');
Route::get('/contact-us', [ContactController::class, 'index'])->name('contact');
Route::post('/contact-us', [ContactController::class, 'store'])
    ->middleware('throttle:contact')
    ->name('contact.store');
Route::post('/newsletter', [NewsletterController::class, 'store'])
    ->middleware('throttle:6,1,newsletter-subscribe:')
    ->name('newsletter.store');
Route::get('/help-center', [ContentPageController::class, 'faq'])->name('faq');
Route::get('/testimonials', [ContentPageController::class, 'testimonials'])->name('testimonials.index');
Route::get('/how-to-order', [ContentPageController::class, 'howToOrder'])->name('how-to-order');
Route::get('/size-guide', [ContentPageController::class, 'sizeGuide'])->name('size-guide');
Route::get('/artwork-guidelines', [ContentPageController::class, 'artworkGuidelines'])->name('artwork-guidelines');
Route::get('/customization-guide', [ContentPageController::class, 'customizationGuide'])->name('customization-guide');
Route::get('/bulk-team-ordering', [ContentPageController::class, 'bulkOrdering'])->name('bulk-ordering');
Route::get('/bulk-quote', [BulkQuoteController::class, 'create'])->name('quote.request');
Route::get('/bulk-quote/products', [BulkQuoteController::class, 'searchProducts'])
    ->middleware('throttle:60,1')->name('quote.products.search');
Route::get('/bulk-quote/products/{product}', [BulkQuoteController::class, 'productDetails'])
    ->whereNumber('product')->middleware('throttle:60,1')->name('quote.products.show');
Route::post('/bulk-quote', [BulkQuoteController::class, 'store'])
    ->middleware('throttle:bulk-quote')
    ->name('quote.request.store');
// Guest-only bulk quotation journey. All file requests are checked again server-side.
Route::middleware(\App\Http\Middleware\PrivateGuestQuoteResponse::class)->group(function (): void {
    Route::get('/bulk-quote/track', [\App\Http\Controllers\Storefront\GuestBulkQuoteController::class, 'track'])->name('quote.guest.track');
    Route::post('/bulk-quote/track', [\App\Http\Controllers\Storefront\GuestBulkQuoteController::class, 'lookup'])->middleware('throttle:10,1')->name('quote.guest.lookup');
    Route::get('/bulk-quote/track/{reference}/submitted', [\App\Http\Controllers\Storefront\GuestBulkQuoteController::class, 'success'])->middleware('throttle:60,1')->name('quote.guest.success');
    Route::get('/bulk-quote/track/{reference}', [\App\Http\Controllers\Storefront\GuestBulkQuoteController::class, 'show'])->middleware('throttle:60,1')->name('quote.guest.show');
    Route::get('/bulk-quote/track/{reference}/review', [\App\Http\Controllers\Storefront\GuestBulkQuoteController::class, 'review'])->middleware('throttle:60,1')->name('quote.guest.review');
    Route::get('/bulk-quote/track/{reference}/changes', [\App\Http\Controllers\Storefront\GuestBulkQuoteController::class, 'changes'])->middleware('throttle:60,1')->name('quote.guest.changes');
    Route::post('/bulk-quote/track/{reference}/changes', [\App\Http\Controllers\Storefront\GuestBulkQuoteController::class, 'sendChanges'])->middleware('throttle:6,1')->name('quote.guest.changes.send');
    Route::post('/bulk-quote/track/{reference}/message', [\App\Http\Controllers\Storefront\GuestBulkQuoteController::class, 'sendMessage'])->middleware('throttle:quote-message')->name('quote.guest.message');
    Route::post('/bulk-quote/track/{reference}/decision', [\App\Http\Controllers\Storefront\GuestBulkQuoteController::class, 'decision'])->middleware('throttle:guest-quote-decision')->name('quote.guest.decision');
    Route::get('/bulk-quote/track/{reference}/file/{file}', [\App\Http\Controllers\Storefront\GuestBulkQuoteController::class, 'file'])->middleware('throttle:30,1')->name('quote.guest.file');
});
Route::get('/shipping-delivery', [ContentPageController::class, 'shipping'])->name('shipping');
Route::get('/sustainability', [ContentPageController::class, 'sustainability'])->name('sustainability');
Route::get('/returns-refunds-exchanges', [ContentPageController::class, 'returns'])->name('returns');
Route::get('/payment-information', [ContentPageController::class, 'payment'])->name('payment-information');

// Direct invoice pages are separate from normal checkout and never expose invoice data by number alone.
Route::middleware(['not.admin', \App\Http\Middleware\PrivateGuestQuoteResponse::class])->group(function (): void {
    Route::get('/make-a-payment', [\App\Http\Controllers\Storefront\DirectInvoicePaymentController::class, 'lookup'])->name('direct-invoices.lookup');
    Route::post('/make-a-payment', [\App\Http\Controllers\Storefront\DirectInvoicePaymentController::class, 'find'])->middleware('throttle:8,1')->name('direct-invoices.find');
    Route::get('/direct-invoices/link/{token}', [\App\Http\Controllers\Storefront\DirectInvoicePaymentController::class, 'token'])->where('token', '[A-Za-z0-9_-]{32,200}')->middleware('throttle:20,1')->name('direct-invoices.token');
    Route::get('/direct-invoices/return', [\App\Http\Controllers\Storefront\DirectInvoicePaymentController::class, 'returned'])->middleware('throttle:30,1')->name('direct-invoices.return');
    Route::get('/direct-invoices/{number}', [\App\Http\Controllers\Storefront\DirectInvoicePaymentController::class, 'show'])->where('number', '[A-Za-z0-9-]{1,80}')->middleware('throttle:60,1')->name('direct-invoices.show');
    Route::get('/direct-invoices/{number}/download', [\App\Http\Controllers\Storefront\DirectInvoicePaymentController::class, 'download'])->where('number', '[A-Za-z0-9-]{1,80}')->middleware('throttle:20,1')->name('direct-invoices.download');
    Route::get('/direct-invoices/{number}/artwork/{itemId}', [\App\Http\Controllers\Storefront\DirectInvoicePaymentController::class, 'artwork'])->where('number', '[A-Za-z0-9-]{1,80}')->whereNumber('itemId')->middleware('throttle:20,1')->name('direct-invoices.artwork');
    Route::post('/direct-invoices/{number}/checkout', [\App\Http\Controllers\Storefront\DirectInvoicePaymentController::class, 'checkout'])->where('number', '[A-Za-z0-9-]{1,80}')->middleware('throttle:8,1')->name('direct-invoices.checkout');
});

Route::get('/privacy-policy', [ContentPageController::class, 'privacy'])->name('privacy');
Route::get('/terms-conditions', [ContentPageController::class, 'terms'])->name('terms');
Route::get('/cookie-policy', [ContentPageController::class, 'cookies'])->name('cookies');
Route::get('/accessibility', [ContentPageController::class, 'accessibility'])->name('accessibility');

Route::permanentRedirect('/about', '/about-us');
Route::permanentRedirect('/contact', '/contact-us');
Route::permanentRedirect('/faq', '/help-center');
Route::permanentRedirect('/help', '/help-center');
Route::permanentRedirect('/shipping', '/shipping-delivery');
Route::permanentRedirect('/returns', '/returns-refunds-exchanges');
Route::permanentRedirect('/privacy', '/privacy-policy');
Route::permanentRedirect('/terms', '/terms-conditions');
Route::permanentRedirect('/cookies', '/cookie-policy');
Route::permanentRedirect('/accessibility-statement', '/accessibility');



Route::prefix('admin')->name('admin.')->middleware('admin.hidden')->group(function () {
    Route::get('/login', [\App\Http\Controllers\Admin\Auth\AdminSessionController::class, 'create'])->name('login');
    Route::post('/login', [\App\Http\Controllers\Admin\Auth\AdminSessionController::class, 'store'])
        ->middleware('throttle:admin-login')
        ->name('login.store');

    Route::middleware(['auth:admin', 'admin', 'admin.permission', 'admin.activity'])->group(function () {
        Route::get('/', \App\Http\Controllers\Admin\DashboardController::class)->name('dashboard');
        Route::post('/logout', [\App\Http\Controllers\Admin\Auth\AdminSessionController::class, 'destroy'])->name('logout');

        Route::get('/notifications', [\App\Http\Controllers\Admin\NotificationController::class, 'index'])->name('notifications.index');
        Route::get('/notifications/feed', [\App\Http\Controllers\Admin\NotificationController::class, 'feed'])->middleware(\App\Http\Middleware\PreserveAdminFormFlash::class)->name('notifications.feed');
        Route::post('/notifications/read-all', [\App\Http\Controllers\Admin\NotificationController::class, 'markAllRead'])->name('notifications.read-all');
        Route::post('/notifications/{notification}/read', [\App\Http\Controllers\Admin\NotificationController::class, 'markRead'])->name('notifications.read');
        Route::post('/notifications/pusher/auth', [\App\Http\Controllers\Admin\NotificationController::class, 'pusherAuth'])->name('notifications.pusher-auth');

        // Contact Us inbox. Read, update, and private-file routes use separate Commerce permissions.
        Route::get('/contact-requests', [\App\Http\Controllers\Admin\ContactRequestController::class, 'index'])->name('contact-requests.index');
        Route::get('/contact-requests/{contactMessage}', [\App\Http\Controllers\Admin\ContactRequestController::class, 'show'])->name('contact-requests.show');
        Route::patch('/contact-requests/{contactMessage}', [\App\Http\Controllers\Admin\ContactRequestController::class, 'update'])
            ->middleware('throttle:30,1')->name('contact-requests.update');
        Route::get('/contact-requests/{contactMessage}/attachment', [\App\Http\Controllers\Admin\ContactRequestController::class, 'attachment'])
            ->name('contact-requests.attachment');

        Route::get('/newsletter-subscribers', [\App\Http\Controllers\Admin\NewsletterSubscriberController::class, 'index'])->name('newsletter-subscribers.index');
        Route::get('/newsletter-subscribers/export', [\App\Http\Controllers\Admin\NewsletterSubscriberController::class, 'export'])->name('newsletter-subscribers.export');

        // Reusable per-item personalization: leaf-category creation, product-only assignment.
        Route::prefix('personalization-templates')->name('personalization-templates.')->group(function () {
            $controller = \App\Http\Controllers\Admin\PersonalizationTemplateController::class;
            Route::get('/', [$controller, 'index'])->name('index');
            Route::get('/create', [$controller, 'create'])->name('create');
            Route::post('/', [$controller, 'store'])->name('store');
            Route::get('/{personalizationTemplate}/edit', [$controller, 'edit'])->name('edit');
            Route::put('/{personalizationTemplate}', [$controller, 'update'])->name('update');
            Route::get('/{personalizationTemplate}/fields', [$controller, 'fields'])->name('fields');
            Route::get('/{personalizationTemplate}/pantone-search', [$controller, 'searchPantones'])->name('pantones.search');
            Route::put('/{personalizationTemplate}/fields', [$controller, 'saveFields'])->name('fields.update');
            Route::get('/{personalizationTemplate}/preview', [$controller, 'preview'])->name('preview');
            Route::post('/{personalizationTemplate}/publish', [$controller, 'publish'])->name('publish');
            Route::post('/{personalizationTemplate}/duplicate', [$controller, 'duplicate'])->name('duplicate');
            Route::delete('/{personalizationTemplate}', [$controller, 'destroy'])->name('destroy');
        });

        Route::get('/media-library/designs', [\App\Http\Controllers\Admin\ExistingDesignController::class, 'index'])->middleware('admin.permission:media.view')->name('media-library.designs.index');
        Route::patch('/media-library/designs/images/{media}', [\App\Http\Controllers\Admin\ExistingDesignController::class, 'updateImage'])->middleware('admin.permission:media.manage')->name('media-library.designs.update');
        Route::post('/media-library/designs/groups', [\App\Http\Controllers\Admin\ExistingDesignController::class, 'storeGroup'])->middleware('admin.permission:media.manage')->name('media-library.designs.store');
        Route::patch('/media-library/designs/groups/{group}', [\App\Http\Controllers\Admin\ExistingDesignController::class, 'updateGroup'])->middleware('admin.permission:media.manage')->name('media-library.designs.group-update');
        Route::get('/media-library', [\App\Http\Controllers\Admin\MediaLibraryController::class, 'index'])->name('media-library.index');
        Route::get('/media-library/upload', [\App\Http\Controllers\Admin\MediaLibraryController::class, 'upload'])->name('media-library.upload');
        Route::patch('/media-library/{media}', [\App\Http\Controllers\Admin\MediaLibraryController::class, 'update'])->name('media-library.update');
        Route::delete('/media-library/{media}', [\App\Http\Controllers\Admin\MediaLibraryController::class, 'destroy'])->name('media-library.destroy');
        Route::get('/media-library/{media}/download', [\App\Http\Controllers\Admin\MediaLibraryController::class, 'download'])->name('media-library.download');
        Route::get('/media-library/{media}/preview', [\App\Http\Controllers\Admin\MediaLibraryController::class, 'preview'])->name('media-library.preview');
        Route::post('/media-library', [\App\Http\Controllers\Admin\MediaLibraryController::class, 'store'])
            ->middleware('throttle:30,1')
            ->name('media-library.store');

        Route::get('/bulk-quote-icons', [\App\Http\Controllers\Admin\BulkQuoteIconController::class, 'edit'])->name('bulk-quote-icons.edit');
        Route::put('/bulk-quote-icons', [\App\Http\Controllers\Admin\BulkQuoteIconController::class, 'update'])->name('bulk-quote-icons.update');
        Route::put('/bulk-quote-icons/contact', [\App\Http\Controllers\Admin\BulkQuoteIconController::class, 'updateContact'])->name('bulk-quote-icons.contact.update');

        Route::get('/storefront-branding', [\App\Http\Controllers\Admin\StorefrontBrandingController::class, 'edit'])->name('storefront-branding.edit');
        Route::put('/storefront-branding', [\App\Http\Controllers\Admin\StorefrontBrandingController::class, 'update'])->name('storefront-branding.update');

        Route::get('/header-topbar-settings', [\App\Http\Controllers\Admin\HeaderTopbarController::class, 'edit'])->name('header-topbar-settings.edit');
        Route::put('/header-topbar-settings', [\App\Http\Controllers\Admin\HeaderTopbarController::class, 'update'])->name('header-topbar-settings.update');
        Route::get('/footer-settings', [\App\Http\Controllers\Admin\StorefrontFooterController::class, 'edit'])->name('footer-settings.edit');
        Route::put('/footer-settings', [\App\Http\Controllers\Admin\StorefrontFooterController::class, 'update'])->name('footer-settings.update');

        Route::get('/product-detail-controls', [\App\Http\Controllers\Admin\ProductDetailUiSettingsController::class, 'edit'])->name('product-detail-controls.edit');
        Route::put('/product-detail-controls', [\App\Http\Controllers\Admin\ProductDetailUiSettingsController::class, 'update'])->name('product-detail-controls.update');

        Route::get('/about-page', [\App\Http\Controllers\Admin\AboutPageController::class, 'edit'])->name('about-page.edit');
        Route::put('/about-page', [\App\Http\Controllers\Admin\AboutPageController::class, 'update'])->name('about-page.update');

        Route::get('/shipping-delivery-page', [\App\Http\Controllers\Admin\ShippingDeliveryPageController::class, 'edit'])->name('shipping-delivery-page.edit');
        Route::put('/shipping-delivery-page', [\App\Http\Controllers\Admin\ShippingDeliveryPageController::class, 'update'])->name('shipping-delivery-page.update');

        Route::get('/size-guide-page', [\App\Http\Controllers\Admin\SizeGuidePageController::class, 'edit'])->name('size-guide-page.edit');
        Route::put('/size-guide-page', [\App\Http\Controllers\Admin\SizeGuidePageController::class, 'update'])->name('size-guide-page.update');

        Route::get('/artwork-guidelines-page', [\App\Http\Controllers\Admin\ArtworkGuidelinesPageController::class, 'edit'])->name('artwork-guidelines-page.edit');
        Route::put('/artwork-guidelines-page', [\App\Http\Controllers\Admin\ArtworkGuidelinesPageController::class, 'update'])->name('artwork-guidelines-page.update');

        Route::get('/how-to-order-page', [\App\Http\Controllers\Admin\HowToOrderPageController::class, 'edit'])->name('how-to-order-page.edit');
        Route::put('/how-to-order-page', [\App\Http\Controllers\Admin\HowToOrderPageController::class, 'update'])->name('how-to-order-page.update');

        Route::get('/returns-policy-page', [\App\Http\Controllers\Admin\ReturnsPolicyPageController::class, 'edit'])->name('returns-policy-page.edit');
        Route::put('/returns-policy-page', [\App\Http\Controllers\Admin\ReturnsPolicyPageController::class, 'update'])->name('returns-policy-page.update');

        Route::get('/contact-page', [\App\Http\Controllers\Admin\ContactPageController::class, 'edit'])->name('contact-page.edit');
        Route::put('/contact-page', [\App\Http\Controllers\Admin\ContactPageController::class, 'update'])->name('contact-page.update');
        Route::get('/contact-page/messages/{contactMessage}/attachment', [\App\Http\Controllers\Admin\ContactPageController::class, 'downloadAttachment'])->name('contact-page.attachment');

        Route::get('/terms-page', [\App\Http\Controllers\Admin\TermsPageController::class, 'edit'])->name('terms-page.edit');
        Route::put('/terms-page', [\App\Http\Controllers\Admin\TermsPageController::class, 'update'])->name('terms-page.update');

        Route::get('/payment-page', [\App\Http\Controllers\Admin\PaymentPageController::class, 'edit'])->name('payment-page.edit');
        Route::put('/payment-page', [\App\Http\Controllers\Admin\PaymentPageController::class, 'update'])->name('payment-page.update');

        Route::get('/privacy-page', [\App\Http\Controllers\Admin\PrivacyPageController::class, 'edit'])->name('privacy-page.edit');
        Route::put('/privacy-page', [\App\Http\Controllers\Admin\PrivacyPageController::class, 'update'])->name('privacy-page.update');

        Route::get('/sustainability-page', [\App\Http\Controllers\Admin\SustainabilityPageController::class, 'edit'])->name('sustainability-page.edit');
        Route::put('/sustainability-page', [\App\Http\Controllers\Admin\SustainabilityPageController::class, 'update'])->name('sustainability-page.update');

        Route::prefix('email-customization')->name('email-customization.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Admin\EmailCustomizationController::class, 'templates'])->name('index');
            Route::get('/templates', [\App\Http\Controllers\Admin\EmailCustomizationController::class, 'templates'])->name('templates.index');
            Route::get('/templates/create', [\App\Http\Controllers\Admin\EmailCustomizationController::class, 'createTemplate'])->name('templates.create');
            Route::post('/templates', [\App\Http\Controllers\Admin\EmailCustomizationController::class, 'storeTemplate'])->name('templates.store');
            Route::get('/templates/{template}/edit', [\App\Http\Controllers\Admin\EmailCustomizationController::class, 'editTemplate'])->name('templates.edit');
            Route::put('/templates/{template}', [\App\Http\Controllers\Admin\EmailCustomizationController::class, 'updateTemplate'])->name('templates.update');
            Route::post('/templates/{template}/duplicate', [\App\Http\Controllers\Admin\EmailCustomizationController::class, 'duplicateTemplate'])->name('templates.duplicate');
            Route::delete('/templates/{template}', [\App\Http\Controllers\Admin\EmailCustomizationController::class, 'destroyTemplate'])->name('templates.destroy');
            Route::get('/templates/{template}/visibility', [\App\Http\Controllers\Admin\EmailCustomizationController::class, 'visibility'])->name('templates.visibility');
            Route::put('/templates/{template}/visibility', [\App\Http\Controllers\Admin\EmailCustomizationController::class, 'updateVisibility'])->name('templates.visibility.update');
            Route::get('/templates/{template}/preview', [\App\Http\Controllers\Admin\EmailCustomizationController::class, 'preview'])->name('templates.preview');
            Route::post('/templates/{template}/send-test', [\App\Http\Controllers\Admin\EmailCustomizationController::class, 'sendTest'])->name('templates.send-test');
            Route::get('/forwarding', [\App\Http\Controllers\Admin\ConfirmationForwardController::class, 'edit'])->name('forwarding.edit');
            Route::put('/forwarding', [\App\Http\Controllers\Admin\ConfirmationForwardController::class, 'update'])->middleware('throttle:10,1')->name('forwarding.update');
            Route::get('/branding', [\App\Http\Controllers\Admin\EmailCustomizationController::class, 'branding'])->name('branding.edit');
            Route::put('/branding', [\App\Http\Controllers\Admin\EmailCustomizationController::class, 'updateBranding'])->name('branding.update');
        });

        Route::get('/homepage', [\App\Http\Controllers\Admin\HomepageSectionController::class, 'index'])->name('homepage.sections.index');
        Route::get('/homepage/sections/{key}', [\App\Http\Controllers\Admin\HomepageSectionController::class, 'edit'])->name('homepage.sections.edit');
        Route::patch('/homepage/sections/{key}', [\App\Http\Controllers\Admin\HomepageSectionController::class, 'update'])->name('homepage.sections.update');
        Route::patch('/homepage-slides/{homepageSlide}/toggle', [\App\Http\Controllers\Admin\HomepageSlideController::class, 'toggle'])->name('homepage-slides.toggle');
        Route::resource('homepage-slides', \App\Http\Controllers\Admin\HomepageSlideController::class)->except('show');

        Route::get('/personalization-categories', [\App\Http\Controllers\Admin\PersonalizationCategoryController::class, 'index'])
            ->name('personalization-categories.index');

        Route::get('/products/stats', [\App\Http\Controllers\Admin\ProductController::class, 'stats'])->name('products.stats');
        Route::get('/products/search-suggestions', [\App\Http\Controllers\Admin\ProductController::class, 'suggestions'])->name('products.suggestions');
        Route::post('/products/{product}/duplicate', [\App\Http\Controllers\Admin\ProductController::class, 'duplicate'])->name('products.duplicate');
        Route::post('/products/bulk', [\App\Http\Controllers\Admin\ProductController::class, 'bulk'])->name('products.bulk');
        Route::resource('products', \App\Http\Controllers\Admin\ProductController::class);
        Route::put('/categories/catalog-banner', [\App\Http\Controllers\Admin\CategoryController::class, 'updateCatalogBanner'])->name('categories.catalog-banner.update');
        Route::post('/categories/bulk', [\App\Http\Controllers\Admin\CategoryOperationsController::class, 'bulk'])->name('categories.bulk');
        Route::post('/categories/{category}/duplicate', [\App\Http\Controllers\Admin\CategoryController::class, 'duplicate'])->name('categories.duplicate');
        Route::get('/categories/export', [\App\Http\Controllers\Admin\CategoryOperationsController::class, 'export'])->name('categories.export');
        Route::post('/categories/import', [\App\Http\Controllers\Admin\CategoryOperationsController::class, 'import'])
            ->middleware('throttle:3,1')
            ->name('categories.import');
        Route::get('/categories-ordering', [\App\Http\Controllers\Admin\CategoryOperationsController::class, 'ordering'])->name('categories.ordering');
        Route::put('/categories-ordering', [\App\Http\Controllers\Admin\CategoryOperationsController::class, 'updateOrdering'])->name('categories.ordering.update');
        Route::post('/categories/products/sync-legacy', [\App\Http\Controllers\Admin\CategoryProductController::class, 'syncLegacyAssignments'])->name('categories.products.sync-legacy');
        Route::get('/categories/{category}/products', [\App\Http\Controllers\Admin\CategoryProductController::class, 'index'])->name('categories.products.index');
        Route::put('/categories/{category}/products', [\App\Http\Controllers\Admin\CategoryProductController::class, 'update'])->name('categories.products.update');
        Route::delete('/categories/{category}/products/{product}', [\App\Http\Controllers\Admin\CategoryProductController::class, 'destroy'])->name('categories.products.destroy');
        Route::resource('categories', \App\Http\Controllers\Admin\CategoryController::class)->except('show');
        Route::resource('attributes', \App\Http\Controllers\Admin\AttributeController::class)->except('show');
        Route::get('/artwork-preferences/{type}', [\App\Http\Controllers\Admin\ArtworkPreferenceController::class, 'index'])->name('artwork-preferences.index');
        Route::get('/artwork-preferences/{type}/create', [\App\Http\Controllers\Admin\ArtworkPreferenceController::class, 'create'])->name('artwork-preferences.create');
        Route::post('/artwork-preferences/{type}', [\App\Http\Controllers\Admin\ArtworkPreferenceController::class, 'store'])->name('artwork-preferences.store');
        Route::get('/artwork-preferences/{type}/{preference}/edit', [\App\Http\Controllers\Admin\ArtworkPreferenceController::class, 'edit'])->name('artwork-preferences.edit');
        Route::put('/artwork-preferences/{type}/{preference}', [\App\Http\Controllers\Admin\ArtworkPreferenceController::class, 'update'])->name('artwork-preferences.update');
        Route::delete('/artwork-preferences/{type}/{preference}', [\App\Http\Controllers\Admin\ArtworkPreferenceController::class, 'destroy'])->name('artwork-preferences.destroy');
        Route::get(
            '/jersey-customization-options/type/{type}',
            [\App\Http\Controllers\Admin\JerseyCustomizationOptionController::class, 'typeIndex']
        )->name('jersey-customization-options.type');
        Route::post(
            '/jersey-customization-options/type/{type}/import-fabrics',
            [\App\Http\Controllers\Admin\JerseyCustomizationOptionController::class, 'importFabrics']
        )->name('jersey-customization-options.import-fabrics');
        Route::resource(
            'jersey-customization-options',
            \App\Http\Controllers\Admin\JerseyCustomizationOptionController::class
        )->parameters([
            'jersey-customization-options' => 'jerseyCustomizationOption',
        ])->except('show');
        Route::get(
            '/world-cup-customization-options/type/{type}',
            [\App\Http\Controllers\Admin\WorldCupCustomizationOptionController::class, 'typeIndex']
        )->name('world-cup-customization-options.type');
        Route::resource(
            'world-cup-customization-options',
            \App\Http\Controllers\Admin\WorldCupCustomizationOptionController::class
        )->parameters([
            'world-cup-customization-options' => 'worldCupCustomizationOption',
        ])->except('show');
        Route::get(
            '/training-vest-customization-options/type/{type}',
            [\App\Http\Controllers\Admin\TrainingVestCustomizationOptionController::class, 'typeIndex']
        )->name('training-vest-customization-options.type');
        Route::get(
            '/training-vest-customization-options/size-groups/create',
            [\App\Http\Controllers\Admin\TrainingVestCustomizationOptionController::class, 'createSizeGroup']
        )->name('training-vest-size-option-groups.create');
        Route::post(
            '/training-vest-customization-options/size-groups',
            [\App\Http\Controllers\Admin\TrainingVestCustomizationOptionController::class, 'storeSizeGroup']
        )->name('training-vest-size-option-groups.store');
        Route::get(
            '/training-vest-customization-options/size-groups/{trainingVestSizeOptionGroup}/edit',
            [\App\Http\Controllers\Admin\TrainingVestCustomizationOptionController::class, 'editSizeGroup']
        )->name('training-vest-size-option-groups.edit');
        Route::put(
            '/training-vest-customization-options/size-groups/{trainingVestSizeOptionGroup}',
            [\App\Http\Controllers\Admin\TrainingVestCustomizationOptionController::class, 'updateSizeGroup']
        )->name('training-vest-size-option-groups.update');
        Route::delete(
            '/training-vest-customization-options/size-groups/{trainingVestSizeOptionGroup}',
            [\App\Http\Controllers\Admin\TrainingVestCustomizationOptionController::class, 'destroySizeGroup']
        )->name('training-vest-size-option-groups.destroy');
        Route::resource(
            'training-vest-customization-options',
            \App\Http\Controllers\Admin\TrainingVestCustomizationOptionController::class
        )->parameters([
            'training-vest-customization-options' => 'trainingVestCustomizationOption',
        ])->except('show');
        Route::resource(
            'size-option-groups',
            \App\Http\Controllers\Admin\SizeOptionGroupController::class
        )->parameters([
            'size-option-groups' => 'sizeOptionGroup',
        ])->except('show');
        Route::resource('menus', \App\Http\Controllers\Admin\MenuController::class)->except('show');
        Route::get('/promotions/sales', [\App\Http\Controllers\Admin\SaleCampaignController::class, 'index'])->name('promotions.sales.index');
        Route::get('/promotions/sales/options', [\App\Http\Controllers\Admin\SaleCampaignController::class, 'options'])->name('promotions.sales.options');
        Route::get('/promotions/sales/create', [\App\Http\Controllers\Admin\SaleCampaignController::class, 'create'])->name('promotions.sales.create');
        Route::post('/promotions/sales', [\App\Http\Controllers\Admin\SaleCampaignController::class, 'store'])->name('promotions.sales.store');
        Route::get('/promotions/sales/{saleCampaign}/edit', [\App\Http\Controllers\Admin\SaleCampaignController::class, 'edit'])->name('promotions.sales.edit');
        Route::put('/promotions/sales/{saleCampaign}', [\App\Http\Controllers\Admin\SaleCampaignController::class, 'update'])->name('promotions.sales.update');
        Route::get('/promotions/banners', [\App\Http\Controllers\Admin\SaleBannerController::class, 'index'])->name('promotions.banners.index');
        Route::post('/promotions/banners', [\App\Http\Controllers\Admin\SaleBannerController::class, 'store'])->name('promotions.banners.store');
        Route::put('/promotions/banners/{saleBanner}', [\App\Http\Controllers\Admin\SaleBannerController::class, 'update'])->name('promotions.banners.update');
        Route::delete('/promotions/banners/{saleBanner}', [\App\Http\Controllers\Admin\SaleBannerController::class, 'destroy'])->name('promotions.banners.destroy');
        Route::post('/promotions/banners/reorder', [\App\Http\Controllers\Admin\SaleBannerController::class, 'reorder'])->name('promotions.banners.reorder');
        Route::resource('time-zones', \App\Http\Controllers\Admin\TimeZoneController::class)
            ->parameters(['time-zones' => 'timeZone'])
            ->except('show');
        Route::resource('coupons', \App\Http\Controllers\Admin\CouponController::class)->except('show');
        Route::post('/rural-area-surcharges/import/start', [\App\Http\Controllers\Admin\RuralAreaSurchargeController::class, 'importStart'])
            ->middleware('throttle:10,1')
            ->name('rural-area-surcharges.import.start');
        Route::post('/rural-area-surcharges/import/chunk', [\App\Http\Controllers\Admin\RuralAreaSurchargeController::class, 'importChunk'])
            ->middleware('throttle:120,1')
            ->name('rural-area-surcharges.import.chunk');
        Route::post('/rural-area-surcharges/import/finish', [\App\Http\Controllers\Admin\RuralAreaSurchargeController::class, 'importFinish'])
            ->middleware('throttle:10,1')
            ->name('rural-area-surcharges.import.finish');
        Route::resource('rural-area-surcharges', \App\Http\Controllers\Admin\RuralAreaSurchargeController::class)
            ->parameters(['rural-area-surcharges' => 'ruralAreaSurcharge'])
            ->except('show');
        Route::resource('production-methods', \App\Http\Controllers\Admin\ProductionMethodController::class)
            ->parameters(['production-methods' => 'productionMethod'])
            ->except('show');
        Route::resource('shipping-methods', \App\Http\Controllers\Admin\ShippingMethodController::class)
            ->parameters(['shipping-methods' => 'shippingMethod'])
            ->except('show');
        Route::patch('holiday-calendars/{holidayCalendar}/toggle-status', [\App\Http\Controllers\Admin\HolidayCalendarController::class, 'toggleStatus'])
            ->name('holiday-calendars.toggle-status');
        Route::resource('holiday-calendars', \App\Http\Controllers\Admin\HolidayCalendarController::class)
            ->parameters(['holiday-calendars' => 'holidayCalendar']);
        Route::resource('faqs', \App\Http\Controllers\Admin\FaqController::class)
            ->except('show');
        Route::resource('genders', \App\Http\Controllers\Admin\GenderController::class)
            ->except('show');
        Route::get('country-geography/import-template', [\App\Http\Controllers\Admin\CountryGeographyImportController::class, 'template'])->name('country-geography.template');
        Route::post('country-geography/import', [\App\Http\Controllers\Admin\CountryGeographyImportController::class, 'store'])->middleware('throttle:5,1')->name('country-geography.import');
        Route::get('country-calling-codes/{countryCallingCode}/regions', [\App\Http\Controllers\Admin\CountryRegionController::class, 'index'])->name('country-regions.index');
        Route::get('country-calling-codes/{countryCallingCode}/regions/import-template', [\App\Http\Controllers\Admin\CountryRegionImportController::class, 'template'])->name('country-regions.import-template');
        Route::post('country-calling-codes/{countryCallingCode}/regions/import', [\App\Http\Controllers\Admin\CountryRegionImportController::class, 'store'])->middleware('throttle:5,1')->name('country-regions.import');
        Route::post('country-calling-codes/{countryCallingCode}/regions', [\App\Http\Controllers\Admin\CountryRegionController::class, 'store'])->name('country-regions.store');
        Route::put('country-calling-codes/{countryCallingCode}/regions/{region}', [\App\Http\Controllers\Admin\CountryRegionController::class, 'update'])->name('country-regions.update');
        Route::delete('country-calling-codes/{countryCallingCode}/regions/{region}', [\App\Http\Controllers\Admin\CountryRegionController::class, 'destroy'])->name('country-regions.destroy');
        Route::post('country-calling-codes/quick-store', [\App\Http\Controllers\Admin\CountryCallingCodeController::class, 'quickStore'])
            ->name('country-calling-codes.quick-store');
        Route::resource('storefront-currencies', \App\Http\Controllers\Admin\StorefrontCurrencyController::class)
            ->parameters(['storefront-currencies'=>'invoiceCurrency'])->where(['invoiceCurrency'=>'[A-Z]{3}'])->except(['show']);
        Route::resource('country-calling-codes', \App\Http\Controllers\Admin\CountryCallingCodeController::class)
            ->parameters(['country-calling-codes' => 'countryCallingCode'])
            ->except('show');
        Route::resource('bulk-quote-payment-terms', \App\Http\Controllers\Admin\BulkQuotePaymentTermController::class)
            ->parameters(['bulk-quote-payment-terms' => 'bulkQuotePaymentTerm'])
            ->only(['index', 'store', 'update', 'destroy']);
        Route::resource('bulk-quote-budget-ranges', \App\Http\Controllers\Admin\BulkQuoteBudgetRangeController::class)
            ->parameters(['bulk-quote-budget-ranges' => 'bulkQuoteBudgetRange'])
            ->except('show');
        Route::resource('payment-methods', \App\Http\Controllers\Admin\PaymentMethodController::class)
            ->parameters(['payment-methods' => 'paymentMethod'])
            ->except('show');


        Route::get('/reward-program', [\App\Http\Controllers\Admin\RewardProgramController::class, 'edit'])->name('reward-program.edit');
        Route::put('/reward-program', [\App\Http\Controllers\Admin\RewardProgramController::class, 'update'])->name('reward-program.update');

        Route::get('/customers', [\App\Http\Controllers\Admin\CustomerController::class, 'index'])->name('customers.index');
        Route::get('/customers/{customer}', [\App\Http\Controllers\Admin\CustomerController::class, 'show'])->name('customers.show');
        Route::patch('/customers/{customer}/suspend', [\App\Http\Controllers\Admin\CustomerController::class, 'suspend'])
            ->middleware('throttle:10,1')
            ->name('customers.suspend');
        Route::patch('/customers/{customer}/reactivate', [\App\Http\Controllers\Admin\CustomerController::class, 'reactivate'])
            ->middleware('throttle:10,1')
            ->name('customers.reactivate');
        Route::patch('/customers/{customer}/rewards', [\App\Http\Controllers\Admin\CustomerRewardController::class, 'update'])
            ->middleware('throttle:20,1')
            ->name('customers.rewards.update');
        Route::post('/customers/{customer}/rewards', [\App\Http\Controllers\Admin\CustomerRewardController::class, 'store'])
            ->middleware('throttle:20,1')
            ->name('customers.rewards.store');

        Route::get('/users', [\App\Http\Controllers\Admin\AdminUserController::class, 'index'])->name('users.index');
        Route::post('/users', [\App\Http\Controllers\Admin\AdminUserController::class, 'store'])
            ->middleware('throttle:10,1')
            ->name('users.store');
        Route::patch('/users/{user}', [\App\Http\Controllers\Admin\AdminUserController::class, 'update'])
            ->middleware('throttle:20,1')
            ->name('users.update');

        Route::get('/role-matrix', [\App\Http\Controllers\Admin\RoleMatrixController::class, 'index'])->name('role-matrix.index');
        Route::post('/role-matrix/roles', [\App\Http\Controllers\Admin\RoleMatrixController::class, 'storeRole'])
            ->middleware('throttle:10,1')
            ->name('role-matrix.roles.store');
        Route::post('/role-matrix', [\App\Http\Controllers\Admin\RoleMatrixController::class, 'update'])
            ->middleware('throttle:20,1')
            ->name('role-matrix.update');


        // Invoice operations have explicit Commerce permissions, independent of general orders.
        Route::prefix('direct-invoices')->name('direct-invoices.')->controller(\App\Http\Controllers\Admin\DirectInvoiceController::class)->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->middleware('throttle:20,1,direct-invoice-admin-store')->name('store');
            Route::get('/catalog', 'catalog')->middleware([\App\Http\Middleware\PreserveAdminFormFlash::class, 'throttle:60,1,direct-invoice-admin-catalog'])->name('catalog');
            Route::get('/customers', 'customers')->middleware([\App\Http\Middleware\PreserveAdminFormFlash::class, 'throttle:30,1,direct-invoice-admin-customers'])->name('customers');
            Route::post('/remote-area-status', 'remoteAreaStatus')->middleware('throttle:60,1,direct-invoice-admin-remote-area')->name('remote-area-status');
            Route::get('/countries', 'countries')->middleware([\App\Http\Middleware\PreserveAdminFormFlash::class, 'throttle:60,1,direct-invoice-admin-countries'])->name('countries');
            Route::get('/currencies', 'currencies')->middleware([\App\Http\Middleware\PreserveAdminFormFlash::class, 'throttle:60,1,direct-invoice-admin-currencies'])->name('currencies');
            Route::get('/transactions', 'transactions')->name('transactions');
            Route::get('/{invoice}', 'show')->whereNumber('invoice')->name('show');
            Route::get('/{invoice}/edit', 'edit')->whereNumber('invoice')->name('edit');
            Route::put('/{invoice}', 'update')->whereNumber('invoice')->middleware('throttle:20,1,direct-invoice-admin-update')->name('update');
            Route::post('/{invoice}/issue', 'issue')->whereNumber('invoice')->middleware('throttle:8,1,direct-invoice-admin-issue')->name('issue');
            Route::post('/{invoice}/resend', 'resend')->whereNumber('invoice')->middleware('throttle:5,1,direct-invoice-admin-resend')->name('resend');
            Route::post('/{invoice}/cancel', 'cancel')->whereNumber('invoice')->middleware('throttle:8,1,direct-invoice-admin-cancel')->name('cancel');
            Route::get('/{invoice}/pdf', 'pdf')->whereNumber('invoice')->middleware('throttle:30,1,direct-invoice-admin-pdf')->name('pdf');
            Route::get('/{invoice}/items/{item}/attachment', 'attachment')->whereNumber(['invoice', 'item'])->middleware('throttle:30,1,direct-invoice-admin-attachment')->name('attachment');
        });
        Route::prefix('direct-invoice-emails')->name('direct-invoice-emails.')->controller(\App\Http\Controllers\Admin\DirectInvoiceEmailController::class)->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::get('/{email}', 'show')->whereNumber('email')->name('show');
        });

        Route::group([], function (): void {
            Route::get('/bulk-quotes', [\App\Http\Controllers\Admin\BulkQuoteRequestController::class, 'index'])->name('bulk-quotes.index');
            Route::get('/bulk-quotes/{bulkQuote}', [\App\Http\Controllers\Admin\BulkQuoteRequestController::class, 'show'])->name('bulk-quotes.show');
            Route::post('/bulk-quotes/{bulkQuote}/forward', [\App\Http\Controllers\Admin\ConfirmationForwardController::class, 'quote'])->middleware('throttle:5,1')->name('bulk-quotes.forward');
            Route::get('/bulk-quotes/{bulkQuote}/request-document', [\App\Http\Controllers\Admin\BulkQuoteRequestController::class, 'downloadDocument'])->name('bulk-quotes.download-document');
            Route::get('/bulk-quotes/{bulkQuote}/attachment', [\App\Http\Controllers\Admin\BulkQuoteRequestController::class, 'attachment'])->name('bulk-quotes.attachment');
            Route::patch('/bulk-quotes/{bulkQuote}', [\App\Http\Controllers\Admin\BulkQuoteRequestController::class, 'update'])
                ->middleware('throttle:20,1')
                ->name('bulk-quotes.update');
            Route::post('/bulk-quotes/{bulkQuote}/retry-sync', [\App\Http\Controllers\Admin\BulkQuoteRequestController::class, 'retrySync'])
                ->middleware('throttle:6,1')
                ->name('bulk-quotes.retry-sync');

            Route::post('/bulk-quotes/{bulkQuote}/draft', [\App\Http\Controllers\Admin\BulkQuoteGuestAdminController::class, 'draft'])->middleware('throttle:20,1')->name('bulk-quotes.draft');
            Route::post('/bulk-quotes/{bulkQuote}/publish', [\App\Http\Controllers\Admin\BulkQuoteGuestAdminController::class, 'publish'])->middleware('throttle:10,1')->name('bulk-quotes.publish');
            Route::post('/bulk-quotes/{bulkQuote}/message', [\App\Http\Controllers\Admin\BulkQuoteGuestAdminController::class, 'message'])->middleware('throttle:15,1')->name('bulk-quotes.message');
            Route::get('/bulk-quotes/{bulkQuote}/file/{file}', [\App\Http\Controllers\Admin\BulkQuoteGuestAdminController::class, 'file'])->name('bulk-quotes.file');
            Route::get('/artwork-approvals', [\App\Http\Controllers\Admin\ArtworkProofController::class, 'index'])
                ->name('artwork-approvals.index');
            Route::get('/orders', [\App\Http\Controllers\Admin\OrderController::class, 'index'])->name('orders.index');
            Route::get('/orders/{order}', [\App\Http\Controllers\Admin\OrderController::class, 'show'])->name('orders.show');
            Route::get('/orders/{order}/export/pdf', [\App\Http\Controllers\Admin\OrderExportController::class, 'pdf'])
                ->middleware('throttle:30,1,admin-order-export-pdf')->name('orders.export-pdf');
            Route::get('/orders/{order}/export/items.csv', [\App\Http\Controllers\Admin\OrderExportController::class, 'items'])
                ->middleware('throttle:30,1,admin-order-export-items')->name('orders.export-items');
            Route::post('/orders/{order}/forward', [\App\Http\Controllers\Admin\ConfirmationForwardController::class, 'order'])->middleware('throttle:5,1')->name('orders.forward');
            Route::post('/orders/{order}/artwork-proofs', [\App\Http\Controllers\Admin\ArtworkProofController::class, 'store'])
                ->middleware('throttle:10,1')->name('orders.artwork-proofs.store');
            Route::get('/orders/{order}/artwork-proofs/{proof}/file', [\App\Http\Controllers\Admin\ArtworkProofController::class, 'file'])
                ->name('orders.artwork-proofs.file');
            Route::post('/orders/{order}/artwork-proofs/{proof}/reply', [\App\Http\Controllers\Admin\ArtworkProofController::class, 'reply'])
                ->middleware('throttle:10,1')->name('orders.artwork-proofs.reply');
            Route::get('/orders/{order}/items/{orderItem}/personalization/{fileIndex}', [\App\Http\Controllers\Admin\OrderController::class, 'personalizationFile'])
                ->whereNumber('fileIndex')->name('orders.personalization.show');
            Route::get('/orders/{order}/items/{orderItem}/artwork/{artworkIndex}', [\App\Http\Controllers\Admin\OrderController::class, 'artwork'])
                ->whereNumber('artworkIndex')
                ->name('orders.artwork.show');
            Route::patch('/orders/{order}/approve', [\App\Http\Controllers\Admin\OrderController::class, 'approve'])
                ->middleware('throttle:10,1')
                ->name('orders.approve');
            Route::post('/orders/{order}/retry-sync', [\App\Http\Controllers\Admin\OrderController::class, 'retryFlowTrackSync'])
                ->middleware('throttle:6,1')
                ->name('orders.retry-sync');
            Route::patch('/orders/{order}', [\App\Http\Controllers\Admin\OrderController::class, 'update'])->middleware('throttle:20,1')->name('orders.update');
            Route::patch('/orders/{order}/note', [\App\Http\Controllers\Admin\OrderController::class, 'updateNote'])
                ->middleware('throttle:20,1,admin-order-note')->name('orders.note.update');
            Route::post('/orders/{order}/shipments', [\App\Http\Controllers\Admin\OrderShipmentController::class, 'store'])->middleware('throttle:20,1')->name('orders.shipments.store');
            Route::patch('/orders/{order}/shipments/{shipment}', [\App\Http\Controllers\Admin\OrderShipmentController::class, 'update'])->middleware('throttle:20,1')->name('orders.shipments.update');
            Route::patch('/orders/{order}/requests/{changeRequest}', [\App\Http\Controllers\Admin\OrderChangeRequestController::class, 'update'])->middleware('throttle:20,1')->name('orders.requests.update');
            Route::post('/orders/{order}/downloads', [\App\Http\Controllers\Admin\OrderDownloadController::class, 'store'])->middleware('throttle:10,1')->name('orders.downloads.store');
            Route::delete('/orders/{order}/downloads/{download}', [\App\Http\Controllers\Admin\OrderDownloadController::class, 'destroy'])->name('orders.downloads.destroy');
            Route::get('/returns', [\App\Http\Controllers\Admin\OrderReturnController::class, 'index'])->name('returns.index');
            Route::get('/returns/{returnRequest}', [\App\Http\Controllers\Admin\OrderReturnController::class, 'show'])->name('returns.show');
            Route::get(
                '/returns/{returnRequest}/attachments/{attachment}',
                [\App\Http\Controllers\Admin\OrderReturnController::class, 'downloadAttachment']
            )->name('returns.attachments.download');
            Route::patch('/returns/{returnRequest}', [\App\Http\Controllers\Admin\OrderReturnController::class, 'update'])->middleware('throttle:20,1')->name('returns.update');
        });

        Route::get('/module/{module}', [\App\Http\Controllers\Admin\ModuleController::class, 'show'])
            ->whereIn('module', ['orders', 'inventory', 'discounts', 'content', 'shipping', 'payments'])
            ->name('modules.show');
    });
});

Route::middleware(['guest:web', 'not.admin'])->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:storefront-login')
        ->name('login.store');

    Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('/register/email', [\App\Http\Controllers\Storefront\Auth\RegistrationEmailCodeController::class, 'send'])
        ->middleware('throttle:registration-email-send')->name('register.email.send');
    Route::post('/register/email/verify', [\App\Http\Controllers\Storefront\Auth\RegistrationEmailCodeController::class, 'verify'])
        ->middleware('throttle:registration-email-verify')->name('register.email.verify');
    Route::post('/register/email/change', [\App\Http\Controllers\Storefront\Auth\RegistrationEmailCodeController::class, 'change'])
        ->name('register.email.change');
    Route::post('/register', [RegisteredUserController::class, 'store'])
        ->middleware('throttle:registration-complete')
        ->name('register.store');

    Route::middleware('throttle:google-auth')->prefix('auth/google')->name('auth.google.')->group(function () {
        Route::get('/redirect', [GoogleAuthenticationController::class, 'redirect'])->name('redirect');
        Route::post('/register', [GoogleAuthenticationController::class, 'register'])->name('register');
        Route::get('/callback', [GoogleAuthenticationController::class, 'callback'])->name('callback');
    });

    Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])
        ->name('password.request');
    Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])
        ->middleware('throttle:password-reset-link')
        ->name('password.email');
    Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])
        ->name('password.reset');
    Route::post('/reset-password', [NewPasswordController::class, 'store'])
        ->middleware('throttle:password-reset')
        ->name('password.store');

});

Route::get('/email/verify', [EmailVerificationController::class, 'notice'])
    ->middleware(['not.admin', 'auth:web', 'customer'])
    ->name('verification.notice');

Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
    ->middleware(['signed', 'throttle:30,1'])
    ->name('verification.verify');

Route::get('/email/verified', [EmailVerificationController::class, 'success'])
    ->middleware(['not.admin', 'auth:web', 'customer', 'verified'])
    ->name('verification.success');

Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])
    ->middleware(['not.admin', 'auth:web', 'customer', 'throttle:email-verification-send'])
    ->name('verification.send');

Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])
    ->middleware(['auth:web', 'customer'])
    ->name('logout');

Route::middleware(['not.admin', 'auth:web', 'customer', 'verified'])->prefix('account')->name('account.')->group(function () {
    Route::get('/', [AccountController::class, 'index'])->name('dashboard');
    Route::get('/rewards', [AccountController::class, 'rewards'])->name('rewards');
    Route::get('/refer-a-friend', [AccountController::class, 'referrals'])->name('referrals');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])
        ->middleware('throttle:10,1')
        ->name('profile.update');
    Route::patch('/password', [ProfileController::class, 'updatePassword'])
        ->middleware('throttle:5,1')
        ->name('password.update');

    Route::get('/addresses', [AddressController::class, 'index'])->name('addresses.index');
    Route::post('/addresses', [AddressController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('addresses.store');
    Route::patch('/addresses/{address}', [AddressController::class, 'update'])
        ->middleware('throttle:10,1')
        ->name('addresses.update');
    Route::patch('/addresses/{address}/default', [AddressController::class, 'makeDefault'])->name('addresses.default');
    Route::delete('/addresses/{address}', [AddressController::class, 'destroy'])->name('addresses.destroy');

    Route::get('/payment-methods', [PaymentMethodController::class, 'index'])->name('payment-methods.index');
    Route::patch('/payment-methods/{paymentMethod}/default', [PaymentMethodController::class, 'makeDefault'])->name('payment-methods.default');
    Route::delete('/payment-methods/{paymentMethod}', [PaymentMethodController::class, 'destroy'])->name('payment-methods.destroy');


    Route::get('/support', [\App\Http\Controllers\Storefront\Account\SupportCenterController::class, 'index'])->name('support.index');
    Route::post('/support', [\App\Http\Controllers\Storefront\Account\SupportCenterController::class, 'store'])->middleware('throttle:6,1')->name('support.store');
    Route::get('/support/{ticket}', [\App\Http\Controllers\Storefront\Account\SupportCenterController::class, 'show'])->whereNumber('ticket')->name('support.show');

    // Authenticated customer quote center: all records and files are owner-scoped.
    Route::get('/bulk-quotes', [\App\Http\Controllers\Storefront\Account\BulkQuoteCenterController::class, 'index'])->name('bulk-quotes.index');
    Route::post('/bulk-quotes', [BulkQuoteController::class, 'store'])->middleware('throttle:bulk-quote')->name('bulk-quotes.store');
    Route::get('/bulk-quotes/{reference}', [\App\Http\Controllers\Storefront\Account\BulkQuoteCenterController::class, 'show'])->name('bulk-quotes.show');
    Route::get('/bulk-quotes/{reference}/changes', [\App\Http\Controllers\Storefront\Account\BulkQuoteCenterController::class, 'changes'])->name('bulk-quotes.changes');
    Route::post('/bulk-quotes/{reference}/changes', [\App\Http\Controllers\Storefront\Account\BulkQuoteCenterController::class, 'sendChanges'])->middleware('throttle:6,1')->name('bulk-quotes.changes.send');
    Route::post('/bulk-quotes/{reference}/message', [\App\Http\Controllers\Storefront\Account\BulkQuoteCenterController::class, 'sendMessage'])->middleware('throttle:quote-message')->name('bulk-quotes.message');
    Route::post('/bulk-quotes/{reference}/decision', [\App\Http\Controllers\Storefront\Account\BulkQuoteCenterController::class, 'decision'])->middleware('throttle:guest-quote-decision')->name('bulk-quotes.decision');
    Route::get('/bulk-quotes/{reference}/file/{file}', [\App\Http\Controllers\Storefront\Account\BulkQuoteCenterController::class, 'file'])->middleware('throttle:30,1')->name('bulk-quotes.file');

    Route::get('/artwork-approvals', [\App\Http\Controllers\Storefront\Account\ArtworkApprovalController::class, 'index'])->name('artwork.index');
    Route::get('/artwork-approvals/{proof}', [\App\Http\Controllers\Storefront\Account\ArtworkApprovalController::class, 'show'])->name('artwork.show');
    Route::get('/artwork-approvals/{proof}/request-changes', [\App\Http\Controllers\Storefront\Account\ArtworkApprovalController::class, 'changes'])->name('artwork.changes');
    Route::post('/artwork-approvals/{proof}/request-changes', [\App\Http\Controllers\Storefront\Account\ArtworkApprovalController::class, 'requestChanges'])
        ->middleware('throttle:5,1')->name('artwork.changes.store');
    Route::post('/artwork-approvals/{proof}/approve', [\App\Http\Controllers\Storefront\Account\ArtworkApprovalController::class, 'approve'])
        ->middleware('throttle:5,1')->name('artwork.approve');
    Route::post('/artwork-approvals/{proof}/reject', [\App\Http\Controllers\Storefront\Account\ArtworkApprovalController::class, 'reject'])
        ->middleware('throttle:5,1')->name('artwork.reject');
    Route::post('/artwork-approvals/{proof}/message', [\App\Http\Controllers\Storefront\Account\ArtworkApprovalController::class, 'message'])
        ->middleware('throttle:10,1')->name('artwork.message');
    Route::get('/artwork-approvals/{proof}/approved', [\App\Http\Controllers\Storefront\Account\ArtworkApprovalController::class, 'approved'])->name('artwork.approved');
    Route::get('/artwork-approvals/{proof}/file', [\App\Http\Controllers\Storefront\Account\ArtworkApprovalController::class, 'file'])->name('artwork.file');

    Route::get('/orders', [\App\Http\Controllers\Storefront\Account\OrderCenterController::class, 'dashboard'])->name('orders.dashboard');
    Route::get('/orders/history', [\App\Http\Controllers\Storefront\Account\OrderCenterController::class, 'index'])->name('orders.index');
    Route::get('/orders/{order}', [\App\Http\Controllers\Storefront\Account\OrderCenterController::class, 'show'])->name('orders.show');
    Route::get('/orders/{order}/items/{orderItem}/files/{kind}/{fileIndex}', [\App\Http\Controllers\Storefront\Account\OrderCenterController::class, 'configurationFile'])
        ->whereIn('kind', ['artwork', 'personalisation'])->whereNumber('fileIndex')->name('orders.configuration-file');
    Route::get('/orders/{order}/items/{orderItem}/files/artwork/{fileIndex}/preview', [\App\Http\Controllers\Storefront\Account\OrderCenterController::class, 'configurationFilePreview'])
        ->whereNumber('fileIndex')->name('orders.configuration-file.preview');
    Route::get('/orders/{order}/pay', [\App\Http\Controllers\Storefront\Account\OrderCenterController::class, 'pay'])->name('orders.pay');
    Route::post('/orders/{order}/pay', [\App\Http\Controllers\Storefront\Account\OrderCenterController::class, 'storePayment'])->middleware('throttle:5,1')->name('orders.pay.store');
    Route::get('/orders/{order}/retry-payment', [\App\Http\Controllers\Storefront\Account\OrderCenterController::class, 'retry'])->name('orders.payment.retry');
    Route::get('/orders/{order}/reorder', [\App\Http\Controllers\Storefront\Account\OrderCenterController::class, 'reorder'])->name('orders.reorder');
    Route::post('/orders/{order}/reorder', [\App\Http\Controllers\Storefront\Account\OrderCenterController::class, 'storeReorder'])->middleware('throttle:order-reorder')->name('orders.reorder.store');
    Route::get('/orders/{order}/cancel-request', [\App\Http\Controllers\Storefront\Account\OrderCenterController::class, 'cancel'])->name('orders.cancel');
    Route::post('/orders/{order}/cancel-request', [\App\Http\Controllers\Storefront\Account\OrderCenterController::class, 'storeCancel'])->middleware('throttle:5,1')->name('orders.cancel.store');
    Route::get('/orders/{order}/change-request', [\App\Http\Controllers\Storefront\Account\OrderCenterController::class, 'change'])->name('orders.change');
    Route::post('/orders/{order}/change-request', [\App\Http\Controllers\Storefront\Account\OrderCenterController::class, 'storeChange'])->middleware('throttle:5,1')->name('orders.change.store');
    Route::get('/orders/{order}/shipments', [\App\Http\Controllers\Storefront\Account\OrderCenterController::class, 'shipments'])->name('orders.shipments');
    Route::get('/orders/{order}/shipments/{shipment}', [\App\Http\Controllers\Storefront\Account\OrderCenterController::class, 'shipment'])->name('orders.shipments.show');
    Route::get('/orders/{order}/invoice', [\App\Http\Controllers\Storefront\Account\OrderCenterController::class, 'invoice'])->name('orders.invoice');
    Route::get('/orders/{order}/invoice/download', [\App\Http\Controllers\Storefront\Account\OrderCenterController::class, 'downloadInvoice'])->middleware('signed')->name('orders.invoice.download');

    Route::get('/orders/{order}/return-request', [\App\Http\Controllers\Storefront\Account\ReturnCenterController::class, 'create'])->name('orders.returns.create');
    Route::post('/orders/{order}/return-request', [\App\Http\Controllers\Storefront\Account\ReturnCenterController::class, 'store'])->middleware('throttle:5,1')->name('orders.returns.store');
    Route::get('/orders/{order}/exchange-request', [\App\Http\Controllers\Storefront\Account\ReturnCenterController::class, 'createExchange'])->name('orders.exchanges.create');
    Route::post('/orders/{order}/exchange-request', [\App\Http\Controllers\Storefront\Account\ReturnCenterController::class, 'storeExchange'])->middleware('throttle:5,1')->name('orders.exchanges.store');
    Route::get('/returns', [\App\Http\Controllers\Storefront\Account\ReturnCenterController::class, 'index'])->name('returns.index');
    Route::get('/returns/{returnRequest}', [\App\Http\Controllers\Storefront\Account\ReturnCenterController::class, 'show'])->name('returns.show');
    Route::get(
        '/return-attachments/{attachment}',
        [\App\Http\Controllers\Storefront\Account\ReturnCenterController::class, 'downloadAttachment']
    )->middleware('signed')->name('return-attachments.download');
    Route::get('/refunds/{refund}', [\App\Http\Controllers\Storefront\Account\ReturnCenterController::class, 'refund'])->name('refunds.show');
    Route::get('/credit-notes/{creditNote}', [\App\Http\Controllers\Storefront\Account\ReturnCenterController::class, 'creditNote'])->name('credit-notes.show');
    Route::get('/credit-notes/{creditNote}/download', [\App\Http\Controllers\Storefront\Account\ReturnCenterController::class, 'downloadCreditNote'])->middleware('signed')->name('credit-notes.download');
    Route::get('/order-downloads', [\App\Http\Controllers\Storefront\Account\OrderCenterController::class, 'downloads'])->name('downloads.index');
    Route::get('/order-downloads/{download}', [\App\Http\Controllers\Storefront\Account\OrderCenterController::class, 'download'])->middleware('signed')->name('downloads.download');

});

Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
Route::get('/categories/{slug}', [CategoryController::class, 'directory'])
    ->where('slug', '[a-z0-9-]+')
    ->name('categories.directory');
Route::get('/category/{slug}', [CategoryController::class, 'show'])
    ->where('slug', '[a-z0-9-]+')
    ->name('categories.show');

Route::get('/sale', [ProductController::class, 'sale'])->name('sale.index');
Route::get('/products', [ProductController::class, 'index'])->name('products.index');
Route::get('/products/search-suggestions', [ProductController::class, 'suggestions'])
    ->middleware('throttle:60,1')
    ->name('products.suggestions');
Route::get('/product/{slug}/existing-designs', [\App\Http\Controllers\Storefront\ExistingDesignController::class, 'index'])->middleware('throttle:60,1')->name('products.existing-designs');
Route::get('/product/{slug}', [ProductController::class, 'show'])->name('products.show');
Route::get('/products/{slug}', [ProductController::class, 'show'])->name('products.show.legacy');

Route::get('/wishlist', [ProductWishlistController::class, 'index'])
    ->middleware('not.admin')
    ->name('wishlist.index');
Route::post('/wishlist/guest-products', [ProductWishlistController::class, 'guestProducts'])
    ->middleware(['not.admin', 'throttle:60,1'])
    ->name('wishlist.guest-products');
Route::get('/wishlist/status', [ProductWishlistController::class, 'status'])
    ->middleware(['not.admin', 'auth:web', 'customer', 'throttle:60,1'])
    ->name('wishlist.status');
Route::get('/wishlist/preview', [ProductWishlistController::class, 'preview'])
    ->middleware(['not.admin', 'auth:web', 'customer', 'throttle:120,1'])
    ->name('wishlist.preview');
Route::put('/wishlist/products/{product}', [ProductWishlistController::class, 'update'])
    ->middleware(['not.admin', 'auth:web', 'customer', 'throttle:60,1'])
    ->name('wishlist.products.update');

Route::permanentRedirect('/quote-request', '/bulk-quote');

Route::get('/cart', [CartController::class, 'index'])->name('cart.index');
Route::get('/cart/items/{cartItem}/artwork/{artworkIndex}', [CartController::class, 'showArtwork'])
    ->whereNumber('artworkIndex')
    ->name('cart.items.artwork.show');
Route::get('/cart/items/{cartItem}/personalization/{fileIndex}', [CartController::class, 'showPersonalizationFile'])
    ->whereNumber('fileIndex')->name('cart.items.personalization.show');
Route::post('/cart/items', [CartController::class, 'store'])->name('cart.items.store');
Route::patch('/cart/items/{cartItem}/options', [CartController::class, 'updateOptions'])->name('cart.items.options.update');
Route::patch('/cart/items/{cartItem}', [CartController::class, 'update'])->name('cart.items.update');
Route::delete('/cart/items/{cartItem}', [CartController::class, 'destroy'])->name('cart.items.destroy');
Route::post('/cart/coupon', [CartController::class, 'applyCoupon'])->name('cart.coupon.apply');
Route::delete('/cart/coupon', [CartController::class, 'removeCoupon'])->name('cart.coupon.destroy');
Route::post('/cart/rewards', [CartController::class, 'applyRewards'])
    ->middleware(['not.admin', 'auth:web', 'customer', 'verified'])
    ->name('cart.rewards.apply');
Route::delete('/cart/rewards', [CartController::class, 'removeRewards'])
    ->middleware(['not.admin', 'auth:web', 'customer', 'verified'])
    ->name('cart.rewards.destroy');


Route::get('/order-confirmation', [OrderController::class, 'confirmation'])->name('order.confirmation');
Route::get('/payment/success', [OrderController::class, 'paymentSuccess'])->name('payment.success');
Route::get('/payment/failed', [OrderController::class, 'paymentFailed'])->name('payment.failed');
Route::get('/order-details', [OrderController::class, 'details'])->name('orders.details.legacy');
Route::get('/orders/{orderNumber}', [OrderController::class, 'details'])->where('orderNumber', '[A-Za-z0-9\-]+')->name('orders.details');
Route::get('/track-order', [OrderController::class, 'tracking'])->name('orders.track');
Route::post('/track-order', [OrderController::class, 'lookup'])->middleware('throttle:8,1')->name('orders.track.lookup');
Route::get('/invoice-download', [OrderController::class, 'invoice'])->name('orders.invoice.legacy');
Route::get('/invoice/{orderNumber}', [OrderController::class, 'invoice'])->where('orderNumber', '[A-Za-z0-9\-]+')->name('orders.invoice');

Route::prefix('checkout')->name('checkout.')->middleware([\App\Http\Middleware\EnsureCheckoutIsOpen::class, 'not.admin', 'auth:web', 'customer', 'verified'])->group(function () {
    Route::get('/referral', [CheckoutController::class, 'referral'])->name('referral');
    Route::post('/referral', [CheckoutController::class, 'storeReferral'])->middleware('throttle:checkout-step')->name('referral.store');

    Route::get('/', [CheckoutController::class, 'information'])->name('index');
    Route::get('/information', [CheckoutController::class, 'information'])->name('information');
    Route::post('/information', [CheckoutController::class, 'storeInformation'])->middleware('throttle:checkout-step')->name('information.store');

    Route::get('/shipping-address', [CheckoutController::class, 'shippingAddress'])->name('shipping-address');
    Route::post('/shipping-address', [CheckoutController::class, 'storeShippingAddress'])->middleware('throttle:checkout-step')->name('shipping-address.store');
    Route::post('/remote-area-status', [CheckoutController::class, 'remoteAreaStatus'])->middleware('throttle:60,1')->name('remote-area-status');
    Route::post('/shipping-preview', [CheckoutController::class, 'shippingPreview'])->middleware('throttle:checkout-step')->name('shipping-preview');

    Route::get('/billing-address', [CheckoutController::class, 'billingAddress'])->name('billing-address');
    Route::post('/billing-address', [CheckoutController::class, 'storeBillingAddress'])->middleware('throttle:checkout-step')->name('billing-address.store');

    Route::get('/shipping-method', [CheckoutController::class, 'shippingMethod'])->name('shipping-method');
    Route::post('/shipping-method', [CheckoutController::class, 'storeShippingMethod'])->middleware('throttle:checkout-step')->name('shipping-method.store');

    Route::get('/payment-method', [CheckoutController::class, 'paymentMethod'])->name('payment-method');
    Route::post('/payment-method', [CheckoutController::class, 'storePaymentMethod'])->middleware('throttle:checkout-step')->name('payment-method.store');

    Route::get('/review', [CheckoutController::class, 'review'])->name('review');
    Route::post('/review', [CheckoutController::class, 'storeReview'])->middleware('throttle:checkout-step')->name('review.store');

    Route::get('/place-order', [CheckoutController::class, 'placeOrder'])->name('place-order');
    Route::post('/place-order', [CheckoutController::class, 'submitOrder'])->middleware('throttle:checkout-place-order')->name('place-order.submit');
    // Existing payment confirmations must remain accessible during the checkout pause.
    Route::get('/success', [CheckoutController::class, 'success'])->withoutMiddleware(\App\Http\Middleware\EnsureCheckoutIsOpen::class)->name('success');
});
