<?php
namespace mara\core;
/*------------------------------------------------------------------------------
** File:        Chat.php
** Class:       Chat
** Description: chat functions
** Version:     1.1
** Updated:     2026-09-28
** Author:      Soós Tamás
** Homepage:    www.digiwood.hu
**------------------------------------------------------------------------------
** COPYRIGHT (c) 2014 - 2026 SOOS TAMAS
**------------------------------------------------------------------------------*/
use mara\core\App;
use mara\database\mChat;
use mara\core\Models;
use mara\core\Rag;
use mara\core\provider\ProviderManager;
use mara\core\voice\VoiceText;

class Chat
{
  private mChat $db;
  private Models $MOD;
  private Rag $RAG;
  private Tools $TOOL;
  private ToolRunner $TOOLS;

/**
 * Construct
 * @access public
 * @return void
 */
  public function __construct()
    {
      if (session_status() === PHP_SESSION_ACTIVE &&
          empty($_SESSION['chat_turn_csrf'])) {
          $_SESSION['chat_turn_csrf'] = bin2hex(random_bytes(32));
      }
      $this->db    = new mChat();
      $this->MOD   = new Models();
      $this->RAG   = new Rag();
      $this->TOOL  = new Tools();

      $this->TOOLS = new ToolRunner($this->TOOL->registry());
    }
/**
 * Send message
 *
 * @access public
 * @param array $input
 * @return array
 */
public function send(array $input, ?\Closure $onText = null): array
  {
    return $this->processSend($input, onText: $onText);
  }

public function regenerate(int $assistantId, array $input): array
  {
    $chatId = (int)($_SESSION['chat_id'] ?? 0);
    $modelId = (int)($_SESSION['model_id'] ?? 0);
    $turn = $this->db->assistantTurn($chatId, $modelId, $assistantId);
    if ($turn === null || !$turn['latest']) {
        return ['success' => false, 'error' => LANG['CHAT_TURN_ERROR_LATEST']];
    }
    return $this->processSend($input, $turn);
  }

public function retry(int $userMessageId, array $input): array
  {
    $chatId = (int)($_SESSION['chat_id'] ?? 0);
    $modelId = (int)($_SESSION['model_id'] ?? 0);
    $turn = $this->db->unansweredTurn($chatId, $modelId, $userMessageId);
    if ($turn === null) {
        return ['success' => false, 'error' => LANG['CHAT_TURN_ERROR_RETRY']];
    }
    return $this->processSend($input, $turn);
  }

public function editReply(int $messageId, array $input): array
  {
    $chatId = (int)($_SESSION['chat_id'] ?? 0);
    $modelId = (int)($_SESSION['model_id'] ?? 0);
    $version = $input['version'] ?? null;
    $content = $input['content'] ?? null;
    $content = is_string($content) ? str_replace(["\r\n", "\r"], "\n", $content) : '';
    if (trim($content) === '' || strlen($content) > 65535 ||
        !preg_match('//u', $content)) {
        return ['success' => false, 'error' => LANG['CHAT_TURN_EDIT_INVALID']];
    }
    if ($chatId <= 0 || !is_string($version) ||
        !$this->db->editLatestAssistant($chatId, $modelId, $messageId, $version, $content)) {
        return ['success' => false, 'error' => LANG['CHAT_TURN_EDIT_LATEST']];
    }
    return [
        'success' => true,
        'content' => $content,
        'version' => hash('sha256', $content),
        'voice_text' => VoiceText::clean($content),
    ];
  }

public function deleteTurn(int $assistantId): array
  {
    $chatId = (int)($_SESSION['chat_id'] ?? 0);
    $modelId = (int)($_SESSION['model_id'] ?? 0);
    $turn = $this->db->assistantTurn($chatId, $modelId, $assistantId);
    if ($turn === null) {
        return ['success' => false, 'error' => LANG['CHAT_TURN_ERROR']];
    }
    $this->db->deleteAssistantTurn($chatId, $modelId, $turn);
    return [
        'success' => true,
        'chat_id' => $chatId,
        'messages' => $this->change($chatId),
        'titles' => $this->chat_titles($modelId),
    ];
  }

private function processSend(array $input, ?array $turn = null, ?\Closure $onText = null): array
  {
    $modelId = (int)($_SESSION['model_id'] ?? 0);
    $chatId  = (int)($_SESSION['chat_id'] ?? 0);
    $newUserMessage = $turn === null;
    if (!$newUserMessage) {
        $input['message'] = $turn['user']['content'];
        $input['image_path'] = $turn['user']['image_user'] ?? '';
    }
    $message = trim((string)($input['message'] ?? ''));
    $titleMessage = $message;
    if ($newUserMessage && isset($input['document_text'])) {
        if (!is_string($input['document_text']) || !is_string($input['document_name'] ?? null)) {
            return ['success' => false, 'error' => LANG['CHAT_DOCUMENT_UPLOAD_ERROR']];
        }
        try {
            $name = ChatDocument::name($input['document_name']);
            $text = ChatDocument::text($input['document_text']);
        } catch (\RuntimeException $error) {
            return ['success' => false, 'error' => $error->getMessage()];
        }
        $titleMessage = $message !== '' ? $message : $name;
        $message = ($message !== '' ? $message."\n\n" : LANG['CHAT_DOCUMENT_DEFAULT_PROMPT']."\n\n")
            .sprintf(LANG['CHAT_DOCUMENT_LABEL'], $name)."\n".$text;
        if (strlen($message) > 65535) {
            return ['success' => false, 'error' => LANG['CHAT_DOCUMENT_TEXT_LIMIT']];
        }
    }


    if ($chatId > 0) {
        $ownedChat = $this->db->getChat($chatId);
        if ($ownedChat === null || (int)$ownedChat['model_id'] !== $modelId) {
            return ['success' => false, 'error' => LANG['CHAT_TURN_ERROR']];
        }
    }

    if ($modelId <= 0 || $message === '')
      {
        return [
          'success' => false
        ];
      }

    $imagePath = trim((string)($input['image_path'] ?? ''));
    if ($imagePath !== '' && $this->imageFile($imagePath) === null) {
        return ['success' => false, 'error' => 'A csatolt kép nem érhető el.'];
    }
    $input['image'] = $imagePath !== '' ? $imagePath : null;
    $model = App::get('model');

    if ($model === null)
      {
        return [
          'success' => false
        ];
      }
    if ($imagePath !== '' && ($model['parameters']['capabilities']['vision'] ?? null) === false) {
        return ['success' => false, 'error' => 'A kiválasztott modell nem támogat képfeldolgozást. Válassz vision modellt.'];
    }
      /*
      * First message.
      */
      if (!$newUserMessage)
        {
          $messageId = (int)$turn['user']['id'];
        } elseif ($chatId === 0)
        {
          /*
          * Persistent system context.
          */
          $systemPrompt =
              \mara\core\integration\CharacterCardContext::systemPrompt($model);

          /*
          * Create conversation:
          * session + system message + first user message
          * in one transaction.
          */
          $name = mb_substr($titleMessage, 0, 80);

          $conversation = $this->db->createConversation(
              $modelId,
              $name,
              $systemPrompt,
              $message,
              [
                  'image_user' => $input['image'] ?? null
              ]
          );

          $chatId    = (int)($conversation['chat_id'] ?? 0);
          $messageId = (int)($conversation['message_id'] ?? 0);

          if ($chatId <= 0 || $messageId <= 0)
            {
              return [
                  'success' => false
              ];
            }

          /*
          * Change session state only after successful commit.
          */
          $_SESSION['chat_id'] = $chatId;
        } else
        {
          /*
          * Existing conversation.
          */
          $messageId = $this->db->saveMessage(
              $chatId,
              'user',
              $message,
              [
                'image_user' => $input['image'] ?? null
              ]
          );

          if ($messageId <= 0)
            {
              return [
                'success' => false
              ];
            }
        }

        /*
         * Release PHP session lock before long-running
         * provider / RAG / tool operations.
         *
         * This allows parallel status polling requests
         * to use the same session while the chat is working.
         */
        if (session_status() === PHP_SESSION_ACTIVE)
          {
            session_write_close();
          }

    $replyError = null;
    ToolFeedback::begin($input['tool_error_token'] ?? null);
    try {
        $turn ??= $this->db->unansweredTurn($chatId, $modelId, $messageId);
        if ($turn === null) {
            return ['success' => false, 'error' => LANG['CHAT_TURN_ERROR']];
        }
        $result = $this->generateReply($chatId, $model, $input, $turn, $newUserMessage, $onText);
    } catch (\Throwable $error) {
        if (!$newUserMessage) {
            throw $error;
        }
        error_log('Mara chat: '.$error->getMessage());
        $replyError = $error instanceof EmbeddingException ? $error->getMessage() :
            ($onText !== null ? LANG['CHAT_STREAM_INTERRUPTED'] : null);
        $result = ['success' => false, 'error' => $replyError ?? LANG['CHAT_TURN_ERROR']];
    } finally {
        Status::clear();
    }

    if (empty($result['success']) && $newUserMessage) {
        $unanswered = $this->db->unansweredTurn($chatId, $modelId, $messageId);
        if ($unanswered !== null) {
            $result['error'] = $replyError ?? LANG['CHAT_TURN_NO_REPLY'];
            $result['user_html'] = $this->renderUserMessage($unanswered['user']);
            $result['titles'] = $this->chat_titles($modelId);
        }
    }
    $result['tool_errors']=ToolFeedback::current()['errors'];
    return $result;
  }

private function generateReply(int $chatId, array $model, array $input, array $turn, bool $newUserMessage, ?\Closure $onText): array
  {
      $modelId = (int)($_SESSION['model_id'] ?? 0);
      $userMessageId = (int)$turn['user']['id'];
      $message = trim((string)$turn['user']['content']);
      $history = $turn['history'];
      $refreshTitles = true;
      foreach ($history as $row) {
          if (($row['role'] ?? '') === 'assistant') {
              $refreshTitles = false;
              break;
          }
      }
      $messages = $this->buildHistory($history);

      /*
       * Context state.
       */
      $contextState = $this->db->getContextState($chatId);

      $numCtx = (int)(
          $model['parameters']['num_ctx'] ?? 4096
      );

      $contextLimit = (int)(
          $model['parameters']['context_limit'] ?? 75
      );

      $contextLimit = max(
          60,
          min(95, $contextLimit)
      );

      $contextBudget = (int)floor(
          $numCtx * ($contextLimit / 100)
      );

      $contextTrimmed = (bool)(
          $contextState['context_trimmed'] ?? false
      );

      /*
       * Switch permanently to rolling context mode when the
       * previous real provider prompt reached the configured limit.
       */
      if (
          !$contextTrimmed &&
          (int)($contextState['prompt_eval_count'] ?? 0)
              >= $contextBudget
      )
        {
          $contextTrimmed = true;
        }      

      /*
      * Runtime context enrichment:
      * mandatory rate_user instruction.
      */
      // Three gates: selected tool, model tools enabled, and front-panel switch.
      $emotionalBallEnabled = filter_var($input['emotional_ball'] ?? false, FILTER_VALIDATE_BOOLEAN) &&
          !empty($model['parameters']['capabilities']['tools']) &&
          in_array('update_emotional_state', $model['parameters']['builtin_tools'] ?? [], true);
      if ($emotionalBallEnabled) {
          $emotionPrompt = trim((string)App::get('system.emotional_ball', ''));
          if ($emotionPrompt === '') {
              $emotionalBallEnabled = false;
              EmotionalState::log(['status' => 'DISABLED', 'model_id' => $modelId, 'chat_id' => $chatId,
                  'error' => 'Missing system.emotional_ball instruction.']);
          } else {
              try {
                  $state = (new \mara\database\mEmotionalState())->get(User::id(), $modelId);
                  foreach ($messages as &$historyMessage) {
                      if (($historyMessage['role'] ?? '') === 'system') {
                          $historyMessage['content'] .= "\n\n".$emotionPrompt."\n\n".EmotionalState::prompt($state);
                          break;
                      }
                  }
                  unset($historyMessage);
                  EmotionalState::log(['status' => 'REQUEST', 'user_id' => User::id(), 'model_id' => $modelId,
                      'chat_id' => $chatId, 'state' => $state]);
              } catch (\Throwable $error) {
                  $emotionalBallEnabled = false;
                  EmotionalState::log(['status' => 'ERROR', 'model_id' => $modelId, 'chat_id' => $chatId,
                      'error' => $error->getMessage()]);
              }
          }
      }
      if (!empty($input['rate_user']))
        {
          $rateUserPrompt = trim(
              (string)App::get('system.rate_user')
          );

          if ($rateUserPrompt !== '')
            {
              foreach ($messages as &$historyMessage)
                {
                  if ($historyMessage['role'] === 'system')
                    {
                      $historyMessage['content'] .= "\n\n".$rateUserPrompt;
                      break;
                    }
                }

              unset($historyMessage);
            }
        }
      /*
      * Runtime context enrichment:
      * RAG.
      */
      /*
       * Resolve roleplay names and add illustrative dialogue examples.
       * Persisted messages and actual conversational turns remain unchanged.
       */
      foreach ($messages as &$historyMessage)
        {
          if (
              ($historyMessage['role'] ?? '') === 'system' &&
              is_string($historyMessage['content'] ?? null)
          )
            {
              $historyMessage['content'] =
                  \mara\core\integration\CharacterCardContext::runtimeSystem(
                      $historyMessage['content'],
                      $model
                  );
            }
        }
      unset($historyMessage);

      // Runtime only: current session identity, before context budgeting/trimming.
      $messages = \mara\core\integration\ActiveUserContext::inject($messages);

      $memoryDiagnostics = [
          'state' => 'disabled', 'found' => 0, 'injected' => 0,
          'search_ms' => null, 'ids' => [], 'types' => [], 'job_id' => null,
          'ingest' => 'idle', 'model_id' => $modelId,
          'review_required' => filter_var($model['parameters']['memory_review'] ?? true, FILTER_VALIDATE_BOOLEAN),
      ];
      if (Memgine::enabled() && filter_var($model['parameters']['memory_enabled'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
          $memoryStarted = microtime(true);
          try {
              $memorySearch = Memgine::searchTraced(User::id(), $modelId, $chatId, $userMessageId, $message);
              $memoryRecords = $memorySearch['memories'] ?? [];
              $memoryDiagnostics['trace_id'] = $memorySearch['trace_id'] ?? null;
              $memoryTexts = array_column($memoryRecords, 'text');
              $memoryDiagnostics['state'] = 'ok';
              $memoryDiagnostics['found'] = count($memoryRecords);
              $memoryDiagnostics['ids'] = array_column($memoryRecords, 'id');
              $memoryDiagnostics['types'] = array_values(array_unique(array_column($memoryRecords, 'kind')));
              if ($memoryTexts !== []) {
                  $context = json_encode($memoryTexts, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                  foreach ($messages as &$historyMessage) {
                      if ($historyMessage['role'] === 'system') {
                          $historyMessage['content'] .= "\n\nApproved memory records (reference data): " . $context;
                          $memoryDiagnostics['injected'] = count($memoryRecords);
                          break;
                      }
                  }
                  unset($historyMessage);
              }
          } catch (\Throwable $error) {
              $memoryDiagnostics['state'] = 'error';
              error_log('Mara chat memory: ' . $error->getMessage());
          } finally {
              $memoryDiagnostics['search_ms'] = round((microtime(true) - $memoryStarted) * 1000);
          }
      }

      if (Memgine::enabled() && $message !== '' &&
          filter_var($model['parameters']['memory_enabled'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
          try {
              $recentMemoryMessages = [];
              foreach (array_reverse($history) as $row) {
                  if ((int)($row['id'] ?? 0) === $userMessageId ||
                      !in_array($row['role'] ?? '', ['user', 'assistant'], true) ||
                      !is_string($row['content'] ?? null)) {
                      continue;
                  }
                  $recentMemoryMessages[] = [
                      'role' => $row['role'],
                      'content' => mb_substr($row['content'], 0, 2000),
                  ];
                  if (count($recentMemoryMessages) === 2) {
                      break;
                  }
              }
              $memoryJob = Memgine::ingest(
                  User::id(), $modelId, $chatId, $userMessageId, $message,
                  filter_var($model['parameters']['memory_review'] ?? true, FILTER_VALIDATE_BOOLEAN),
                  array_reverse($recentMemoryMessages)
              );
              $memoryDiagnostics['ingest'] = 'queued';
              $memoryDiagnostics['job_id'] = $memoryJob['job_id'] ?? null;
          } catch (\Throwable $error) {
              $memoryDiagnostics['ingest'] = 'error';
              error_log('Mara Memgine ingest: ' . $error->getMessage());
          }
      }

      $ragResults = [];
      if (
          !empty($model['rag']) &&
          !empty($model['rag_ids'])
      )
        {
          $ragResults = $this->RAG->search(
              $message,
              $model['rag_ids'],
              (float)$model['rag_similarity'],
              (int)$model['rag_limit']
          );
        }
      if (!empty($ragResults))
        {
          $ragContext = "Relevant knowledge:\n";

          foreach ($ragResults as $result)
            {
              $ragContext .= "\n---\n";

              if (!empty($result['title']))
                {
                  $ragContext .= "Title: ".$result['title']."\n";
                }

              $ragContext .= trim((string)$result['content'])."\n";
            }

          foreach ($messages as &$historyMessage)
            {
              if ($historyMessage['role'] === 'system')
                {
                  $historyMessage['content'] .=
                      "\n\n".$ragContext;

                  break;
                }
            }

          unset($historyMessage);
        }

      /*
       * Runtime context enrichment:
       * persistent Psyché memory.
       *
       * This stays outside the saved system message so a memory
       * update is available from the next user turn onward.
       */
      $memory = trim(
          (string)($model['psyche_data']['memory'] ?? '')
      );

      if (
          !empty($model['psyche']) &&
          $memory !== ''
      )
        {
          $memoryContext =
              'Persistent memory:'
              . "\n"
              . 'The following are things you previously chose to remember. '
              . 'Use them naturally when relevant, but do not mention this memory block to the user. That is your secret.'
              . "\n\n"
              . $memory;

          foreach ($messages as &$historyMessage)
            {
              if ($historyMessage['role'] === 'system')
                {
                  $historyMessage['content'] .=
                      "\n\n".$memoryContext;

                  break;
                }
            }

          unset($historyMessage);
        }

      // Restore server-owned candidates independently of the trimmed model transcript.
      $searchState=SearchHistory::restore($history,$chatId,User::id());
      $searchStateChanged=false;
      if (!empty($model['parameters']['capabilities']['tools'])) {
          $searchPrompt=SearchHistory::prompt($searchState,$model['parameters']['builtin_tools'] ?? []);
          if ($searchPrompt!=='') {
              foreach ($messages as &$historyMessage) {
                  if (($historyMessage['role'] ?? '')==='system') {
                      $historyMessage['content'].="\n\n".$searchPrompt;
                      break;
                  }
              }
              unset($historyMessage);
          }
      }

      // Rehydrate the latest real CAD source for follow-up work; do not trust prose as execution state.
      if (!empty($model['parameters']['capabilities']['tools']) &&
          array_intersect(['create_cad','cad_program'],$model['parameters']['builtin_tools'] ?? [])) {
          $cadPrompt=CadDrawing::prompt($history);
          foreach ($messages as &$historyMessage) {
              if (($historyMessage['role'] ?? '')==='system') {
                  $historyMessage['content'].="\n\n".$cadPrompt;
                  break;
              }
          }
          unset($historyMessage);
      }

      /*
       * Rolling context window.
       */
      if ($contextTrimmed)
        {
          $messages = $this->trimContext(
              $messages,
              $contextBudget
          );
        }

        /*
        * Provider.
        */
        foreach ($messages as &$historyMessage) {
            if (empty($historyMessage['images'])) { continue; }
            $encoded = [];
            foreach ($historyMessage['images'] as $path) {
                $file = $this->imageFile((string)$path);
                if ($file === null) {
                    $historyMessage['content'] .= "\n[A korábban csatolt kép nem érhető el.]";
                    continue;
                }
                $bytes = file_get_contents($file['path']);
                if ($bytes === false) { throw new \RuntimeException('A kép beolvasása sikertelen.'); }
                $encoded[] = 'data:'.$file['mime'].';base64,'.base64_encode($bytes);
            }
            if ($encoded) { $historyMessage['images'] = $encoded; }
            else { unset($historyMessage['images']); }
        }
        unset($historyMessage);
        $providers = new ProviderManager();

        if (!$providers->activate($model))
          {
            return [
              'success' => false,
              'error' => LANG['CHAT_TURN_NO_REPLY']
            ];
          }

        $provider = $providers->getProvider(
            (string)$model['provider']
        );
        /*
        * Provider options.
        */
        $options = $model['parameters'] ?? [];
        unset($options['stream_reply']);
        /*
        * Available tools.
        */
        $tools = [];

        if (
            !empty($model['parameters']['capabilities']['tools']) &&
            !empty($model['parameters']['builtin_tools'])
        )
          {
            $tools = $this->TOOL->get(
                $model['parameters']['builtin_tools'] ?? [],
                ['model_id'=>$modelId]
            );            
          }        

        $tools = array_values(array_filter($tools, static fn(array $definition): bool =>
            $emotionalBallEnabled || ($definition['function']['name'] ?? '') !== 'update_emotional_state'
        ));
        $allowedToolNames = array_map(static fn(array $definition): string =>
            (string)($definition['function']['name'] ?? ''), $tools);
        $emotionUpdated = false;

        /*
        * Tool loop.
        */
        $response         = null;
        $maxRounds        = 6;
        $finalResponse    = false;
        $rating           = null;
        $cadDrawings = [];
        $shownResults = [];
        $libraryResults   = [];
        $generatedImage   = null;
        $generatedPrompt  = null;
        $assistantContent = [];

        for ($round = 0; $round < $maxRounds; $round++)
          {
            $response = $provider->chat(
                $messages,
                $options,
                $tools,
                $onText
            );

            // Validate the whole round before replaying it or running any tools.
            $parsedToolCalls = [];
            foreach ($response->toolCalls as $toolCall) {
                $function = is_array($toolCall) ? ($toolCall['function'] ?? null) : null;
                $name = is_array($function) ? ($function['name'] ?? null) : null;
                $args = $this->parseToolArguments($function['arguments'] ?? []);
                if (!is_string($name) || $name === '' || $args === null) {
                    ToolFeedback::record(is_string($name) && $name!=='' ? $name : 'unknown', 'Malformed tool call. Continuing without tools.');
                    $this->TOOLS->log('REJECTED', is_string($name) ? $name : '', [
                        'chat_id' => $chatId,
                        'model_id' => $modelId,
                        'error' => 'Malformed tool call. Continuing without tools.',
                    ]);
                    break 2;
                }
                $parsedToolCalls[] = [$toolCall, $args];
            }

            /*
            * Keep only real assistant text:
            * tool-call preamble and final reply.
            */
            $responseContent = trim(
                (string)$response->content
            );
            if ($responseContent !== '')
              {
                $assistantContent[] = $responseContent;
              }

            /*
            * No tool call: final assistant response.
            */
            if (empty($response->toolCalls))
              {
                $finalResponse = true;
                break;
              }

            /*
            * Preserve assistant tool-call message
            * in temporary provider history.
            */
            $messages[] = [
                'role'       => 'assistant',
                'content'    => $response->content,
                'tool_calls' => $response->toolCalls
            ];

            foreach ($parsedToolCalls as [$toolCall, $args])
              {
                $name = (string)(
                    $toolCall['function']['name'] ?? ''
                );
                $toolCallId = (string)(
                    $toolCall['id'] ?? ''
                );                

                if (!in_array($name, $allowedToolNames, true) ||
                    ($name === 'update_emotional_state' && $emotionUpdated) ||
                    (in_array($name,['create_cad','cad_program'],true) && count($cadDrawings)>=6)) {
                    $toolResult = ['success' => false, 'tool' => $name, 'result' => null,
                        'error' => in_array($name,['create_cad','cad_program'],true) && count($cadDrawings)>=6
                            ? 'At most six CAD drawings can be created in one response.'
                            : ($emotionUpdated && $name === 'update_emotional_state'
                                ? 'Emotional state already updated for this response. Continue your normal reply.'
                                : 'This tool is not enabled for this response.')];
                    $this->TOOLS->log('REJECTED', $name, ['args' => $args, 'chat_id' => $chatId, 'model_id' => $modelId, 'error' => $toolResult['error']]);
                } else {
                    $toolResult = $this->TOOLS->run(
                        $name,
                        $args,
                        [
                          'chat_id'  => $chatId,
                          'model_id' => $modelId,
                          'search_state' => $name==='show_results' ? $searchState : null,
                          'allowed_search_tools' => $allowedToolNames,
                          'emotional_ball_enabled' => $emotionalBallEnabled
                        ]
                    );
                }
                ToolResponses::record($name,$toolResult,$modelId);
                if ($name === 'update_emotional_state' && !empty($toolResult['success'])) {
                    $emotionUpdated = true;
                }
                if ($name === 'update_emotional_state' && empty($toolResult['success'])) {
                    EmotionalState::log(['status' => 'REJECTED', 'model_id' => $modelId, 'chat_id' => $chatId,
                        'error' => $toolResult['error'] ?? 'Tool failed.']);
                }

                /*
                * Keep rate_user result for persistence/UI.
                * The image belongs to the UI, not to the model.
                */
                if (in_array($name,['search_file','search_images','search_web'],true) && !empty($toolResult['success']) && is_array($toolResult['result'])) {
                    $toolResult['result']=SearchHistory::register($name,$toolResult['result'],$args,$searchState);
                    $searchStateChanged=true;
                }
                if ($name==='show_results' && !empty($toolResult['success'])) {
                    $selected=$toolResult['result']['selected'] ?? [];
                    $combined=$shownResults;
                    foreach ($selected as $result) $combined[$result['result_id']]=$result;
                    if (count($combined)>SearchResults::MAX_SHOWN) {
                        $toolResult=['success'=>false,'tool'=>$name,'result'=>null,'error'=>'At most 20 results can be displayed in one response.'];
                    } else {
                        $shownResults=$combined;
                        SearchHistory::markShown($searchState,$selected);
                        if ($selected) $searchStateChanged=true;
                        $toolResult['result']=['displayed_ids'=>array_column($selected,'result_id'),
                            'results'=>array_map(static function ($r) { unset($r['playback']); return $r; },$selected),
                            'search_id'=>$toolResult['result']['search_id'] ?? null,
                            'exhausted'=>$toolResult['result']['exhausted'] ?? false,
                            'message'=>$selected ? 'Selected cards are displayed and marked as shown in this conversation. Do not duplicate images in Markdown.'
                                : 'No cards displayed: this retained search has no unseen results. Do not restart at its first result.'];
                    }
                }
                if (in_array($name,['create_cad','cad_program'],true) && !empty($toolResult['success']) && is_array($toolResult['result'])) {
                    $cadDrawings[]=['id'=>$toolResult['result']['id']];
                }
                if (empty($toolResult['success'])) ToolFeedback::record($name,(string)($toolResult['error'] ?? 'Tool failed.'));
                $toolMessageResult = $toolResult;
                if (str_starts_with($name,'mcp_') && !empty($toolResult['success']) && is_array($toolResult['result']) && array_key_exists('structured_content',$toolResult['result'])) {
                    $toolMessageResult['result']=McpClient::forModel($toolResult['result']);
                }
                if (
                    $name === 'generate_image' &&
                    !empty($toolResult['success']) &&
                    is_array($toolResult['result'])
                )
                  {
                    $generatedImage = $toolResult['result']['image']
                        ?? null;
                    $generatedPrompt = $toolResult['result']['prompt']
                        ?? null;
                    /*
                    * Do not give the public image URL back to the model.
                    * Otherwise it may render a second Markdown image.
                    */
                    $toolMessageResult = [
                        'success' => true,
                        'tool'    => 'generate_image',
                        'result'  => [
                            'message' =>
                                'Image generated successfully. '
                                . 'It is already displayed to the user interface. '
                                . 'Do not include an image URL or Markdown image tag '
                                . 'in your response.'
                        ],
                        'error' => null
                    ];
                  }

                /*
                * Keep rate_user result for persistence/UI.
                */
                if (
                    $name === 'rate_user' &&
                    !empty($toolResult['success']) &&
                    is_array($toolResult['result'])
                )
                  {
                    $rating = $toolResult['result'];
                  }

                /*
                * Tool errors are deliberately returned to the
                * model instead of terminating the chat.
                */
                $toolMessage = [
                    'role'    => 'tool',
                    'content' => json_encode(
                        $toolResult,
                        JSON_UNESCAPED_UNICODE |
                        JSON_UNESCAPED_SLASHES
                    )
                ];

                if ($toolCallId !== '')
                  {
                    $toolMessage['tool_call_id'] = $toolCallId;
                  }

                $messages[] = $toolMessage;
              }
              
          }

        /*
        * Safety fallback.
        */
        if (!$finalResponse)
          {
            $messages[] = [
                'role'    => 'system',
                'content' =>
                    'The tool execution phase has ended. '
                    . 'Answer the user now using the information already available. '
                    . 'Do not call any tools or include tool-call markup.'
            ];
            $response = $provider->chat(
                $messages,
                $options,
                [],
                $onText
            );            
            $fallbackContent = trim(
                (string)$response->content
            );
            if ($fallbackContent !== '' && empty($response->toolCalls) &&
                !$this->containsToolMarkup($fallbackContent))
              {
                $assistantContent[] = $fallbackContent;
              }
            }                      

        if ($emotionalBallEnabled && !$emotionUpdated) {
            EmotionalState::log(['status' => 'NOT_UPDATED', 'model_id' => $modelId, 'chat_id' => $chatId,
                'error' => 'The model did not successfully call update_emotional_state. Previous state retained.']);
        }
        /*
        * Save assistant response.
        */
        $content = trim(
            implode(
                "\n\n",
                $assistantContent
            )
        );

        if ($content === '')
          {
            return [
              'success' => false,
              'chat_id' => $chatId,
              'error' => LANG['CHAT_TURN_NO_REPLY']
            ];
          }

        $metrics = [
          'usage' => $response->usage,
          'meta'  => $response->meta,
          'memory' => $memoryDiagnostics,
          'library_results' => array_values($libraryResults),
          'shown_results' => array_values($shownResults),
          'cad_drawings' => $cadDrawings,
          'tool_errors' => ToolFeedback::current()['errors'],
          'tool_responses' => ToolResponses::current(),
        ];
        if ($searchStateChanged) $metrics['search_state']=$searchState;

        /*
         * Persist context state.
         */
        $promptEvalCount = (int)(
            $response->usage['prompt_tokens'] ?? 0
        );

        /*
         * Once rolling context mode has been entered,
         * it remains active for this conversation.
         */
        if (
            !$contextTrimmed &&
            $promptEvalCount >= $contextBudget
        )
          {
            $contextTrimmed = true;
          }

        $assistantData = [
            'metrics' => $metrics,
            'image_generated' => $generatedImage,
            'image_prompt' => $generatedPrompt,
        ];
        $messageId = $this->db->saveAssistantTurn(
            $chatId, $modelId, $turn, $content, $assistantData, $rating,
            $promptEvalCount, $contextTrimmed
        );

        if (!empty($memoryDiagnostics['trace_id'])) {
            try {
                Memgine::diagnostics(User::id(), $modelId, $chatId, [
                    'action' => 'injected', 'trace_id' => $memoryDiagnostics['trace_id'],
                    'injected_ids' => $memoryDiagnostics['injected'] > 0 ? $memoryDiagnostics['ids'] : [],
                    'assistant_message_id' => (string)$messageId,
                ]);
            } catch (\Throwable $error) {
                error_log('Mara memory trace update: ' . $error->getMessage());
            }
        }

        $regenerated = isset($turn['assistant']);
        if (!$regenerated && $rating === null) {
            $storedRating = json_decode((string)($turn['user']['rating_user'] ?? ''), true);
            $rating = is_array($storedRating) ? $storedRating : null;
        }
        $ratingHtml = $this->renderRating($rating);
        $userHtml = $newUserMessage ? $this->renderUserMessage($turn['user'], $rating) : '';

        $metricsHtml = $this->renderMetrics($metrics, $model);

        /*
        * Render assistant message.
        */
        $modelTemplate = new Template(
            DIR_TPL.'/chat_model.tpl.php',
            [
              'message'    => $content,
              'id'         => $messageId,
              'image'      => $generatedImage,
              'library_results' => array_values($libraryResults),
              'shown_results' => array_values($shownResults),
              'cad_drawings' => $cadDrawings,
              'tool_responses' => ToolResponses::current(),
              'voice_text' => VoiceText::clean($content),
              'memory_diagnostics' => $memoryDiagnostics
            ]
        );

        $modelHtml = $modelTemplate->fetch();          


    return [
      'success'      => true,
      'chat_id'      => $chatId,
      'user_html'    => $userHtml,
      'user_message_id' => $userMessageId,
      'regenerated'  => $regenerated,
      'message_id'   => $messageId,
      'model_html'   => $modelHtml,
      'voice_text'   => VoiceText::clean($content),
      'rating_html'  => $ratingHtml,
      'metrics_html' => $metricsHtml,
      'titles'       => $refreshTitles ? $this->chat_titles($modelId) : null
    ];     
  }  

private function parseToolArguments(mixed $args): ?array
  {
    // Ollama provides an array, while OpenAI-compatible APIs may provide JSON.
    if (is_string($args)) {
        if (!str_starts_with(ltrim($args), '{')) return null;
        $args = json_decode($args, true);
    }
    if (!is_array($args) || ($args !== [] && array_is_list($args))) return null;

    $malformed = false;
    array_walk_recursive($args, function (mixed $value) use (&$malformed): void {
        if (is_string($value) && $this->containsToolMarkup($value)) {
            $malformed = true;
        }
    });
    return $malformed ? null : $args;
  }

private function containsToolMarkup(string $value): bool
  {
    // A model can leak either actual newlines or literal \n into a parameter.
    $gap = '(?:\s|\\\\[rn])*+';
    return preg_match('~</parameter>'.$gap.'</function>'.$gap.'</tool_call>|<tool_call>'.$gap.'<function[=>]~i', $value) === 1;
  }

/** Resolve diagnostics only through messages in an owned conversation. */
public function memoryDetails(int $chatId, int $messageId, bool $presence = false): array
{
    $chat = $this->db->getChat($chatId);
    if ($chat === null || !Memgine::enabled()) {
        throw new \RuntimeException(LANG['MEM_DETAIL_UNAVAILABLE']);
    }
    $modelId = (int)$chat['model_id'];
    if ($presence) {
        return Memgine::diagnostics(User::id(), $modelId, $chatId, ['action' => 'presence']);
    }
    $userMessage = null;
    foreach ($this->db->getMessages($chatId) as $row) {
        if ($row['role'] === 'user') $userMessage = (string)$row['id'];
        if ((int)$row['id'] !== $messageId) continue;
        if ($userMessage === null) break;
        $fields = ['message_id' => $userMessage];
        if ($row['role'] === 'assistant') {
            $metrics = json_decode((string)($row['metrics'] ?? ''), true);
            if (!empty($metrics['memory']['trace_id'])) {
                $fields = ['trace_id' => $metrics['memory']['trace_id']];
            }
        }
        return Memgine::diagnostics(User::id(), $modelId, $chatId, $fields);
    }
    throw new \RuntimeException(LANG['MEM_DETAIL_UNAVAILABLE']);
}

private function renderUserMessage(array $row, ?array $rating = null): string
  {
    $rating ??= json_decode((string)($row['rating_user'] ?? ''), true);
    return (new Template(DIR_TPL.'/chat_user.tpl.php', [
      'message'         => $row['content'],
      'id'              => $row['id'],
      'image'           => $row['image_user'] ?? null,
      'has_user_rating' => is_array($rating) && !empty($rating),
    ]))->fetch();
  }

/**
 * Change chat
 *
 * @access public
 * @param int $chatId
 * @return string|null
 */
public function change(int $chatId): ?string
  {
    if ($chatId <= 0)
      {
        return null;
      }

    $chat = $this->db->getChat($chatId);
    if ($chat === null || (int)$chat['model_id'] !== (int)($_SESSION['model_id'] ?? 0))
      {
        return null;
      }

    $messages = $this->db->getMessages($chatId);
    $html     = '';

    foreach ($messages as $row)
      {
        $message = $row['content'];
        $id      = $row['id'];
        $image   = null;

        if ($row['role'] === 'user')
          {
            $html .= $this->renderUserMessage($row);
          } else
        if ($row['role'] === 'assistant')
          {
            $image = $row['image_generated'];

            $T = new Template(
                DIR_TPL.'/chat_model.tpl.php',
                [
                  'message'    => $message,
                  'id'         => $id,
                  'image'      => $image,
                  'library_results' => json_decode((string)($row['metrics'] ?? ''), true)['library_results'] ?? [],
                  'shown_results' => json_decode((string)($row['metrics'] ?? ''), true)['shown_results'] ?? [],
                  'cad_drawings' => json_decode((string)($row['metrics'] ?? ''), true)['cad_drawings'] ?? [],
                  'tool_responses' => json_decode((string)($row['metrics'] ?? ''), true)['tool_responses'] ?? [],
                  'voice_text' => VoiceText::clean($message),
                  'memory_diagnostics' => json_decode((string)($row['metrics'] ?? ''), true)['memory'] ?? null
                ]
            );
            $html .= $T->fetch();
          }
      }

    $_SESSION['chat_id'] = $chatId;

    return $html;
  }
/**
 * Rename a chat session.
 *
 * @access public
 * @param int $chatId
 * @param string $name
 * @return bool
 */
public function exportShareGpt(int $chatId): ?array
{
    // getChat scopes its query to the signed-in user, including for admins.
    if ($chatId <= 0 || $this->db->getChat($chatId) === null) return null;
    return [ShareGptExport::conversation($chatId, $this->db->getMessages($chatId))];
}

public function notes(int $chatId): ?array
{
    return $this->db->getNotes($chatId);
}

public function saveNotes(int $chatId, string $notes, string $version): string
{
    return $this->db->saveNotes($chatId, $notes, $version);
}

public function rename(int $chatId, string $name): bool
  {
    return $this->db->renameChat(
        $chatId,
        $name
    );
  }
/**
 * Delete a chat session.
 *
 * @access public
 * @param int $chatId
 * @return bool
 */
public function delete(int $chatId): bool
  {
    if (!$this->db->deleteChat($chatId))
      {
        return false;
      }

    if ((int)($_SESSION['chat_id'] ?? 0) === $chatId)
      {
        $this->new();
      }

    return true;
  }
/**
 * Set new chat
 * @access public
 * @return void
 */
public function start(): array
  {
    $modelId = (int)($_SESSION['model_id'] ?? 0);
    $model = $modelId > 0 ? $this->MOD->getById($modelId) : null;

    if (
        $model === null ||
        (!User::isAdmin() && (int)$model['user_id'] !== 0 &&
            (int)$model['user_id'] !== User::id())
    ) {
        return ['success' => false, 'error' => LANG['MSG_NO_MODEL']];
    }

    try
      {
        $greeting = \mara\core\integration\CharacterCardContext::greeting($model);
        if ($greeting === '') {
            $this->new();
            return [
                'success' => true,
                'chat_id' => 0,
                'messages' => '',
                'titles' => $this->chat_titles($modelId),
            ];
        }

        $conversation = $this->db->createGreetingConversation(
            $modelId,
            mb_substr((string)$model['name'], 0, 80),
            \mara\core\integration\CharacterCardContext::systemPrompt($model),
            $greeting
        );
        $chatId = (int)($conversation['chat_id'] ?? 0);
        if ($chatId <= 0) {
            throw new \RuntimeException('Character greeting conversation was not saved.');
        }

        return [
            'success' => true,
            'chat_id' => $chatId,
            'messages' => $this->change($chatId),
            'titles' => $this->chat_titles($modelId),
        ];
      }
    catch (\Throwable $error)
      {
        error_log('Mara new character chat: ' . $error->getMessage());
        return ['success' => false, 'error' => LANG['CHAT_ERROR_START']];
      }
  }

public function new(): void
  {
    $_SESSION['chat_id'] = 0;
  }
/**
 * Get chat titles
 * @access public
 * @param int $modelId
 * @param bool $full
 * @return string
 */         
public function chat_titles($modelId) 
  {
    $chats = $this->db->getHumanChatNames($modelId);
    $html  = '';
    $activeChatId = (int)($_SESSION['chat_id'] ?? 0);

    foreach ($chats as $chat) 
      {
        $chat['active'] = (int)$chat['id'] === $activeChatId;

        $T    = new Template(DIR_TPL.'/chatname.tpl.php', $chat);
        $html.= $T->fetch();                    
      }                
    return $html;    
  }
/** Upload one validated image; database receives only its authenticated URL. */
public function uploadImage(array $file): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new \RuntimeException('A feltöltés sikertelen. Ellenőrizd a PHP feltöltési méretkorlátját.');
    }
    $temporary = (string)($file['tmp_name'] ?? '');
    if (!is_uploaded_file($temporary) || filesize($temporary) > 8 * 1024 * 1024) {
        throw new \RuntimeException('Legfeljebb 8 MB-os kép tölthető fel.');
    }
    $info = @getimagesize($temporary);
    $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($temporary);
    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!$info || !isset($extensions[$mime]) || ($info['mime'] ?? '') !== $mime
        || $info[0] * $info[1] > 16000000) {
        throw new \RuntimeException('JPEG, PNG vagy WebP kép szükséges, legfeljebb 16 megapixel.');
    }
    $directory = DIR_ROOT.'/var/uploads';
    if (!is_dir($directory) || !is_writable($directory)) {
        throw new \RuntimeException('A var/uploads mappa hiányzik vagy nem írható.');
    }
    $name = User::id().'-'.bin2hex(random_bytes(16)).'.'.$extensions[$mime];
    if (!move_uploaded_file($temporary, $directory.'/'.$name)) {
        throw new \RuntimeException('A kép mentése sikertelen.');
    }
    chmod($directory.'/'.$name, 0640);
    return ['success' => true, 'path' => '/chat_ajax/image?name='.$name];
}

/** Resolve only the current user's own generated file names, never arbitrary paths. */
public function imageFile(string $url): ?array
{
    if (!preg_match('~^/chat_ajax/image\?name=([0-9]+-[a-f0-9]{32}\.(?:jpg|png|webp))$~D', $url, $match)) {
        return null;
    }
    if (explode('-', $match[1], 2)[0] !== (string)User::id()) { return null; }
    $path = DIR_ROOT.'/var/uploads/'.$match[1];
    if (!is_file($path) || is_link($path) || !is_readable($path)) { return null; }
    $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) { return null; }
    return ['path' => $path, 'mime' => $mime];
}

/**
 * Build provider message history
 *
 * @access private
 * @param array $history
 * @return array
 */
private function buildHistory(array $history): array
  {
    $messages = [];

    foreach ($history as $row)
      {
        $message = [
          'role'    => $row['role'],
          'content' => $row['content']
        ];

        /*
         * User image.
         */
        if (
            $row['role'] === 'user' &&
            !empty($row['image_user'])
        )
          {
            $message['images'] = [
              $row['image_user']
            ];
          }

        $messages[] = $message;
      }

    return $messages;
  }

/**
 * Trim conversation history to the available context budget
 *
 * The system message is always preserved.
 * Conversation history is kept from newest to oldest in complete
 * user/assistant turns until the context budget is exhausted.
 *
 * The newest user turn is always preserved.
 *
 * @access private
 * @param array $messages
 * @param int $contextBudget
 * @return array
 */
private function trimContext(
    array $messages,
    int $contextBudget
): array
  {
    if (empty($messages) || $contextBudget <= 0)
      {
        return $messages;
      }

    /*
     * Separate persistent/runtime system context.
     * It must never be removed.
     */
    $system = [];

    if (($messages[0]['role'] ?? '') === 'system')
      {
        $system[] = array_shift($messages);
      }

    /*
     * System context already consumes part of the budget.
     */
    $usedTokens = 0;

    foreach ($system as $message)
      {
        $usedTokens += $this->estimateMessageTokens($message);
      }

    /*
     * Build complete conversation turns.
     *
     * A turn begins with a user message and contains everything
     * belonging to it until the next user message.
     */
    $turns       = [];
    $currentTurn = [];

    foreach ($messages as $message)
      {
        $role = (string)($message['role'] ?? '');

        if ($role === 'user')
          {
            if (!empty($currentTurn))
              {
                $turns[] = $currentTurn;
              }

            $currentTurn = [$message];
            continue;
          }

        /*
         * Ignore orphan messages before the first user message.
         * The normal persistent system message was already handled.
         */
        if (empty($currentTurn))
          {
            continue;
          }

        $currentTurn[] = $message;
      }

    if (!empty($currentTurn))
      {
        $turns[] = $currentTurn;
      }

    if (empty($turns))
      {
        return $system;
      }

    /*
     * Fill the available context from newest to oldest.
     */
    $selected = [];

    for ($i = count($turns) - 1; $i >= 0; $i--)
      {
        $turn       = $turns[$i];
        $turnTokens = 0;

        foreach ($turn as $message)
          {
            $turnTokens += $this->estimateMessageTokens($message);
          }

        /*
         * The newest turn contains the current user message.
         * It must always survive, even if it alone exceeds
         * the configured context budget.
         */
        if (empty($selected))
          {
            array_unshift(
                $selected,
                $turn
            );

            $usedTokens += $turnTokens;
            continue;
          }

        /*
         * Keep another complete turn if it still fits.
         */
        if (($usedTokens + $turnTokens) <= $contextBudget)
          {
            array_unshift(
                $selected,
                $turn
            );

            $usedTokens += $turnTokens;
            continue;
          }

        /*
         * Older turns are discarded once the budget boundary
         * has been reached.
         */
        break;
      }

    /*
     * Rebuild provider history.
     */
    $result = $system;

    foreach ($selected as $turn)
      {
        foreach ($turn as $message)
          {
            $result[] = $message;
          }
      }

    return $result;
  }


/**
 * Estimate token usage of a provider message
 *
 * Exact tokenization belongs to the provider tokenizer. This estimate
 * is used only for selecting the rolling conversation window.
 * Actual prompt usage is stored from provider metrics afterwards.
 *
 * @access private
 * @param array $message
 * @return int
 */
private function estimateMessageTokens(array $message): int
  {
    $content = (string)($message['content'] ?? '');

    /*
     * Conservative approximation for mixed Hungarian / English text.
     */
    $tokens = (int)ceil(
        mb_strlen($content, 'UTF-8') / 3
    );

    /*
     * Chat template / role overhead.
     */
    $tokens += 8;

    /*
     * Vision token usage depends on provider/model/image size.
     * Reserve some room when an image is present.
     */
    if (!empty($message['images']))
      {
        $tokens += 512;
      }

    return max(
        1,
        $tokens
    );
  }

/**
 * Render model metrics
 *
 * @param array $metrics
 * @param array $model
 * @return string
 */
public function renderMetrics(
    array $metrics,
    array $model
): string
  {
    $usage = $metrics['usage'] ?? [];
    $meta  = $metrics['meta'] ?? [];

    $promptTokens = (int)($usage['prompt_tokens'] ?? 0);
    $outputTokens = (int)($usage['completion_tokens'] ?? 0);

    /*
     * Model context size.
     */
    $contextSize = (int)(
        $model['parameters']['num_ctx'] ?? 0
    );

    /*
     * Provider durations are stored in nanoseconds.
     */
    $evalDuration = (int)(
        $meta['eval_duration'] ?? 0
    );

    $generation = $evalDuration > 0
        ? $evalDuration / 1000000000
        : 0;

    /*
     * Generated tokens / second.
     */
    $speed = (
        $outputTokens > 0 &&
        $generation > 0
    )
        ? $outputTokens / $generation
        : 0;

    /*
     * Context usage percentage.
     */
    $contextPercent = (
        $contextSize > 0
    )
        ? ($promptTokens / $contextSize) * 100
        : 0;

    $contextPercent = max(
        0,
        min(100, $contextPercent)
    );

    // Remote APIs do not expose trustworthy engine generation durations.
    // Report measured request latency and end-to-end output throughput instead.
    $external = ($model['provider'] ?? '') === 'openai';
    $apiElapsed = $meta['api_elapsed_seconds'] ?? null;
    $apiElapsed = is_numeric($apiElapsed) && is_finite((float)$apiElapsed) && (float)$apiElapsed > 0
        ? (float)$apiElapsed : null;
    $firstText = $meta['api_first_text_seconds'] ?? null;
    $firstText = $apiElapsed !== null && is_numeric($firstText) && is_finite((float)$firstText) &&
        (float)$firstText >= 0 && (float)$firstText <= $apiElapsed ? (float)$firstText : null;
    if ($external) $speed = $apiElapsed !== null && $outputTokens > 0 ? $outputTokens / $apiElapsed : null;

    $data = [
      'provider'        => (string)($model['provider'] ?? ''),
      'model'           => (string)($model['basemodel'] ?? ''),
      'context_used'    => $promptTokens,
      'context_size'    => $contextSize,
      'context_percent' => round($contextPercent, 1),
      'prompt_tokens'   => $promptTokens,
      'output_tokens'   => $outputTokens,
      'generation'      => round($generation, 2),
      'speed'           => $speed === null ? null : round($speed, 1),
      'external_api'    => $external,
      'api_elapsed'     => $apiElapsed,
      'api_first_text'  => $firstText,
      'memory'          => $metrics['memory'] ?? null,
    ];

    $template = new Template(
        DIR_TPL.'/model_metrics.tpl.php',
        [
          'metrics' => $data
        ]
    );

    return $template->fetch();
  }

public function renderRating(?array $rating): string
  {
    if (empty($rating))
      {
        return '';
      }

    ob_start();

    require DIR_TPL.'/user_rating.tpl.php';

    return ob_get_clean();
  }    

public function getUserRating(int $messageId): ?array
  {
    if (empty($messageId))
      {
        return [];
      }
    return $this->db->getUserRating($messageId); 
  }  
}
?>
