<?php
declare(strict_types=1);
namespace mara\core\tools;
use mara\core\SearchResults;
final class ShowResults implements ToolInterface {
    public function name(): string { return 'show_results'; }
    public function status(): string { return LANG['STATUS_SHOWRESULTS']; }
    public function definition(): array {
        return ['type'=>'function','function'=>['name'=>$this->name(),
            'description'=>'Display selected files, image results or web result cards from searches in this response. Supply result_ids exactly as returned by search_file, search_images or search_web. If the user requests one, choose the best one. Without a requested count, select as many as useful, or all if appropriate. Never guess IDs. Do not repeat displayed images in Markdown. Call once after comparing results where possible.',
            'parameters'=>['type'=>'object','properties'=>['result_ids'=>['type'=>'array','items'=>['type'=>'string'],'minItems'=>1,'maxItems'=>20]],'required'=>['result_ids'],'additionalProperties'=>false]]];
    }
    public function execute(array $args,array $context=[]): mixed {
        if (!is_array($args['result_ids'] ?? null)) throw new \InvalidArgumentException('result_ids must be an array');
        $selected=SearchResults::select($args['result_ids'],$context['search_results'] ?? []);
        return ['selected'=>$selected,'message'=>'Selected cards are displayed. Do not embed duplicate images; explain your selection using only the returned metadata.'];
    }
}
return new ShowResults();
