<x-layouts.storefront :seo="$seo">
    <x-storefront.account.shell title="Profile & Security" subtitle="" :account="$account" :navigation="$navigation">
        <div class="np-settings">
            <section class="np-settings__panel" aria-labelledby="personal-details">
                <h2 id="personal-details" class="np-settings__heading">Personal Details</h2>
                <form data-nps-inline method="POST" action="{{ route('account.profile.update') }}"
                    class="nps-form np-settings__form" data-original-email="{{ auth()->user()->email }}"
                    x-data="{ emailChanged: false }" x-init="emailChanged = $el.elements.email.value.trim().toLowerCase() !== $el.dataset.originalEmail.trim().toLowerCase()"
                    @input="if ($event.target.name === 'email') emailChanged = $event.target.value.trim().toLowerCase() !== $el.dataset.originalEmail.trim().toLowerCase()" novalidate>
                    @csrf
                    @method('PATCH')
                    <div class="np-settings__fields">
                        <x-storefront.account.form-field name="name" label="Full name" :value="auth()->user()->name" autocomplete="name" required />
                        <x-storefront.account.form-field name="email" type="email" label="Email address" :value="auth()->user()->email" autocomplete="email" required />
                        <div class="np-settings__wide" x-show="emailChanged || {{ $errors->getBag('profileEmailChange')->any() ? 'true' : 'false' }}">
                            <x-storefront.auth.password-input variant="account" name="current_password" field-id="profile_email_current_password" error-bag="profileEmailChange" label="Current password for email changes" autocomplete="current-password" help="Changing your email requires your current password and may require email verification." />
                        </div>
                        <div><label for="profile-phone">Phone number <span class="nps-optional">(optional)</span></label><x-storefront.checkout.phone-control name="phone" id="profile-phone" :value="old('phone', auth()->user()->phone)" :required="false" :stored-phone="auth()->user()->phone" /></div>
                        <x-storefront.account.form-field name="company_name" label="Company / Organisation" :value="auth()->user()->company_name" autocomplete="organization" />
                        <div>
                            <label for="preferred_sport">Preferred sport</label>
                            <select id="preferred_sport" name="preferred_sport">
                                <option value="">Select sport</option>
                                @foreach ($options['sports'] as $value => $label)
                                    <option value="{{ $value }}" @selected(old('preferred_sport', auth()->user()->preferred_sport) === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('preferred_sport')<p class="nps-error" role="alert">{{ $message }}</p>@enderror
                        </div>
                    </div>
                    <input type="hidden" name="marketing_consent" value="0">
                    <label class="np-settings__check">
                        <input type="checkbox" name="marketing_consent" value="1" @checked(old('marketing_consent', auth()->user()->marketing_consent))>
                        <span>Send me NextPlay offers and product updates</span>
                    </label>
                    @error('marketing_consent')<p class="nps-error" role="alert">{{ $message }}</p>@enderror
                    <div class="np-settings__end"><button type="submit" class="acct-button acct-button--navy">Save Profile</button></div>
                </form>
            </section>

            <details class="np-settings__panel np-settings__disclosure" @if($errors->hasAny(['current_password','password','password_confirmation'])) open @endif>
                <summary>
                    <span><strong class="np-settings__heading">Password &amp; Security</strong><span class="np-settings__sub">Change your password or email verification settings.</span></span>
                    <span class="acct-button acct-button--small">Change Password</span>
                </summary>
                <form data-nps-inline method="POST" action="{{ route('account.password.update') }}" class="nps-form np-settings__form np-settings__expand" novalidate>
                    @csrf
                    @method('PATCH')
                    <x-storefront.auth.password-input variant="account" name="current_password" label="Current password" autocomplete="current-password" required />
                    <div class="np-settings__fields">
                        <x-storefront.auth.password-input variant="account" name="password" label="New password" autocomplete="new-password" help="Use at least 8 characters. Stronger rules can be enabled before production." required />
                        <x-storefront.auth.password-input variant="account" name="password_confirmation" label="Confirm new password" autocomplete="new-password" required />
                    </div>
                    <p class="np-settings__sub">If you signed up with Google and have not set a password, sign out and choose “Forgot password” on the sign-in page first.</p>
                    <div class="np-settings__end"><button type="submit" class="acct-button acct-button--navy">Update Password</button></div>
                </form>
            </details>
        </div>
    </x-storefront.account.shell>
</x-layouts.storefront>
