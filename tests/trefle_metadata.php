<?php
declare(strict_types=1);
require dirname(__DIR__).'/core/TrefleMetadata.php';
function check(bool $ok,string $why): void {if (!$ok) throw new RuntimeException($why);}
use mara\core\TrefleMetadata;
$growth=['light'=>8,'atmospheric_humidity'=>5,'soil_nutriments'=>8,'soil_salinity'=>0,'ph_minimum'=>7,'ph_maximum'=>7.5,'minimum_root_depth'=>['cm'=>30],'minimum_temperature'=>['deg_c'=>15,'deg_f'=>59],'row_spacing'=>['cm'=>null],'sowing'=>null];
$distribution=['native'=>['Peru'],'introduced'=>['Alabama','Austria','Hungary']];
$base=['mode'=>'detail','kind'=>'species','slug'=>'solanum-lycopersicum','requested_fields'=>['growth','distribution'],
    'data'=>['growth'=>$growth,'distribution'=>$distribution],'complete'=>true,'truncated'=>false,'missing_fields'=>[],
    'field_status'=>['growth'=>['found'=>true,'complete'=>true,'source_path'=>'growth'],'distribution'=>['found'=>true,'complete'=>true,'source_path'=>'distribution']]];
$r=TrefleMetadata::annotate($base);
check($r['data']===$base['data'],'Original values never changed by interpretation');
check($r['field_meanings']['growth.light']['scale']===[1,9] && !isset($r['field_meanings']['growth.light']['documented_endpoint_label']),'Intermediate light class is not assigned an invented label');
check($r['field_meanings']['growth.soil_salinity']['raw_value']===0 && $r['field_meanings']['growth.soil_salinity']['documented_endpoint_label']==='absent from saline soils','Zero salinity is real data with documented endpoint meaning');
check(str_contains($r['field_meanings']['growth.atmospheric_humidity']['meaning'],'not relative humidity percent'),'Humidity index is not converted to percentage');
check($r['field_meanings']['growth.minimum_temperature.deg_c']['unit']==='°C','Temperature leaf units are explicit');
check(str_contains($r['field_meanings']['growth.minimum_root_depth']['meaning'],'not automatically a minimum pot/soil depth'),'Root-depth source caveat retained');
check($r['data_quality']['requested_value_fully_returned'] && !$r['data_quality']['whole_document_returned'] && $r['data_quality']['null_value_count_in_returned_content']===2,'Complete returned fields can contain unknown source values');
check(in_array('growth.row_spacing.cm',$r['data_quality']['null_paths'],true),'Nested nulls reported');
$list=$r['list_status']['distribution.introduced'];check($list['source_entries']===3 && $list['returned_entries']===3 && $list['complete_list'] && $list['source_asterisk_entries']===0,'Full list count, completeness and absence of source stars');
check($list['page_request']['field']==='distribution.introduced' && $list['page_request']['limit']===20,'Ready-made list page request');
$page=['mode'=>'detail','kind'=>'plants','slug'=>'tomato','field'=>'distribution.introduced','source_path'=>'main_species.distribution.introduced','offset'=>2,'total_entries'=>4,'data'=>['Hungary*'],'complete'=>false,'truncated'=>true];
$r=TrefleMetadata::annotate($page);$list=$r['list_status']['main_species.distribution.introduced'];
check($list['source_entries']===4 && $list['returned_entries']===1 && !$list['complete_list'] && $list['next_request']['offset']===3,'Partial page counts and source-prefixed continuation');
check($list['source_asterisk_entries']===1 && $r['data']===['Hungary*'],'Literal source markers preserved without invented semantics');
$invalid=$base;$invalid['data']['growth']['light']=99;$r=TrefleMetadata::annotate($invalid);
check(!$r['field_meanings']['growth.light']['valid_scale_value'] && $r['data']['growth']['light']===99,'Out-of-range index kept raw and not interpreted');
$overview=['mode'=>'detail','kind'=>'plants','slug'=>'tomato','field'=>'','source_path'=>'','data'=>null,'complete'=>false,'overview'=>['growth'=>$growth],'overview_source_paths'=>['growth'=>'main_species.growth']];
$r=TrefleMetadata::annotate($overview);check(isset($r['field_meanings']['main_species.growth.light']) && !$r['data_quality']['whole_document_returned'],'Only actual overview values receive meanings');
$missing=$base;$missing['data']['distribution']=null;$missing['field_status']['distribution']=['found'=>false,'complete'=>false,'source_path'=>null];$missing['missing_fields']=['distribution'];$r=TrefleMetadata::annotate($missing);
check(!isset($r['list_status']['distribution.introduced']) && $r['data_quality']['missing_requested_fields']===['distribution'],'Missing fields are not described as inspected content');
$many=['mode'=>'detail','kind'=>'species','slug'=>'x','field'=>'','source_path'=>'','complete'=>true,'data'=>['values'=>array_fill(0,6000,null)]];
$r=TrefleMetadata::annotate($many);check($r['data_quality']['metadata_scan_limited'] && $r['data_quality']['null_count_is_lower_bound'] && count($r['data_quality']['null_paths'])<=40,'Metadata scanning and path lists bounded');
check(!isset(TrefleMetadata::annotate(['mode'=>'search','records'=>[]])['field_meanings']),'Search metadata never masquerades as botanical detail');
echo "PASS: documented scales/units, exact raw values, nulls versus zero, payload completeness, list counts/paging, source markers and bounded metadata\n";
