<x-layouts.admin title="Footer settings" :storefront-url="route('home')">
    <div class="np-storefront-editor space-y-6" data-footer-editor>
        <p class="text-sm text-slate-600">Edit one section at a time. Saving a section leaves the others unchanged.</p>
        @foreach(['brand'=>'Brand and social links','columns'=>'Navigation columns','bottom'=>'Copyright, payments and legal links'] as $block=>$heading)
            @php($values = old('block') === $block ? old() : $settings[$block])
            <form method="post" action="{{ route('admin.footer-settings.update') }}" class="space-y-4 rounded-2xl border border-slate-200 bg-white p-5" id="footer-{{ $block }}">
                @csrf @method('PUT')
                <input type="hidden" name="block" value="{{ $block }}">
                <h2 class="text-xl font-bold">{{ $heading }}</h2>
                <fieldset class="space-y-4" @disabled(!$canManage)>
                    @if($block === 'brand')
                        @foreach(['visible'=>'Show brand column','logo'=>'Show footer logo','social'=>'Show social profiles'] as $field=>$caption)
                            @include('admin.storefront-footer._toggle',['checked'=>$values[$field] ?? false])
                        @endforeach
                        <label class="block"><span class="admin-label">Logo name and fallback wordmark</span><input class="admin-input" name="wordmark" value="{{ $values['wordmark'] ?? config('storefront.name') }}" maxlength="120"></label>
                        <label class="block"><span class="admin-label">Brand description</span><textarea class="admin-input" name="description" maxlength="300" rows="2">{{ $values['description'] ?? '' }}</textarea></label>
                        @if(auth('admin')->user()->canAdmin('storefront_branding.view'))
                            <a href="{{ route('admin.storefront-branding.edit') }}" class="underline">Edit the footer logo and social profile URLs in Branding</a>
                        @endif
                    @elseif($block === 'columns')
                        @if($menus->isNotEmpty())
                            <nav class="flex flex-wrap gap-3 text-sm" aria-label="Manage existing footer menus">
                                @foreach($menus as $location=>$menu)
                                    <a class="underline" href="{{ route('admin.menus.edit',$menu) }}">Edit {{ \App\Services\Storefront\StorefrontFooterService::SOURCES[str_replace('-','_',$location)] }} links</a>
                                @endforeach
                            </nav>
                        @elseif(auth('admin')->user()->canAdmin('menus.view'))
                            <a href="{{ route('admin.menus.index') }}" class="underline">Manage navigation menus</a>
                        @endif
                        <div data-footer-repeater="__ITEM__">
                            <div data-footer-rows class="space-y-3">
                                @foreach($values['items'] ?? [] as $index=>$column)
                                    @include('admin.storefront-footer._column',['prefix'=>'items['.$index.']'])
                                @endforeach
                            </div>
                            <template>@include('admin.storefront-footer._column',['prefix'=>'items[__ITEM__]','column'=>[]])</template>
                            <button class="btn btn-white mt-3" type="button" data-add-footer-row>Add column</button>
                        </div>
                        <h3 class="font-bold">Support menu actions</h3>
                        <p class="text-sm text-slate-600">These links appear in the Support menu column only. Payment lookup also requires Direct Invoices to be enabled.</p>
                        @foreach(['track_quote'=>'Quote tracking','payment_link'=>'Payment lookup','artwork_guidelines'=>'Artwork guidelines'] as $key=>$name)
                            <div class="flex flex-wrap items-end gap-3">
                                @include('admin.storefront-footer._toggle',['field'=>'support['.$key.'][enabled]','checked'=>$values['support'][$key]['enabled'] ?? false,'caption'=>'Show '.$name])
                                <label class="grow"><span class="admin-label">{{ $name }} label</span><input required class="admin-input" maxlength="80" name="support[{{ $key }}][label]" value="{{ $values['support'][$key]['label'] ?? '' }}"></label>
                            </div>
                        @endforeach
                    @else
                        @include('admin.storefront-footer._toggle',['field'=>'copyright_visible','checked'=>$values['copyright_visible'] ?? false,'caption'=>'Show copyright and current year'])
                        @foreach(['owner'=>'Copyright owner','copyright'=>'Copyright text'] as $field=>$caption)
                            <label class="block"><span class="admin-label">{{ $caption }}</span><input class="admin-input" maxlength="120" name="{{ $field }}" value="{{ $values[$field] ?? '' }}"></label>
                        @endforeach
                        @include('admin.storefront-footer._toggle',['field'=>'payments','checked'=>$values['payments'] ?? false,'caption'=>'Show payment marks'])
                        @if(auth('admin')->user()->canAdmin('payment_methods.view'))
                            <a href="{{ route('admin.payment-methods.index') }}" class="underline">Manage visible payment methods and their icons</a>
                        @endif
                        <h3 class="font-bold">Stripe information</h3>
                        <p class="text-sm text-slate-600">Select business locations to illustrate. This does not enable payments or change checkout country eligibility.</p>
                        <datalist id="np-footer-countries">@foreach(\App\Support\CountryCatalog::all() as $c)<option value="{{ $c['code'] }}">{{ $c['name'] }}</option>@endforeach</datalist>
                        <div data-footer-repeater="__COUNTRY__">
                            <div data-footer-rows class="space-y-2">
                                @foreach($values['stripe_countries'] ?? [] as $code)@include('admin.storefront-footer._country')@endforeach
                            </div>
                            <template>@include('admin.storefront-footer._country',['code'=>''])</template>
                            <button class="btn btn-white mt-2" type="button" data-add-footer-row>Add country</button>
                        </div>
                        <div class="flex flex-wrap gap-3">
                            <label class="grow"><span class="admin-label">More information label</span><input class="admin-input" name="stripe_more_label" maxlength="80" value="{{ $values['stripe_more_label'] ?? '' }}"></label>
                            <label class="grow"><span class="admin-label">More information URL</span><input class="admin-input" name="stripe_more_url" maxlength="500" value="{{ $values['stripe_more_url'] ?? '' }}"></label>
                        </div>
                        <h3 class="font-bold">Legal links</h3>
                        @include('admin.storefront-footer._links',['links'=>$values['legal'] ?? [],'linkPrefix'=>'legal','isLegal'=>true])
                    @endif
                    <button class="btn btn-red" type="submit">Save {{ $heading }}</button>
                </fieldset>
            </form>
        @endforeach
    </div>
    @push('admin-page-scripts')
        <script defer src="{{ asset('js/nextplay-footer-editor.js') }}"></script>
    @endpush
</x-layouts.admin>
