# NextPlay customer account redesign — implementation & QA

## Source and design

- Baseline: Archive(20261223-103320).zip, SHA-256 e20db196e8cad52c65104f622f2ea7a5996f886cd651ad2ecf546d61a22a6e2f.
- Visual reference: eight screenshots supplied on Dec 23. Shared account header, navigation, page headings, panels, tabs, actions, cards and footer reproduce the reference layout using the existing NextPlay theme and design tokens. CSS uses shared account primitives backed by existing font, text size, radius, button and color tokens. All eight screens use real customer records; example profile, order, quote, card and reward values are not hardcoded. No public menubar/home redesign.
- Exact screenshot pixels are not promised: different real data, central Expose typography, actual currency, responsive viewport and legitimate extra secure controls vary. The synthetic fixtures in QA screenshots are not customer records. The source archive provides Expose-Variable.woff2 but its pre-existing central stylesheet also requests four static Expose files that are not included. Preserve/install the existing approved font pack on the target; the existing fallback applies when those fonts are missing. No font files or unrelated typography settings changed here.

## Screen-by-screen

| Screen | What is implemented and retained |
|---|---|
| My Orders | Four real metrics, attention bar, all/open/action/delivered/drafts/returns navigation, search/payment/sort, actual line items and order actions. Existing current cart is the only draft; no fake draft order. |
| Order Details | Real order number, status, progress, Details/Artwork/Documents tabs, protected artwork previews and downloads, payment summary, delivery address, real support/invoice/action links. |
| Bulk Quotes | Actual own quotations, status tabs, price only for published priced quotation; quote detail and request path retained. |
| Rewards & Referrals | Actual rewards balance/progress, real referral link, activity/referral/discount tabs, owned discount history, existing redemption/cart rules and feature enablement. Actual USD shown rather than prototype demo GBP. |
| Saved Addresses | Actual address cards, add/edit/remove/default; validated authenticated owner-only update, persisted delivery notes retained. |
| Payment Methods | Real masked provider references, default/remove; Add Payment Method explains the existing hosted-checkout flow. No raw card or fake payment setup; standalone card saving is not supported by the original architecture. |
| Profile & Security | Actual editable profile including existing verification rules, marketing preference, protected expandable password update and Google account recovery guidance. |
| Help & Support | Actual owner-only support tickets and detail, existing Raise a Ticket form, support shortcuts. Future signed-in verified customer submissions receive an owner FK assigned server-side. Historical guest or unlinked records are intentionally private; not matched by email. |

## Local testing and deployment handoff

The package contains full application source and rebuilt Vite files, not machine-specific node_modules/vendor or runtime caches/private storage. Preserve your real .env, database, uploads and font assets when applying. Existing production payment mode, auth, order ownership, pricing, generation and integration settings are not changed. No deployment, live Google OAuth, real payment, email or customer external service was tested.

**One additive database migration**: database/migrations/2026_12_23_000002_add_customer_owner_to_contact_messages.php. This adds nullable customer ownership for support submissions. Back up the target database first; inspect pending migrations with `php artisan migrate:status`; apply the reviewed support migration (after the earlier baseline migrations) via normal release workflow. Do not run fresh/reset/seed against existing databases. Use `php artisan optimize:clear` and reload after placing the matching built assets. Existing customers can retain their records and no historical ticket is backfilled automatically.

## Verification

- Integrated production Vite build passed. Laravel Blade view cache compilation passed.
- Chromium actual sign-in against disposable SQLite data, no live credentials or service calls. Each of eight routes checked at 1440, 768, 390 pixels, one shared sidebar/frame/heading/active link, layout within viewport, synthetic screenshots reviewed against reference. Desktop order columns aligned; phone metrics 2×2. Browser captures in docs/qa/account-prototype/.
- Focused PHP suite: initial scoped candidate 158/159 passed, 2,065 assertions; inherited registration/login fixture failure. New focused feature checks cover owner/private boundaries, addresses, support, proof/actions, rewards, password, Google mock paths. Do not interpret passing mock tests as production-provider verification.
- JavaScript: 50/61 passed both before and after, same 11 inherited failing identities; no new failures.
- Standalone account source guards passed (dashboard/orders, issues, rewards, shared frame, compact account typography). Previous layout-only assertions deliberately updated to assert the new supplied design, keeping security and non-account contracts.

- Final Chromium run: 32/32 checks passed, 0 page errors. This is 24 route/viewport captures plus 8 functional checks (mobile account menu, order detail/actions, rewards tabs, address Edit, password disclosure, provider payment help, owned ticket, and cross-customer order denial).

### Full Laravel regression (safe, isolated in-memory test suite)
| Version | Tests | Passed | Failed assertions | Errors | Assertions |
|---|---:|---:|---:|---:|---:|
| Exact source baseline | 1333 | 1285 | 36 | 12 | 16970 |
| Redesign candidate | 1344 | 1302 | 36 | 6 | 17138 |

0 new failing identities; 6 baseline failing identities now pass. Some passing changes are repaired invalid test fixtures or replaced superseded layout assertions, not unrelated application fixes. Remaining failing tests are inherited and prevent claiming a fully green production release. They are named below (no raw test data).

- `Tests\Feature\AboutPageManagedContentTest::test_storefront_keeps_exact_fixed_section_sequence_and_card_step_gallery_counts`
- `Tests\Feature\AboutPageManagedContentTest::test_storefront_renders_every_saved_about_text_section_and_seo_value`
- `Tests\Feature\AboutPageManagedContentTest::test_storefront_uses_builtin_icons_and_shipped_images_when_custom_media_is_removed`
- `Tests\Feature\AdminMediaUploadPrototypeTest::test_product_picker_remains_image_only`
- `Tests\Feature\AdminMediaUploadPrototypeTest::test_upload_rejects_more_than_twenty_files`
- `Tests\Feature\Admin\AboutPageEditorTest::test_view_only_admin_sees_current_content_but_update_controls_are_disabled_or_absent`
- `Tests\Feature\Admin\EmailCustomizationAccessTest::test_delivery_estimate_updated_event_dispatches_customized_notification`
- `Tests\Feature\Admin\EmailCustomizationAccessTest::test_draft_template_falls_back_to_default_message`
- `Tests\Feature\Admin\EmailCustomizationAccessTest::test_email_templates_renders_global_branding_button_with_proper_styling`
- `Tests\Feature\Admin\EmailCustomizationAccessTest::test_order_placed_uses_published_custom_email_template`
- `Tests\Feature\Admin\EmailCustomizationAccessTest::test_welcome_uses_published_welcome_template`
- `Tests\Feature\Admin\ShippingDeliveryPageManagementTest::test_admin_can_save_managed_content_and_all_seven_icon_slots`
- `Tests\Feature\Admin\ShippingDeliveryPageValidationTest::test_icon_upload_validation_accepts_images_and_rejects_non_images_and_oversized_files`
- `Tests\Feature\Admin\ShippingDeliveryPageValidationTest::test_reordered_duplicate_or_missing_fixed_slots_are_rejected`
- `Tests\Feature\Admin\ShippingDeliveryPageValidationTest::test_unsafe_destinations_are_rejected`
- `Tests\Feature\Admin\ShippingDeliveryPageValidationTest::test_valid_fixed_payload_and_safe_destinations_are_accepted`
- `Tests\Feature\AuthenticationSeparationTest::test_customer_registration_persists_a_hashed_database_account_used_by_login`
- `Tests\Feature\AuthenticationSeparationTest::test_customer_session_cannot_open_admin_panel`
- `Tests\Feature\CentralizedEmailServiceTest::test_central_service_queues_one_provider_agnostic_email_job_when_queue_mode_is_explicit`
- `Tests\Feature\Integrations\FlowTrackQuotationOfferSyncTest::test_task_reopening_queues_removal_of_unpublished_staging`
- `Tests\Feature\Integrations\FlowTrackSelectedBulkQuoteProductsTest::test_flowtracker_items_sync_without_destroying_original_picker_selection`
- `Tests\Feature\Integrations\FlowTrackSelectedBulkQuoteProductsTest::test_wrong_original_reference_cannot_update_linked_quote`
- `Tests\Feature\LaunchOptimizationTest::test_every_homepage_overview_payload_contains_optional_text_keys`
- `Tests\Feature\LaunchOptimizationTest::test_header_cart_uses_the_saved_snapshot_without_loading_a_full_product`
- `Tests\Feature\ProductCardTemplateUpdateTest::test_legacy_single_letter_customizable_badge_uses_the_customizable_style_until_cleanup_runs`
- `Tests\Feature\ProductCardTemplateUpdateTest::test_product_card_css_has_one_global_source_of_truth`
- `Tests\Feature\SizeAndArtworkGuidesManagedContentTest::test_artwork_guidelines_still_uses_managed_six_section_design`
- `Tests\Feature\StorefrontButtonCascadeTest::test_broad_page_link_rules_do_not_override_centralized_button_text_colors`
- `Tests\Feature\StorefrontCatalogFiltersTest::test_all_products_filters_work_together_without_shipping_or_production_facets`
- `Tests\Feature\StorefrontCatalogFiltersTest::test_color_filter_requires_master_data_color_and_ignores_option_and_pantone_colors`
- `Tests\Feature\StorefrontCategoryTest::test_category_index_hides_zero_product_branches`
- `Tests\Feature\Storefront\BulkQuoteFileOnlyOrderConversionTest::test_customer_can_convert_file_only_quote_once_and_order_sync_is_queued`
- `Tests\Feature\Storefront\BulkQuoteFileOnlyOrderConversionTest::test_guest_link_can_convert_after_matching_customer_login_and_exact_quantity_entry`
- `Tests\Feature\Storefront\BulkQuoteFileOnlyOrderConversionTest::test_incomplete_or_expired_file_quote_cannot_create_an_order`
- `Tests\Feature\Storefront\BulkQuoteMultiProductTest::test_builder_rejects_empty_product_request`
- `Tests\Feature\Storefront\BulkQuoteMultiProductTest::test_builder_requires_material_colours_size_and_quantity`
- `Tests\Feature\Storefront\BulkQuoteMultiProductTest::test_multiple_requested_products_use_existing_quote_record_without_extra_tables`
- `Tests\Feature\Storefront\BulkQuoteProductInformationTest::test_selected_product_is_persisted_with_the_existing_quote_flow`
- `Tests\Feature\Storefront\CartProductCountDisplayTest::test_cart_and_promo_refresh_show_cart_product_count`
- `Tests\Feature\SustainabilityPageManagedContentTest::test_storefront_renders_managed_content_with_fixed_three_plus_three_structure`
- `Tests\Feature\WishlistPrototypeTest::test_wishlist_card_is_reusable_and_matches_the_approved_card_structure`
- `Tests\Unit\ProductCustomizationMenuRegistryTest::test_following_master_data_numbers_stay_after_the_reserved_customization_menus`
