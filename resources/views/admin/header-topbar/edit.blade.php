<x-layouts.admin title="Header, Top Bar & Footer Settings" :storefront-url="route('home')">
    @php
        $enabled = static fn (string $key): bool => (bool) old($key, $settings[$key] ?? false);
        $value = static fn (string $key): mixed => old($key, $settings[$key] ?? '');
    @endphp

    <form method="POST" action="{{ route('admin.header-topbar-settings.update') }}" class="np-storefront-editor space-y-6">
        @csrf
        @method('PUT')

        <x-admin.storefront-editor-toolbar
            description="Control the announcement and Track Order link in the storefront top bar. WhatsApp and social links appear under store information."
            :preview-url="route('home')"
            preview-label="Preview Storefront"
            save-label="Save Top Bar Settings"
            :can-manage="$canManage"
        />

        @if(session('status'))
            <div data-admin-flash role="status" class="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-bold text-emerald-800">{{ session('status') }}</div>
        @endif
        @if($errors->any())
            <div role="alert" class="rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-700">Some settings could not be saved. Please review the highlighted fields.</div>
        @endif

        <section class="rounded-3xl border border-slate-200 bg-white shadow-card">
            <div class="border-b border-slate-200 p-5 sm:p-6">
                <p class="text-xs font-black uppercase tracking-[.18em] text-brand-red">Visibility &amp; announcement</p>
                <h2 class="mt-2 text-xl font-black text-brand-ink">Top header bar</h2>
                <p class="mt-2 text-sm text-slate-500">The announcement appears beside the utility links. Disabling the entire bar hides all its links.</p>
            </div>
            <div class="space-y-5 p-5 sm:p-6">
                @foreach([
                    ['key' => 'bar_enabled', 'label' => 'Show top header bar', 'hint' => 'Master switch for the entire top utility bar.'],
                    ['key' => 'announcement_enabled', 'label' => 'Show announcement', 'hint' => 'Display the announcement at the start of the top utility bar.'],
                    ['key' => 'announcement_marquee_enabled', 'label' => 'Scroll announcement as a marquee', 'hint' => 'Scrolls the announcement continuously. It pauses on hover or focus and stays still for visitors who prefer reduced motion.'],
                ] as $toggle)
                    <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 bg-slate-50 p-4">
                        <input type="hidden" name="{{ $toggle['key'] }}" value="0">
                        <input type="checkbox" name="{{ $toggle['key'] }}" value="1" class="mt-1 h-4 w-4 rounded border-slate-300 text-brand-red focus:ring-brand-red" @checked($enabled($toggle['key'])) @disabled(! $canManage)>
                        <span class="block"><strong class="block text-sm text-brand-ink">{{ $toggle['label'] }}</strong><span class="mt-1 block text-xs text-slate-500">{{ $toggle['hint'] }}</span></span>
                    </label>
                @endforeach
                <div>
                    <label class="admin-label" for="topbar-announcement">Announcement text</label>
                    <input id="topbar-announcement" class="admin-input" name="announcement_text" type="text" maxlength="180" required value="{{ $value('announcement_text') }}" @disabled(! $canManage)>
                    <p class="mt-1 text-xs text-slate-500">Use a short message that also reads well on a phone.</p>
                    @error('announcement_text')<p class="mt-1 text-xs font-bold text-red-600">{{ $message }}</p>@enderror
                </div>
                <div class="max-w-xs">
                    <label class="admin-label" for="topbar-marquee-speed">Marquee speed (pixels per second)</label>
                    <input id="topbar-marquee-speed" class="admin-input" name="announcement_marquee_speed" type="number" min="{{ \App\Services\Storefront\HeaderTopbarService::MIN_MARQUEE_SPEED }}" max="{{ \App\Services\Storefront\HeaderTopbarService::MAX_MARQUEE_SPEED }}" step="1" value="{{ $value('announcement_marquee_speed') }}" @disabled(! $canManage)>
                    <p class="mt-1 text-xs text-slate-500">Higher is faster. Default {{ \App\Services\Storefront\HeaderTopbarService::DEFAULT_MARQUEE_SPEED }}; allowed {{ \App\Services\Storefront\HeaderTopbarService::MIN_MARQUEE_SPEED }}–{{ \App\Services\Storefront\HeaderTopbarService::MAX_MARQUEE_SPEED }}.</p>
                    @error('announcement_marquee_speed')<p class="mt-1 text-xs font-bold text-red-600">{{ $message }}</p>@enderror
                </div>
            </div>
        </section>

        <section class="rounded-3xl border border-slate-200 bg-white shadow-card">
            <div class="border-b border-slate-200 p-5 sm:p-6">
                <p class="text-xs font-black uppercase tracking-[.18em] text-brand-red">Quick links</p>
                <h2 class="mt-2 text-xl font-black text-brand-ink">Track Order &amp; WhatsApp</h2>
                <p class="mt-2 text-sm text-slate-500">Track Order continues to use the site's existing order-tracking route. For WhatsApp, the custom link takes priority over the number.</p>
            </div>
            <div class="grid gap-5 p-5 sm:p-6 lg:grid-cols-2">
                <div class="space-y-4 rounded-2xl border border-slate-200 p-4">
                    <label class="flex items-center gap-3 text-sm font-bold text-brand-ink">
                        <input type="hidden" name="track_order_enabled" value="0">
                        <input type="checkbox" name="track_order_enabled" value="1" class="h-4 w-4 rounded border-slate-300 text-brand-red focus:ring-brand-red" @checked($enabled('track_order_enabled')) @disabled(! $canManage)>
                        Show Track Order link
                    </label>
                    <div>
                        <label class="admin-label" for="topbar-track-label">Link label</label>
                        <input id="topbar-track-label" class="admin-input" name="track_order_label" maxlength="50" required value="{{ $value('track_order_label') }}" @disabled(! $canManage)>
                        @error('track_order_label')<p class="mt-1 text-xs font-bold text-red-600">{{ $message }}</p>@enderror
                    </div>
                </div>
                <div class="space-y-4 rounded-2xl border border-slate-200 p-4">
                    <label class="flex items-center gap-3 text-sm font-bold text-brand-ink">
                        <input type="hidden" name="whatsapp_enabled" value="0">
                        <input type="checkbox" name="whatsapp_enabled" value="1" class="h-4 w-4 rounded border-slate-300 text-brand-red focus:ring-brand-red" @checked($enabled('whatsapp_enabled')) @disabled(! $canManage)>
                        Show WhatsApp link
                    </label>
                    <div>
                        <label class="admin-label" for="topbar-wa-label">Link label</label>
                        <input id="topbar-wa-label" class="admin-input" name="whatsapp_label" maxlength="50" required value="{{ $value('whatsapp_label') }}" @disabled(! $canManage)>
                        @error('whatsapp_label')<p class="mt-1 text-xs font-bold text-red-600">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="admin-label" for="topbar-wa-number">WhatsApp number (with country code)</label>
                        <input id="topbar-wa-number" class="admin-input" type="tel" name="whatsapp_number" maxlength="60" placeholder="+8801XXXXXXXXX" value="{{ $value('whatsapp_number') }}" @disabled(! $canManage)>
                        @error('whatsapp_number')<p class="mt-1 text-xs font-bold text-red-600">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="admin-label" for="topbar-wa-url">Custom WhatsApp URL (optional)</label>
                        <input id="topbar-wa-url" class="admin-input" type="url" name="whatsapp_url" maxlength="500" placeholder="https://wa.me/8801XXXXXXXXX" value="{{ $value('whatsapp_url') }}" @disabled(! $canManage)>
                        <p class="mt-1 text-xs text-slate-500">Leave blank to create a wa.me link automatically from the number above.</p>
                        @error('whatsapp_url')<p class="mt-1 text-xs font-bold text-red-600">{{ $message }}</p>@enderror
                    </div>
                </div>
            </div>
        </section>

        <section class="rounded-3xl border border-slate-200 bg-white shadow-card">
            <div class="border-b border-slate-200 p-5 sm:p-6">
                <p class="text-xs font-black uppercase tracking-[.18em] text-brand-red">Social media</p>
                <h2 class="mt-2 text-xl font-black text-brand-ink">Follow us</h2>
                <p class="mt-2 text-sm text-slate-500">Each network can be shown or hidden independently. Networks with empty links are hidden automatically.</p>
            </div>
            <div class="space-y-5 p-5 sm:p-6">
                <div class="max-w-md">
                    <label class="admin-label" for="topbar-follow-label">Section label</label>
                    <input id="topbar-follow-label" class="admin-input" name="follow_label" maxlength="50" required value="{{ $value('follow_label') }}" @disabled(! $canManage)>
                    @error('follow_label')<p class="mt-1 text-xs font-bold text-red-600">{{ $message }}</p>@enderror
                </div>
                <div class="grid gap-4 lg:grid-cols-2">
                    @foreach(['instagram' => 'Instagram', 'facebook' => 'Facebook', 'tiktok' => 'TikTok', 'youtube' => 'YouTube'] as $network => $label)
                        <div class="space-y-3 rounded-2xl border border-slate-200 p-4">
                            <label class="flex items-center gap-3 text-sm font-bold text-brand-ink">
                                <input type="hidden" name="{{ $network }}_enabled" value="0">
                                <input type="checkbox" name="{{ $network }}_enabled" value="1" class="h-4 w-4 rounded border-slate-300 text-brand-red focus:ring-brand-red" @checked($enabled($network.'_enabled')) @disabled(! $canManage)>
                                Show {{ $label }} link
                            </label>
                            <div>
                                <label class="admin-label" for="topbar-{{ $network }}">{{ $label }} profile URL</label>
                                <input id="topbar-{{ $network }}" class="admin-input" type="url" name="{{ $network }}_url" maxlength="500" placeholder="https://" value="{{ $value($network.'_url') }}" @disabled(! $canManage)>
                                @error($network.'_url')<p class="mt-1 text-xs font-bold text-red-600">{{ $message }}</p>@enderror
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        <section class="rounded-3xl border border-slate-200 bg-white shadow-card">
            <div class="border-b border-slate-200 p-5 sm:p-6">
                <p class="text-xs font-black uppercase tracking-[.18em] text-brand-red">Optional styling</p>
                <h2 class="mt-2 text-xl font-black text-brand-ink">Appearance overrides</h2>
                <p class="mt-2 text-sm text-slate-500">Leave fields blank to preserve the current theme, colors and spacing exactly as they are.</p>
            </div>
            <div class="grid gap-5 p-5 sm:p-6 lg:grid-cols-3">
                <div>
                    <label class="admin-label" for="topbar-bg">Background color (hex)</label>
                    <input id="topbar-bg" class="admin-input" name="background_color" maxlength="7" placeholder="#0A254A" value="{{ $value('background_color') }}" @disabled(! $canManage)>
                    @error('background_color')<p class="mt-1 text-xs font-bold text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="admin-label" for="topbar-text">Text color (hex)</label>
                    <input id="topbar-text" class="admin-input" name="text_color" maxlength="7" placeholder="#FFFFFF" value="{{ $value('text_color') }}" @disabled(! $canManage)>
                    @error('text_color')<p class="mt-1 text-xs font-bold text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="admin-label" for="topbar-gap">Quick-link spacing in pixels</label>
                    <input id="topbar-gap" class="admin-input" name="links_gap_px" type="number" min="4" max="40" step="1" placeholder="Use current spacing" value="{{ $value('links_gap_px') }}" @disabled(! $canManage)>
                    @error('links_gap_px')<p class="mt-1 text-xs font-bold text-red-600">{{ $message }}</p>@enderror
                </div>
            </div>
        </section>

        <section class="rounded-3xl border border-slate-200 bg-white shadow-card">
            <div class="border-b border-slate-200 p-5 sm:p-6">
                <p class="text-xs font-black uppercase tracking-[.18em] text-brand-red">Header</p>
                <h2 class="mt-2 text-xl font-black text-brand-ink">Search boxes</h2>
                <p class="mt-2 text-sm text-slate-500">Navigation links themselves are managed under Menus (Primary header navigation). Leave a field empty to restore its default.</p>
            </div>
            <div class="grid gap-5 p-5 sm:p-6 lg:grid-cols-2">
                <div>
                    <label class="admin-label" for="hdr-search">Desktop search placeholder</label>
                    <input id="hdr-search" class="admin-input" name="header_search_placeholder" type="text" maxlength="80" value="{{ $value('header_search_placeholder') }}" @disabled(! $canManage)>
                    
                    @error('header_search_placeholder')<p class="mt-1 text-xs font-bold text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="admin-label" for="drawer-search">Mobile menu search placeholder</label>
                    <input id="drawer-search" class="admin-input" name="drawer_search_placeholder" type="text" maxlength="80" value="{{ $value('drawer_search_placeholder') }}" @disabled(! $canManage)>
                    
                    @error('drawer_search_placeholder')<p class="mt-1 text-xs font-bold text-red-600">{{ $message }}</p>@enderror
                </div>
            </div>
        </section>

        <section class="rounded-3xl border border-slate-200 bg-white shadow-card">
            <div class="border-b border-slate-200 p-5 sm:p-6">
                <p class="text-xs font-black uppercase tracking-[.18em] text-brand-red">Header</p>
                <h2 class="mt-2 text-xl font-black text-brand-ink">Account dropdown and mobile menu links</h2>
                <p class="mt-2 text-sm text-slate-500">Show, hide or rename the built-in links. A mobile link is also skipped automatically when the same page is already in your header menu. Leave a label empty to restore its default.</p>
            </div>
            @foreach(collect(\App\Services\Storefront\HeaderTopbarService::ACCOUNT_LINKS)->groupBy(fn ($v) => $v[0]) as $group => $links)
                <div class="space-y-3 border-b border-slate-100 p-5 last:border-0 sm:p-6">
                    <h3 class="text-sm font-black text-brand-ink">{{ $group }}</h3>
                    @foreach(\App\Services\Storefront\HeaderTopbarService::ACCOUNT_LINKS as $key => [$g, $default])
                        @continue($g !== $group)
                        <div class="grid items-center gap-3 rounded-xl border border-slate-200 bg-slate-50 p-3 sm:grid-cols-[auto_1fr]">
                            <label class="flex items-center gap-2 text-xs font-bold text-slate-600">
                                <input type="hidden" name="{{ $key }}_enabled" value="0">
                                <input type="checkbox" name="{{ $key }}_enabled" value="1" class="h-4 w-4 rounded border-slate-300 text-brand-red focus:ring-brand-red" @checked($enabled($key.'_enabled')) @disabled(! $canManage)> Show
                            </label>
                            <div>
                                <input class="admin-input" name="{{ $key }}_label" type="text" maxlength="40" placeholder="{{ $default }}" aria-label="{{ $default }} link label" value="{{ $value($key.'_label') }}" @disabled(! $canManage)>
                                @error($key.'_label')<p class="mt-1 text-xs font-bold text-red-600">{{ $message }}</p>@enderror
                            </div>
                        </div>
                    @endforeach
                </div>
            @endforeach
        </section>

        <section class="rounded-3xl border border-slate-200 bg-white shadow-card">
            <div class="border-b border-slate-200 p-5 sm:p-6">
                <p class="text-xs font-black uppercase tracking-[.18em] text-brand-red">Footer</p>
                <h2 class="mt-2 text-xl font-black text-brand-ink">Footer text and headings</h2>
                <p class="mt-2 text-sm text-slate-500">Links inside each footer column are managed under Menus (Footer · Shop / Sports / Support / Company). Social icons are in Storefront Branding. Leave a field empty to restore its default.</p>
            </div>
            <div class="grid gap-5 p-5 sm:p-6 lg:grid-cols-2">
                <div class="lg:col-span-2">
                    <label class="admin-label" for="footer-description">Footer description</label>
                    <textarea id="footer-description" class="admin-input" name="footer_description" rows="2" maxlength="300" @disabled(! $canManage)>{{ $value('footer_description') }}</textarea>
                    @error('footer_description')<p class="mt-1 text-xs font-bold text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="admin-label" for="footer-copyright">Text after “© year Store name.”</label>
                    <input id="footer-copyright" class="admin-input" name="footer_copyright" type="text" maxlength="120" value="{{ $value('footer_copyright') }}" @disabled(! $canManage)>
                    
                    @error('footer_copyright')<p class="mt-1 text-xs font-bold text-red-600">{{ $message }}</p>@enderror
                </div>
<div></div>
                <div>
                    <label class="admin-label" for="footer-title-shop">Column heading · Shop</label>
                    <input id="footer-title-shop" class="admin-input" name="footer_title_shop" type="text" maxlength="40" value="{{ $value('footer_title_shop') }}" @disabled(! $canManage)>
                    
                    @error('footer_title_shop')<p class="mt-1 text-xs font-bold text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="admin-label" for="footer-title-sports">Column heading · Sports</label>
                    <input id="footer-title-sports" class="admin-input" name="footer_title_sports" type="text" maxlength="40" value="{{ $value('footer_title_sports') }}" @disabled(! $canManage)>
                    
                    @error('footer_title_sports')<p class="mt-1 text-xs font-bold text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="admin-label" for="footer-title-support">Column heading · Support</label>
                    <input id="footer-title-support" class="admin-input" name="footer_title_support" type="text" maxlength="40" value="{{ $value('footer_title_support') }}" @disabled(! $canManage)>
                    
                    @error('footer_title_support')<p class="mt-1 text-xs font-bold text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="admin-label" for="footer-title-company">Column heading · Company</label>
                    <input id="footer-title-company" class="admin-input" name="footer_title_company" type="text" maxlength="40" value="{{ $value('footer_title_company') }}" @disabled(! $canManage)>
                    
                    @error('footer_title_company')<p class="mt-1 text-xs font-bold text-red-600">{{ $message }}</p>@enderror
                </div>
            </div>
        </section>

        <section class="rounded-3xl border border-slate-200 bg-white shadow-card">
            <div class="border-b border-slate-200 p-5 sm:p-6">
                <p class="text-xs font-black uppercase tracking-[.18em] text-brand-red">Footer</p>
                <h2 class="mt-2 text-xl font-black text-brand-ink">Built-in Support column links</h2>
                <p class="mt-2 text-sm text-slate-500">These links are added to the Support column automatically. Hide or rename them here.</p>
            </div>
            <div class="space-y-4 p-5 sm:p-6">
                @foreach([
                    ['key' => 'footer_track_quote', 'title' => 'Track Bulk Quote'],
                    ['key' => 'footer_payment_link', 'title' => 'Make a payment (only when direct invoices are enabled)'],
                    ['key' => 'footer_artwork_guidelines', 'title' => 'Artwork Guidelines'],
                ] as $row)
                    <div class="grid items-end gap-4 rounded-xl border border-slate-200 bg-slate-50 p-4 sm:grid-cols-[auto_1fr]">
                        <label class="flex cursor-pointer items-center gap-3 text-sm font-bold text-brand-ink">
                            <input type="hidden" name="{{ $row['key'] }}_enabled" value="0">
                            <input type="checkbox" name="{{ $row['key'] }}_enabled" value="1" class="h-4 w-4 rounded border-slate-300 text-brand-red focus:ring-brand-red" @checked($enabled($row['key'].'_enabled')) @disabled(! $canManage)>
                            Show · {{ $row['title'] }}
                        </label>
                        <div>
                            <label class="admin-label" for="{{ $row['key'] }}-label">Link label</label>
                            <input id="{{ $row['key'] }}-label" class="admin-input" name="{{ $row['key'] }}_label" type="text" maxlength="40" value="{{ $value($row['key'].'_label') }}" @disabled(! $canManage)>
                            @error($row['key'].'_label')<p class="mt-1 text-xs font-bold text-red-600">{{ $message }}</p>@enderror
                        </div>
                    </div>
                @endforeach
            </div>
        </section>

        @php
            $legalRows = old('footer_legal_links', $settings['footer_legal_links'] ?? []);
            $legalRows = array_pad(array_values((array) $legalRows), \App\Services\Storefront\HeaderTopbarService::LEGAL_LINK_SLOTS, ['label' => '', 'url' => '', 'enabled' => false]);
        @endphp
        <section class="rounded-3xl border border-slate-200 bg-white shadow-card">
            <div class="border-b border-slate-200 p-5 sm:p-6">
                <p class="text-xs font-black uppercase tracking-[.18em] text-brand-red">Footer</p>
                <h2 class="mt-2 text-xl font-black text-brand-ink">Bottom legal links</h2>
                <p class="mt-2 text-sm text-slate-500">Links beside the copyright line. Use a full https:// address or a site path such as /privacy-policy. Empty rows are ignored; clear a row to remove it.</p>
            </div>
            <div class="space-y-3 p-5 sm:p-6">
                @foreach($legalRows as $i => $row)
                    <div class="grid items-center gap-3 rounded-xl border border-slate-200 bg-slate-50 p-3 sm:grid-cols-[auto_1fr_2fr]">
                        <label class="flex items-center gap-2 text-xs font-bold text-slate-600">
                            <input type="hidden" name="footer_legal_links[{{ $i }}][enabled]" value="0">
                            <input type="checkbox" name="footer_legal_links[{{ $i }}][enabled]" value="1" class="h-4 w-4 rounded border-slate-300 text-brand-red focus:ring-brand-red" @checked(! empty($row['enabled'])) @disabled(! $canManage)> Show
                        </label>
                        <div>
                            <input class="admin-input" name="footer_legal_links[{{ $i }}][label]" type="text" maxlength="40" placeholder="Label" aria-label="Legal link {{ $i + 1 }} label" value="{{ $row['label'] ?? '' }}" @disabled(! $canManage)>
                            @error("footer_legal_links.$i.label")<p class="mt-1 text-xs font-bold text-red-600">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <input class="admin-input" name="footer_legal_links[{{ $i }}][url]" type="text" maxlength="500" placeholder="/privacy-policy or https://…" aria-label="Legal link {{ $i + 1 }} URL" value="{{ $row['url'] ?? '' }}" @disabled(! $canManage)>
                            @error("footer_legal_links.$i.url")<p class="mt-1 text-xs font-bold text-red-600">{{ $message }}</p>@enderror
                        </div>
                    </div>
                @endforeach
            </div>
        </section>

        <div class="flex flex-wrap items-center justify-end gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-card">
            <a href="{{ route('home') }}" target="_blank" rel="noopener noreferrer" class="btn btn-white">Preview Storefront</a>
            @if($canManage)
                <button type="submit" class="btn btn-red">Save Top Bar Settings</button>
            @endif
        </div>
    </form>
</x-layouts.admin>
