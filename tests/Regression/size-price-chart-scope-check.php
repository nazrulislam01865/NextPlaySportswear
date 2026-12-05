<?php
require_once dirname(__DIR__, 2).'/app/Support/SizePriceTable.php';
require_once dirname(__DIR__, 2).'/app/Support/SizePriceMaster.php';
use App\Support\SizePriceMaster;
$options = [
    ['key'=>'gender:1','match_token'=>'unisex','scope_type'=>'gender'],
    ['key'=>'gender:2','match_token'=>'youth','scope_type'=>'gender'],
    ['key'=>'gender:3','match_token'=>'men','scope_type'=>'gender'],
    ['key'=>'gender:4','match_token'=>'women','scope_type'=>'gender'],
    ['key'=>'catalog-size:5','match_token'=>'s','scope_type'=>'size'],
    ['key'=>'catalog-size:6','match_token'=>'toddler','scope_type'=>'size'],
];
$expect = function ($expected, $actual) { if ($expected !== $actual) throw new RuntimeException(json_encode([$expected,$actual])); };
$unisex = ['id'=>'unisex-size-chart','label'=>'Unisex Size Chart','sizes'=>[['code'=>'s','label'=>'S']]];
$youth = ['id'=>'youth-size-chart','label'=>'Youth Size Chart','sizes'=>[['code'=>'ys','label'=>'YS']]];
$expect(['gender:1'], SizePriceMaster::chartKeys($options, $unisex));
$expect(['gender:2'], SizePriceMaster::chartKeys($options, $youth));
$expect(['gender:1','gender:2'], array_merge(SizePriceMaster::chartKeys($options,$unisex),SizePriceMaster::chartKeys($options,$youth)));
$expect(['gender:1'], SizePriceMaster::chartKeys($options, $unisex + ['audience'=>'male']));
$expect(['gender:3'], SizePriceMaster::chartKeys($options, ['id'=>'adult-jersey','label'=>'Adult jersey','audience'=>'male','sizes'=>[['code'=>'s']]]));
$expect(['catalog-size:6'], SizePriceMaster::chartKeys($options, ['id'=>'toddler-size-chart','label'=>'Toddler Size Chart','sizes'=>[['code'=>'2t']]]));
$expect([], SizePriceMaster::chartKeys($options, ['id'=>'not-unisex-size-chart','label'=>'Not Unisex Size Chart','sizes'=>[['code'=>'s']]]));
$expect([], SizePriceMaster::chartKeys($options, ['id'=>'youth','label'=>'Youth','sizes'=>[]]));
echo "Assigned chart scopes: legacy Youth/Unisex, master audience, toddler, exact matching, no individual/unrelated sizes, and empty chart passed.\n";
