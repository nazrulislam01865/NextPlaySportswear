<x-layouts.admin title="Header & Top Bar Settings" :storefront-url="route('home')">
    <div class="np-storefront-editor space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-slate-600">Edit one part of the header at a time. Saving a section leaves the others unchanged.</p>
            <a href="{{ route('home') }}" target="_blank" rel="noopener" class="btn btn-white">Preview Storefront</a>
        </div>
        @if(session('status'))
            <div data-admin-flash role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">{{ session('status') }}</div>
        @endif
        @if($errors->any())
            <div role="alert" class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700">
                Nothing was saved. {{ $errors->first() }}
            </div>
        @endif

        <nav aria-label="Header sections" class="flex flex-wrap gap-3">
            @foreach($sections as $key => $section)
                <a class="btn btn-white" href="#edit-header-{{ $key }}">{{ $section['title'] }}</a>
            @endforeach
        </nav>
        @foreach($sections as $key => $section)
            <section id="edit-header-{{ $key }}" aria-labelledby="header-section-{{ $key }}" class="rounded-2xl border border-slate-200 bg-white">
                <div class="border-b border-slate-200 p-5">
                    <h2 id="header-section-{{ $key }}" class="text-lg font-bold text-brand-ink">{{ $section['title'] }}</h2>
                    <p class="mt-1 text-sm text-slate-600">{{ $section['hint'] }}</p>
                </div>
                <form method="POST" action="{{ route('admin.header-topbar-settings.update') }}" class="space-y-5 p-5">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="section" value="{{ $key }}">
                    @include('admin.header-topbar.section-fields', ['scope' => $key, 'section' => $section, 'settings' => $settings, 'canManage' => $canManage])
                    @if($canManage)
                        <button class="btn btn-red" type="submit">{{ $loop->first ? 'Save Top Bar Settings' : 'Save '.$section['title'] }}</button>
                    @endif
                </form>
            </section>
        @endforeach

        <section aria-label="Related storefront settings" class="space-y-2 rounded-2xl border border-slate-200 bg-white p-5">
            <h2 class="text-lg font-bold">Related settings</h2>
            <p class="text-sm text-slate-600">These controls have their own editors; the header uses the same saved values.</p>
            <div class="flex flex-wrap gap-3">
                @foreach([
                    ['storefront_branding.view', 'admin.storefront-branding.edit', 'Header logo and store branding'],
                    ['menus.view', 'admin.menus.index', 'Navigation menus and Shipping link'],
                    ['storefront_currencies.view', 'admin.storefront-currencies.index', 'Shopping regions and currencies'],
                    ['homepage_sections.view', 'admin.homepage.sections.index', 'Shop by Sport selections'],
                    ['header_topbar.view', 'admin.footer-settings.edit', 'Footer Settings'],
                ] as [$permission, $route, $label])
                    @if(auth('admin')->user()?->canAdmin($permission))
                        <a class="btn btn-white" href="{{ route($route) }}">{{ $label }}</a>
                    @endif
                @endforeach
            </div>
        </section>
    </div>
</x-layouts.admin>
