<?php
declare(strict_types=1);
// Local-only acceptance tool. Runs from a freshly migrated synthetic QA application.
use App\Models\Product;
use App\Services\Catalog\ProductMarketPricing as Prices;
use App\Services\Storefront\ProductCatalogCacheService as Versions;
use App\Services\Storefront\ProductCatalogService as Catalog;
use App\Support\MarketContext;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;

if (getenv('NPS_TEST_MYSQL_DATABASE')!=='nps_cache_qa' || getenv('NEXTPLAY_TEST_REDIS')!=='1' || getenv('DB_HOST')!=='127.0.0.1' ||
    getenv('DB_DATABASE')!==getenv('NPS_TEST_MYSQL_DATABASE') || getenv('REDIS_HOST')!=='127.0.0.1' || getenv('APP_ENV')!=='testing') {
    throw new RuntimeException('Expected disposable private MySQL and Redis fixture only');
}
require getcwd().'/vendor/autoload.php';
$app=require getcwd().'/bootstrap/app.php'; $app->make(Kernel::class)->bootstrap();
set_exception_handler(static function (Throwable $e): void { fwrite(STDERR,get_class($e).': '.strtok($e->getMessage(),"\n").PHP_EOL); exit(9); });
if(DB::connection()->getDatabaseName()!=='nps_cache_qa' || DB::connection()->getDriverName()!=='mysql' || config('cache.default')!=='redis') throw new RuntimeException('Wrong drivers');
function view(int $pid, string $currency): array {
    return MarketContext::runWith($currency, static function() use ($pid) {
        $catalog=app(Catalog::class); $out=[];
        foreach ([$catalog->all(),$catalog->featured(null),$catalog->latest(4),$catalog->bestSelling(4)] as $rows) {
            $p=collect($rows)->firstWhere('id',$pid);
            if (!$p) throw new RuntimeException('missing card');
            $out[]=number_format((float)$p['display_unit_price'],2,'.','');
        }
        return $out;
    });
}
function version():int { return app(Versions::class)->productVersion(); }
function snapshot(int $id): array {
    return ['version'=>version(), 'GBP'=>view($id,'GBP'),'USD'=>view($id,'USD')];
}
if (($argv[1]??'')==='reader') { echo json_encode(snapshot((int)$argv[2]), JSON_THROW_ON_ERROR); return; }
$testCount=0;
function expect($expected,$actual,string $label): void {
    global $testCount;
    if ($actual!==$expected) throw new RuntimeException("$label expected ".json_encode($expected).' got '.json_encode($actual));
    ++$testCount;
}
function external(int $id):array {
    $process=proc_open([PHP_BINARY,__FILE__,'reader',(string)$id], [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes, getcwd());
    fclose($pipes[0]); $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]); $rc=proc_close($process);
    if ($rc!==0) throw new RuntimeException("external reader rc=$rc: $err"); return json_decode($out,true,512, JSON_THROW_ON_ERROR);
}
function book(string $price):array {
 return ['general'=>['headers'=>['Quantity','Product price'],'rows'=>[['1+',$price]],'ranges'=>[['minimum_quantity'=>1,'maximum_quantity'=>null]],'highlight_column'=>1],'adjustments'=>[]];
}
$uid=bin2hex(random_bytes(5)); $fixture=Product::query()->create(['name'=>'Native acceptance jersey','slug'=>'native-acceptance-'.$uid,'sku'=>'NATIVE-QA-'.$uid,'status'=>'active','is_active'=>true,'is_featured'=>true,'currency'=>'GBP','minimum_quantity'=>1,'base_price'=>22.90,'price_table_headers'=>['Quantity','Product price'],'price_table_rows'=>[['1+','22.90']],'price_table_highlight_column'=>1]);
$id=$fixture->getKey();
function rewrite(Product $p,string $usd):void { Prices::sync($p,['GBP','USD'],'GBP',['USD'=>book($usd)]); }
rewrite($fixture,'13.20'); $before=version(); $pound=array_fill(0,4,'22.90');$dollar=array_fill(0,4,'13.20');$original=['version'=>$before,'GBP'=>$pound,'USD'=>$dollar];
expect($original, external($id), 'warm independent catalogue');
DB::beginTransaction();
try {
 rewrite($fixture,'88.88');
 expect($before, version(),'uncommitted revision');
 expect(array_fill(0,4,'88.88'), view($id,'USD'),'read own edit without poisoning shared Redis');
 expect($original, external($id),'separate connection cannot see staged write or poisoned cache');
} finally {DB::rollBack();}
expect($original,external($id),'rolled back shared view');
expect('13.20', $fixture->marketPrices()->where('currency','USD')->firstOrFail()->base_price,'stored rollback');
DB::transaction(function()use($fixture,$id,$before,$original){
 DB::beginTransaction();try{rewrite($fixture,'77.77');}finally{DB::rollBack();}
 rewrite($fixture,'16.10'); rewrite($fixture,'17.41');
 expect($before,version(),'coalesced changes remain hidden');
 expect($original,external($id),'simultaneous observer before commit');
});
$expected=['version'=>$before+1,'GBP'=>$pound,'USD'=>array_fill(0,4,'17.41')];
expect($expected,external($id),'shared result after native commit');
expect('22.90',$fixture->fresh()->base_price,'original currency preserved');expect('17.41',$fixture->marketPrices()->where('currency','USD')->firstOrFail()->base_price,'regional stored value');
$before=version();
DB::transaction(function()use($fixture){
 DB::beginTransaction();try{rewrite($fixture,'88.88');}finally{DB::rollBack();}
});
expect($before,version(),'only discarded nested edit, outer commit');
expect($expected,external($id),'only discarded nested edit, external cold process');
$before=version();
DB::transaction(function()use($fixture,$before){
 $fixture->refresh()->update(['base_price'=>27.11,'price_table_rows'=>[['1+','27.11']],'track_inventory'=>true,'stock_quantity'=>17,'allow_backorder'=>false]);
 Prices::refreshManaged($fixture);
 expect($before,version(),'model + refresh until commit');
});
expect(['version'=>$before+1,'GBP'=>array_fill(0,4,'27.11'),'USD'=>array_fill(0,4,'17.41')],external($id),'native refreshManaged after same transaction stock and price edit');
echo json_encode(['assertions'=>$testCount,'engine'=>DB::selectOne('select version() as v')->v,'redis_driver'=>get_class(Cache::getStore()),'external_reader'=>true,'passed'=>true],JSON_THROW_ON_ERROR),PHP_EOL;
