<?php

namespace App\Support;

use App\Models\AdminPermission;
use App\Models\AdminRole;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class AdminRbac
{
    public const DELETE_PERMISSION_KEY = 'records.delete';

    /** Permissions for launch-hidden modules that used to appear in Role Matrix. */
    private const RETIRED_PERMISSION_KEYS = [
        'inventory.view',
        'reviews.view',
        'content.view',
        'content.manage',
        'taxes.view',
        'reports.view',
        'settings.view',
        'settings.manage',
    ];

    /** @return array<int, array<string, mixed>> */
    public static function roles(): array
    {
        return [
            [
                'slug' => 'super_admin',
                'name' => 'Super Admin',
                'description' => 'Full store owner access. Can manage every module, administrator and permission.',
                'sort_order' => 1,
                'is_system' => true,
                'is_active' => true,
            ],
            [
                'slug' => 'admin',
                'name' => 'Admin',
                'description' => 'Store administrator with broad catalog, order, storefront and access-control permissions.',
                'sort_order' => 2,
                'is_system' => true,
                'is_active' => true,
            ],
            [
                'slug' => 'catalog_manager',
                'name' => 'Catalog Manager',
                'description' => 'Manages products, categories, options, size charts, menus and storefront content.',
                'sort_order' => 3,
                'is_system' => true,
                'is_active' => true,
            ],
            [
                'slug' => 'order_manager',
                'name' => 'Order Manager',
                'description' => 'Manages orders, shipments, returns, customer requests and order downloads.',
                'sort_order' => 4,
                'is_system' => true,
                'is_active' => true,
            ],
            [
                'slug' => 'support_agent',
                'name' => 'Support Agent',
                'description' => 'Views orders, returns, customer requests and fulfillment details.',
                'sort_order' => 5,
                'is_system' => true,
                'is_active' => true,
            ],
            [
                'slug' => 'content_manager',
                'name' => 'Content Manager',
                'description' => 'Manages homepage slides, navigation menus, static content, shipping and payment display data.',
                'sort_order' => 6,
                'is_system' => true,
                'is_active' => true,
            ],
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public static function permissions(): array
    {
        return [
            self::permission('dashboard.view', 'Dashboard', 'View', 'View Dashboard', 'Open the admin dashboard.', 'admin.dashboard', 10),

            self::permission('products.view', 'Catalog', 'View', 'View Products', 'Open product lists, product previews, product stats and admin product search suggestions.', 'admin.products.index', 20),
            self::permission('products.manage', 'Catalog', 'Manage', 'Manage Products', 'Create, update, duplicate and maintain product details, pricing, options, fulfillment, descriptions and FAQs.', 'admin.products.store', 21),
            self::permission('categories.view', 'Catalog', 'View', 'View Categories', 'Open category lists, category ordering and assigned product pages.', 'admin.categories.index', 30),
            self::permission('categories.manage', 'Catalog', 'Manage', 'Manage Categories', 'Create, update, import, export, duplicate, reorder and assign category products.', 'admin.categories.store', 31),
            self::permission('attributes.view', 'Catalog', 'View', 'View Catalog Attributes', 'Open catalog attribute records.', 'admin.attributes.index', 40),
            self::permission('attributes.manage', 'Catalog', 'Manage', 'Manage Catalog Attributes', 'Create and update catalog attributes.', 'admin.attributes.store', 41),
            self::permission('customization.view', 'Catalog', 'View', 'View Customization Master Data', 'Open product customization options and size option groups.', 'admin.jersey-customization-options.index', 50),
            self::permission('customization.manage', 'Catalog', 'Manage', 'Manage Customization Master Data', 'Create and update product customization options and size option groups.', 'admin.jersey-customization-options.store', 51),
            self::permission('menus.view', 'Catalog', 'View', 'View Navigation Menus', 'Open admin navigation menu records.', 'admin.menus.index', 60),
            self::permission('menus.manage', 'Catalog', 'Manage', 'Manage Navigation Menus', 'Create and update storefront navigation menus.', 'admin.menus.store', 61),
            self::permission('media.view', 'Catalog', 'View', 'View Media Library', 'Open uploaded media used by catalog and storefront content.', 'admin.media-library.index', 70),
            self::permission('media.manage', 'Catalog', 'Manage', 'Manage Media Library', 'Upload and maintain reusable catalog and storefront media.', 'admin.media-library.store', 71),

            self::permission('orders.view', 'Commerce', 'View', 'View Orders', 'Open orders, order details, shipments, order downloads and customer change requests.', 'admin.orders.index', 100),
            self::permission('orders.manage', 'Commerce', 'Manage', 'Manage Orders', 'Update order status, payment status, fulfillment status, shipments, change requests and order downloads.', 'admin.orders.update', 101),
            self::permission('direct_invoices.view', 'Commerce', 'View', 'View Direct Invoices', 'Open direct proforma invoices, payment attempts, invoice PDFs and email outbox.', 'admin.direct-invoices.index', 102),
            self::permission('direct_invoices.manage', 'Commerce', 'Manage', 'Manage Direct Invoices', 'Create and update drafts, issue, resend and cancel eligible direct proforma invoices.', 'admin.direct-invoices.store', 103),
            self::permission('storefront_currencies.view', 'Commerce', 'View', 'View Currencies', 'View storefront regional currency master data.', 'admin.storefront-currencies.index', 106),
            self::permission('storefront_currencies.manage', 'Commerce', 'Manage', 'Manage Currencies', 'Manage storefront currencies and default market independently of payment settings.', 'admin.storefront-currencies.update', 107),
            self::permission('returns.view', 'Commerce', 'View', 'View Returns & Exchanges', 'Open return and exchange requests and their attachments.', 'admin.returns.index', 110),
            self::permission('returns.manage', 'Commerce', 'Manage', 'Manage Returns & Exchanges', 'Update return and exchange status, refunds and review notes.', 'admin.returns.update', 111),
            self::permission('contact_requests.view', 'Commerce', 'View', 'View Contact Requests', 'Review Contact Us submissions, message details and private attachments.', 'admin.contact-requests.index', 115),
            self::permission('contact_requests.manage', 'Commerce', 'Manage', 'Manage Contact Requests', 'Update customer enquiry status and internal review notes.', 'admin.contact-requests.update', 116),
            self::permission('customers.view', 'Commerce', 'View', 'View Customers', 'Open storefront customer accounts, profile details, addresses, order history, return activity and safe payment metadata.', 'admin.customers.index', 120),
            self::permission('customers.manage', 'Commerce', 'Manage', 'Manage Customers', 'Suspend and reactivate storefront customer accounts, and manage individual customer reward progress and reward grants.', 'admin.customers.suspend', 121),
            self::permission('coupons.view', 'Commerce', 'View', 'View Coupons', 'Open discounts and coupon lists.', 'admin.coupons.index', 130),
            self::permission('coupons.manage', 'Commerce', 'Manage', 'Manage Coupons', 'Create and update discounts and coupons.', 'admin.coupons.store', 131),

            self::permission('storefront_branding.view', 'Storefront', 'View', 'View Storefront Branding', 'Open storefront logo and branding controls.', 'admin.storefront-branding.edit', 150),
            self::permission('storefront_branding.manage', 'Storefront', 'Manage', 'Manage Storefront Branding', 'Upload, replace or remove the storefront logo.', 'admin.storefront-branding.update', 151),
            self::permission('header_topbar.view', 'Storefront', 'View', 'View Header & Top Bar Settings', 'Open top bar, announcement, WhatsApp and social settings.', 'admin.header-topbar-settings.edit', 148),
            self::permission('header_topbar.manage', 'Storefront', 'Manage', 'Manage Header & Top Bar Settings', 'Update top bar labels, links, visibility and styling.', 'admin.header-topbar-settings.update', 149),
            self::permission('product_detail_controls.view', 'Storefront', 'View', 'View Product Detail Controls', 'Open centralized product detail page labels, buttons, helper text and icon controls.', 'admin.product-detail-controls.edit', 152),
            self::permission('product_detail_controls.manage', 'Storefront', 'Manage', 'Manage Product Detail Controls', 'Update centralized product detail page labels, buttons, helper text and icons.', 'admin.product-detail-controls.update', 153),
            self::permission('about_page.view', 'Storefront', 'View', 'View About Page', 'Open the About NextPlay content editor.', 'admin.about-page.edit', 154),
            self::permission('about_page.manage', 'Storefront', 'Manage', 'Manage About Page', 'Update About NextPlay text, links, SEO, images and icons.', 'admin.about-page.update', 155),
            self::permission('shipping_delivery_page.view', 'Storefront', 'View', 'View Shipping & Delivery Page', 'Open the Shipping & Delivery page content editor.', 'admin.shipping-delivery-page.edit', 156),
            self::permission('shipping_delivery_page.manage', 'Storefront', 'Manage', 'Manage Shipping & Delivery Page', 'Update Shipping & Delivery page text, links, SEO and icons.', 'admin.shipping-delivery-page.update', 157),
            self::permission('sustainability_page.view', 'Storefront', 'View', 'View Sustainability Page', 'Open the Sustainability page content editor.', 'admin.sustainability-page.edit', 158),
            self::permission('sustainability_page.manage', 'Storefront', 'Manage', 'Manage Sustainability Page', 'Update Sustainability page text, links, SEO, images and icons.', 'admin.sustainability-page.update', 159),
            self::permission('size_guide_page.view', 'Storefront', 'View', 'View Size Guide Page', 'Open the Size Guide content editor.', 'admin.size-guide-page.edit', 237),
            self::permission('size_guide_page.manage', 'Storefront', 'Manage', 'Manage Size Guide Page', 'Update measurement instructions, size charts and SEO.', 'admin.size-guide-page.update', 238),
            self::permission('artwork_guidelines_page.view', 'Storefront', 'View', 'View Artwork Guidelines Page', 'Open the Artwork Guidelines page content editor.', 'admin.artwork-guidelines-page.edit', 225),
            self::permission('artwork_guidelines_page.manage', 'Storefront', 'Manage', 'Manage Artwork Guidelines Page', 'Update Artwork Guidelines page text, links, specifications and SEO.', 'admin.artwork-guidelines-page.update', 226),
            self::permission('how_to_order_page.view', 'Storefront', 'View', 'View How to Order Page', 'Open the How to Order page content editor.', 'admin.how-to-order-page.edit', 227),
            self::permission('how_to_order_page.manage', 'Storefront', 'Manage', 'Manage How to Order Page', 'Update How to Order page text, links, ordering steps and SEO.', 'admin.how-to-order-page.update', 228),
            self::permission('returns_policy_page.view', 'Storefront', 'View', 'View Returns Policy Page', 'Open the Returns & Refunds policy content editor.', 'admin.returns-policy-page.edit', 229),
            self::permission('returns_policy_page.manage', 'Storefront', 'Manage', 'Manage Returns Policy Page', 'Update Returns & Refunds policy text, clauses and SEO.', 'admin.returns-policy-page.update', 230),
            self::permission('contact_page.view', 'Storefront', 'View', 'View Contact Page', 'Open the Contact Us page content editor.', 'admin.contact-page.edit', 231),
            self::permission('contact_page.manage', 'Storefront', 'Manage', 'Manage Contact Page', 'Update Contact Us page text, contact details, social links and SEO.', 'admin.contact-page.update', 232),
            self::permission('terms_page.view', 'Storefront', 'View', 'View Terms & Conditions Page', 'Open the Terms & Conditions page content editor.', 'admin.terms-page.edit', 233),
            self::permission('terms_page.manage', 'Storefront', 'Manage', 'Manage Terms & Conditions Page', 'Update Terms & Conditions text, clauses and SEO.', 'admin.terms-page.update', 234),
            self::permission('payment_page.view', 'Storefront', 'View', 'View Payment Information Page', 'Open the editable Payment Information page.', 'admin.payment-page.edit', 239),
            self::permission('payment_page.manage', 'Storefront', 'Manage', 'Manage Payment Information Page', 'Update payment help text, payment statuses, support banner and SEO.', 'admin.payment-page.update', 240),
            self::permission('privacy_page.view', 'Storefront', 'View', 'View Privacy Policy Page', 'Open the Privacy Policy page content editor.', 'admin.privacy-page.edit', 235),
            self::permission('privacy_page.manage', 'Storefront', 'Manage', 'Manage Privacy Policy Page', 'Update Privacy Policy text, clauses and SEO.', 'admin.privacy-page.update', 236),
            self::permission('homepage_sections.view', 'Storefront', 'View', 'View Homepage Sections', 'Open homepage section controls.', 'admin.homepage.sections.index', 160),
            self::permission('homepage_sections.manage', 'Storefront', 'Manage', 'Manage Homepage Sections', 'Update homepage section text, buttons, images, items, visibility and display order.', 'admin.homepage.sections.update', 161),
            self::permission('homepage_slides.view', 'Storefront', 'View', 'View Homepage Slider', 'Open homepage slide records.', 'admin.homepage-slides.index', 170),
            self::permission('homepage_slides.manage', 'Storefront', 'Manage', 'Manage Homepage Slider', 'Create, update and toggle homepage slides.', 'admin.homepage-slides.store', 171),
            self::permission('shipping.view', 'Catalog', 'View', 'View Shipping Methods', 'Open shipping method master data records.', 'admin.shipping-methods.index', 190),
            self::permission('shipping.manage', 'Catalog', 'Manage', 'Manage Shipping Methods', 'Create and update shipping method master data records.', 'admin.shipping-methods.store', 191),
            self::permission('rural_surcharges.view', 'Storefront', 'View', 'View Remote Surcharges', 'Open remote and extended area surcharge records.', 'admin.rural-area-surcharges.index', 200),
            self::permission('rural_surcharges.manage', 'Storefront', 'Manage', 'Manage Remote Surcharges', 'Create, import, and update remote area surcharges.', 'admin.rural-area-surcharges.store', 201),
            self::permission('payment_methods.view', 'Storefront', 'View', 'View Payment Methods', 'View the configured payment methods presented during checkout.', 'admin.payment-methods.index', 210),
            self::permission('newsletters.view', 'Storefront', 'View', 'View Newsletter Subscribers', 'Open homepage newsletter subscriber emails and export filtered subscriber lists.', 'admin.newsletter-subscribers.index', 215),
            self::permission('newsletters.manage', 'Storefront', 'Manage', 'Manage Newsletter Subscribers', 'Manage newsletter subscriber records and exports.', 'admin.newsletter-subscribers.export', 216),
            self::permission('email_customization.view', 'Storefront', 'View', 'View Email Customization', 'Open email templates and global branding settings.', 'admin.email-customization.templates.index', 220),
            self::permission('email_customization.manage', 'Storefront', 'Manage', 'Manage Email Customization', 'Update email templates, content visibility, branding, and send test emails.', 'admin.email-customization.templates.update', 221),

            self::permission('users.view', 'System', 'View', 'View Admin Users', 'Open admin user records and role assignment page.', 'admin.users.index', 290),
            self::permission('users.manage', 'System', 'Manage', 'Manage Admin Users', 'Create admin users, update roles, reset passwords and deactivate admin accounts.', 'admin.users.store', 291),
            self::permission('role_matrix.view', 'System', 'View', 'View Role Matrix', 'Open the role and permission matrix.', 'admin.role-matrix.index', 300),
            self::permission('role_matrix.manage', 'System', 'Manage', 'Manage Role Matrix', 'Create roles and update permission access for admin roles.', 'admin.role-matrix.update', 301),
            self::permission(self::DELETE_PERMISSION_KEY, 'System', 'Delete', 'Delete Records', 'Delete records from admin modules. Super Admin has this by default and can grant it to other roles.', null, 310),
        ];
    }

    /** @return array<string, array<int, string>> */
    public static function defaultAllowedPermissions(): array
    {
        $catalogAll = [
            'dashboard.view',
            'products.view', 'products.manage',
            'categories.view', 'categories.manage',
            'attributes.view', 'attributes.manage',
            'customization.view', 'customization.manage',
            'menus.view', 'menus.manage',
            'media.view', 'media.manage',
            'homepage_sections.view', 'homepage_sections.manage',
            'product_detail_controls.view', 'product_detail_controls.manage',
            'homepage_slides.view', 'homepage_slides.manage',
            'newsletters.view', 'newsletters.manage',
        ];

        $commerceAll = [
            'dashboard.view',
            'orders.view', 'orders.manage',
            'returns.view', 'returns.manage',
            'contact_requests.view', 'contact_requests.manage',
            'customers.view',
        ];

        $contentAll = [
            'dashboard.view',
            'menus.view', 'menus.manage',
            'media.view', 'media.manage',
            'storefront_branding.view', 'storefront_branding.manage',
            'header_topbar.view', 'header_topbar.manage',
            'product_detail_controls.view', 'product_detail_controls.manage',
            'about_page.view', 'about_page.manage',
            'shipping_delivery_page.view', 'shipping_delivery_page.manage',
            'size_guide_page.view', 'size_guide_page.manage',
            'artwork_guidelines_page.view', 'artwork_guidelines_page.manage',
            'how_to_order_page.view', 'how_to_order_page.manage',
            'returns_policy_page.view', 'returns_policy_page.manage',
            'contact_page.view', 'contact_page.manage',
            'terms_page.view', 'terms_page.manage',
            'privacy_page.view', 'privacy_page.manage',
            'payment_page.view', 'payment_page.manage',
            'sustainability_page.view', 'sustainability_page.manage',
            'homepage_sections.view', 'homepage_sections.manage',
            'homepage_slides.view', 'homepage_slides.manage',
            'shipping.view', 'shipping.manage',
            'rural_surcharges.view', 'rural_surcharges.manage',
            'payment_methods.view',
            'newsletters.view', 'newsletters.manage',
            'email_customization.view', 'email_customization.manage',
        ];

        $adminAllExceptProtected = collect(self::permissions())
            ->pluck('key')
            ->reject(fn (string $key): bool => in_array($key, [self::DELETE_PERMISSION_KEY, 'role_matrix.manage'], true))
            ->values()
            ->all();

        return [
            'super_admin' => collect(self::permissions())->pluck('key')->all(),
            'admin' => $adminAllExceptProtected,
            'catalog_manager' => $catalogAll,
            'order_manager' => $commerceAll,
            'support_agent' => ['dashboard.view', 'orders.view', 'returns.view', 'contact_requests.view', 'contact_requests.manage', 'customers.view'],
            'content_manager' => $contentAll,
        ];
    }

    public static function syncDefaults(bool $forceDefaultPermissions = false): void
    {
        if (! Schema::hasTable('admin_roles') || ! Schema::hasTable('admin_permissions')) {
            return;
        }

        $now = now();

        foreach (self::roles() as $role) {
            AdminRole::query()->updateOrCreate(
                ['slug' => $role['slug']],
                [
                    'name' => $role['name'],
                    'description' => $role['description'],
                    'sort_order' => $role['sort_order'],
                    'is_system' => $role['is_system'],
                    'is_active' => $role['is_active'],
                ]
            );
        }

        foreach (self::permissions() as $permission) {
            AdminPermission::query()->updateOrCreate(
                ['key' => $permission['key']],
                [
                    'module' => $permission['module'],
                    'action' => $permission['action'],
                    'label' => $permission['label'],
                    'description' => $permission['description'],
                    'route_name' => $permission['route_name'],
                    'sort_order' => $permission['sort_order'],
                ]
            );
        }

        // Keep launch-hidden, unfinished modules out of the permission matrix even
        // on upgraded installations where their old permission rows still exist.
        AdminPermission::query()
            ->whereIn('key', self::RETIRED_PERMISSION_KEYS)
            ->delete();

        if (! Schema::hasTable('admin_role_permissions')) {
            return;
        }

        $permissionIds = AdminPermission::query()->pluck('id', 'key');
        $defaults = self::defaultAllowedPermissions();

        AdminRole::query()->get()->each(function (AdminRole $role) use ($permissionIds, $defaults, $forceDefaultPermissions, $now): void {
            $allowedKeys = $role->isSuperAdmin()
                ? $permissionIds->keys()->all()
                : ($defaults[$role->slug] ?? []);

            foreach ($permissionIds as $permissionKey => $permissionId) {
                $allowed = in_array((string) $permissionKey, $allowedKeys, true);
                $exists = DB::table('admin_role_permissions')
                    ->where('role_id', $role->id)
                    ->where('permission_id', $permissionId)
                    ->exists();

                if ($forceDefaultPermissions || ! $exists || $role->isSuperAdmin()) {
                    DB::table('admin_role_permissions')->updateOrInsert(
                        ['role_id' => $role->id, 'permission_id' => $permissionId],
                        [
                            'allowed' => $allowed,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]
                    );
                }
            }
        });
    }

    public static function schemaReady(): bool
    {
        return Schema::hasTable('admin_roles')
            && Schema::hasTable('admin_permissions')
            && Schema::hasTable('admin_role_permissions');
    }

    public static function roleIsAdmin(?string $roleSlug): bool
    {
        $roleSlug = trim((string) $roleSlug);

        if ($roleSlug === '' || $roleSlug === 'customer') {
            return false;
        }

        if (! self::schemaReady()) {
            return in_array($roleSlug, ['super_admin', 'admin', 'catalog_manager', 'order_manager', 'support_agent', 'content_manager'], true);
        }

        return AdminRole::query()
            ->where('slug', $roleSlug)
            ->where('is_active', true)
            ->exists();
    }

    public static function roleLabel(?string $roleSlug): string
    {
        $roleSlug = trim((string) $roleSlug);
        if ($roleSlug === '') {
            return 'No role';
        }

        if (self::schemaReady()) {
            $name = AdminRole::query()->where('slug', $roleSlug)->value('name');
            if ($name) {
                return (string) $name;
            }
        }

        return Str::of($roleSlug)->replace(['_', '-'], ' ')->title()->toString();
    }

    public static function userCan(?User $user, string $permissionKey): bool
    {
        if (! $user || ! $user->is_active) {
            return false;
        }

        if ($user->role === 'super_admin') {
            return true;
        }

        if (! self::schemaReady()) {
            return self::legacyUserCan($user, $permissionKey);
        }

        return DB::table('admin_role_permissions')
            ->join('admin_roles', 'admin_roles.id', '=', 'admin_role_permissions.role_id')
            ->join('admin_permissions', 'admin_permissions.id', '=', 'admin_role_permissions.permission_id')
            ->where('admin_roles.slug', $user->role)
            ->where('admin_roles.is_active', true)
            ->where('admin_permissions.key', $permissionKey)
            ->where('admin_role_permissions.allowed', true)
            ->exists();
    }

    public static function legacyUserCan(User $user, string $permissionKey): bool
    {
        if ($user->role === 'super_admin') {
            return true;
        }

        if ($user->role === 'admin') {
            return $permissionKey !== self::DELETE_PERMISSION_KEY;
        }

        if ($user->role === 'catalog_manager') {
            return in_array($permissionKey, self::defaultAllowedPermissions()['catalog_manager'] ?? [], true);
        }

        return false;
    }

    public static function firstAllowedRoute(?User $user): ?string
    {
        $routesByPermission = [
            'dashboard.view' => 'admin.dashboard',
            'products.view' => 'admin.products.index',
            'orders.view' => 'admin.orders.index',
            'direct_invoices.view' => 'admin.direct-invoices.index',
            'storefront_currencies.view' => 'admin.storefront-currencies.index',
            'contact_requests.view' => 'admin.contact-requests.index',
            'categories.view' => 'admin.categories.index',
            'attributes.view' => 'admin.attributes.index',
            'customization.view' => 'admin.jersey-customization-options.index',
            'menus.view' => 'admin.menus.index',
            'media.view' => 'admin.media-library.index',
            'storefront_branding.view' => 'admin.storefront-branding.edit',
            'header_topbar.view' => 'admin.header-topbar-settings.edit',
            'product_detail_controls.view' => 'admin.product-detail-controls.edit',
            'about_page.view' => 'admin.about-page.edit',
            'shipping_delivery_page.view' => 'admin.shipping-delivery-page.edit',
            'size_guide_page.view' => 'admin.size-guide-page.edit',
            'artwork_guidelines_page.view' => 'admin.artwork-guidelines-page.edit',
            'how_to_order_page.view' => 'admin.how-to-order-page.edit',
            'returns_policy_page.view' => 'admin.returns-policy-page.edit',
            'contact_page.view' => 'admin.contact-page.edit',
            'terms_page.view' => 'admin.terms-page.edit',
            'payment_page.view' => 'admin.payment-page.edit',
            'privacy_page.view' => 'admin.privacy-page.edit',
            'sustainability_page.view' => 'admin.sustainability-page.edit',
            'homepage_sections.view' => 'admin.homepage.sections.index',
            'homepage_slides.view' => 'admin.homepage-slides.index',
            'coupons.view' => 'admin.coupons.index',
            'customers.view' => 'admin.customers.index',
            'returns.view' => 'admin.returns.index',
            'shipping.view' => 'admin.shipping-methods.index',
            'rural_surcharges.view' => 'admin.rural-area-surcharges.index',
            'payment_methods.view' => 'admin.payment-methods.index',
            'newsletters.view' => 'admin.newsletter-subscribers.index',
            'users.view' => 'admin.users.index',
            'role_matrix.view' => 'admin.role-matrix.index',
        ];

        foreach ($routesByPermission as $permission => $route) {
            if (self::userCan($user, $permission) && function_exists('route')) {
                return route($route);
            }
        }

        return null;
    }

    public static function permissionForRoute(?string $routeName, Request $request): ?string
    {
        if (! $routeName || ! Str::startsWith($routeName, 'admin.') || self::isDisabledRoute($routeName)) {
            return null;
        }

        $name = Str::after($routeName, 'admin.');

        if (in_array($name, ['login', 'login.store', 'logout'], true)) {
            return null;
        }

        if ($name === 'dashboard') {
            return 'dashboard.view';
        }

        if (in_array($name, ['personalization-templates.publish', 'personalization-templates.fields.update'], true)) {
            return 'customization.manage';
        }

        if ($name === 'personalization-categories.index') {
            return 'customization.view';
        }

        if (in_array($name, ['direct-invoices.index', 'direct-invoices.show', 'direct-invoices.pdf', 'direct-invoices.attachment', 'direct-invoices.transactions', 'direct-invoice-emails.index', 'direct-invoice-emails.show'], true)) {
            return 'direct_invoices.view';
        }
        if (in_array($name, ['direct-invoices.create', 'direct-invoices.store', 'direct-invoices.edit', 'direct-invoices.update', 'direct-invoices.issue', 'direct-invoices.resend', 'direct-invoices.cancel', 'direct-invoices.catalog', 'direct-invoices.customers', 'direct-invoices.countries', 'direct-invoices.currencies', 'direct-invoices.remote-area-status'], true)) {
            return 'direct_invoices.manage';
        }

        if (Str::startsWith($name, 'products.')) {
            return self::resourcePermission($name, 'products');
        }

        if (Str::startsWith($name, 'categories.products.')) {
            return (
                Str::endsWith($name, '.update')
                || Str::endsWith($name, '.destroy')
                || Str::endsWith($name, '.sync-legacy')
            ) ? 'categories.manage' : 'categories.view';
        }

        if (Str::startsWith($name, 'categories.ordering')) {
            return Str::endsWith($name, '.update') ? 'categories.manage' : 'categories.view';
        }

        if (Str::startsWith($name, 'categories.')) {
            if (in_array($name, ['categories.bulk', 'categories.duplicate', 'categories.import', 'categories.export'], true)) {
                return 'categories.manage';
            }
            return self::resourcePermission($name, 'categories');
        }

        if ($name === 'media-library.designs.group-update') {
            return 'media.manage';
        }

        if (Str::startsWith($name, 'media-library.')) {
            return self::resourcePermission($name, 'media');
        }

        if (Str::startsWith($name, 'reward-program.')) {
            return $name === 'reward-program.update' ? 'customers.manage' : 'customers.view';
        }

        if (Str::startsWith($name, ['header-topbar-settings.', 'footer-settings.'])) {
            return Str::endsWith($name, '.update')
                ? 'header_topbar.manage'
                : 'header_topbar.view';
        }

        if (Str::startsWith($name, 'storefront-branding.')) {
            return $name === 'storefront-branding.update'
                ? 'storefront_branding.manage'
                : 'storefront_branding.view';
        }

        if (in_array($name, ['bulk-quote-icons.edit', 'bulk-quote-icons.update', 'bulk-quote-icons.contact.update'], true)) {
            return $name === 'bulk-quote-icons.edit' ? 'storefront_branding.view' : 'storefront_branding.manage';
        }

        if (Str::startsWith($name, 'product-detail-controls.')) {
            return $name === 'product-detail-controls.update'
                ? 'product_detail_controls.manage'
                : 'product_detail_controls.view';
        }

        if (Str::startsWith($name, 'about-page.')) {
            return $name === 'about-page.update'
                ? 'about_page.manage'
                : 'about_page.view';
        }

        if (Str::startsWith($name, 'shipping-delivery-page.')) {
            return $name === 'shipping-delivery-page.update'
                ? 'shipping_delivery_page.manage'
                : 'shipping_delivery_page.view';
        }

        if (Str::startsWith($name, 'size-guide-page.')) {
            return $name === 'size-guide-page.update' ? 'size_guide_page.manage' : 'size_guide_page.view';
        }

        if (Str::startsWith($name, 'artwork-guidelines-page.')) {
            return $name === 'artwork-guidelines-page.update'
                ? 'artwork_guidelines_page.manage'
                : 'artwork_guidelines_page.view';
        }

        if (Str::startsWith($name, 'how-to-order-page.')) {
            return $name === 'how-to-order-page.update'
                ? 'how_to_order_page.manage'
                : 'how_to_order_page.view';
        }

        if (Str::startsWith($name, 'returns-policy-page.')) {
            return $name === 'returns-policy-page.update'
                ? 'returns_policy_page.manage'
                : 'returns_policy_page.view';
        }

        if (Str::startsWith($name, 'contact-requests.')) {
            return $name === 'contact-requests.update'
                ? 'contact_requests.manage'
                : 'contact_requests.view';
        }

        if (Str::startsWith($name, 'contact-page.')) {
            if ($name === 'contact-page.attachment') {
                // The legacy attachment link in forwarded emails is private customer data,
                // not storefront content editing. Keep the URL but enforce inbox permissions.
                return 'contact_requests.view';
            }
            return $name === 'contact-page.update'
                ? 'contact_page.manage'
                : 'contact_page.view';
        }

        if (Str::startsWith($name, 'terms-page.')) {
            return $name === 'terms-page.update'
                ? 'terms_page.manage'
                : 'terms_page.view';
        }

        if (Str::startsWith($name, 'payment-page.')) {
            return $name === 'payment-page.update'
                ? 'payment_page.manage'
                : 'payment_page.view';
        }

        if (Str::startsWith($name, 'privacy-page.')) {
            return $name === 'privacy-page.update'
                ? 'privacy_page.manage'
                : 'privacy_page.view';
        }

        if (Str::startsWith($name, 'sustainability-page.')) {
            return $name === 'sustainability-page.update'
                ? 'sustainability_page.manage'
                : 'sustainability_page.view';
        }

        if (Str::startsWith($name, 'email-customization.')) {
            return Str::contains($name, ['.update', '.store', '.duplicate', '.send-test', '.destroy'])
                ? 'email_customization.manage'
                : 'email_customization.view';
        }

        if (Str::startsWith($name, 'promotions.')) {
            return Str::startsWith($name, ['promotions.sales.', 'promotions.banners.'])
                ? 'coupons.manage'
                : 'coupons.view';
        }

        // Holiday Calendars belongs to the same shipping master-data group as
        // its sidebar link. Only the two display actions are read-only.
        if (Str::startsWith($name, 'holiday-calendars.')) {
            return in_array($name, ['holiday-calendars.index', 'holiday-calendars.show'], true)
                ? 'shipping.view'
                : 'shipping.manage';
        }

        if ($name === 'country-calling-codes.quick-store') {
            return 'orders.manage';
        }

        foreach ([
            'attributes' => 'attributes',
            'menus' => 'menus',
            'coupons' => 'coupons',
            'homepage.sections' => 'homepage_sections',
            'homepage-slides' => 'homepage_slides',
            'production-methods' => 'shipping',
            'shipping-methods' => 'shipping',
            'faqs' => 'customization',
            'personalization-templates' => 'customization',
            'artwork-preferences' => 'customization',
            'genders' => 'products',
            'country-calling-codes' => 'orders',
            'country-geography' => 'orders',
            'country-regions' => 'orders',
            'bulk-quote-budget-ranges' => 'orders',
            'bulk-quote-payment-terms' => 'orders',
            'time-zones' => 'coupons',
            'rural-area-surcharges' => 'rural_surcharges',
            'payment-methods' => 'payment_methods',
            'storefront-currencies' => 'storefront_currencies',
            'newsletter-subscribers' => 'newsletters',
            'users' => 'users',
            'customers' => 'customers',
        ] as $routePrefix => $permissionPrefix) {
            if (Str::startsWith($name, $routePrefix.'.')) {
                return self::resourcePermission($name, $permissionPrefix);
            }
        }

        if ($name === 'jersey-customization-options.import-fabrics') {
            return 'customization.manage';
        }

        if (
            Str::startsWith($name, 'jersey-customization-options.')
            || Str::startsWith($name, 'world-cup-customization-options.')
            || Str::startsWith($name, 'training-vest-customization-options.')
            || Str::startsWith($name, 'training-vest-size-option-groups.')
            || Str::startsWith($name, 'size-option-groups.')
        ) {
            return self::resourcePermission($name, 'customization');
        }

        // Bulk quote requests are part of commerce/order operations. Reuse the
        // existing Orders permission so current Order Manager and Support roles
        // gain read access without introducing a migration-only permission gap.
        if (Str::startsWith($name, 'bulk-quotes.')) {
            if (in_array($name, ['bulk-quotes.draft', 'bulk-quotes.publish', 'bulk-quotes.message'], true)) {
                return 'orders.manage';
            }
            return self::resourcePermission($name, 'orders');
        }

        if ($name === 'artwork-approvals.index') {
            return 'orders.view';
        }

        if ($name === 'orders.artwork-proofs.reply') {
            return 'orders.manage';
        }

        if (Str::startsWith($name, 'orders.')) {
            return self::resourcePermission($name, 'orders');
        }

        if (Str::startsWith($name, 'returns.')) {
            return self::resourcePermission($name, 'returns');
        }

        if (Str::startsWith($name, 'email-customization.')) {
            return in_array($name, [
                'email-customization.index',
                'email-customization.templates.index',
                'email-customization.templates.preview',
            ], true) ? 'email_customization.view' : 'email_customization.manage';
        }

        if (Str::startsWith($name, 'role-matrix.')) {
            return in_array($name, ['role-matrix.index'], true) ? 'role_matrix.view' : 'role_matrix.manage';
        }

        if ($name === 'modules.show') {
            $module = (string) $request->route('module');

            return match ($module) {
                'inventory' => 'products.view',
                'content' => 'homepage_sections.view',
                'shipping' => 'shipping.view',
                'payments' => 'payment_methods.view',
                'discounts' => 'coupons.view',
                'orders' => 'orders.view',
                default => null,
            };
        }

        return null;
    }

    /**
     * Existing dual-grant routes previously combined the resource's read
     * gate with the handler's (or route override's) manage gate. Keep both.
     */
    public static function prerequisitePermissionForRoute(?string $routeName): ?string
    {
        return match ($routeName) {
            'admin.media-library.designs.group-update' => 'media.view',
            'admin.bulk-quotes.draft' => 'orders.view',
            'admin.orders.note.update' => 'orders.view',
            'admin.direct-invoices.create', 'admin.direct-invoices.store', 'admin.direct-invoices.edit', 'admin.direct-invoices.update',
            'admin.direct-invoices.issue', 'admin.direct-invoices.resend', 'admin.direct-invoices.cancel',
            'admin.direct-invoices.catalog', 'admin.direct-invoices.customers', 'admin.direct-invoices.countries', 'admin.direct-invoices.currencies', 'admin.direct-invoices.remote-area-status' => 'direct_invoices.view',
            'admin.storefront-currencies.create', 'admin.storefront-currencies.store', 'admin.storefront-currencies.edit', 'admin.storefront-currencies.update' => 'storefront_currencies.view',
            default => null,
        };
    }

    /**
     * Any authenticated admin may log out or manage their own notifications.
     * NotificationController scopes reads and writes to the signed-in user
     * and verifies ownership of the requested private notification channel.
     * Exact names and methods prevent new module routes inheriting the exception.
     */
    public static function isSessionScopedRoute(?string $routeName, string $method): bool
    {
        return match ($routeName) {
            'admin.notifications.index', 'admin.notifications.feed' => in_array($method, ['GET', 'HEAD'], true),
            'admin.logout', 'admin.notifications.read-all', 'admin.notifications.read', 'admin.notifications.pusher-auth' => $method === 'POST',
            default => false,
        };
    }

    /** Retained payment-settings URLs are read-only even for Super Admin. */
    public static function isDisabledRoute(?string $routeName): bool
    {
        return in_array($routeName, [
            'admin.payment-methods.create', 'admin.payment-methods.edit',
            'admin.payment-methods.store', 'admin.payment-methods.update', 'admin.payment-methods.destroy',
        ], true);
    }

    public static function hasDeclaredPermission(string $key): bool
    {
        static $declared = null;
        $declared ??= array_fill_keys(array_column(self::permissions(), 'key'), true);

        return isset($declared[$key]);
    }

    public static function requiresDeletePermission(Request $request): bool
    {
        if ($request->routeIs('admin.categories.products.destroy')) {
            return false;
        }

        return $request->isMethod('DELETE');
    }

    private static function resourcePermission(string $routeName, string $permissionPrefix): string
    {
        $manageActions = [
            'create', 'store', 'edit', 'update', 'destroy', 'duplicate', 'toggle', 'bulk', 'import',
            'ordering.update', 'sync-legacy', 'approve', 'shipments.store', 'shipments.update', 'requests.update',
            'downloads.store', 'downloads.destroy', 'roles.store', 'suspend', 'reactivate', 'retry-sync', 'upload', 'forward',
        ];

        foreach ($manageActions as $action) {
            if (Str::endsWith($routeName, '.'.$action) || Str::contains($routeName, '.'.$action.'.')) {
                return $permissionPrefix.'.manage';
            }
        }

        return $permissionPrefix.'.view';
    }

    private static function permission(string $key, string $module, string $action, string $label, ?string $description, ?string $routeName, int $sortOrder): array
    {
        return compact('key', 'module', 'action', 'label', 'description', 'routeName') + [
            'route_name' => $routeName,
            'sort_order' => $sortOrder,
        ];
    }
}
