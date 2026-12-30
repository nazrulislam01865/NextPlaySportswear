@props(['section'])
<section class="site-container nph-content nph-news" id="newsletter" aria-labelledby="home-newsletter-title">
    <div><h2 id="home-newsletter-title">{{ $section['title'] }}</h2>
        @if(filled($section['description']))<p>{{ $section['description'] }}</p>@endif
    </div>
    <form class="nps-form" method="POST" action="{{ route('newsletter.store') }}" data-home-newsletter>
        @csrf
        <input type="hidden" name="source" value="homepage-before-footer">
        <div hidden aria-hidden="true"><label for="nph-news-company">Company</label><input id="nph-news-company" name="company" value="" autocomplete="off" tabindex="-1"></div>
        <div class="nph-subscribe">
            <label class="sr-only" for="nph-news-email">Email address</label>
            <input id="nph-news-email" type="email" name="email" autocomplete="email" maxlength="190" required placeholder="{{ $section['settings']['email_placeholder'] }}" value="{{ old('email') }}" aria-describedby="nph-news-error" aria-invalid="{{ $errors->newsletter->has('email') ? 'true' : 'false' }}">
            <button class="nps-type-btn nps-type-btn--accent np-home-action nph-content-button nph-content-button--accent" type="submit">{{ $section['settings']['submit_label'] }}</button>
        </div>
        <p id="nph-news-status" class="nph-news-message" role="status">{{ session('newsletter_status') }}</p>
        <p id="nph-news-error" class="nph-news-message nph-news-error" role="alert">{{ $errors->newsletter->first() }}</p>
    </form>
</section>
