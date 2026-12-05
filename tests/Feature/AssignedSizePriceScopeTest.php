<?php

namespace Tests\Feature;

use App\Http\Requests\Admin\ProductFormRequest;
use App\Models\Gender;
use App\Models\SizeOptionGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class AssignedSizePriceScopeTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (! app()->environment('testing') || config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:' || filled(config('database.connections.sqlite.url'))) {
            throw new \RuntimeException('Refusing to refresh a non-memory test database.');
        }
    }

    private function scope(string $name): string
    {
        $gender = Gender::query()->updateOrCreate(['slug'=>strtolower($name)], ['name'=>$name,'is_active'=>true]);
        return 'gender:'.$gender->id;
    }

    private function validateScopes(array $groups, string $main, array $additional = []): array
    {
        $request = ProductFormRequest::create('/admin/products', 'POST', ['size_groups'=>$groups,'main_price_scope_key'=>$main,'size_price_tables'=>$additional]);
        $validator = Validator::make([], []);
        (new \ReflectionMethod(ProductFormRequest::class, 'validateSizePriceTables'))->invoke($request, $validator);
        return [$validator->errors()->toArray(), $request->sizePriceMasters()];
    }

    private function priceTable(string $key): array
    {
        return ['key'=>$key,'headers'=>['Product price'],'highlight_column'=>1,'rows'=>[['minimum_quantity'=>1,'maximum_quantity'=>null,'cells'=>['5.00']]]];
    }

    public function test_only_categories_of_assigned_legacy_charts_are_accepted(): void
    {
        $unisex = $this->scope('Unisex');
        $youth = $this->scope('Youth');
        $women = $this->scope('Women');
        $groups = [
            ['name'=>'Unisex Size Chart','code'=>'unisex-size-chart','sizes_text'=>'XS, S, M, L','is_active'=>true],
            ['name'=>'Youth Size Chart','code'=>'youth-size-chart','sizes_text'=>'2T, YS, YM','is_active'=>true],
        ];
        [$errors,$masters] = $this->validateScopes($groups,$unisex,[$this->priceTable($youth)]);
        $this->assertSame([], $errors);
        $this->assertEqualsCanonicalizing([$unisex,$youth], array_keys($masters));
        [$errors] = $this->validateScopes($groups,$women,[$this->priceTable($youth)]);
        $this->assertArrayHasKey('main_price_scope_key',$errors);
        [$errors] = $this->validateScopes($groups,$unisex,[$this->priceTable($women)]);
        $this->assertArrayHasKey('size_price_tables.0.key',$errors);
        [$errors] = $this->validateScopes([$groups[0]],$unisex,[$this->priceTable($youth)]);
        $this->assertArrayHasKey('size_price_tables.0.key',$errors);
        [$errors] = $this->validateScopes([], '');
        $this->assertSame([], $errors);
    }

    public function test_master_chart_uses_database_identity_not_submitted_name(): void
    {
        $unisex = $this->scope('Unisex');
        $youth = $this->scope('Youth');
        $chart = SizeOptionGroup::query()->create(['name'=>'Assigned Youth Chart','slug'=>'assigned-youth-chart-test','customization_group'=>'basketball','audience'=>'youth','is_active'=>true]);
        $chart->sizes()->create(['label'=>'YS','code'=>'ys','is_active'=>true]);
        $groups = [['size_option_group_id'=>$chart->id,'name'=>'Unisex Size Chart','code'=>'unisex-size-chart','sizes_text'=>'S, M']];
        [$errors,$masters] = $this->validateScopes($groups,$youth);
        $this->assertSame([], $errors);
        $this->assertSame([$youth], array_keys($masters));
        [$errors] = $this->validateScopes($groups,$unisex);
        $this->assertArrayHasKey('main_price_scope_key',$errors);
    }
}
