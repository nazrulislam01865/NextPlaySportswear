<?php

namespace Tests\Feature\Storefront;

use App\Http\Middleware\EnforceCustomerSessionVersion;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class AccountPasswordVisibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_profile_password_field_has_its_own_masked_accessible_toggle(): void
    {
        $customer = $this->customer();
        $html = $this->actingAsCustomer($customer)->get(route('account.profile.edit'))->assertOk()->getContent();
        $xpath = $this->xpath($html);

        foreach ([
            'current_password' => 'current-password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ] as $name => $autocomplete) {
            $inputs = $xpath->query('//form[@action="'.route('account.password.update').'"]//input[@name="'.$name.'"]');
            $this->assertSame(1, $inputs->length, $name);
            $input = $inputs->item(0);
            $this->assertSame('password', $input->getAttribute('type'), $name.' is masked by default');
            $this->assertSame('', $input->getAttribute('value'), $name.' is never prefilled');
            $this->assertSame($name, $input->getAttribute('id'));
            $this->assertSame($autocomplete, $input->getAttribute('autocomplete'));
            $this->assertTrue($input->hasAttribute('required'));
            $this->assertSame(1, $xpath->query('//label[@for="'.$name.'"]')->length);

            $buttons = $xpath->query('//button[@aria-controls="'.$name.'"]');
            $this->assertSame(1, $buttons->length, $name.' has exactly one toggle');
            $button = $buttons->item(0);
            $this->assertSame('button', $button->getAttribute('type'), 'Toggle never submits the form');
            $this->assertSame('Show password', $button->getAttribute('aria-label'));
            $this->assertSame('false', $button->getAttribute('aria-pressed'));
            $this->assertSame("visible ? 'Hide password' : 'Show password'", $button->getAttribute(':aria-label'));
            // Each toggle lives in its own Alpine scope, so revealing one never reveals another.
            $scope = $xpath->query('ancestor::*[@x-data][1]', $button)->item(0);
            $this->assertSame(1, $xpath->query('.//input[@type="password"]', $scope)->length);
        }
        $this->assertStringContainsString('Use at least 8 characters. Stronger rules can be enabled before production.', $html);
    }

    public function test_wrong_current_password_is_rejected_without_repopulating_passwords(): void
    {
        $customer = $this->customer();
        $payload = [
            'current_password' => 'not-the-password',
            'password' => 'N3w-Secure-Pass!',
            'password_confirmation' => 'N3w-Secure-Pass!',
        ];
        $this->actingAsCustomer($customer)->from(route('account.profile.edit'))
            ->patch(route('account.password.update'), $payload)
            ->assertRedirect(route('account.profile.edit'))->assertSessionHasErrors('current_password');
        $this->assertTrue(Hash::check('password', $customer->fresh()->password));

        $html = $this->actingAsCustomer($customer)->from(route('account.profile.edit'))->followingRedirects()
            ->patch(route('account.password.update'), $payload)->assertOk()->getContent();
        $this->assertStringContainsString('id="current_password-server-error"', $html);
        $this->assertStringNotContainsString('not-the-password', $html);
        $this->assertStringNotContainsString('N3w-Secure-Pass!', $html);
        $input = $this->xpath($html)->query('//input[@id="current_password"]')->item(0);
        $this->assertSame('password', $input->getAttribute('type'));
        $this->assertSame('', $input->getAttribute('value'));
        $this->assertSame('true', $input->getAttribute('aria-invalid'));
    }

    public function test_valid_password_change_still_uses_existing_flow(): void
    {
        $customer = $this->customer();
        $customer->setRememberToken('synthetic-old-remember-token');
        $customer->save();
        $oldRememberToken = $customer->getRememberToken();
        $oldSessionVersion = (int) $customer->auth_session_version;
        $resetBroker = Password::broker('users');
        $resetToken = $resetBroker->createToken($customer);

        $this->actingAsCustomer($customer)->from(route('account.profile.edit'))
            ->patch(route('account.password.update'), [
                'current_password' => 'password',
                'password' => 'N3w-Secure-Pass!',
                'password_confirmation' => 'N3w-Secure-Pass!',
            ])->assertRedirect(route('account.profile.edit'))->assertSessionHas('password_status');

        $customer->refresh();
        $this->assertTrue(Hash::check('N3w-Secure-Pass!', $customer->password));
        $this->assertNotSame($oldRememberToken, $customer->getRememberToken());
        $this->assertSame($oldSessionVersion + 1, (int) $customer->auth_session_version);
        $this->assertFalse($resetBroker->tokenExists($customer, $resetToken));

        $this->get(route('account.profile.edit'))->assertOk();
        $this->assertAuthenticatedAs($customer, 'web');

        $this->withSession([EnforceCustomerSessionVersion::SESSION_KEY => $oldSessionVersion])
            ->get(route('account.profile.edit'))->assertRedirect(route('login'));
        $this->assertGuest('web');
    }

    private function xpath(string $html): DOMXPath
    {
        $doc = new DOMDocument();
        $doc->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);

        return new DOMXPath($doc);
    }

    private function actingAsCustomer(User $customer): static
    {
        $this->withSession([EnforceCustomerSessionVersion::SESSION_KEY => (int) $customer->auth_session_version]);

        return $this->actingAs($customer, 'web');
    }

    private function customer(): User
    {
        return User::factory()->create(['role' => 'customer', 'is_active' => true]);
    }
}
