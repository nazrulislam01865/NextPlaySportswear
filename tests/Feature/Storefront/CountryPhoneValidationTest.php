<?php

namespace Tests\Feature\Storefront;

use App\Http\Middleware\EnforceCustomerSessionVersion;
use App\Models\CountryCallingCode;
use App\Models\User;
use App\Rules\CountryPhone;
use App\Support\AdminRbac;
use App\Support\PhoneNumberPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

final class CountryPhoneValidationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['flowtrack.enabled' => false, 'transactional_email.enabled' => false]);
    }

    private function customer(?string $phone = null): User
    {
        $user = User::factory()->create(['role'=>'customer','is_active'=>true,'email_verified_at'=>now(),'phone'=>$phone]);
        $this->actingAs($user, 'web')->withSession([EnforceCustomerSessionVersion::SESSION_KEY => (int)$user->auth_session_version]);
        return $user;
    }

    public function test_profile_uses_selected_country_and_rejects_short_long_nondigits_inactive_missing_or_fake_country(): void
    {
        $owner = $this->customer();
        $us = CountryCallingCode::where('iso_code', 'US')->firstOrFail();
        $inactive = CountryCallingCode::create(['iso_code'=>'FR','dial_code'=>'+33','country_name'=>'France','is_active'=>false]);
        $data = ['name'=>'Test Buyer','email'=>$owner->email,'phone'=>'+880 0000000000'];
        foreach ([[$us->id,'202555012'],[$us->id,'20255501234'],[$us->id,'202555O123'],[$us->id,'202-555-0123'],
            [$inactive->id,'2025550123'],[99999,'2025550123'],['keep','2025550123'],[null,'2025550123']] as [$id,$number]) {
            $this->patch(route('account.profile.update'), $data + ['phone_country_code_id'=>$id, 'phone_national'=>$number])
                ->assertSessionHasErrors('phone');
            $this->assertNull($owner->fresh()->phone);
        }
        $this->patch(route('account.profile.update'), $data + ['phone_country_code_id'=>$us->id,'phone_national'=>'2025550123'])
            ->assertSessionHasNoErrors();
        $this->assertSame('+1 2025550123',$owner->fresh()->phone);
        $this->patch(route('account.profile.update'), $data + ['phone_country_code_id'=>$us->id,'phone_national'=>''])
            ->assertSessionHasNoErrors();
        $this->assertNull($owner->fresh()->phone);
    }

    public function test_registered_iso_uses_new_rules_immediately_at_next_customer_request(): void
    {
        AdminRbac::syncDefaults(true);
        $admin = User::factory()->create(['role'=>'super_admin','is_active'=>true]);
        $this->actingAs($admin,'admin');
        $this->post(route('admin.country-calling-codes.store'),
            ['country_name'=>'France','iso_code'=>'FR','dial_code'=>'','is_active'=>'1','region_label'=>'Region'])->assertSessionHasNoErrors();
        $fr = CountryCallingCode::where('iso_code','FR')->firstOrFail();
        $this->assertSame('+33', $fr->dial_code);
        $this->postJson(route('admin.country-calling-codes.quick-store'),['iso_code'=>'AG','country_name'=>'Antigua and Barbuda'])->assertOk()->assertJsonPath('country.dial','+1');
        $this->postJson(route('admin.country-calling-codes.quick-store'),['iso_code'=>'ZZ'])->assertUnprocessable();
        $this->post(route('admin.country-calling-codes.store'),
            ['country_name'=>'Ireland','iso_code'=>'IE','dial_code'=>'+1','is_active'=>'1','region_label'=>'Region'])->assertSessionHasErrors('dial_code');
        $this->get(route('contact'))->assertOk()->assertSee('data-country-name="France"',false);
        $owner=$this->customer();
        $this->patch(route('account.profile.update'),['name'=>'Test Buyer','email'=>$owner->email,
            'phone_country_code_id'=>$fr->id,'phone_national'=>'612345678'])->assertSessionHasNoErrors();
        $this->assertSame('+33 612345678',$owner->fresh()->phone);
    }

    public function test_variable_lengths_territory_prefixes_and_unchanged_legacy_phone(): void
    {
        $this->assertContains(9,PhoneNumberPlan::lengths('GB','+44'));
        $this->assertContains(10,PhoneNumberPlan::lengths('GB','+44'));
        $this->assertNotContains(8,PhoneNumberPlan::lengths('GB','+44'));
        $this->assertSame([7],PhoneNumberPlan::lengths('AG','+1268'));
        $this->assertSame([10],PhoneNumberPlan::lengths('AG','+1'));
        $this->assertSame([],PhoneNumberPlan::lengths('US','+44'));
        $owner=$this->customer('555-0123');
        $data=['name'=>'Updated Buyer','email'=>$owner->email,'phone_country_code_id'=>'keep'];
        $this->patch(route('account.profile.update'), $data + ['phone_national'=>'5550123'])->assertSessionHasNoErrors();
        $this->assertSame('555-0123',$owner->fresh()->phone);
        $this->patch(route('account.profile.update'), $data + ['phone_national'=>'5550124'])->assertSessionHasErrors('phone');
        $this->assertSame('555-0123',$owner->fresh()->phone);
    }

    public function test_public_quotes_and_split_shipments_use_their_own_region(): void
    {
        $us=CountryCallingCode::where('iso_code','US')->firstOrFail();
        $gb=CountryCallingCode::where('iso_code','GB')->firstOrFail();
        $v=fn($data,$rules)=>Validator::make($data,$rules);
        $q=['phone'=>['required',new CountryPhone(quote:true)]];
        foreach (['202555012','+12025550123','202.555.0123','ABC'] as $bad) {
            $this->assertTrue($v(['phone_country_code_id'=>$us->id,'phone'=>$bad],$q)->fails());
        }
        $this->assertTrue($v(['phone_country_code_id'=>$us->id,'phone'=>'2025550123'],$q)->passes());
        $data=['shipments'=>[
            ['phone_country_code_id'=>$gb->id,'phone_national'=>'123456789','phone'=>'+44 123456789'],
            ['phone_country_code_id'=>$us->id,'phone_national'=>'123456789','phone'=>'+1 123456789'],
        ]];
        $errors=$v($data,['shipments.*.phone'=>['required',new CountryPhone()]])->errors();
        $this->assertFalse($errors->has('shipments.0.phone'));
        $this->assertTrue($errors->has('shipments.1.phone'));
    }
}
