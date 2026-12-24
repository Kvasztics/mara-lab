<?php
declare(strict_types=1);
namespace mara\core;

/** Private basic storage when Memgine is not configured. No AI processing. */
final class LocalLibrary
{
    private const MAX_FILE = 32 * 1048576;
    private const QUOTA = 256 * 1048576;
    private const MAX_FILES = 1000;

    public static function request(string $action, int $user, array $fields = []): array
    {
        if ($user < 1) throw new \RuntimeException('library_request');
        $root = DIR_ROOT.'/var/library';
        foreach ([DIR_ROOT.'/var', $root, $root.'/user_'.$user] as $dir) {
            if (is_link($dir) || (!is_dir($dir) && !@mkdir($dir, 0700)) || !is_dir($dir)) {
                throw new \RuntimeException('library_storage');
            }
        }
        $dir = $root.'/user_'.$user;
        $lockPath = $dir.'/.lock';
        if (is_link($lockPath)) throw new \RuntimeException('library_storage');
        $lock = @fopen($lockPath, 'c+b');
        if (!$lock || !flock($lock, LOCK_EX)) {
            if (is_resource($lock)) fclose($lock);
            throw new \RuntimeException('library_storage');
        }
        try {
            @chmod($lockPath, 0600);
            $index = self::load($dir);
            if ($action === 'list') return self::listing($index, $fields);
            if ($action === 'search') return self::search($index, $fields);
            if ($action === 'upload') return self::upload($dir, $index, $fields);
            $id = $fields['file_id'] ?? '';
            if (!is_string($id) || !preg_match('/\A[a-f0-9]{32}\z/D', $id) || !isset($index[$id])) {
                throw new \RuntimeException('library_missing');
            }
            $file = $index[$id];
            if ($action === 'description') return self::description($file, $index);
            if ($action === 'description-save') {
                $text = $fields['description'] ?? null;
                if (!is_string($text) || strlen($text) > 64000 || !preg_match('//u', $text) || mb_strlen($text, 'UTF-8') > 16000) {
                    throw new \RuntimeException('library_description_limit');
                }
                $current = self::description($file, $index);
                if (!is_string($fields['version'] ?? null) || !hash_equals($current['description']['version'], $fields['version'])) {
                    throw new \RuntimeException('library_description_conflict');
                }
                if (array_key_exists('tags', $fields)) {
                    if (!is_string($fields['tags_version'] ?? null) || !hash_equals($current['tags_version'], $fields['tags_version'])) {
                        throw new \RuntimeException('library_tags_conflict');
                    }
                    $file['tags'] = self::tags($fields['tags']);
                }
                $file['description_text'] = $text;
                $file['description_source'] = 'manual';
                $file['revision'] = bin2hex(random_bytes(16));
                $index[$id] = $file;
                self::save($dir, $index);
                return self::description($file, $index);
            }
            if ($action === 'get') {
                $path = $dir.'/'.$id.'.bin';
                if (is_link($path) || !is_file($path) || filesize($path) !== $file['size']) throw new \RuntimeException('library_missing');
                $content = file_get_contents($path);
                if ($content === false) throw new \RuntimeException('library_storage');
                return ['file'=>self::publicFile($file), 'mime'=>$file['mime'], 'content_base64'=>base64_encode($content)];
            }
            if ($action === 'delete') {
                $path = $dir.'/'.$id.'.bin';
                if (is_link($path)) throw new \RuntimeException('library_storage');
                unset($index[$id]);
                self::save($dir, $index);
                if (is_file($path) && !@unlink($path)) error_log('Mara local library: orphaned blob after deletion');
                return ['deleted'=>true];
            }
            if ($action === 'analyze') throw new \RuntimeException('library_analysis_unavailable');
            throw new \RuntimeException('library_request');
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private static function load(string $dir): array
    {
        $path = $dir.'/index.json';
        if (is_link($path)) throw new \RuntimeException('library_storage');
        if (!file_exists($path)) return [];
        if (!is_file($path) || filesize($path) > 8 * 1048576) throw new \RuntimeException('library_storage');
        try { $index = json_decode((string)file_get_contents($path), true, 32, JSON_THROW_ON_ERROR); }
        catch (\Throwable) { throw new \RuntimeException('library_storage'); }
        if (!is_array($index) || count($index) > self::MAX_FILES) throw new \RuntimeException('library_storage');
        foreach ($index as $id=>$file) {
            if (!is_string($id) || !preg_match('/\A[a-f0-9]{32}\z/D', $id) || !is_array($file) ||
                ($file['id'] ?? null) !== $id || !is_int($file['size'] ?? null) || $file['size'] < 1 || $file['size'] > self::MAX_FILE ||
                !is_string($file['name'] ?? null) || !is_array($file['tags'] ?? null) || !is_string($file['revision'] ?? null)) {
                throw new \RuntimeException('library_storage');
            }
            foreach (['mime','preview','created_at','sha256','description_text','description_source'] as $key) {
                if (!is_string($file[$key] ?? null)) throw new \RuntimeException('library_storage');
            }
            if (!array_is_list($file['tags']) || count($file['tags']) > 20 ||
                array_filter($file['tags'], static fn(mixed $tag): bool => !is_string($tag))) {
                throw new \RuntimeException('library_storage');
            }
        }
        return $index;
    }

    private static function atomicWrite(string $path, string $bytes): void
    {
        if (is_link($path)) throw new \RuntimeException('library_storage');
        $temp = $path.'.'.bin2hex(random_bytes(8)).'.tmp';
        $stream = @fopen($temp, 'x+b');
        if (!$stream) throw new \RuntimeException('library_storage');
        try {
            chmod($temp, 0600);
            $length = strlen($bytes); $offset = 0;
            while ($offset < $length) {
                $written = fwrite($stream, substr($bytes, $offset));
                if ($written === false || $written === 0) throw new \RuntimeException('library_storage');
                $offset += $written;
            }
            if (!fflush($stream)) throw new \RuntimeException('library_storage');
            fclose($stream); $stream = null;
            if (!rename($temp, $path)) throw new \RuntimeException('library_storage');
        } finally {
            if (is_resource($stream)) fclose($stream);
            if (file_exists($temp)) @unlink($temp);
        }
    }

    private static function save(string $dir, array $index): void
    {
        $json = json_encode((object)$index, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        if (strlen($json) > 8 * 1048576) throw new \RuntimeException('library_quota');
        self::atomicWrite($dir.'/index.json', $json);
    }

    private static function upload(string $dir, array $index, array $fields): array
    {
        $name = $fields['name'] ?? null;
        if (!is_string($name) || trim($name) === '' || strlen($name) > 255 || preg_match('/[\/\\\\\p{C}]/u', $name) !== 0 || !preg_match('//u', $name)) {
            throw new \RuntimeException('library_name');
        }
        $encoded = $fields['content_base64'] ?? null;
        if (!is_string($encoded) || strlen($encoded) > (int)ceil(self::MAX_FILE/3)*4) throw new \RuntimeException('library_size');
        $content = base64_decode($encoded, true);
        if ($content === false || strlen($content) < 1 || strlen($content) > self::MAX_FILE) throw new \RuntimeException('library_size');
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $images = ['jpg','jpeg','png','gif','webp','bmp'];
        $videos = ['mp4','webm','mov','m4v','mkv','avi','ogv','mpeg','mpg','3gp'];
        $documents = explode(',.', ltrim(ChatDocument::accept(), '.'));
        if (!in_array($extension, array_merge($images, $videos, $documents), true)) throw new \RuntimeException('library_type');
        $mime = 'application/octet-stream'; $preview = 'download';
        if (in_array($extension, $images, true)) {
            $info = @getimagesizefromstring($content);
            if (!$info || !in_array($info['mime'] ?? '', ['image/jpeg','image/png','image/gif','image/webp','image/bmp','image/x-ms-bmp'], true)) throw new \RuntimeException('library_type');
            $mime = $info['mime']; $preview = 'image';
        } elseif (in_array($extension, $videos, true)) {
            // Video sniffing is optional; unrecognized formats remain download-only.
            $detected = function_exists('finfo_open') ? (new \finfo(FILEINFO_MIME_TYPE))->buffer($content) : '';
            if (is_string($detected) && str_starts_with($detected, 'video/')) { $mime = $detected; $preview = 'video'; }
        } elseif ($extension === 'pdf' && str_starts_with($content, '%PDF-')) {
            $mime = 'application/pdf'; $preview = 'pdf';
        } elseif (!in_array($extension, ['pdf','docx','pptx','xlsx'], true) && preg_match('//u', $content) && !str_contains($content, "\0")) {
            $mime = 'text/plain'; $preview = 'text';
        }
        $hash = hash('sha256', $content);
        foreach ($index as $file) {
            if ($file['sha256'] === $hash) return ['file'=>self::publicFile($file), 'duplicate'=>true];
        }
        // Count actual blobs too, so an interrupted deletion cannot bypass quota.
        $used = 0;
        foreach (glob($dir.'/*.bin') ?: [] as $path) {
            if (is_link($path)) throw new \RuntimeException('library_storage');
            $used += filesize($path);
        }
        if (count($index) >= self::MAX_FILES || $used + strlen($content) > self::QUOTA) throw new \RuntimeException('library_quota');
        $id = bin2hex(random_bytes(16));
        $file = ['id'=>$id, 'name'=>trim($name), 'size'=>strlen($content), 'mime'=>$mime, 'preview'=>$preview,
            'created_at'=>gmdate('c'), 'sha256'=>$hash, 'tags'=>[], 'description_text'=>'', 'description_source'=>'none',
            'revision'=>bin2hex(random_bytes(16))];
        self::atomicWrite($dir.'/'.$id.'.bin', $content);
        $index[$id] = $file;
        try { self::save($dir, $index); }
        catch (\Throwable $error) { @unlink($dir.'/'.$id.'.bin'); throw $error; }
        return ['file'=>self::publicFile($file), 'duplicate'=>false];
    }

    private static function tags(mixed $raw): array
    {
        if (!is_string($raw) || strlen($raw) > 8000 || !preg_match('//u', $raw)) throw new \RuntimeException('library_tags_limit');
        $tags = [];
        foreach (explode(',', $raw) as $tag) {
            $tag = trim($tag);
            if ($tag === '') continue;
            if (mb_strlen($tag, 'UTF-8') > 64 || preg_match('/\p{C}/u', $tag)) throw new \RuntimeException('library_tags_limit');
            $tags[mb_strtolower($tag, 'UTF-8')] = $tag;
        }
        if (count($tags) > 20) throw new \RuntimeException('library_tags_limit');
        return array_values($tags);
    }

    private static function version(array $file, string $kind): string
    {
        return hash('sha256', $file['id'].'|'.$kind.'|'.$file['revision']);
    }

    private static function publicFile(array $file): array
    {
        return ['id'=>$file['id'], 'name'=>$file['name'], 'size'=>$file['size'], 'created_at'=>$file['created_at'],
            'extension'=>strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)),
            'preview'=>$file['preview'], 'tags'=>$file['tags'], 'analyzable'=>false, 'processing_type'=>'local',
            'description'=>['text'=>mb_substr($file['description_text'], 0, 600, 'UTF-8'),
                'source'=>$file['description_source'], 'version'=>self::version($file, 'description')]];
    }

    private static function allTags(array $index): array
    {
        $tags = [];
        foreach ($index as $file) foreach ($file['tags'] as $tag) $tags[mb_strtolower($tag, 'UTF-8')] = $tag;
        natcasesort($tags);
        return array_values($tags);
    }

    private static function listing(array $index, array $fields): array
    {
        $tag = $fields['tag'] ?? '';
        if (!is_string($tag) || strlen($tag) > 256 || !preg_match('//u', $tag)) throw new \RuntimeException('library_tags_limit');
        $files = array_filter($index, static fn(array $file): bool => $tag === '' || in_array(mb_strtolower($tag, 'UTF-8'), array_map(static fn(string $t): string => mb_strtolower($t, 'UTF-8'), $file['tags']), true));
        uasort($files, static fn(array $a, array $b): int => strcmp($b['created_at'], $a['created_at']));
        return ['files'=>array_values(array_map(self::publicFile(...), $files)), 'tags'=>self::allTags($index),
            'used_bytes'=>array_sum(array_column($index, 'size')), 'quota_bytes'=>self::QUOTA,
            'max_file_bytes'=>self::MAX_FILE, 'storage'=>'local'];
    }

    private static function description(array $file, array $index): array
    {
        return ['name'=>$file['name'], 'busy'=>false, 'tags'=>$file['tags'], 'tags_version'=>self::version($file, 'tags'),
            'available_tags'=>self::allTags($index), 'description'=>['text'=>$file['description_text'],
                'source'=>$file['description_source'], 'version'=>self::version($file, 'description')]];
    }

    private static function search(array $index, array $fields): array
    {
        $query = $fields['query'] ?? '';
        if (!is_string($query) || strlen($query) > 1000 || !preg_match('//u', $query)) throw new \RuntimeException('library_request');
        $words = preg_split('/\s+/u', mb_strtolower(trim($query), 'UTF-8'), -1, PREG_SPLIT_NO_EMPTY);
        $limit = filter_var($fields['limit'] ?? 5, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1, 'max_range'=>5]]);
        if (!$words || $limit === false) throw new \RuntimeException('library_request');
        $matches = [];
        foreach ($index as $file) {
            $text = mb_strtolower($file['name'].' '.implode(' ', $file['tags']).' '.$file['description_text'], 'UTF-8');
            if (array_filter($words, static fn(string $word): bool => !str_contains($text, $word))) continue;
            $matches[] = ['id'=>$file['id'], 'name'=>$file['name'], 'preview'=>$file['preview'], 'tags'=>$file['tags'],
                'description'=>mb_substr($file['description_text'], 0, 600, 'UTF-8')];
            if (count($matches) >= $limit) break;
        }
        return ['files'=>$matches, 'storage'=>'local', 'search_mode'=>'metadata_keywords', 'content_searched'=>false];
    }
}
