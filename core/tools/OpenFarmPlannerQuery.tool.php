<?php
declare(strict_types=1);
namespace mara\core\tools;
final class OpenFarmPlannerQuery implements ToolInterface
{
    public function name(): string {return 'openfarmplanner_query';}
    public function status(): string {return LANG['STATUS_OPENFARM'];}
    public function definition(): array {
        return ['type'=>'function','function'=>['name'=>$this->name(),'description'=>'Read your OpenFarmPlanner project using its configured private read token. GET only. Start with resource=context to check project identity. Use resource=crops/beds/fields/locations/planting_plans/tasks etc. Use describe=true to inspect allowed filters and field meanings without an API call. Lists return ids; pass id for detail. Optional search filters only the fetched page: follow next_request before claiming no results. Large detail documents return available_fields; request one field path. Preserve effective_values/inherited_fields: a raw crop null may mean inheritance. Never invent missing project data. Complete requests in this turn, cite source_citation. No writes, deletes or calculator execution.','parameters'=>['type'=>'object','properties'=>[
            'resource'=>['type'=>'string','enum'=>\mara\core\OpenFarmPlannerApi::RESOURCES],
            'id'=>['type'=>'integer','minimum'=>1,'description'=>'Exact id from a list for a detail request.'],
            'describe'=>['type'=>'boolean','description'=>'Return local resource schema, not project data.'],
            'filters'=>['type'=>'object','description'=>'Only names/types returned by describe. Dates YYYY-MM-DD.'],
            'search'=>['type'=>'string','description'=>'Local keyword search on current API page only.'],
            'page'=>['type'=>'integer','minimum'=>1],
            'limit'=>['type'=>'integer','minimum'=>1,'maximum'=>50],
            'season_id'=>['type'=>'integer','minimum'=>1,'description'=>'Optional season header only where describe says supported. Omit for API default, not necessarily current season.'],
            'field'=>['type'=>'string','description'=>'Optional dot path for detail/context, e.g. effective_values.'],
        ]]]];
    }
    public function execute(array $args,array $context=[]): mixed {return (new \mara\core\OpenFarmPlannerApi())->run($args,\mara\core\ToolSettings::config($this->name(),$context));}
}
return new OpenFarmPlannerQuery();
