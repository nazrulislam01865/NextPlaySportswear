@php($receipt = $emailMessage->customerOrder)
<x-emails.customer-order.frame :message="$emailMessage">
    <x-emails.customer-order.summary :summary="$receipt['summary']" />
    <x-emails.customer-order.button :url="$emailMessage->actionUrl" :label="$emailMessage->actionText" />

    <x-emails.customer-order.section title="Payment confirmation">
        <x-emails.customer-order.panel padding="14px 15px">
            <x-emails.customer-order.rows :rows="$receipt['confirmation']" spacious />
        </x-emails.customer-order.panel>
    </x-emails.customer-order.section>

    @if ($receipt['products'])
        <x-emails.customer-order.section title="Your order">
            @foreach ($receipt['products'] as $product)
                @unless ($loop->first)<div style="height:10px;line-height:10px;">&nbsp;</div>@endunless
                <x-emails.customer-order.product :product="$product" />
            @endforeach
        </x-emails.customer-order.section>
    @endif

    <x-emails.customer-order.steps :steps="[
        'Artwork preparation' => 'Our team prepares the artwork based on your order and uploaded files.',
        'Artwork approval' => 'We email you when the artwork is ready. Sign in to review it and approve or request changes.',
        'Production' => 'Production starts after the final artwork and required order checks are complete.',
        'Dispatch' => 'We will notify you when your order ships.',
    ]" />
    <p style="margin:22px 0 0;color:#41536C;font-size:13px;">You do not need to make any further payment for this order unless an additional charge is agreed with you.</p>
</x-emails.customer-order.frame>
