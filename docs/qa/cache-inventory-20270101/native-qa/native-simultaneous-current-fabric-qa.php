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
 $attempt=0; $conflicts=[];
 while(++$attempt<=2){
  DB::beginTransaction();
  try {
   $before=Product::query()->findOrFail((int)$argv[2]);
   $previous=$before->marketPrices()->where('currency','USD')->firstOrFail()->base_price;
   if($attempt===1){ echo "snapshot:$previous\n"; flush(); if(trim((string)fgets(STDIN))!=='continue') throw new RuntimeException('missing QA marker');}
   $before->update(['base_price'=>29.44,'price_table_rows'=>[['1+','29.44']]]);
   Prices::refreshManaged($before); DB::commit();
   echo json_encode(['attempts'=>$attempt,'conflicts'=>$conflicts]); exit;
  }catch(Throwable $e){
   while(DB::transactionLevel()>0) DB::rollBack();
   if($attempt===1 && str_contains($e->getMessage(),'1020 Record has changed since last read')){
    // TEST caller explicitly starts a brand-new operation; not an in-service retry.
    $conflicts[]=['engine_error'=>1020,'persisted_native_after_abort'=>$before->fresh()->base_price,'version_after_abort'=>app(CacheVersions::class)->productVersion()];
    continue;
   }
   throw $e;
  }
 }
 throw new RuntimeException('bounded explicit replay exhausted');
}
function book(float $v,float $fv):array {return ['fabrics'=>[['key'=>'code:mesh','label'=>'Performance Mesh','headers'=>['Quantity','Unit price'],'highlight_column'=>1,'rows'=>[['1+',number_format($fv,2,'.','')]]]],'general'=>['headers'=>['Quantity','Product price'],'rows'=>[['1+',number_format($v,2,'.','')]],'ranges'=>[['minimum_quantity'=>1,'maximum_quantity'=>null]],'highlight_column'=>1],'adjustments'=>[]];}
$uid=bin2hex(random_bytes(5)); $p=Product::query()->create(['name'=>'Parallel price edit fixture','slug'=>'parallel-qa-'.$uid,'sku'=>'PARALLEL-QA-'.$uid,'status'=>'active','is_active'=>true,'is_featured'=>true,'currency'=>'GBP','minimum_quantity'=>1,'base_price'=>23.20,'price_table_headers'=>['Quantity','Product price'],'price_table_rows'=>[['1+','23.20']],'price_table_highlight_column'=>1]);
$p->fabricPriceTables()->create(['fabric_key'=>'code:mesh','fabric_code'=>'mesh','fabric_label'=>'Performance Mesh','is_active'=>true,'price_table_headers'=>['Quantity','Unit price'],'price_table_rows'=>[['1+','35.17']],'price_table_highlight_column'=>1]);
Prices::sync($p,['GBP','USD'],'GBP',['USD'=>book(15.30,17.52)]); $v=app(CacheVersions::class)->productVersion();
$proc=proc_open([PHP_BINARY,__FILE__,'worker',(string)$p->getKey()],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,getcwd());
try{
 stream_set_timeout($pipes[1],12); $line=trim((string)fgets($pipes[1]));
 if($line!=='snapshot:15.30')throw new RuntimeException('Worker did not establish an old snapshot: '.substr($line,0,90));
 DB::transaction(function()use($p){
   Prices::sync($p,['GBP','USD'],'GBP',['USD'=>book(19.79,24.83)]);
   $group=$p->optionGroups()->create(['name'=>'Finish','code'=>'finish-qa','section'=>'product','type'=>'select','display_mode'=>'select','is_active'=>true]);
   $group->values()->create(['label'=>'Premium print','code'=>'premium','charge_type'=>'per_unit','price_adjustment'=>2.15,'is_active'=>true]);
   $p->fabricPriceTables()->create(['fabric_key'=>'code:poly','fabric_code'=>'poly','fabric_label'=>'New independent Poly','is_active'=>true,'price_table_headers'=>['Quantity','Unit price'],'price_table_rows'=>[['1+','37.02']],'price_table_highlight_column'=>1]);
 });
 fwrite($pipes[0],"continue\n"); fclose($pipes[0]); $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);
 fclose($pipes[1]);fclose($pipes[2]);$rc=proc_close($proc);$proc=null;
 if($rc!==0)throw new RuntimeException('Worker failed: '.$err.$out);
 $usdBook=$p->marketPrices()->where('currency','USD')->firstOrFail(); $fabric=$p->fabricPriceTables()->where('fabric_key','code:mesh')->firstOrFail();$roll=json_decode($out,true,flags:JSON_THROW_ON_ERROR);
 if($roll['attempts']===2 && ($roll['conflicts'][0]['persisted_native_after_abort']!=='23.20' || $roll['conflicts'][0]['version_after_abort']!==$v+1)) throw new RuntimeException('Conflict did not roll back cleanly');
 $actual=['regional_reports_new_missing_option'=>in_array('option:finish-qa:premium',$usdBook->data['missing_adjustments']??[],true),'regional_reports_new_missing_fabric'=>collect($usdBook->data['incomplete_reasons']??[])->contains(fn($t)=>str_contains(strtolower($t),'fabric')),'USD_fabric_keys'=>array_column($usdBook->data['fabrics'],'key'),'native_new_fabric'=>$p->fabricPriceTables()->where('fabric_key','code:poly')->firstOrFail()->price_table_rows[0][1],'USD_fabric_price'=>number_format((float)$usdBook->data['fabrics'][0]['rows'][0][1],2,'.',''),'native_fabric_price'=>$fabric->price_table_rows[0][1],'USD_json_price'=>number_format((float)$usdBook->data['general']['rows'][0][1],2,'.',''),'usd_ready'=>(bool)$usdBook->ready,'GBP'=>$p->fresh()->base_price,'USD'=>$p->marketPrices()->where('currency','USD')->firstOrFail()->base_price,'versions_advanced'=>app(CacheVersions::class)->productVersion()-$v];
 $expected=['regional_reports_new_missing_option'=>true,'regional_reports_new_missing_fabric'=>true,'USD_fabric_keys'=>['code:mesh'],'native_new_fabric'=>'37.02','USD_fabric_price'=>'24.83','native_fabric_price'=>'35.17','USD_json_price'=>'19.79','usd_ready'=>false,'GBP'=>'29.44','USD'=>'19.79','versions_advanced'=>2];
 echo json_encode(['authoritative_fabric_revalidation'=>$actual,'attempts'=>$roll['attempts'],'expected'=>$expected,'pass'=>$actual===$expected]);
 if($actual!==$expected)exit(2);
}finally{if(is_resource($proc)){proc_terminate($proc);proc_close($proc);}}
