<div data-footer-repeater="__LINK__" class="space-y-2">
    <div data-footer-rows class="space-y-2">
        @foreach($links as $index => $link)
            @include('admin.storefront-footer._link',['prefix'=>$linkPrefix.'['.$index.']'])
        @endforeach
    </div>
    <template>@include('admin.storefront-footer._link',['prefix'=>$linkPrefix.'[__LINK__]', 'link'=>[]])</template>
    <button type="button" class="btn btn-white" data-add-footer-row>Add link</button>
</div>
