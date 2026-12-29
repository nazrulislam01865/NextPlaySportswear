<?php

namespace Tests\Feature\Security;

use App\Models\AdminPermission;
use App\Models\AdminRole;
use App\Models\User;
use App\Support\AdminRbac;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class DirectInvoiceRoutePolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_invoice_permissions_are_separate_and_default_to_admins_only(): void
    {
        Http::preventStrayRequests();
        $super = User::factory()->create(['role'=>'super_admin','is_active'=>true]);
        $admin = User::factory()->create(['role'=>'admin','is_active'=>true]);
        $orders = User::factory()->create(['role'=>'order_manager','is_active'=>true]);
        $customer = User::factory()->create(['role'=>'customer','is_active'=>true]);

        foreach (['direct_invoices.view','direct_invoices.manage'] as $permission) {
            self::assertTrue(AdminRbac::userCan($super,$permission));
            self::assertTrue(AdminRbac::userCan($admin,$permission));
            self::assertFalse(AdminRbac::userCan($orders,$permission));
            self::assertFalse(AdminRbac::userCan($customer,$permission));
        }
        $this->actingAs($orders,'admin')->get(route('admin.direct-invoices.index'))->assertForbidden();
        $this->post(route('admin.direct-invoices.store'),[])->assertForbidden();
        $this->postJson(route('admin.direct-invoices.remote-area-status'),['country'=>'GB','postal_code'=>'AB37 9AA'])->assertForbidden();
        $this->getJson(route('admin.direct-invoices.countries',['q'=>'GB']))->assertForbidden();
        $this->getJson(route('admin.direct-invoices.currencies',['q'=>'GB']))->assertForbidden();

        $role = AdminRole::query()->where('slug','order_manager')->firstOrFail();
        $view = AdminPermission::query()->where('key','direct_invoices.view')->firstOrFail();
        $manage = AdminPermission::query()->where('key','direct_invoices.manage')->firstOrFail();
        DB::table('admin_role_permissions')->where('role_id',$role->id)->where('permission_id',$view->id)->update(['allowed'=>true]);

        $this->get(route('admin.direct-invoices.index'))->assertOk();
        $this->get(route('admin.direct-invoices.create'))->assertForbidden();
        $this->get(route('admin.direct-invoices.customers',['q'=>'test']))->assertForbidden();
        $this->post(route('admin.direct-invoices.store'),[])->assertForbidden();
        $this->postJson(route('admin.direct-invoices.remote-area-status'),['country'=>'GB','postal_code'=>'AB37 9AA'])->assertForbidden();

        DB::table('admin_role_permissions')->where('role_id',$role->id)->where('permission_id',$view->id)->update(['allowed'=>false]);
        DB::table('admin_role_permissions')->where('role_id',$role->id)->where('permission_id',$manage->id)->update(['allowed'=>true]);
        $this->get(route('admin.direct-invoices.create'))->assertForbidden();
        $this->post(route('admin.direct-invoices.store'),[])->assertForbidden();
        $this->postJson(route('admin.direct-invoices.remote-area-status'),['country'=>'GB','postal_code'=>'AB37 9AA'])->assertForbidden();

        // The additive RBAC migration must not overwrite a custom decision.
        $migration = require database_path('migrations/2026_12_28_115200_register_direct_invoice_permissions.php');
        $migration->up();
        self::assertFalse(AdminRbac::userCan($orders,'direct_invoices.view'));
        self::assertTrue(AdminRbac::userCan($orders,'direct_invoices.manage'));

        // Invoice currencies are no longer a separate permission/screen; they follow the storefront Currencies master.
        self::assertFalse(AdminPermission::query()->where('key','invoice_currencies.view')->exists());
        self::assertFalse(AdminPermission::query()->where('key','invoice_currencies.manage')->exists());
        $this->actingAs($super,'admin')->assertDatabaseHas('invoice_currencies',['code'=>'GBP','is_active'=>true]);
        self::assertTrue(AdminRbac::isDisabledRoute('admin.payment-methods.update'));
    }
}
