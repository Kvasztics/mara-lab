<?php
namespace mara\core\ajax;

use mara\core\User;
use mara\core\App;
use mara\core\Chat;
use mara\core\ChatDocument;

class chat_ajax
{
  private Chat $CHAT;

  public function notes(): void
  {
      User::loggedIn();
      header('Content-Type: application/json; charset=utf-8');
      header('Cache-Control: no-store');
      $token = $_POST['token'] ?? null;
      $chatId = filter_var($_POST['chat_id'] ?? null, FILTER_VALIDATE_INT);
      $action = $_POST['action'] ?? 'read';
      if (!$chatId || $chatId < 1 || !is_string($token) ||
          empty($_SESSION['chat_turn_csrf']) || !hash_equals($_SESSION['chat_turn_csrf'], $token) ||
          !in_array($action, ['read', 'save'], true)) {
          http_response_code(403);
          echo json_encode(['error' => LANG['CHAT_NOTES_ERROR']]);
          return;
      }
      session_write_close();
      try {
          if ($action === 'save') {
              $notes = $_POST['notes'] ?? null;
              $version = $_POST['version'] ?? null;
              if (!is_string($notes) || strlen($notes) > 65536 || !preg_match('//u', $notes) ||
                  !is_string($version) || !preg_match('/^[a-f0-9]{64}$/D', $version)) {
                  http_response_code(400);
                  echo json_encode(['error' => LANG['CHAT_NOTES_LIMIT']]);
                  return;
              }
              $saved = $this->CHAT->saveNotes($chatId, $notes, $version);
              if ($saved !== 'saved') {
                  http_response_code($saved === 'conflict' ? 409 : 404);
                  echo json_encode(['error' => LANG[$saved === 'conflict' ? 'CHAT_NOTES_CONFLICT' : 'CHAT_NOTES_ERROR']]);
                  return;
              }
              echo json_encode(['saved' => true, 'version' => hash('sha256', $notes)]);
              return;
          }
          $data = $this->CHAT->notes($chatId);
          if ($data === null) {
              http_response_code(404);
              echo json_encode(['error' => LANG['CHAT_NOTES_ERROR']]);
              return;
          }
          echo json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
      } catch (\Throwable $error) {
          error_log('Mara conversation notes: ' . $error->getMessage());
          http_response_code(500);
          echo json_encode(['error' => LANG['CHAT_NOTES_ERROR']]);
      }
  }

  public function memorydetails(): void
  {
      User::loggedIn();
      header('Content-Type: application/json; charset=utf-8');
      header('Cache-Control: no-store');
      $token = $_POST['token'] ?? '';
      $chatId = filter_var($_POST['chat_id'] ?? null, FILTER_VALIDATE_INT);
      $messageId = filter_var($_POST['message_id'] ?? null, FILTER_VALIDATE_INT);
      $presence = ($_POST['presence'] ?? '') === '1';
      if (!$chatId || $chatId < 1 || (!$presence && (!$messageId || $messageId < 1)) ||
          !is_string($token) || empty($_SESSION['chat_turn_csrf']) ||
          !hash_equals($_SESSION['chat_turn_csrf'], $token)) {
          http_response_code(403);
          echo json_encode(['error' => LANG['MEM_DETAIL_UNAVAILABLE']]);
          return;
      }
      session_write_close();
      try {
          echo json_encode($this->CHAT->memoryDetails($chatId, (int)$messageId, $presence),
                           JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
      } catch (\Throwable $error) {
          error_log('Mara memory details: ' . $error->getMessage());
          http_response_code(503);
          echo json_encode(['error' => LANG['MEM_DETAIL_UNAVAILABLE']], JSON_UNESCAPED_UNICODE);
      }
  }

  public function memorystatus(): void
  {
      User::loggedIn();
      header('Content-Type: application/json; charset=utf-8');
      header('Cache-Control: no-store');
      $jobId = $_POST['job_id'] ?? '';
      $modelId = filter_var($_POST['model_id'] ?? null, FILTER_VALIDATE_INT);
      $token = $_POST['token'] ?? '';
      if (!is_string($jobId) || strlen($jobId) > 256 || !$modelId || $modelId < 1 ||
          !is_string($token) || empty($_SESSION['chat_turn_csrf']) ||
          !hash_equals($_SESSION['chat_turn_csrf'], $token)) {
          http_response_code(403);
          echo json_encode(['text' => LANG['MEM_DIAG_UNAVAILABLE'], 'done' => true]);
          return;
      }
      try {
          $job = \mara\core\Memgine::job((int)User::id(), (int)$modelId, $jobId);
          $state = $job['status'] ?? '';
          $kind = $job['proposal']['kind'] ?? '';
          $types = ['profile' => LANG['MEM_DIAG_PROFILE'], 'context' => LANG['MEM_DIAG_CONTEXT'], 'project' => LANG['MEM_DIAG_PROJECT']];
          $label = match ($state) {
              'approved' => LANG['MEM_DIAG_SAVED'] . ': ' . ($types[$kind] ?? $kind),
              'review' => LANG['MEM_DIAG_REVIEW'],
              'skipped' => LANG['MEM_DIAG_SKIPPED'],
              'dismissed' => LANG['MEM_DIAG_DISMISSED'],
              'queued' => LANG['MEM_DIAG_QUEUED'],
              'conflict' => LANG['MEM_DIAG_CONFLICT'],
              default => LANG['MEM_DIAG_UNAVAILABLE'],
          };
          echo json_encode(['text' => $label, 'done' => $state !== 'queued'], JSON_UNESCAPED_UNICODE);
      } catch (\Throwable $error) {
          error_log('Mara memory diagnostics: ' . $error->getMessage());
          http_response_code(503);
          echo json_encode(['text' => LANG['MEM_DIAG_ERROR'], 'done' => true]);
      }
  }


  public function regenerate(): void
  {
      $this->turnAction('regenerate');
  }

  public function retry(): void
  {
      $this->turnAction('retry');
  }

  public function deleteturn(): void
  {
      $this->turnAction('delete');
  }

  public function editreply(): void
  {
      $this->turnAction('edit');
  }

  private function turnAction(string $action): void
  {
      User::loggedIn();
      header('Content-Type: application/json; charset=utf-8');
      header('Cache-Control: no-store');
      $token = $_POST['csrf_token'] ?? null;
      if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' ||
          strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) !== 'xmlhttprequest' ||
          !is_string($token) || empty($_SESSION['chat_turn_csrf']) ||
          !hash_equals($_SESSION['chat_turn_csrf'], $token)) {
          http_response_code(403);
          echo json_encode(['success' => false, 'error' => LANG['CHAT_TURN_ERROR']]);
          return;
      }
      try {
          $id = (int)($_POST['id'] ?? 0);
          if ($id <= 0) throw new \InvalidArgumentException('Invalid message ID.');
          $result = match ($action) {
              'regenerate' => $this->CHAT->regenerate($id, $_POST),
              'retry' => $this->CHAT->retry($id, $_POST),
              'edit' => $this->CHAT->editReply($id, $_POST),
              'delete' => $this->CHAT->deleteTurn($id),
          };
          if (empty($result['success']) && empty($result['error'])) {
              $result['error'] = LANG['CHAT_TURN_ERROR'];
          }
      } catch (\Throwable $error) {
          error_log('Mara chat turn action: '.$error->getMessage());
          http_response_code(500);
          $result = ['success' => false, 'error' => $error instanceof EmbeddingException
              ? $error->getMessage() : LANG['CHAT_TURN_ERROR']];
      }
      if (in_array($action, ['regenerate', 'retry'], true)) $result['tool_errors'] = \mara\core\ToolFeedback::current()['errors'];
      echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
  }

  public function __construct()
    {
      $this->CHAT = new Chat();
    }
/** Export only an owned conversation as a downloadable ShareGPT JSON dataset. */
public function exportchat(): void
{
    User::loggedIn();
    header('Cache-Control: private, no-store');
    try {
        $chatId = (int)($_GET['id'] ?? 0);
        $dataset = $this->CHAT->exportShareGpt($chatId);
        if ($dataset === null) {
            http_response_code(404);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'error' => 'A beszélgetés nem található vagy nem a tiéd.'], JSON_UNESCAPED_UNICODE);
            return;
        }
        $json = json_encode($dataset, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
        // Clear incidental whitespace from included PHP files before downloading.
        while (ob_get_level() > 0) {
            if (!ob_end_clean()) break;
        }
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: attachment; filename="mara-chat-'.$chatId.'-sharegpt.json"');
        echo $json;
        exit;
    } catch (\Throwable $error) {
        error_log('Mara conversation export: '.$error->getMessage());
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'error' => 'A beszélgetés exportálása sikertelen.'], JSON_UNESCAPED_UNICODE);
    }
}

/** Read only the signed-in user's active character state. */
public function emotionalstate(): void
{
    User::loggedIn();
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    try {
        $userId = (int)User::id();
        $modelId = (int)($_SESSION['model_id'] ?? 0);
        if ($userId <= 0 || $modelId <= 0) {
            echo json_encode(['success' => true, 'state' => null]);
            return;
        }
        $state = (new \mara\database\mEmotionalState())->get($userId, $modelId);
        echo json_encode(['success' => true, 'state' => $state]);
    } catch (\Throwable $error) {
        error_log('Emotional Ball display: '.$error->getMessage());
        echo json_encode(['success' => false, 'state' => null]);
    }
}

/**
 * Send chat message
 *
 * @access public
 * @return void
 */
public function sendmessage(): void
  {
    User::loggedIn();

    $stream = ($_POST['stream'] ?? '') === '1' && filter_var(
        App::get('model.parameters.stream_reply', true),
        FILTER_VALIDATE_BOOLEAN
    );
    $emit = null;
    if ($stream) {
        @ini_set('zlib.output_compression', '0');
        while (ob_get_level() > 0 && @ob_end_clean()) {
        }
        header('Content-Type: application/x-ndjson; charset=utf-8');
        header('X-Accel-Buffering: no');
        header('Cache-Control: no-store');
        ignore_user_abort(true);
        $emit = static function (array $event): void {
            echo json_encode($event, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR)."\n";
            flush();
        };
    } else {
        header('Content-Type: application/json; charset=utf-8');
    }

    try {
        $result = $this->CHAT->send($_POST, $emit === null ? null :
            static fn(string $text) => $emit(['delta' => $text]));
    } catch (\Throwable $error) {
        error_log('Mara chat: '.$error->getMessage());
        if (!$stream) http_response_code(500);
        $result = ['success' => false, 'error' => $stream ? LANG['CHAT_STREAM_INTERRUPTED'] :
            'Az üzenet feldolgozása sikertelen. Ellenőrizd a szerver naplóját.'];
    }

    $result['tool_errors'] = \mara\core\ToolFeedback::current()['errors'];

    if ($emit !== null) {
        $emit(['result' => $result]);
        return;
    }

    echo json_encode(
        $result,
        JSON_UNESCAPED_UNICODE
    );
  }
public function uploaddocument(): void
{
    User::loggedIn();
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $token = $_POST['csrf_token'] ?? null;
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !is_string($token) ||
        empty($_SESSION['chat_turn_csrf']) || !hash_equals($_SESSION['chat_turn_csrf'], $token)) {
        http_response_code(403);
        echo json_encode(['error' => LANG['CHAT_DOCUMENT_UPLOAD_ERROR']]);
        return;
    }

    session_write_close();
    try {
        $preview = ChatDocument::preview($_FILES['document'] ?? []);
        echo json_encode(['success' => true] + $preview, JSON_THROW_ON_ERROR);
    } catch (\RuntimeException $error) {
        http_response_code(422);
        echo json_encode(['error' => $error->getMessage()]);
    } catch (\Throwable $error) {
        error_log('Mara document preview: '.$error->getMessage());
        http_response_code(500);
        echo json_encode(['error' => LANG['CHAT_DOCUMENT_UPLOAD_ERROR']]);
    }
}

/** Upload image separately so Send never races the upload. */
public function uploadimage(): void
{
    User::loggedIn();
    header('Content-Type: application/json; charset=utf-8');
    try {
        echo json_encode($this->CHAT->uploadImage($_FILES['image'] ?? []), JSON_UNESCAPED_UNICODE);
    } catch (\Throwable $error) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => $error->getMessage()], JSON_UNESCAPED_UNICODE);
    }
}

/** Authenticated image delivery; uploaded files live outside the public directory. */
public function image(): void
{
    User::loggedIn();
    $file = $this->CHAT->imageFile('/chat_ajax/image?name='.(string)($_GET['name'] ?? ''));
    if ($file === null) { http_response_code(404); return; }
    // PHP includes can emit whitespace after closing tags. Never prepend it to binary data.
    while (ob_get_level() > 0) {
        if (!ob_end_clean()) { break; }
    }
    if (session_status() === PHP_SESSION_ACTIVE) { session_write_close(); }
    header('Content-Type: '.$file['mime']);
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    header('Content-Length: '.filesize($file['path']));
    readfile($file['path']);
    exit;
}

/**
 * Set new chat
 *
 * @access public
 * @return void
 */
public function newchat(): void
  {
    User::loggedIn();
    header('Content-Type: application/json; charset=utf-8');

    if (
        ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' ||
        strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''))
            !== 'xmlhttprequest'
    ) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => LANG['CHAT_ERROR_START']]);
        return;
    }

    echo json_encode(
        $this->CHAT->start(),
        JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
    );
  }
/**
 * Change chat
 *
 * @access public
 * @return void
 */
  public function changechat(): void
  {
    User::loggedIn();

    header('Content-Type: application/json; charset=utf-8');

    $chatId = (int)($_POST['id'] ?? 0);
    $html = $this->CHAT->change($chatId);

    if ($html === null)
      {
        echo json_encode(['success' => false]);
        return;
      }

    echo json_encode([
      'success' => true,
      'chat_id' => $chatId,
      'messages' => $html
    ]);
  }
/**
 * Rename chat
 *
 * @access public
 * @return void
 */
public function renamechat(): void
  {
    User::loggedIn();

    header('Content-Type: application/json; charset=utf-8');

    $chatId = (int)($_POST['id'] ?? 0);
    $name = trim((string)($_POST['name'] ?? ''));

    $success = $chatId > 0 && $name !== ''
        && $this->CHAT->rename($chatId, $name);

    echo json_encode([
      'success' => $success,
      'chat_id' => $chatId,
      'name'    => $name
    ], JSON_UNESCAPED_UNICODE);
  }
/**
 * Delete chat
 *
 * @access public
 * @return void
 */
public function deletechat(): void
  {
    User::loggedIn();

    header('Content-Type: application/json; charset=utf-8');

    $chatId = (int)($_POST['id'] ?? 0);
    $wasActive = (int)($_SESSION['chat_id'] ?? 0) === $chatId;

    $success = $chatId > 0
        && $this->CHAT->delete($chatId);

    echo json_encode([
      'success' => $success,
      'chat_id' => $chatId,
      'was_active' => $wasActive
    ]);
  }
/**
 * get user rating data
 *
 * @access public
 * @return void
 */
public function getUserRating(): void
  {
    User::loggedIn();

    header('Content-Type: application/json; charset=utf-8');

    $messageId = (int)($_POST['id'] ?? 0);

    if ($messageId <= 0)
      {
        echo json_encode([
          'success' => false
        ]);
        return;
      }

    $rating = $this->CHAT->getUserRating($messageId);
    $html   = $this->CHAT->renderRating($rating);

    echo json_encode([
      'success' => true,
      'html' => $html
    ]);
  }  
}
