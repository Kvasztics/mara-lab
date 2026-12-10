<?php
namespace mara\core\ajax;
use mara\core\User;
use mara\core\Memgine;

final class library_ajax
{
    public function action(): void
    {
        User::loggedIn();
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        $token = $_POST['token'] ?? null;
        $action = $_POST['operation'] ?? null;
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !is_string($token) ||
            empty($_SESSION['library_csrf']) || !hash_equals($_SESSION['library_csrf'], $token) ||
            !in_array($action, ['list', 'upload', 'get', 'delete', 'analyze', 'description', 'description-save'], true)) {
            http_response_code(403);
            echo json_encode(['error' => 'library_request']);
            return;
        }
        $user = User::id();
        session_write_close();
        try {
            $fields = [];
            if ($action === 'list' && array_key_exists('tag',$_POST)) {
                if (!is_string($_POST['tag']) || strlen($_POST['tag'])>256 || !preg_match('//u',$_POST['tag'])) throw new \RuntimeException('library_tags_limit');
                $fields['tag']=$_POST['tag'];
            }
            if ($action === 'upload') {
                $file = $_FILES['file'] ?? null;
                if (!is_array($file) || ($file['error'] ?? null) !== UPLOAD_ERR_OK ||
                    !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name']) ||
                    !is_string($file['name'] ?? null)) {
                    throw new \RuntimeException('library_upload');
                }
                $size = filesize($file['tmp_name']);
                if ($size === false || $size < 1 || $size > 32 * 1048576) throw new \RuntimeException('library_size');
                $content = file_get_contents($file['tmp_name']);
                if ($content === false) throw new \RuntimeException('library_upload');
                $fields = ['name' => $file['name'], 'content_base64' => base64_encode($content)];
            } elseif (in_array($action, ['get', 'delete', 'analyze', 'description', 'description-save'], true)) {
                $id = $_POST['file_id'] ?? null;
                if (!is_string($id) || !preg_match('/^[a-f0-9]{32}$/D', $id)) throw new \RuntimeException('library_id');
                $fields['file_id'] = $id;
                if ($action === 'analyze') {
                    $fields['reprocess'] = true;
                    $fields['overwrite_manual'] = ($_POST['overwrite_manual'] ?? '') === '1';
                    $fields['description_version'] = is_string($_POST['description_version'] ?? null) ? $_POST['description_version'] : '';
                }
                if ($action === 'description-save') {
                    $text = $_POST['description'] ?? null;
                    $version = $_POST['version'] ?? null;
                    if (!is_string($text) || strlen($text)>64000 || !preg_match('//u',$text) ||
                        !is_string($version) || !preg_match('/^[a-f0-9]{64}$/D',$version)) {
                        throw new \RuntimeException('library_description_limit');
                    }
                    $fields['description'] = $text;
                    $fields['version'] = $version;
                    if (array_key_exists('tags',$_POST)) {
                        $tags=$_POST['tags'];$tagsVersion=$_POST['tags_version'] ?? null;
                        if (!is_string($tags) || strlen($tags)>8000 || !preg_match('//u',$tags) ||
                            !is_string($tagsVersion) || !preg_match('/^[a-f0-9]{64}$/D',$tagsVersion)) throw new \RuntimeException('library_tags_limit');
                        $fields['tags']=$tags;$fields['tags_version']=$tagsVersion;
                    }
                }
            }
            echo json_encode(Memgine::library($action, $user, $fields), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $error) {
            error_log('Mara library: '.$error->getMessage());
            http_response_code(503);
            $code = $error->getMessage();
            echo json_encode(['error' => preg_match('/^library_[a-z_]+$/D', $code) ? $code : 'library_connection']);
        }
    }
}
