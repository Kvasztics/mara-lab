<?php
declare(strict_types=1);
require dirname(__DIR__).'/core/App.php';
require dirname(__DIR__).'/core/ChatDocument.php';
require dirname(__DIR__).'/core/LocalLibrary.php';
require dirname(__DIR__).'/core/Memgine.php';
use mara\core\{App, LocalLibrary, Memgine};
final class LocalLibraryTestUser { public static function id(): int { return 7; } }
class_alias(LocalLibraryTestUser::class, 'mara\\core\\User');
require dirname(__DIR__).'/core/SearchResults.php';
require dirname(__DIR__).'/core/Template.php';
define('DIR_TPL', dirname(__DIR__).'/tpl');
define('DIR_HOST', 'https://mara.test');
define('LANG', parse_ini_file(dirname(__DIR__).'/public/assets/languages/en.ini'));
define('DIR_ROOT', sys_get_temp_dir().'/mara-local-library-'.bin2hex(random_bytes(6)));
mkdir(DIR_ROOT, 0700);
App::init(['system'=>['memgine_key'=>'']]);
function check(bool $ok, string $why): void { if (!$ok) throw new RuntimeException($why); }
function fails(string $reason, callable $call): void {
    try { $call(); } catch (RuntimeException $error) { check($error->getMessage()===$reason, 'Expected '.$reason.', got '.$error->getMessage()); return; }
    throw new RuntimeException('Expected failure: '.$reason);
}
function clean(string $path): void {
    if (is_dir($path) && !is_link($path)) { foreach (new DirectoryIterator($path) as $file) if (!$file->isDot()) clean($file->getPathname()); rmdir($path); }
    else unlink($path);
}
try {
    $list = Memgine::library('list', 7);
    check($list['files']===[] && $list['storage']==='local', 'Real Memgine entrypoint routes unconfigured storage locally');
    $bytes = "Hello library\n";
    $upload = ['name'=>'jegyzet.txt', 'content_base64'=>base64_encode($bytes)];
    $first = Memgine::library('upload', 7, $upload); $id = $first['file']['id'];
    check(!$first['duplicate'] && !$first['file']['analyzable'], 'Basic upload has no fictitious processing job');
    $read = Memgine::library('get', 7, ['file_id'=>$id]);
    check(base64_decode($read['content_base64'], true)===$bytes && $read['file']['preview']==='text', 'Exact-byte read and safe text preview');
    check(Memgine::library('upload', 7, $upload)['duplicate'], 'Duplicate content is not stored twice');
    fails('library_missing', fn()=>Memgine::library('get', 8, ['file_id'=>$id]));
    check(count(Memgine::library('list', 8)['files'])===0, 'Different user cannot list private files');
    $old = Memgine::library('description', 7, ['file_id'=>$id]);
    $save = ['file_id'=>$id, 'description'=>'Téli festési tervek', 'version'=>$old['description']['version'],
        'tags'=>'Festés, Tél, festés', 'tags_version'=>$old['tags_version']];
    $saved = Memgine::library('description-save', 7, $save);
    check(count($saved['tags'])===2 && $saved['description']['text']===$save['description'] && $saved['description']['source']==='manual', 'Manual description and deduplicated tags persist');
    check(count(Memgine::library('list', 7, ['tag'=>'FESTÉS'])['files'])===1, 'Unicode case-insensitive tag filtering');
    check(Memgine::library('list', 7, ['tag'=>'más'])['files']===[], 'Unmatched tag returns empty list');
    $search = Memgine::library('search', 7, ['query'=>'téli festés']);
    check(count($search['files'])===1 && !$search['content_searched'] && is_string($search['files'][0]['description']), 'Tool search returns keyword metadata, never pretends full contents were read');
    $pool=[];
    $candidates=\mara\core\SearchResults::register('search_file', $search, $pool);
    $cards=\mara\core\SearchResults::render(\mara\core\SearchResults::select([$candidates['results'][0]['result_id']], $pool));
    check(str_contains($cards, '/main/libraryfile/'.$id) && str_contains($cards, 'Téli festési tervek'), 'Existing chat result cards render and link local files without Memgine');
    check(Memgine::library('search', 7, ['query'=>'Hello'])['files']===[], 'Unindexed file contents are not claimed searchable');
    fails('library_description_conflict', fn()=>Memgine::library('description-save', 7, $save));
    fails('library_analysis_unavailable', fn()=>Memgine::library('analyze', 7, ['file_id'=>$id]));
    fails('library_name', fn()=>Memgine::library('upload', 7, array_replace($upload, ['name'=>'../outside.txt'])));
    fails('library_name', fn()=>Memgine::library('upload', 7, array_replace($upload, ['name'=>'dir\\outside.txt'])));
    fails('library_type', fn()=>Memgine::library('upload', 7, array_replace($upload, ['name'=>'program.exe'])));
    fails('library_type', fn()=>Memgine::library('upload', 7, array_replace($upload, ['name'=>'fake.png'])));
    fails('library_size', fn()=>Memgine::library('upload', 7, ['name'=>'empty.txt', 'content_base64'=>'']));
    fails('library_request', fn()=>Memgine::library('list', 0));
    $html = Memgine::library('upload', 7, ['name'=>'sample.html', 'content_base64'=>base64_encode('<script>alert(1)</script>')]);
    check(Memgine::library('get', 7, ['file_id'=>$html['file']['id']])['mime']==='text/plain', 'HTML is served as plain text, never executable');
    $fresh = Memgine::library('description', 7, ['file_id'=>$id]);
    fails('library_tags_limit', fn()=>Memgine::library('description-save', 7, array_replace($save, ['version'=>$fresh['description']['version'], 'tags_version'=>$fresh['tags_version'], 'tags'=>str_repeat('a',65)])));
    $path = DIR_ROOT.'/var/library/user_7/'.$id.'.bin';
    check((fileperms($path) & 0777)===0600, 'Blobs have private file permissions');
    $index = DIR_ROOT.'/var/library/user_7/index.json'; $backup = file_get_contents($index);
    file_put_contents($index, '{broken');
    fails('library_storage', fn()=>Memgine::library('list', 7));
    check(file_get_contents($index)==='{broken', 'Corrupt metadata fails closed without resetting private storage');
    file_put_contents($index, $backup);
    Memgine::library('delete', 7, ['file_id'=>$id]);
    check(!file_exists($path), 'Delete removes the private blob');
    fails('library_missing', fn()=>Memgine::library('get', 7, ['file_id'=>$id]));
    check(count(Memgine::library('list', 7)['files'])===1, 'Delete preserves other records');
    $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVQIHWP4z8DwHwAFgAI/ScLttAAAAABJRU5ErkJggg==');
    $image=Memgine::library('upload', 7, ['name'=>'photo.png', 'content_base64'=>base64_encode($png)]);
    check($image['file']['preview']==='image', 'Valid image preview is recognized');
    $blob=DIR_ROOT.'/var/library/user_7/'.$image['file']['id'].'.bin';
    unlink($blob);
    symlink(DIR_ROOT.'/var/library/user_7/index.json', $blob);
    fails('library_missing', fn()=>Memgine::library('get', 7, ['file_id'=>$image['file']['id']]));
    check(is_file(DIR_ROOT.'/var/library/user_7/index.json'), 'Symlinked blob cannot expose or delete index metadata');
} finally {
    clean(DIR_ROOT);
}
echo "PASS local library: fallback routing, exact bytes, private ownership, duplicate detection, safe previews, tags/descriptions/search, stale edits, deletion and corrupt metadata.\n";
