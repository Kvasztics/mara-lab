<?php
declare(strict_types=1);
namespace mara\core\tools;
use mara\core\{Memgine, User, ToolSettings};
final class SearchFile implements ToolInterface {
    public function name(): string { return 'search_file'; }
    public function status(): string { return LANG['STATUS_SEARCHFILE']; }
    public function definition(): array {
        return ['type'=>'function','function'=>['name'=>$this->name(),
            'description'=>'For follow-up requests about previous results, use show_results with the saved search_id and index or next_unshown instead of searching again. Find files in the signed-in user library by filename, user-assigned tags or description. Use short topic keywords, preferably in the language of the stored files. Returns metadata, not full document contents. Search results are private candidates, not displayed. Compare them and call show_results with only the chosen result_ids to display files. Respect the number the user requests; without a number choose as many as useful, including all if appropriate. Do not invent contents, URLs or claim to have read a full document. If no results, say so. You may retry with shorter or translated keywords.',
            'parameters'=>['type'=>'object','properties'=>['query'=>['type'=>'string','description'=>'Short filename or topic keywords, without conversational filler.'], 'limit'=>['type'=>'integer','minimum'=>1,'maximum'=>5,'description'=>'Optional maximum number of matching files. If the user asks for one file, set 1. Omit to use the configured default.']], 'required'=>['query']]]];
    }
    public function execute(array $args,array $context=[]): mixed {
        if (!is_string($args['query'] ?? null) || trim($args['query'])==='') throw new \InvalidArgumentException('Missing file query');
        $config=ToolSettings::config('search_file',$context);
        $limit=$args['limit'] ?? ($config['limit'] ?? 5);
        if (!is_int($limit) || $limit<1 || $limit>5) {
            throw new \InvalidArgumentException('File result limit must be an integer between 1 and 5');
        }
        $result=Memgine::library('search',User::id(),['query'=>trim($args['query']),'limit'=>$limit]);
        $result['playback']=['autoplay'=>(bool)($config['autoplay'] ?? true),'loop'=>(bool)($config['loop'] ?? true)];
        $result['message']='Candidates only. Use show_results to display selected result_ids. Describe metadata only; do not invent contents or links.';
        return $result;
    }
}
return new SearchFile();
