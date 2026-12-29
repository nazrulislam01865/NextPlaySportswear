<?php

namespace Tests\Feature;

use App\Models\CountryCallingCode;
use App\Models\RuralAreaSurcharge;
use App\Models\User;
use App\Services\Invoices\DirectInvoiceService;
use App\Services\Shipping\RemoteAreaSurchargeNormalizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class DirectInvoiceRemoteAreaStatusTest extends TestCase
{
    use RefreshDatabase;

    private function rule(array $data=[]): RuralAreaSurcharge
    {
        return RuralAreaSurcharge::query()->create(app(RemoteAreaSurchargeNormalizer::class)->toModelPayload($data+[
            'carrier'=>'UPS','country'=>'United States','iata_code'=>'US','postal_code_low'=>'99500','postal_code_high'=>'99999',
            'origin_surcharge'=>'No','destination_surcharge'=>'Remote Area Surcharge','extra_charge'=>20,'is_active'=>true,
        ]));
    }

    public function test_admin_postcode_endpoint_is_country_scoped_private_and_validated(): void
    {
        $this->rule();
        $this->rule(['country'=>'United Kingdom alias','iata_code'=>'GB','postal_code_low'=>'AB37','postal_code_high'=>'AB38']);
        $admin=User::factory()->create(['role'=>'super_admin','is_active'=>true]);
        $url=route('admin.direct-invoices.remote-area-status');
        $this->actingAs($admin,'admin')->postJson($url,['country'=>'US','postal_code'=>'99601'])
            ->assertOk()->assertExactJson(['remote'=>true])->assertHeader('Cache-Control','max-age=0, no-store, private');
        $this->postJson($url,['country'=>'US','postal_code'=>'10001'])->assertOk()->assertExactJson(['remote'=>false]);
        $this->postJson($url,['country'=>'GB','postal_code'=>'AB37 9AA'])->assertOk()->assertExactJson(['remote'=>true]);
        $this->postJson($url,['country'=>'US','postal_code'=>'AB37 9AA'])->assertOk()->assertExactJson(['remote'=>false]);
        $this->postJson($url,['country'=>'US','postal_code'=>'---'])->assertUnprocessable()->assertJsonValidationErrors('postal_code');
        $this->postJson($url,['country'=>'ZZ','postal_code'=>'99601'])->assertUnprocessable()->assertJsonValidationErrors('country');
    }

    public function test_draft_classification_ignores_client_flag_and_clears_stale_address_without_changing_fee(): void
    {
        $this->rule();
        $admin=User::factory()->create(['role'=>'super_admin','is_active'=>true]);
        $draftService=app(DirectInvoiceService::class);
        $input=['customer_name'=>'Synthetic Buyer','customer_email'=>'buyer@example.test','country'=>'US','currency'=>'GBP',
            'shipping_address'=>'Synthetic delivery address','postal_code'=>'99601','city'=>'Anchorage','state'=>'AK','is_remote_area'=>false,
            'issue_date'=>today()->toDateString(),'due_date'=>today()->addDays(7)->toDateString(),'deposit_percent'=>100,
            'shipping'=>'0.00','remote_fee'=>'0.00','items'=>[['source_type'=>'custom','item_type'=>'regular','name'=>'Fixture product','quantity'=>1,'unit_price'=>'10.00']]];
        $draft=$draftService->saveDraft($input,$admin);
        self::assertTrue($draft->is_remote_area);
        self::assertSame(0,$draft->remote_fee_minor);
        self::assertStringContainsString('99601',$draft->deliveryAddressText());
        $input['revision']=$draft->revision;
        $input['postal_code']='10001';$input['remote_fee']='3.50';$input['is_remote_area']=true;
        $draft=$draftService->saveDraft($input,$admin,$draft);
        self::assertFalse($draft->is_remote_area);
        self::assertSame(350,$draft->remote_fee_minor);
        $input['revision']=$draft->revision;
        unset($input['postal_code'],$input['state'],$input['city']);
        $input['shipping_address']='Changed delivery address';
        $draft=$draftService->saveDraft($input,$admin,$draft);
        self::assertNull($draft->postal_code);
        self::assertNull($draft->is_remote_area);
        self::assertSame(350,$draft->remote_fee_minor);
        $before=$draft->getRawOriginal();
        $migration=require database_path('migrations/2026_12_29_170000_add_direct_invoice_delivery_postcode.php');
        $migration->up(); $migration->up();
        self::assertSame($before,$draft->fresh()->getRawOriginal());
    }
}
