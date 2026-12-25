<?php
declare(strict_types=1);
namespace mara\core;
/*------------------------------------------------------------------------------
** File:        Models.class.php
** Class:       Models
** Description: Manage models data
** Version:     1.1
** Updated:     2026-09-27
** Author:      Soós Tamás
** Homepage:    www.digiwood.hu
**------------------------------------------------------------------------------
** COPYRIGHT (c) 2014 - 2026 SOOS TAMAS
**------------------------------------------------------------------------------*/
use mara\database\mModels;
use mara\database\mPsyche;
use mara\database\Database;
use mara\core\Template;

final class Models
{
    public function portraitInUse(string $filename): bool {return $this->repository->portraitInUse($filename);}
    private mModels $repository;
    private mPsyche $psyche;
    private Voices  $voices;
/**
 * Construct
 * @access public
 * @return void
 */
public function __construct()
  {
    $this->repository = new mModels();
    $this->psyche     = new mPsyche();
    $this->voices     = new Voices();
  }
/**
 * Get model data by ID
 * @access public
 * @param int $id
 * @return array
 */
public function getById(int $id, bool $includePsycheHistory = false): ?array
  {
    $model = $this->repository->getById($id);

    if ($model === null)
      {
        return null;
      }

    $model = $this->normalize($model);

    /*
     * Voice
     */
    $model['voice'] = null;

    if ((int)$model['voice_id'] > 0)
      {
        $model['voice'] = $this->voices->getById(
          (int)$model['voice_id']
        );
      }

    /*
     * Psyche
     */
    $records = $this->psyche->getByModelId($id);

    $model['psyche_data'] = null;
    $model['past']   = [];

    if (!empty($records))
      {
        $model['psyche_data'] = array_shift($records);

        if ($includePsycheHistory && (User::isAdmin() || (int)$model['user_id'] === User::id())) {
            $model['past'] = $records;
        } else {
            $model['past'] = array_map(static fn(array $record): array => [
                'id' => (int)$record['id'],
                'modify' => $record['prompt_modify'],
            ], $records);
        }
      }

    return $model;
  }  
/**
 * Get active model
 * @access public
 * @param array $providers
 * @return array|null
 */
public function getActiveModel(array $providers): ?array
  {
    $modelId = (int)($_SESSION['model_id'] ?? 0);

    // Restore a remembered character only if it remains accessible.
    if ($modelId <= 0) {
        $rememberedId = (int)(User::get()['last_model_id'] ?? 0);
        if ($rememberedId > 0) {
            $remembered = $this->getById($rememberedId);
            if ($remembered !== null &&
                in_array((string)$remembered['provider'], $providers, true) &&
                ((int)$remembered['user_id'] === 0 ||
                 (int)$remembered['user_id'] === User::id() ||
                 User::isAdmin())) {
                return $remembered;
            }
        }
    }

    // 1. Van sessionben modell.
    if ($modelId > 0)
      {
        $model = $this->getById($modelId);

        if ($model !== null)
          {
            return $model;
          }

        // A sessionben lévő modell már nem létezik.
        unset($_SESSION['model_id']);
      }

    // 2. Nincs aktív modell:
    // először saját modellt keresünk.
    $userId = User::id();

    foreach ($providers as $provider)
      {
        $model = $this->getFirstUserByProvider(
          $provider,
          $userId
        );

        if ($model !== null)
          {
            return $model;
          }
      }

    // 3. Nincs saját modell:
    // keresünk egy publikus modellt.
    foreach ($providers as $provider)
      {
        $model = $this->getFirstPublicByProvider($provider);

        if ($model !== null)
          {
            return $model;
          }
      }

    // 4. Egyáltalán nincs modell.
    return null;
  }
/**
 * Set active model
 * @access public
 * @param int $modelId
 * @return void
 */
public function setActiveModel(int $modelId): void
  {
    $_SESSION['model_id'] = $modelId;
    $userId = User::id();
    if ($userId > 0 &&
        (int)($_SESSION['user']['last_model_id'] ?? 0) !== $modelId) {
        try {
            if ((new \mara\database\mUsers())->rememberModel($userId, $modelId)) {
                $_SESSION['user']['last_model_id'] = $modelId;
            }
        } catch (\Throwable $error) {
            error_log('Mara last model: '.$error->getMessage());
        }
    }
  }
/**
 * Get first user model by provider.
 * @access public
 * @param string $provider
 * @param int $userId
 * @return array|null
 */
public function getFirstUserByProvider(string $provider, int $userId): ?array
  {
    return $this->normalize(
      $this->repository->getFirstUserByProvider($provider, $userId)
    );
  }  
/**
 * Get first model
 * @access public
 * @param string $provider
 * @return array
 */
public function getFirstPublicByProvider(string $provider): ?array
  {
    return $this->normalize(
        $this->repository->getFirstPublicByProvider($provider)
    );
  }
/**
 * Get models for editing
 * @access public
 * @return string
 */
public function getEditingModelList(): string
  {
    $html    = '';
    $userId  = User::id();
    $models  = $this->repository->getAll($userId, User::isAdmin());
    $modelId = (int)($_SESSION['model_id'] ?? 0);
    foreach ($models as $model) 
      {
        $model = $this->normalize($model);
        if ($model['user_id'] == $userId) 
          {
            $model['info']       = LANG['PERSONAL'];
            $model['badgeclass'] = 'personal'; 
          } else           
          {
            $model['info']       = LANG['PUBLIC'];
            $model['badgeclass'] = 'public'; 
          }
        if ($model['id'] == $modelId) 
          {
            $model['info']       = LANG['ACTIVE'];
            $model['badgeclass'] = 'active'; 
          }  
        $T = new Template(DIR_TPL.'/models_subpage.tpl.php', $model);
        $html.= $T->fetch();  
      }
    return $html;  
  }
/**
 * Get models to select
 * @access public
 * @return array
 */
public function getSelectModelList(): array
  {
    $html    = '';
    $image   = DIR_HOST.'/assets/img/models/noimage.png';
    $userId  = User::id();
    $provider = trim((string)App::get('system.provider', ''));
    $models  = $this->repository->getAll($userId, User::isAdmin(), $provider);
    $modelId = (int)($_SESSION['model_id'] ?? 0);
    $hasSelectedModel = false;
    foreach ($models as $model) 
      {
        $model = $this->normalize($model);
        $data['value'] = $model['id'];
        $data['title'] = $model['name'];
        if ($modelId == $model['id']) 
          {
            $hasSelectedModel = true;
            $data['selected'] = ' selected';
            $image            = DIR_HOST.'/assets/img/models/'.$model['image'];
          } else {$data['selected'] = '';}          
        $T = new Template(DIR_TPL.'/option.tpl.php', $data);
        $html.= $T->fetch();  
      }
    // Filtering must not make the browser imply that the first model is active.
    if (!$hasSelectedModel) {
        $label = $models === [] ? LANG['MSG_NO_MODEL'] : LANG['MSG_NO_MODEL_ID'];
        $html = '<option value="" selected disabled>'.htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</option>'.$html;
    }
    return array("models"=>$html, "image"=>$image);  
  }    
/**
 * Normalize parameters
 * @access public
 * @param array $model
 * @return array
 */
private function normalize(?array $model): ?array
  {
    if ($model === null) 
      {
        return null;
      }
    $parameters = $model['parameters'] ?? null;
    if ($parameters === null || trim($parameters) === '') 
      {
        $model['parameters'] = [];
      } else 
      {
        $decoded = json_decode($parameters, true);
        $model['parameters'] = is_array($decoded) ? $decoded : [];
      }

    $modelinfo = $model['modelinfo'] ?? null;
    if ($modelinfo === null || trim($modelinfo) === '')
      {
        $model['modelinfo'] = [];
      }
    else
      {
        $decoded = json_decode($modelinfo, true);
        $model['modelinfo'] = is_array($decoded) ? $decoded : [];
      }

    // The legacy column remains supported; new saves also put think in parameters.
    $model['parameters']['think'] = filter_var(
      $model['parameters']['think'] ?? $model['thinking'] ?? false,
      FILTER_VALIDATE_BOOLEAN
    );

    $ragIds = $model['rag_ids'] ?? null;
    if ($ragIds === null || (is_string($ragIds) && trim($ragIds) === ''))
      {
        $model['rag_ids'] = [];
      }
    elseif (is_array($ragIds))
      {
        $model['rag_ids'] = array_values(array_unique(array_filter(
          array_map('intval', $ragIds),
          static fn(int $id): bool => $id > 0
        )));
      }
    else
      {
        $decoded = json_decode((string)$ragIds, true);
        $model['rag_ids'] = is_array($decoded)
          ? array_values(array_unique(array_filter(
              array_map('intval', $decoded),
              static fn(int $id): bool => $id > 0
            )))
          : [];
      }
    return $model;
  }
/**
 * Save model data.
 *
 * Builds the model parameters from the editor input, normalizes JSON fields
 * and delegates the actual SQL insert/update to mModels.
 *
 * Psyche is saved separately after the model update.
 *
 * @param array $input
 * @return int|false Saved model ID, or false on failure
 */
public function save(array $input, ?string $cardData = null): int|false
  {
    if (($input['provider'] ?? '') === 'openai') {
        $base = $input['basemodel'] ?? '';
        if (!is_string($base) || trim($base) === '' || strlen($base) > 256 || preg_match('/[\x00-\x1f\x7f]/', $base)) return false;
    }

    $modelId = (int)($input['id'] ?? 0);
    $isNew   = $modelId <= 0;

    $userId = User::id();

    if (!$isNew)
      {
        $model = $this->repository->getById($modelId);

        if ($model === null)
          {
            return false;
          }

        if (!User::isAdmin() && (int)$model['user_id'] !== $userId)
          {
            return false;
          }
      }

    if (isset($input['tool_settings'])) {
        $decoded = json_decode((string)$input['tool_settings'], true, 64, JSON_THROW_ON_ERROR);
        if (!is_array($decoded)) throw new \InvalidArgumentException('Invalid tool settings');
        $input['_validated_tool_settings'] = ToolSettings::validate($decoded);
    }

    /*
     * Parameters
     */
    // DRY settings are stored per character; zero multiplier disables DRY.
    $dryNumber = static function (string $key, float $default, float $min, float $max) use ($input): float {
        $value = $input[$key] ?? $default;
        if (!is_scalar($value) || !is_numeric($value) || !is_finite((float)$value)) {
            return $default;
        }
        return max($min, min($max, (float)$value));
    };

    $parameters = [
      'dry_multiplier'     => $dryNumber('dry_multiplier', 0.0, 0.0, 5.0),
      'dry_base'           => $dryNumber('dry_base', 1.75, 1.0, 4.0),
      'dry_allowed_length' => (int)$dryNumber('dry_allowed_length', 2, 0, 20),
      'dry_penalty_last_n' => isset($input['dry_last_auto']) ? -1 : (int)$dryNumber('dry_penalty_last_n', 64, 0, 8192),
      'think'             => isset($input['param_think']),
      'temperature'       => (float)($input['temperature'] ?? 0.7),
      'frequency_penalty' => (float)($input['frequency_penalty'] ?? 0),
      'repeat_last_n' => isset($input['repeat_last_auto']) ? -1 : (int)($input['repeat_last_n'] ?? 64),
      'presence_penalty'  => (float)($input['presence_penalty'] ?? 0),
      'repeat_penalty'    => (float)($input['repeat_penalty'] ?? 1.1),
      'top_p'             => (float)($input['top_p'] ?? 0.9),
      'top_k'             => (int)($input['top_k'] ?? 40),
      'min_p'             => (float)($input['min_p'] ?? 0.05),
      'max_tokens'        => isset($input['max_tokens_auto']) ? -1 : (int)($input['max_tokens'] ?? 600),
      'num_ctx'           => (int)($input['num_ctx'] ?? 4096),
      'context_limit'     => max(60,min(95,(int)($input['context_limit'] ?? 75))),

      'capabilities' => [
        'tools'            => isset($input['cap_tools']),
        'web_search'       => isset($input['cap_web_search']),
        'code_interpreter' => isset($input['cap_code_interpreter'])
      ],

      'builtin_tools' => $this->decodeIdOrStringList(
        $input['builtin_tools'] ?? []
      )
    ];

    /*
     * llama.cpp runtime settings.
     * Preserve existing values when the editor does not submit them.
     */
    $previousParameters = !$isNew
      ? $this->decodeArray($model['parameters'] ?? [])
      : [];
    $parameters['stream_reply'] = filter_var(
        $input['stream_reply'] ?? $previousParameters['stream_reply'] ?? true,
        FILTER_VALIDATE_BOOLEAN
    );

    $parameters['memory_review'] = filter_var(
        $input['memory_review'] ?? $previousParameters['memory_review'] ?? true,
        FILTER_VALIDATE_BOOLEAN
    );
    $parameters['memory_enabled'] = filter_var(
        $input['memory_enabled'] ?? $previousParameters['memory_enabled'] ?? false,
        FILTER_VALIDATE_BOOLEAN
    );

    foreach (['dynatemp_range', 'dynatemp_exponent'] as $key) {
      $value = $previousParameters[$key] ?? null;
      if (trim((string)($input['provider'] ?? '')) === 'llamacpp' && array_key_exists($key, $input)) {
        $value = $input[$key];
      }
      if (is_numeric($value) && is_finite((float)$value) && (float)$value >= 0 &&
          (float)$value <= 3.402823466e38) {
        $parameters[$key] = (float)$value;
      }
    }

    $previousRuntime = $previousParameters['runtime'] ?? [];
    $runtime = is_array($previousRuntime) ? $previousRuntime : [];

    if (trim((string)($input['provider'] ?? '')) === 'llamacpp') {
      $runtimeIntegers = [
        'gpu_layers'    => [0, 999],
        'batch_size'    => [1, 8192],
        'ubatch_size'   => [1, 8192],
        'threads'       => [-1, 256],
        'threads_batch' => [-1, 256],
        'n_cpu_moe'     => [0, 999],
        'n_cpu_ffn'     => [0, 999]
      ];

      foreach ($runtimeIntegers as $key => [$min, $max]) {
        $field = 'runtime_' . $key;

        if (!array_key_exists($field, $input)) {
          continue;
        }

        $value = $input[$field];

        if (!is_scalar($value) ||
            filter_var($value, FILTER_VALIDATE_INT) === false) {
          continue;
        }

        $runtime[$key] = max($min, min($max, (int)$value));
      }

      $runtimeChoices = [
        'flash_attn' => ['on', 'off', 'auto'],
        'cache_type_k' => ['f32', 'f16', 'bf16', 'q8_0', 'q4_0', 'q4_1', 'q5_0', 'q5_1'],
        'cache_type_v' => ['f32', 'f16', 'bf16', 'q8_0', 'q4_0', 'q4_1', 'q5_0', 'q5_1']
      ];

      foreach ($runtimeChoices as $key => $allowed) {
        $field = 'runtime_' . $key;
        if (isset($input[$field]) &&
            is_string($input[$field]) &&
            in_array($input[$field], $allowed, true)) {
          $runtime[$key] = $input[$field];
        }
      }

      if (array_key_exists('runtime_cpu_moe_present', $input)) {
        $runtime['cpu_moe'] = isset($input['runtime_cpu_moe']);
      }
    }

    if ($runtime !== []) {
      $parameters['runtime'] = $runtime;
    }

    /*
     * Model information is generated by the provider/model selector and is
     * not mixed into parameters.
     */
    $modelinfo = $this->decodeArray(
      $input['modelinfo'] ?? []
    );

    // Runtime discoveries come from the database, never from editor JSON.
    $sameSource = !$isNew &&
      (string)$model['provider'] === trim((string)($input['provider'] ?? '')) &&
      (string)$model['basemodel'] === trim((string)($input['basemodel'] ?? '')) &&
      (string)($model['mmproj'] ?? '') === trim((string)($input['mmproj'] ?? ''));
    $storedInfo = $sameSource ? $this->decodeArray($model['modelinfo'] ?? []) : [];
    if ($sameSource && self::hasCachedCapabilities(array_merge($model, ['modelinfo' => $storedInfo]))) {
      $modelinfo = $storedInfo;
    } elseif (trim((string)($input['provider'] ?? '')) === 'llamacpp') {
      unset($modelinfo['_capability_source'], $modelinfo['capabilities_checked_at']);
      $modelinfo['capabilities_known'] = false;
      foreach (['vision', 'video', 'audio', 'tools', 'thinking'] as $key) {
        $modelinfo[$key] = false;
      }
    }

    /*
     * RAG document IDs belong to the model, but not to parameters.
     */
    $ragIds = array_values(array_unique(array_filter(
      array_map(
        'intval',
        $this->decodeArray($input['rag_ids'] ?? [])
      ),
      static fn(int $id): bool => $id > 0
    )));

    $data = [
      'card_data'      => $isNew ? $cardData : null,
      'provider'       => trim((string)($input['provider'] ?? '')),
      'basemodel'      => trim((string)($input['basemodel'] ?? '')),
      'mmproj'         => trim((string)($input['mmproj'] ?? '')),
      'image'          => trim((string)($input['image_path'] ?? '')) ?: 'noimage.png',
      'thinking'       => isset($input['param_think']) ? 1 : 0,
      'user_id'        => isset($input['private_model']) ? $userId : 0,
      'voice_id'       => (int)($input['voice_id'] ?? 0),
      'name'           => trim((string)($input['name'] ?? '')),
      'note'           => trim((string)($input['note'] ?? '')),
      'prompt'         => (string)($input['system_prompt'] ?? ''),
      'psyche'         => isset($input['psyche']) ? 1 : 0,
      'rag'            => isset($input['rag']) ? 1 : 0,
      'rag_similarity' => (float)($input['rag_similarity'] ?? 0.35),
      'rag_limit'      => (int)($input['rag_limit'] ?? 3),
      'parameters'     => json_encode($parameters, JSON_UNESCAPED_UNICODE),
      'modelinfo'      => json_encode($modelinfo, JSON_UNESCAPED_UNICODE),
      'rag_ids'        => json_encode($ragIds)
    ];

    // Character-card import already wraps this call in a transaction.
    if ($cardData !== null || (!isset($input['psyche']) && !isset($input['_validated_tool_settings']))) {
        return $this->persistModel($modelId, $data, $input);
    }

    $db = Database::getInstance()->getConnection();
    if (!$db->begin_transaction()) return false;
    $committed = false;
    try {
        $savedId = $this->persistModel($modelId, $data, $input);
        if ($savedId === false) return false;
        $committed = $db->commit();
        return $committed ? $savedId : false;
    } finally {
        if (!$committed) $db->rollback();
    }
  }

private function persistModel(int $modelId, array $data, array $input): int|false
  {
    $isNew = $modelId <= 0;
    if ($isNew) {
        $modelId = $this->repository->insert($data);
        if ($modelId <= 0) return false;
    } elseif (!$this->repository->update($modelId, $data)) {
        return false;
    }

    if (isset($input['psyche']) && !$this->psyche->saveSelection(
        $modelId,
        (int)($input['psyche_id'] ?? 0),
        (string)($input['psyche_version'] ?? ''),
        $isNew || isset($input['psyche_insert']),
        (string)($input['psyche_prompt'] ?? ''),
        (string)($input['psyche_memory'] ?? ''),
        (string)($input['psyche_reason'] ?? '')
    )) {
        return false;
    }

    if (isset($input['_validated_tool_settings'])) ToolSettings::save($modelId, $input['_validated_tool_settings']);
    return $modelId;
  }
/** True only for capabilities discovered for this exact base model/projector. */
public static function hasCachedCapabilities(array $model): bool
  {
    $info = $model['modelinfo'] ?? [];
    if (!is_array($info)) {
      $info = json_decode((string)$info, true) ?: [];
    }
    return ($info['capabilities_known'] ?? false) === true &&
      ($info['_capability_source'] ?? null) === [
        'provider' => (string)($model['provider'] ?? ''),
        'basemodel' => (string)($model['basemodel'] ?? ''),
        'mmproj' => (string)($model['mmproj'] ?? ''),
      ];
  }

/** Persist runtime facts without overwriting other model settings. */
public function rememberCapabilities(array $model, array $capabilities): array
  {
    $id = (int)($model['id'] ?? 0);
    if ($id <= 0 || ($model['provider'] ?? '') !== 'llamacpp' || empty($capabilities)) {
      return [];
    }
    $stored = $this->repository->getById($id);
    if ($stored === null ||
        (!User::isAdmin() && (int)$stored['user_id'] !== 0 && (int)$stored['user_id'] !== User::id())) {
      return [];
    }
    foreach (['provider', 'basemodel', 'mmproj'] as $key) {
      if ((string)($stored[$key] ?? '') !== (string)($model[$key] ?? '')) return [];
    }
    $info = $this->decodeArray($stored['modelinfo'] ?? []);
    foreach (['vision', 'video', 'audio', 'tools', 'thinking'] as $key) {
      $info[$key] = (bool)($capabilities[$key] ?? false);
    }
    foreach (['size', 'quantization'] as $key) {
      if (!empty($capabilities[$key])) $info[$key] = $capabilities[$key];
    }
    $info['capabilities_known'] = true;
    $info['capabilities_checked_at'] = gmdate('c');
    $info['_capability_source'] = [
      'provider' => (string)$stored['provider'],
      'basemodel' => (string)$stored['basemodel'],
      'mmproj' => (string)($stored['mmproj'] ?? ''),
    ];
    return $this->repository->updateModelInfo($id, $info, $model) ? $info : [];
  }
/**
 * Decode JSON or array input.
 *
 * @param mixed $value
 * @return array
 */
private function decodeArray(mixed $value): array
  {
    if (is_array($value))
      {
        return $value;
      }

    if (!is_string($value) || trim($value) === '')
      {
        return [];
      }

    $decoded = json_decode($value, true);

    return is_array($decoded) ? $decoded : [];
  }
/**
 * Decode a JSON/array list and keep non-empty string values.
 *
 * @param mixed $value
 * @return array
 */
private function decodeIdOrStringList(mixed $value): array
  {
    $values = $this->decodeArray($value);
    $result = [];

    foreach ($values as $item)
      {
        if (!is_scalar($item))
          {
            continue;
          }

        $item = trim((string)$item);

        if ($item !== '')
          {
            $result[] = $item;
          }
      }

    return array_values(array_unique($result));
  }
/**
 * Delete model
 *
 * @param int $modelId
 * @return bool
 */
public function delete(int $modelId): bool
  {
    $model = $this->getById($modelId);

    if ($model === null)
      {
        return false;
      }

    $userId = User::id();

    if (!User::isAdmin() && (int)$model['user_id'] !== $userId)
      {
        return false;
      }

    if (!$this->repository->delete($modelId))
      {
        return false;
      }

    if ((int)($_SESSION['model_id'] ?? 0) === $modelId)
      {
        unset($_SESSION['model_id']);
      }

    return true;
  }  
}
?>
