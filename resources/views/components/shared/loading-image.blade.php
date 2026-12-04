{{-- Dynamic Alpine image: reusable loading, success and failure states. --}}
@props(['src','alt','eager'=>false])
<div {{ $attributes->class('np-image-loading') }} x-data="{ready:false,failed:false}" :class="{'is-ready':ready,'is-error':failed}" x-effect="{{ $src }}; ready=false; failed=false; $nextTick(() => {if($refs.picture?.complete && $refs.picture.getAttribute('src')) { ready=!!$refs.picture.naturalWidth; failed=!ready; }})">
    <img x-ref="picture" :src="{{ $src }}" :alt="{{ $alt }}" loading="{{ $eager ? 'eager' : 'lazy' }}" decoding="async" x-on:load="ready=true;failed=false" x-on:error="failed=true;ready=false">
</div>
