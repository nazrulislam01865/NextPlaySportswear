<?php
declare(strict_types=1);
use App\Models\Product;
use App\Services\Catalog\ProductMarketPricing as Prices;
use App\Services\Storefront\ProductCatalogCacheService as CacheVersions;
use Illuminate\Support\Facades\DB;

if (getenv('NPS_TEST_MYSQL_DATABASE')!=='nps_cache_qa'||getenv('NEXTPLAY_TEST_REDIS')!=='1'||getenv('DB_HOST')!=='127.0.0.1'||getenv('DB_DATABASE')!=='nps_cache_qa'||getenv('APP_ENV')!=='testing') throw new RuntimeException('Dedicated SQL/Redis QA fixtures required');
require getcwd().'/vendor/autoload.php'; $app=require getcwd().'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(static function (Throwable $e): void { fwrite(STDERR,get_class($e).': '.strtok($e->getMessage(),"\n").PHP_EOL); exit(9); });
if(DB::connection()->getDatabaseName()!=='nps_cache_qa'||DB::connection()->getDriverName()!=='mysql'||config('cache.default')!=='redis') throw new RuntimeException('Wrong drivers');
DB::statement('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
if(($argv[1]??'')==='worker'){
 $notified=false;
 DB::listen(function($event)use(&$notified){
  if(!$notified && preg_match('/select .* from `products`/i',$event->sql) && !str_contains(strtolower($event->sql),'for update')){
   echo "candidate-read\n";flush();$notified=true;
  }
 });
 $status=Illuminate\Support\Facades\Artisan::call('products:split-fabric-pricing',['--product-id'=>[(int)$argv[2]],'--apply'=>true]);
 if(!$notified || $status!==0)throw new RuntimeException('Importer failed '.Illuminate\Support\Facades\Artisan::output());
 echo "applied\n";exit;
}
function book(float $price):array{return ['general'=>['headers'=>['Quantity','Product price'],'rows'=>[['1+',number_format($price,2,'.','')]],'ranges'=>[['minimum_quantity'=>1,'maximum_quantity'=>null]],'highlight_column'=>1],'adjustments'=>[]];}
$id=bin2hex(random_bytes(6));
$p=Product::query()->create(['name'=>'Import concurrency fixture','slug'=>'import-qa-'.$id,'sku'=>'IMPORT-QA-'.$id,'status'=>'active','is_active'=>true,'is_featured'=>true,'currency'=>'GBP','minimum_quantity'=>1,'base_price'=>22.90,'price_table_headers'=>['Quantity','Fabric','Product price'],'price_table_rows'=>[['1+','Mesh','22.90'],['1+','Interlock','26.40']],'price_table_highlight_column'=>2]);
Prices::sync($p,['GBP','USD'],'GBP',['USD'=>book(13.20)]);$version=app(CacheVersions::class)->productVersion();$proc=null;
try {
 DB::beginTransaction();
 $p->update(['base_price'=>31.42,'price_table_rows'=>[['1+','Mesh','31.42'],['1+','Interlock','36.14']]]);
 Prices::sync($p,['GBP','USD'],'GBP',['USD'=>book(25.83)]);
 $proc=proc_open([PHP_BINARY,__FILE__,'worker',(string)$p->getKey()],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,getcwd()); fclose($pipes[0]);stream_set_timeout($pipes[1],25);
 if(trim((string)fgets($pipes[1]))!=='candidate-read')throw new RuntimeException('Worker did not first read ordinary candidate list');
 $rd=[$pipes[1]];$wr=$ex=null;
 if(stream_select($rd,$wr,$ex,0,150000)!==0)throw new RuntimeException('Importer completed before product lock released');
 DB::commit();
 $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$rc=proc_close($proc);$proc=null;
 if($rc!==0 || trim($out)!=='applied')throw new RuntimeException('Importer failure '.substr($err.$out,0,600));
 $tables=$p->fabricPriceTables()->with('tiers')->get()->mapWithKeys(fn($t)=>[$t->fabric_label=>$t->tiers->first()?->unit_price])->all();
 $usd=$p->marketPrices()->where('currency','USD')->firstOrFail();
 $actual=['native_fabric_tiers'=>$tables,'usd_authored_general'=>$usd->data['general']['rows'][0][1],'usd_ready'=>(bool)$usd->ready,'versions_advanced'=>app(CacheVersions::class)->productVersion()-$version];
 $expect=['native_fabric_tiers'=>['Mesh'=>'31.42','Interlock'=>'36.14'],'usd_authored_general'=>'25.83','usd_ready'=>false,'versions_advanced'=>2];
 echo json_encode(['concurrent_real_import'=>$actual,'expected'=>$expect,'pass'=>$actual===$expect]),"\n";
 if($actual!==$expect)exit(2);
}finally{while(DB::transactionLevel()>0) DB::rollBack(); if(is_resource($proc)){proc_terminate($proc);proc_close($proc);}}
