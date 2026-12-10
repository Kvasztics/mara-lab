<?php
declare(strict_types=1);
namespace mara\core;

/** Agrifood-specific discovery and validation, separate from HTTP transport. */
final class AgrifoodApi
{
    public const ORIGIN='https://api.tech.ec.europa.eu/agrifood';
    private array $catalog;
    private JsonApiClient $client;
    public function __construct(?JsonApiClient $client=null) {
        $this->client=$client ?? new JsonApiClient();
        $this->catalog=json_decode(file_get_contents(__DIR__.'/tools/data/agrifood-endpoints.json'),true,128,JSON_THROW_ON_ERROR);
    }
    public function run(array $args,array $config=[]): array {
        $action=$args['action'] ?? 'catalog';
        if (!is_string($action) || !in_array($action,['catalog','describe','query'],true)) throw new \InvalidArgumentException('Use action catalog, describe or query.');
        $limit=self::integer($args['limit'] ?? ($config['limit'] ?? 50),'limit',1,200);
        $offset=self::integer($args['offset'] ?? 0,'offset',0,1000000);
        $search=self::text($args['search'] ?? '','search',100);
        $meta=['source'=>'European Commission Agri-food Data Portal','catalog_version'=>$this->catalog['version'],
            'catalog_date'=>$this->catalog['retrieved_on'],'documentation_url'=>$this->catalog['source']];
        if ($action==='catalog') {
            $records=[];
            foreach ($this->catalog['endpoints'] as $path=>$definition) {
                $records[]=['endpoint'=>$path,'sector'=>$definition['sector'],'summary'=>$definition['summary'],'dataset'=>$definition['dataset']];
            }
            return $meta+['action'=>$action,'note'=>'Catalogue only, not observations. Cite source_url from a successful query when answering data questions.']+self::page($records,$search,$limit,$offset);
        }
        $path=self::text($args['endpoint'] ?? '','endpoint',150);
        $definition=$this->catalog['endpoints'][$path] ?? null;
        if (!$definition) throw new \InvalidArgumentException('Unknown Agrifood endpoint. Use action=catalog to get an exact /api/... path.');
        if ($action==='describe') return $meta+['action'=>$action,'endpoint'=>$path,'definition'=>$definition,
            'argument_layout'=>['top_level'=>['action','endpoint','filters','search','limit','offset'],
                'filters'=>array_keys($definition['parameters'])],
            'examples'=>$this->examples($path,$definition),
            'field_notes'=>self::fieldNotes($path),
            'note'=>'Documentation and examples only; these are not returned observations. Use source_url from a successful query for data citations.'];
        $filters=self::filters($args['filters'] ?? [],$definition['parameters']);
        if ($definition['dataset'] && !array_intersect(array_keys($filters),['beginDate','endDate','referencePeriod','years','marketingYears','yms','productionYears'])) {
            throw new \InvalidArgumentException('Dataset queries require a date or year filter (see describe). No dates are assumed. Use code-list endpoints without time filters.');
        }
        if (isset($filters['beginDate']) xor isset($filters['endDate'])) {
            throw new \InvalidArgumentException('Provide both beginDate and endDate, or use an available year filter.');
        }
        if (isset($filters['beginDate'],$filters['endDate']) && self::date($filters['beginDate'])>self::date($filters['endDate'])) {
            throw new \InvalidArgumentException('beginDate must not be after endDate.');
        }
        if (str_starts_with($path,'/api/taxud/weeklyData/') && in_array(basename($path),['import','export'],true) &&
            !isset($filters['sectors']) && !isset($filters['products'])) {
            throw new \InvalidArgumentException('Trade data requires at least sectors or products.');
        }
        try {$data=$this->client->get(self::ORIGIN,$path,$filters,$config);}
        catch (\RuntimeException $error) {
            if ($error->getCode()!==404) throw $error;
            $hints=[];
            foreach ($this->codeLists($definition) as $key=>$lookup) {
                if (!isset($filters[$key])) continue;
                $example=['action'=>'query','endpoint'=>$lookup];
                if (!str_contains($filters[$key],',')) $example['search']=$filters[$key];
                $hints[]=$key.' expects official codes, not display names. Look them up using '.json_encode($example,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR).'.';
            }
            throw new \RuntimeException($error->getMessage().' '.implode(' ',$hints)
                .' No matching observations is also possible. Do not remove the requested country, dates or product restriction to claim a match. If codes are valid, report unavailable data for that scope.',404,$error);
        }
        if (!array_is_list($data)) throw new \RuntimeException('Agrifood returned an unexpected response instead of a record list.');
        $sourceUrl=JsonApiClient::url(self::ORIGIN,$path,$filters);
        return $meta+['action'=>$action,'endpoint'=>$path,'source_url'=>$sourceUrl,
            'source_citation'=>'[European Commission Agrifood]('.$sourceUrl.')',
            'field_notes'=>self::fieldNotes($path),
            'retrieved_at'=>gmdate('c'),'applied_filters'=>$filters,
            'note'=>'Rows and units are unchanged from the API. Retrieval time is not the observation date. Pagination/search are local; total_records refers to this API response, not the entire database.']+
            self::page($data,$search,$limit,$offset,50000);
    }
    private function codeLists(array $definition): array {
        $lists=[];
        foreach ($definition['parameters'] as $name=>$parameter) {
            if (!str_ends_with($name,'Codes')) continue;
            if (preg_match('~(/api/[a-zA-Z0-9_/-]+)~',$parameter['description'],$match) && isset($this->catalog['endpoints'][$match[1]])) $lists[$name]=$match[1];
        }
        return $lists;
    }
    private function examples(string $path,array $definition): array {
        $examples=[];
        foreach ($this->codeLists($definition) as $key=>$lookup) $examples[]=[
            'purpose'=>'Look up '.$key.' first, then use its returned code instead of a display name.',
            'arguments'=>['action'=>'query','endpoint'=>$lookup],
        ];
        if (!$definition['dataset']) {
            $call=['action'=>'query','endpoint'=>$path];
            if ($path==='/api/cereal/products') $call['search']='maize';
            $examples[]=['purpose'=>'Fetch the code list; search, limit and offset are TOP-LEVEL arguments, not filters.','arguments'=>$call];
        }
        return $examples;
    }
    private static function fieldNotes(string $path): array {
        return $path==='/api/cereal/prices' ? [
            'weekNumber'=>'Marketing-year week number: the first week of July is week 1. This is NOT an ISO/calendar week number. Prefer beginDate/endDate in the answer, or label it explicitly as a marketing-year week.',
        ] : [];
    }
    private static function filters(mixed $input,array $allowed): array {
        if (is_string($input)) {
            try {$input=json_decode($input,true,32,JSON_THROW_ON_ERROR);}
            catch (\JsonException $error) {throw new \InvalidArgumentException('filters must be a JSON object.',0,$error);}
        }
        if (!is_array($input) || ($input!==[] && array_is_list($input))) throw new \InvalidArgumentException('filters must be a JSON object.');
        $out=[];
        foreach ($input as $key=>$value) {
            if (!isset($allowed[$key])) {
                if (in_array($key,['search','limit','offset'],true)) throw new \InvalidArgumentException('Unknown filter '.$key.'. Move '.$key.' out of filters to the TOP LEVEL, alongside action and endpoint. '
                    .'Example: {"action":"query","endpoint":"/api/cereal/products","search":"maize"}. Do not skip the code lookup after correcting this call.');
                throw new \InvalidArgumentException('Unknown filter '.$key.'. Use describe for valid filters.');
            }
            $schema=$allowed[$key];
            if ($schema['type']==='array') {
                $items=is_array($value) ? $value : (is_string($value) ? explode(',',$value) : [$value]);
                if (!array_is_list($items) || !$items || count($items)>50) throw new \InvalidArgumentException('Filter '.$key.' needs 1..50 values.');
                $out[$key]=implode(',',array_map(static fn($v)=>self::value($v,$schema['items'] ?? ['type'=>'string'],$key),$items));
            } else $out[$key]=self::value($value,$schema,$key);
        }
        foreach ($allowed as $key=>$schema) if (!empty($schema['required']) && !isset($out[$key])) throw new \InvalidArgumentException('Required filter: '.$key);
        return $out;
    }
    private static function value(mixed $value,array $schema,string $key): string {
        $type=$schema['type'] ?? 'string';
        if ($type==='integer') {
            if (is_string($value) && preg_match('/^-?[0-9]{1,10}$/D',trim($value))) $value=(int)trim($value);
            if (!is_int($value)) throw new \InvalidArgumentException('Filter '.$key.' must contain integers.');
        } elseif ($type==='number') {
            if (!is_scalar($value) || is_bool($value) || !is_numeric($value) || !is_finite((float)$value)) throw new \InvalidArgumentException('Filter '.$key.' must be numeric.');
        } else $value=self::text($value,$key,512);
        if ((string)$value==='') throw new \InvalidArgumentException('Filter '.$key.' must not be empty.');
        if (isset($schema['enum']) && !in_array($value,$schema['enum'],true)) throw new \InvalidArgumentException('Invalid value for '.$key);
        if (isset($schema['minimum']) && $value<$schema['minimum'] || isset($schema['maximum']) && $value>$schema['maximum']) throw new \InvalidArgumentException('Filter '.$key.' is out of range.');
        if (in_array($key,['beginDate','endDate','referencePeriod'],true)) return self::date((string)$value)->format('d/m/Y');
        if (in_array($key,['memberStateCodes','partnerCodes'],true)) {
            $value=strtoupper((string)$value);
            if (!preg_match('/^[A-Z]{2}$/D',$value)) throw new \InvalidArgumentException('Filter '.$key.' requires two-letter country codes.');
        }
        // Both calendar months and marketing-year months are numbered 1..12.
        if ($key==='months' && ($value<1 || $value>12)) throw new \InvalidArgumentException('months must be 1..12.');
        return (string)$value;
    }
    private static function text(mixed $value,string $name,int $max): string {
        if (!is_string($value) || mb_strlen($value,'UTF-8')>$max || preg_match('/[\x00-\x1f\x7f]/',$value)) throw new \InvalidArgumentException('Invalid '.$name.'.');
        return trim($value);
    }
    private static function integer(mixed $value,string $name,int $min,int $max): int {
        if (!is_int($value) || $value<$min || $value>$max) throw new \InvalidArgumentException($name.' must be an integer between '.$min.' and '.$max.'.');
        return $value;
    }
    private static function date(string $value): \DateTimeImmutable {
        $format=preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D',$value) ? 'Y-m-d' : 'd/m/Y';
        $date=\DateTimeImmutable::createFromFormat('!'.$format,$value,new \DateTimeZone('UTC'));
        if (!$date || $date->format($format)!==$value) throw new \InvalidArgumentException('Invalid date: use DD/MM/YYYY or YYYY-MM-DD.');
        return $date;
    }
    private static function page(array $rows,string $search,int $limit,int $offset,int $maxBytes=50000): array {
        $total=count($rows);
        if ($search!=='') $rows=array_values(array_filter($rows,static fn($row)=>mb_stripos(json_encode($row,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$search,0,'UTF-8')!==false));
        $matched=count($rows);$selected=[];$bytes=2;
        foreach (array_slice($rows,$offset,$limit) as $row) {
            $size=strlen(json_encode($row,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR))+1;
            if ($bytes+$size>$maxBytes) {
                if (!$selected) throw new \RuntimeException('A single API record exceeds the output limit; choose a different endpoint or narrower filters.');
                break;
            }
            $selected[]=$row;$bytes+=$size;
        }
        $next=$offset+count($selected);$more=$next<$matched;
        return ['total_records'=>$total,'matched_records'=>$matched,'search'=>$search,'offset'=>$offset,'returned'=>count($selected),
            'truncated'=>$more,'next_offset'=>$more?$next:null,'records'=>$selected,
            'empty'=>$matched===0];
    }
}
