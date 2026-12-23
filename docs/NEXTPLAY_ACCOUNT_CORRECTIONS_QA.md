# NextPlay account popups and checkout corrections — QA

## Baseline
NextPlay-My-Account-Prototype.zip, SHA-256 2508a0547f65d40df95a40bda1095b1aedd33644112055284a39e78635df1175. The previous eight page designs remain the foundation. The account-only header/footer interpretation has been corrected: all account routes now use the original shared storefront utility bar, header and footer, not new variants.

## Requested changes and verification

| Change | Implementation and verification |
|---|---|
| Original global header/footer | Reused the exact original storefront components. Independent Chromium comparison of 164 elements per width at 390 and 1440 found no measured geometry/style/content differences; sticky offsets accounted for. Account browser checks confirm exactly one original header and footer on all eight routes. |
| Request a Bulk Quote | Shared accessible popup follows supplied screenshot; real existing quote service handles submission. A second details panel collects required production data not shown in the screenshot, retains selected attachment on Back, and retains existing CAPTCHA/authorization. Local synthetic 41-piece quote with private PDF persisted; browser at 320/390/1440. |
| Raise a Support Ticket | Shared popup with real signed-in owner references, subject/message and private attachments. Existing public contact flow preserved. Includes one additive migration for encrypted subject and nullable quote reference. 22 focused tests/174 assertions passed; real synthetic ticket submitted with file in Chromium. |
| Add/Edit Address | Shared modal, real ownership and validation, nickname and premises type with additive migration. Existing usage defaults and delivery notes preserved. Find searches only the current customer's existing postcode records; no external postcode provider configured. Mobile/desktop add/update/find/inline errors verified. |
| Country calling code and phone number | One centralized frontend + server rule with a pinned libphonenumber-derived length snapshot for 245 regions. US requires 10 digits; countries with multiple legitimate lengths accept those lengths, not an arbitrary one-size rule. Country ISO identity retained even if dialing code shared. Admin add/import derives code and rejects mismatched/unsupported code. Legacy unchanged saved values remain usable on unrelated edits. No phone reachability/OTP claim. Profile, address, bulk quote, contact, checkout and separate shipment controls use the same rules. |
| Artwork thumbnails | Square 58px display frames, contain rather than crop. Actual built CSS browser pixel test passed landscape, portrait and square images at 390 and 1440; original files and preview/download security unchanged. |
| Guest cart survives login | Capture trusted server-side pre-auth session ID before Laravel rotates it. Password and mocked Google flows claim the same cart/merge it once, preserving prices, coupon, size breakdown and separately personalized roster/private art without accepting arbitrary client session IDs. Actual local checkout browser flow kept guest item after sign-in; no changes to verified-user checkout eligibility. |

## Deployment/local setup

Full source package plus rebuilt Vite files. No .env, private runtime files, node_modules, vendor, test databases, or credentials. No deployment, real payment, live OAuth/CAPTCHA, or external mail performed. Keep your real environment, storage and database. Review pending migrations (`php artisan migrate:status`) after backup before applying the following new additive migrations:

- database/migrations/2026_12_23_180000_add_subject_and_quote_reference_to_contact_messages.php
- database/migrations/2026_12_23_181000_add_display_details_to_customer_addresses.php

Prior account-support ownership migration remains required if not already applied. Do not reset or reseed an existing database. Run `php artisan optimize:clear` after the release. Existing references to the static Expose fonts are unchanged; the baseline ZIP does not contain all four approved static files, so preserve existing deployed font assets.

The results below distinguish verified behavior in an isolated test stack from external provider/production coverage.

- Integrated browser run: 24 account route/width checks (390/768/1440), 6 popup open/focus/close checks (390/1440), 4 other real account interactions passed. Initial profile phone test targeted a hidden native select (test locator issue); repeated the identical valid/invalid digit check through the native address dialog successfully. Net coverage 35 checks including the corrected locator. No browser page errors in that run.
- Supplemental: shared native dialogs tested 320/390/1440 for focus loop, Escape, Cancel, backdrop, deep-link/server-error reopen and fixed scrolling. Native picker selections passed all 14 per-control checks. Phone validation exercised 4 real public-form viewport runs and multi-shipment browser fixtures, including preserved shared dial code identity.
- Cart and shared header: 71 focused Laravel cases / 1,259 assertions passed; final cart-specific four tests / 59 assertions and Chromium guest-checkout→sign-in retained the cart. 
- JavaScript suite: 50/61 passed both baseline and final, same eleven inherited failures. Built CSS artwork preview: 6 aspect ratio/viewport combinations passed. Frontend Vite build passed.

### Full backend regression, isolated final business logic

| Run | Test count | Passed | Failed assertions | Errors | Assertions |
|---|---:|---:|---:|---:|---:|
| Last delivered baseline | 1344 | 1302 | 36 | 6 | 17138 |
| Frozen candidate | 1361 | 1319 | 36 | 6 | 17437 |

Zero new failing identities. This serial full suite used the frozen final business logic and an independent test directory (avoiding interference between simultaneous fake-storage tests); the last attachment-presentation-only change receives its own scoped verification separately. The 42 inherited failing identities remain; this is not an all-green production sign-off. No live services changed.

- Tests\Feature\AboutPageManagedContentTest::test_storefront_keeps_exact_fixed_section_sequence_and_card_step_gallery_counts
- Tests\Feature\AboutPageManagedContentTest::test_storefront_renders_every_saved_about_text_section_and_seo_value
- Tests\Feature\AboutPageManagedContentTest::test_storefront_uses_builtin_icons_and_shipped_images_when_custom_media_is_removed
- Tests\Feature\AdminMediaUploadPrototypeTest::test_product_picker_remains_image_only
- Tests\Feature\AdminMediaUploadPrototypeTest::test_upload_rejects_more_than_twenty_files
- Tests\Feature\Admin\AboutPageEditorTest::test_view_only_admin_sees_current_content_but_update_controls_are_disabled_or_absent
- Tests\Feature\Admin\EmailCustomizationAccessTest::test_delivery_estimate_updated_event_dispatches_customized_notification
- Tests\Feature\Admin\EmailCustomizationAccessTest::test_draft_template_falls_back_to_default_message
- Tests\Feature\Admin\EmailCustomizationAccessTest::test_email_templates_renders_global_branding_button_with_proper_styling
- Tests\Feature\Admin\EmailCustomizationAccessTest::test_order_placed_uses_published_custom_email_template
- Tests\Feature\Admin\EmailCustomizationAccessTest::test_welcome_uses_published_welcome_template
- Tests\Feature\Admin\ShippingDeliveryPageManagementTest::test_admin_can_save_managed_content_and_all_seven_icon_slots
- Tests\Feature\Admin\ShippingDeliveryPageValidationTest::test_icon_upload_validation_accepts_images_and_rejects_non_images_and_oversized_files
- Tests\Feature\Admin\ShippingDeliveryPageValidationTest::test_reordered_duplicate_or_missing_fixed_slots_are_rejected
- Tests\Feature\Admin\ShippingDeliveryPageValidationTest::test_unsafe_destinations_are_rejected
- Tests\Feature\Admin\ShippingDeliveryPageValidationTest::test_valid_fixed_payload_and_safe_destinations_are_accepted
- Tests\Feature\AuthenticationSeparationTest::test_customer_registration_persists_a_hashed_database_account_used_by_login
- Tests\Feature\AuthenticationSeparationTest::test_customer_session_cannot_open_admin_panel
- Tests\Feature\CentralizedEmailServiceTest::test_central_service_queues_one_provider_agnostic_email_job_when_queue_mode_is_explicit
- Tests\Feature\Integrations\FlowTrackQuotationOfferSyncTest::test_task_reopening_queues_removal_of_unpublished_staging
- Tests\Feature\Integrations\FlowTrackSelectedBulkQuoteProductsTest::test_flowtracker_items_sync_without_destroying_original_picker_selection
- Tests\Feature\Integrations\FlowTrackSelectedBulkQuoteProductsTest::test_wrong_original_reference_cannot_update_linked_quote
- Tests\Feature\LaunchOptimizationTest::test_every_homepage_overview_payload_contains_optional_text_keys
- Tests\Feature\LaunchOptimizationTest::test_header_cart_uses_the_saved_snapshot_without_loading_a_full_product
- Tests\Feature\ProductCardTemplateUpdateTest::test_legacy_single_letter_customizable_badge_uses_the_customizable_style_until_cleanup_runs
- Tests\Feature\ProductCardTemplateUpdateTest::test_product_card_css_has_one_global_source_of_truth
- Tests\Feature\SizeAndArtworkGuidesManagedContentTest::test_artwork_guidelines_still_uses_managed_six_section_design
- Tests\Feature\StorefrontButtonCascadeTest::test_broad_page_link_rules_do_not_override_centralized_button_text_colors
- Tests\Feature\StorefrontCatalogFiltersTest::test_all_products_filters_work_together_without_shipping_or_production_facets
- Tests\Feature\StorefrontCatalogFiltersTest::test_color_filter_requires_master_data_color_and_ignores_option_and_pantone_colors
- Tests\Feature\StorefrontCategoryTest::test_category_index_hides_zero_product_branches
- Tests\Feature\Storefront\BulkQuoteFileOnlyOrderConversionTest::test_customer_can_convert_file_only_quote_once_and_order_sync_is_queued
- Tests\Feature\Storefront\BulkQuoteFileOnlyOrderConversionTest::test_guest_link_can_convert_after_matching_customer_login_and_exact_quantity_entry
- Tests\Feature\Storefront\BulkQuoteFileOnlyOrderConversionTest::test_incomplete_or_expired_file_quote_cannot_create_an_order
- Tests\Feature\Storefront\BulkQuoteMultiProductTest::test_builder_rejects_empty_product_request
- Tests\Feature\Storefront\BulkQuoteMultiProductTest::test_builder_requires_material_colours_size_and_quantity
- Tests\Feature\Storefront\BulkQuoteMultiProductTest::test_multiple_requested_products_use_existing_quote_record_without_extra_tables
- Tests\Feature\Storefront\BulkQuoteProductInformationTest::test_selected_product_is_persisted_with_the_existing_quote_flow
- Tests\Feature\Storefront\CartProductCountDisplayTest::test_cart_and_promo_refresh_show_cart_product_count
- Tests\Feature\SustainabilityPageManagedContentTest::test_storefront_renders_managed_content_with_fixed_three_plus_three_structure
- Tests\Feature\WishlistPrototypeTest::test_wishlist_card_is_reusable_and_matches_the_approved_card_structure
- Tests\Unit\ProductCustomizationMenuRegistryTest::test_following_master_data_numbers_stay_after_the_reserved_customization_menus

### Final attachment presentation
- Both account file-upload popups now reuse the actual Product Details upload-dropzone component and central icon/copy/styling. Existing per-form limits remain one PDF/JPG/JPEG/PNG up to 10 MB (the artwork example shows different product-artwork limits; these are not copied). Browser at 390/1440 confirmed keyboard picker, drag/drop, real file in multipart FormData, removal/focus, invalid-file feedback, and no document overflow for both. The four final screenshots supersede the earlier basic file input captures.

- Final serial quote/support feature tests: 6/6 passed, 71 assertions after the last upload-component change. Targeted final phone/cart/support/security checks: 20/20, 230 assertions. Final JavaScript: 50/61 with the same 11 inherited failures.
