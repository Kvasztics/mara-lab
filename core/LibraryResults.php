<?php
declare(strict_types=1);
namespace mara\core;
final class LibraryResults {
    public static function render(array $results): string {
        if (!$results) return '';
        try { $files=Memgine::library('list',User::id())['files'] ?? []; }
        catch (\Throwable $e) { return '<p>'.htmlspecialchars(LANG['LIB_RESULT_UNAVAILABLE']).'</p>'; }
        $owned=array_column($files,null,'id'); $html='';
        foreach (array_slice($results,0,10) as $result) {
            $file=$owned[$result['id'] ?? ''] ?? null;
            $t=new Template(DIR_TPL.'/chat_library_result.tpl.php',['file'=>$file,'playback'=>$result['playback'] ?? []]);
            $html.=$t->fetch();
        }
        return $html;
    }
}
