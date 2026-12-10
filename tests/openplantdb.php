<?php
declare(strict_types=1);
require dirname(__DIR__).'/core/OpenPlantDb.php';
require dirname(__DIR__).'/core/tools/ToolInterface.php';
require dirname(__DIR__).'/core/tools/OpenPlantDbLookup.tool.php';
function check(bool $ok,string $why): void {if (!$ok) throw new RuntimeException($why);}
function rejects(callable $fn,string $part): void {try {$fn();}catch (Throwable $e) {check(str_contains($e->getMessage(),$part),'Expected '.$part.', got '.$e->getMessage());return;}throw new RuntimeException('Expected rejection: '.$part);}
function snapshot(string $dir,array $rows): array {
    if (!is_dir($dir)) mkdir($dir,0755,true);
    $hash=hash('sha256',json_encode($rows));$records='';$index='';$categories=[];
    foreach ($rows as $row) {
        $raw=json_encode($row,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\n";
        $entry=array_intersect_key($row,array_flip(['slug','common_name','scientific_name','category','subcategory','season','usda_zones']));
        $entry+=['offset'=>strlen($records),'length'=>strlen($raw)];
        $records.=$raw;$index.=json_encode($entry,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\n";
        $categories[$row['category']]=($categories[$row['category']] ?? 0)+1;
    }
    $m=['format_version'=>1,'snapshot_sha256'=>$hash,'source_revision'=>null,'source_url'=>'https://github.com/cwfrazier1/openplantdb/blob/main/data/plants.json','license'=>'CC0-1.0','updated_at'=>'2026-12-10T00:00:00Z','record_count'=>count($rows),'categories'=>$categories,'records_file'=>'records-'.$hash.'.jsonl','index_file'=>'index-'.$hash.'.jsonl','records_bytes'=>strlen($records),'index_bytes'=>strlen($index)];
    file_put_contents($dir.'/'.$m['records_file'],$records);file_put_contents($dir.'/'.$m['index_file'],$index);file_put_contents($dir.'/current.json',json_encode($m));
    return $m;
}
$dir=sys_get_temp_dir().'/mara-plant-test-'.bin2hex(random_bytes(6));
$template=['slug'=>'tomato','common_name'=>'Tomato','scientific_name'=>'Solanum lycopersicum','category'=>'vegetable','subcategory'=>'fruiting','season'=>'warm','usda_zones'=>['min'=>3,'max'=>11],'spacing_in'=>['min'=>24,'max'=>36],'height_in'=>['min'=>36,'max'=>null],'spread_in'=>null,'germination_soil_temp_f'=>['min'=>70,'max'=>85],'days_to_maturity'=>['min'=>60,'max'=>85],'maturity_from'=>'transplant','directions'=>'Test fixture only.','sources'=>['Fixture']];
try {
    $rows=[array_replace($template,['slug'=>'a-tomato','common_name'=>'A Tomato']),$template,
        array_replace($template,['slug'=>'carrot','common_name'=>'Carrot','scientific_name'=>'Daucus carota','subcategory'=>'root']),
        array_replace($template,['slug'=>'guabiyú','common_name'=>'Guabiyú','category'=>'fruit'])];
    $m=snapshot($dir,$rows);$db=new mara\core\OpenPlantDb($dir);
    $r=$db->lookup(['query'=>'tomato','limit'=>1]);
    check($r['records'][0]['slug']==='tomato' && $r['matched_records']===2 && $r['next_offset']===1,'Exact generic name ranks before cultivar');
    check($r['records'][0]['record']===$template,'Original source record is unchanged');
    check($r['records'][0]['metric']['spacing_cm']===['min'=>61.0,'max'=>91.4],'Inches convert to cm');
    check($r['records'][0]['metric']['germination_soil_temp_c']===['min'=>21.1,'max'=>29.4],'Fahrenheit converts to Celsius');
    check($r['records'][0]['metric']['height_cm']['max']===null && $r['records'][0]['metric']['spread_cm']===null,'Unknown values stay null');
    $next=$db->lookup(['query'=>'tomato','limit'=>1,'offset'=>$r['next_offset']]);check($next['records'][0]['slug']==='a-tomato' && !$next['truncated'],'Stable pagination does not repeat first result');
    $r=$db->lookup(['query'=>'Solanum lycopersicum','limit'=>10]);check($r['matched_records']===3,'Scientific name lookup');
    $r=$db->lookup(['slug'=>'guabiyú']);check($r['records'][0]['slug']==='guabiyú','Unicode identifiers supported without constructing paths');
    $r=$db->lookup(['query'=>'fruit','category'=>'vegetable']);check($r['matched_records']===2,'Name/category/subcategory matching');
    $r=$db->lookup(['query'=>'TOMATO'],['limit'=>1,'metric'=>false]);check($r['returned']===1 && !isset($r['records'][0]['metric']),'Saved limit and metric setting');
    check($db->lookup(['query'=>'unknown-plant-xyz'])['empty']===true,'No fake matches');
    rejects(fn()=>$db->lookup(['query'=>'tomato','slug'=>'tomato']),'either query');
    rejects(fn()=>$db->lookup([]),'either query');
    rejects(fn()=>$db->lookup(['query'=>'tomato','limit'=>11]),'result limit');
    rejects(fn()=>$db->lookup(['query'=>'tomato','category'=>'other']),'Unknown category');
    rejects(fn()=>$db->lookup(['query'=>'tomato','offset'=>-1]),'offset');
    rejects(fn()=>(new mara\core\OpenPlantDb($dir.'/missing'))->lookup(['query'=>'tomato']),'not installed');
    file_put_contents($dir.'/'.$m['records_file'],'broken');clearstatcache();
    rejects(fn()=>$db->lookup(['query'=>'tomato']),'incomplete');
    $m=snapshot($dir,$rows);$bad=$m;$bad['records_file']='../../outside';file_put_contents($dir.'/current.json',json_encode($bad));
    rejects(fn()=>$db->lookup(['query'=>'tomato']),'incomplete');
} finally {foreach (glob($dir.'/*') ?: [] as $file) unlink($file);rmdir($dir);}
$tool=new mara\core\tools\OpenPlantDbLookup();check($tool->definition()['function']['name']==='openplantdb_lookup','Tool provider definition');
if (in_array('--installed',$argv,true)) {
    $db=new mara\core\OpenPlantDb(dirname(__DIR__).'/var/cache/openplantdb');$started=microtime(true);
    $r=$db->lookup(['query'=>'tomato','limit'=>1]);
    check($r['records'][0]['slug']==='tomato','Installed dataset: generic tomato wins');
    check($r['records'][0]['record']['maturity_from']==='transplant','Installed maturity basis preserved');
    $exact=$db->lookup(['slug'=>'carrot'],['metric'=>false]);check($exact['returned']===1,'Installed direct slug lookup');
    $corn=$db->lookup(['query'=>'corn','limit'=>1]);check($corn['records'][0]['slug']==='corn','Installed generic corn wins');
    class PlantFixtureSettings {
        public static array $requested=[];
        public static function config(string $name,array $context): array {self::$requested=[$name,$context];return ['limit'=>1,'metric'=>true];}
    }
    class_alias(PlantFixtureSettings::class,'mara\\core\\ToolSettings');
    $throughTool=$tool->execute(['query'=>'tomato'],['model_id'=>23]);
    check($throughTool['returned']===1 && isset($throughTool['records'][0]['metric']) && PlantFixtureSettings::$requested[1]['model_id']===23,'Actual tool execute uses selected model settings and installed snapshot');
    echo 'INSTALLED PASS: '.$r['dataset_records'].' records; tomato, carrot, corn; elapsed '.round(microtime(true)-$started,2).' s; PHP peak '.round(memory_get_peak_usage(true)/1048576,1)." MiB\n";
}
echo "PASS: offline plant matching/ranking, pagination, exact slugs, metric units, nulls, settings and invalid snapshots\n";
