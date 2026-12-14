<?php
declare(strict_types=1);
namespace mara\core;

/** Documented field meaning and delivery metadata, separate from unchanged source values. */
final class TrefleMetadata
{
    private const DOC='https://docs.trefle.io/docs/advanced/plants-fields/';
    private const DEFINITIONS=[
        'growth.light'=>['kind'=>'ordinal','scale'=>[1,9],'low'=>'deep shade','high'=>'full sun','meaning'=>'Habitat light indicator (Ellenberg class), not hours of sun or lux.'],
        'growth.atmospheric_humidity'=>['kind'=>'ordinal','scale'=>[1,9],'low'=>'very dry','high'=>'saturated','meaning'=>'Habitat air-humidity indicator, not relative humidity percent.'],
        'growth.soil_nutriments'=>['kind'=>'ordinal','scale'=>[1,9],'low'=>'hyperoligotrophic (very low nutrients)','high'=>'hypereutrophic (very high nutrients)','meaning'=>'Habitat soil nutrient indicator; not a fertilizer quantity or feeding schedule.'],
        'growth.soil_salinity'=>['kind'=>'ordinal','scale'=>[0,9],'low'=>'absent from saline soils','high'=>'hyperhaline','meaning'=>'Habitat salinity indicator. Zero is a recorded value, not missing data or a measured salt concentration.'],
        'growth.soil_texture'=>['kind'=>'ordinal','scale'=>[0,10],'low'=>'clay','high'=>'rock','meaning'=>'Source soil-texture class, not a particle percentage.'],
        'growth.ph_minimum'=>['kind'=>'number','unit'=>'pH','meaning'=>'Lower acceptable soil pH in the upper 30 cm of soil.'],
        'growth.ph_maximum'=>['kind'=>'number','unit'=>'pH','meaning'=>'Upper acceptable soil pH in the upper 30 cm of soil.'],
        'growth.minimum_root_depth'=>['kind'=>'measurement','units'=>['cm'=>'cm'],'meaning'=>'Reported rooting-depth trait, not automatically a minimum pot/soil depth. TRY values describe median observed rooting depth; older USDA values may use a minimum. Consult record provenance.'],
        'growth.minimum_temperature'=>['kind'=>'measurement','units'=>['deg_c'=>'°C','deg_f'=>'°F'],'meaning'=>'Lower tolerable temperature reported by source, not a seed-germination temperature recommendation.'],
        'growth.maximum_temperature'=>['kind'=>'measurement','units'=>['deg_c'=>'°C','deg_f'=>'°F'],'meaning'=>'Upper tolerable temperature reported by source, not an optimum growth temperature.'],
        'growth.days_to_harvest'=>['kind'=>'number','unit'=>'days','meaning'=>'Average planting-to-harvest duration as defined by Trefle; do not silently substitute sowing/transplanting dates.'],
        'growth.row_spacing'=>['kind'=>'measurement','units'=>['cm'=>'cm'],'meaning'=>'Minimum distance between plant rows, not necessarily distance between plants within a row.'],
        'growth.spread'=>['kind'=>'measurement','units'=>['cm'=>'cm'],'meaning'=>'Average plant spread/width.'],
        'growth.minimum_precipitation'=>['kind'=>'measurement','units'=>['mm'=>'mm/year'],'meaning'=>'Lower annual precipitation value, not water per irrigation.'],
        'growth.maximum_precipitation'=>['kind'=>'measurement','units'=>['mm'=>'mm/year'],'meaning'=>'Upper annual precipitation value, not water per irrigation.'],
        'specifications.average_height'=>['kind'=>'measurement','units'=>['cm'=>'cm'],'meaning'=>'Average source-reported plant height.'],
        'specifications.maximum_height'=>['kind'=>'measurement','units'=>['cm'=>'cm'],'meaning'=>'Maximum source-reported plant height.'],
        'distribution.native'=>['kind'=>'list','meaning'=>'Source regions where the species is native. Legacy distribution field; region names may be historical.'],
        'distribution.introduced'=>['kind'=>'list','meaning'=>'Source regions where the species was introduced. Legacy distribution field; not a verified list of present-day countries.'],
        'distributions.native'=>['kind'=>'list','meaning'=>'Structured source regions of native establishment.'],
        'distributions.introduced'=>['kind'=>'list','meaning'=>'Structured source regions of introduced establishment.'],
        'distributions.doubtful'=>['kind'=>'list','meaning'=>'Regions with doubtful recorded presence.'],
        'distributions.absent'=>['kind'=>'list','meaning'=>'Regions where the species was incorrectly recorded as present.'],
        'distributions.extinct'=>['kind'=>'list','meaning'=>'Regions where the source records extinction.'],
    ];

    public static function annotate(array $result): array {
        $result['presentation_rules']=[
            'Preserve raw values and source units. Ordinal ecological indices are not physical measurements; only scale endpoints are mapped here, never guessed intermediate categories.',
            'complete means the selected payload was delivered, not that every source field is known or that the whole database record is scientifically complete. Null is unknown; zero/false are not automatically missing.',
            'A field-name inventory is not field content. Only data and overview values actually returned may be described as retrieved.',
            'For a shortened list say summary/subset, state displayed and total counts when known, and offer pagination. Do not claim a shortened answer is a full list.',
            'Do not add asterisks or assign meaning to undocumented markers. Literal source markers remain unchanged; zero source_asterisk_entries means no returned entry contains an asterisk.',
        ];
        if (($result['mode'] ?? '')!=='detail') return $result;
        $meanings=[];$lists=[];$nullPaths=[];$nullCount=0;$nodes=0;$scanLimited=false;$metadataLimited=false;
        $kind=$result['kind'];$slug=$result['slug'];
        $walk=function (mixed $value,string $path,bool $whole=true,int $offset=0,?int $total=null,int $depth=0) use (&$walk,&$meanings,&$lists,&$nullPaths,&$nullCount,&$nodes,&$scanLimited,&$metadataLimited,$kind,$slug): void {
            if (++$nodes>5000 || $depth>16) {$scanLimited=true;return;}
            $key=preg_replace('/^main_species\./','',$path) ?? $path;
            $definition=self::DEFINITIONS[$key] ?? null;$baseKey=$key;
            if ($definition===null && str_contains($key,'.')) {
                $parent=substr($key,0,strrpos($key,'.'));$component=substr($key,strrpos($key,'.')+1);
                $candidate=self::DEFINITIONS[$parent] ?? null;
                if (isset($candidate['units'][$component])) {$definition=$candidate;$definition['unit']=$candidate['units'][$component];$baseKey=$parent;}
            }
            if ($definition!==null) {
                if (count($meanings)<32) {
                    $entry=$definition+['definition_key'=>$baseKey];
                    if ($value===null) $entry['value_state']='unknown/null';
                    elseif (($entry['kind'] ?? '')==='ordinal') {
                        $entry['raw_value']=$value;$entry['valid_scale_value']=is_int($value) && $value>=$entry['scale'][0] && $value<=$entry['scale'][1];
                        if (!$entry['valid_scale_value']) $entry['value_note']='Outside documented integer scale or unexpected type: retain raw value without interpretation.';
                        elseif ($value===$entry['scale'][0]) $entry['documented_endpoint_label']=$entry['low'];
                        elseif ($value===$entry['scale'][1]) $entry['documented_endpoint_label']=$entry['high'];
                        else $entry['value_note']='Intermediate scale class; no exact label or physical-unit conversion is supplied by this integration.';
                    }
                    $meanings[$path]=$entry;
                } else $metadataLimited=true;
            }
            if ($value===null) {
                $nullCount++;if (count($nullPaths)<40) $nullPaths[]=$path;return;
            }
            if (!is_array($value)) return;
            if (array_is_list($value)) {
                if (count($lists)<24) {
                    $returned=count($value);$total ??= $returned;
                    $stars=0;foreach ($value as $item) if (str_contains(json_encode($item,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),'*')) $stars++;
                    $request=['kind'=>$kind,'slug'=>$slug,'field'=>$path,'offset'=>0,'limit'=>20];
                    $lists[$path]=['source_entries'=>$total,'returned_entries'=>$returned,'offset'=>$offset,
                        'complete_list'=>$whole && $offset===0 && $returned===$total,
                        'has_more_after'=>$offset+$returned<$total,'source_asterisk_entries'=>$stars,
                        'asterisk_count_scope'=>'returned entries only','page_request'=>$request];
                    if ($offset+$returned<$total) {$request['offset']=$offset+$returned;$lists[$path]['next_request']=$request;}
                } else $metadataLimited=true;
                foreach ($value as $i=>$child) $walk($child,$path.'.'.($offset+$i),true,0,null,$depth+1);
            } else foreach ($value as $name=>$child) $walk($child,ltrim($path.'.'.$name,'.'),true,0,null,$depth+1);
        };
        $sourceDocumentFull=false;
        if (isset($result['requested_fields'])) {
            foreach ($result['field_status'] as $name=>$status) if (!empty($status['found']) && !empty($status['complete'])) $walk($result['data'][$name],$status['source_path']);
        } elseif (($result['data'] ?? null)!==null || !empty($result['complete'])) {
            $path=$result['source_path'] ?? $result['field'] ?? '';
            $list=is_array($result['data']) && array_is_list($result['data']);
            $walk($result['data'],$path,(bool)($result['complete'] ?? false),(int)($result['offset'] ?? 0),$list?($result['total_entries'] ?? null):null);
            $sourceDocumentFull=($result['field'] ?? '')==='' && !empty($result['complete']);
        } else foreach ($result['overview'] ?? [] as $name=>$value) $walk($value,$result['overview_source_paths'][$name] ?? $name);
        $result['field_meanings']=$meanings;
        $result['field_meaning_source']=['url'=>self::DOC,'checked_on'=>'2026-12-14','intermediate_classes'=>'No undocumented per-class labels or physical conversions are inferred.'];
        $result['list_status']=$lists;
        $result['data_quality']=[
            'requested_value_fully_returned'=>(bool)($result['complete'] ?? false),'whole_document_returned'=>$sourceDocumentFull,
            'all_fields_populated'=>'not implied by complete; inspect nulls and missing fields',
            'null_value_count_in_returned_content'=>$nullCount,'null_paths'=>$nullPaths,'null_paths_truncated'=>$nullCount>count($nullPaths),
            'missing_requested_fields'=>$result['missing_fields'] ?? [],
            'metadata_scan_limited'=>$scanLimited,'null_count_is_lower_bound'=>$scanLimited,'metadata_entries_limited'=>$metadataLimited,
        ];
        return $result;
    }
}
