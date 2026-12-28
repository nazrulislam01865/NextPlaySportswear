<x-storefront.account.orders.page :seo="$seo" :account="$account" :navigation="$navigation" title="Change Order Request" :subtitle="'Request changes to sizes, roster, artwork, shipping, quantity, or deadlines for '.$order->order_number.' before production lock.'" eyebrow="Order changes">
    <x-slot:actions><a class="acct-button" href="{{ route('account.orders.show',$order) }}">Order Details</a></x-slot:actions>
    <form method="POST" action="{{ route('account.orders.change.store',$order) }}" class="nps-form acct-panel np-order-change">@csrf
        <div class="np-order-change-notice"><b>Changes are reviewed before they affect production.</b> Price, delivery timing, and artwork approval may need to be recalculated.</div>
        <div class="np-order-change-grid">
            <label class="np-order-change-field" for="order-change-category">
                <span>Change category</span>
                <select id="order-change-category" name="reason_code" required @if($errors->has('reason_code'))aria-invalid="true"@endif>
                    @foreach(['sizes'=>'Sizes','roster'=>'Names or numbers','artwork'=>'Artwork or colors','shipping_address'=>'Shipping address','delivery_deadline'=>'Delivery deadline','quantity'=>'Quantity','other'=>'Other'] as $key=>$label)
                        <option value="{{ $key }}" @selected(old('reason_code','sizes') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('reason_code')<span role="alert">{{ $message }}</span>@enderror
            </label>
            <fieldset class="np-order-change-field">
                <legend>Affected products</legend>
                <div class="np-order-change-products">
                    @foreach($order->items as $item)
                        <label class="np-order-change-choice"><input type="checkbox" name="item_ids[]" value="{{ $item->id }}" @checked(in_array((string)$item->id, array_map('strval',(array)old('item_ids', [])), true))><span>{{ $item->product_name }}</span></label>
                    @endforeach
                </div>
                @error('item_ids')<span role="alert">{{ $message }}</span>@enderror
            </fieldset>
        </div>
        <label class="np-order-change-field" for="order-change-description">
            <span>Describe exactly what must change</span>
            <textarea id="order-change-description" name="requested_changes" required maxlength="3000" rows="5" placeholder="List current value, requested value, sizes, names, numbers, colors, address details, and deadline information." @if($errors->has('requested_changes'))aria-invalid="true"@endif>{{ old('requested_changes') }}</textarea>
            @error('requested_changes')<span role="alert">{{ $message }}</span>@enderror
        </label>
        <div><button class="acct-button acct-button--navy" type="submit">Submit Change Request</button></div>
    </form>
</x-storefront.account.orders.page>
