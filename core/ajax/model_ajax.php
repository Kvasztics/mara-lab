<?php
namespace mara\core\ajax;
/*------------------------------------------------------------------------------
** File:        model_ajax.class.php
** Class:       model_ajax
** Description: model ajax calls
** Version:     1.1
** Updated:     2026-09-28
** Author:      Soós Tamás
** Homepage:    www.digiwood.hu
**------------------------------------------------------------------------------
** COPYRIGHT (c) 2014 - 2026 SOOS TAMAS
**------------------------------------------------------------------------------*/
use mara\core\User;
use mara\core\App;
use mara\core\provider\ProviderManager;
use mara\core\Models;
use mara\core\Chat;

class model_ajax
{
  private Models   $MOD;
  private Chat     $CHAT;

/**
 * Construct
 * @access public
 * @return void
 */
  public function __construct()
    {
      $this->MOD  = new Models();
      $this->CHAT = new Chat();
    }
  public function uploadportrait(): void
  {
    User::loggedIn();
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $token=$_POST['token']??null;
    $modelId=filter_var($_POST['model_id']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
    if (($_SERVER['REQUEST_METHOD']??'')!=='POST' || !is_string($token) ||
        empty($_SESSION['character_card_csrf']) || !hash_equals($_SESSION['character_card_csrf'],$token) || $modelId===false) {
        http_response_code(403);echo json_encode(['success'=>false,'error'=>LANG['MODEL_PORTRAIT_FORBIDDEN']]);return;
    }
    if ($modelId>0) {
        $model=$this->MOD->getById($modelId);
        if ($model===null || (!User::isAdmin() && (int)$model['user_id']!==User::id())) {
            http_response_code(403);echo json_encode(['success'=>false,'error'=>LANG['MODEL_PORTRAIT_FORBIDDEN']]);return;
        }
    }
    $user=User::id();session_write_close();
    try {
        $file=$_FILES['image']??null;
        if (!is_array($file)) throw new \RuntimeException(LANG['MODEL_PORTRAIT_ERROR']);
        $saved=\mara\core\ModelPortrait::upload($file,$user);
        echo json_encode(['success'=>true]+$saved,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    } catch (\Throwable $error) {
        error_log('Mara portrait upload: '.$error->getMessage());http_response_code(400);
        $safe=in_array($error->getMessage(),[LANG['MODEL_PORTRAIT_ERROR'],LANG['MODEL_PORTRAIT_LIMIT'],LANG['MODEL_PORTRAIT_QUOTA']],true)?$error->getMessage():LANG['MODEL_PORTRAIT_ERROR'];
        echo json_encode(['success'=>false,'error'=>$safe],JSON_UNESCAPED_UNICODE);
    }
  }
  public function deleteportrait(): void
  {
    User::loggedIn();header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
    $token=$_POST['token']??null;$name=$_POST['filename']??null;
    if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||!is_string($token)||$token===''||!hash_equals($_SESSION['character_card_csrf']??'',$token)||!is_string($name)) {
        http_response_code(403);echo json_encode(['success'=>false,'error'=>LANG['MODEL_PORTRAIT_FORBIDDEN']]);return;
    }
    try {
        \mara\core\ModelPortrait::delete($name,User::id(),User::isAdmin(),fn($file)=>$this->MOD->portraitInUse($file));
        echo json_encode(['success'=>true,'fallback'=>DIR_HOST.'/assets/img/models/noimage.png']);
    } catch(\Throwable $e) {
        $safe=in_array($e->getMessage(),[LANG['MODEL_PORTRAIT_FORBIDDEN'],LANG['MODEL_PORTRAIT_IN_USE']],true)?$e->getMessage():LANG['MODEL_PORTRAIT_DELETE_ERROR'];
        http_response_code(409);echo json_encode(['success'=>false,'error'=>$safe],JSON_UNESCAPED_UNICODE);
    }
  }
/**
 * Change active model
 *
 * @return void
 */
  public function changemodel(): void
  {
    User::loggedIn();
    // Direct startup and shutdown are bounded; allow PHP enough time to return JSON.
    @set_time_limit(300);
    header('Content-Type: application/json; charset=utf-8');
    try {
        $modelId = (int)($_POST['id'] ?? 0);
        if ($modelId <= 0) {
            echo json_encode(['success' => false, 'error' => 'Érvénytelen modellazonosító.'], JSON_UNESCAPED_UNICODE);
            return;
        }
        $model = $this->MOD->getById($modelId);
        if ($model === null) {
            echo json_encode(['success' => false, 'error' => 'A kiválasztott modell nem található.'], JSON_UNESCAPED_UNICODE);
            return;
        }
        if (!User::isAdmin() && (int)$model['user_id'] !== 0 && (int)$model['user_id'] !== (int)User::id()) {
            echo json_encode(['success' => false, 'error' => 'Nincs jogosultságod ehhez a modellhez.'], JSON_UNESCAPED_UNICODE);
            return;
        }
        $providers = new ProviderManager();
        if (!$providers->activate($model)) {
            echo json_encode(['success' => false, 'error' => $providers->getActivationError() ?: 'A provider aktiválása sikertelen.'], JSON_UNESCAPED_UNICODE);
            return;
        }
        // Update session state only after successful provider activation.
        $this->MOD->setActiveModel($modelId);
        App::set('model', $model);
        $_SESSION['chat_id'] = 0;
        $titles = $this->CHAT->chat_titles($modelId);
        $mdata = $this->MOD->getSelectModelList();
        echo json_encode([
            'success' => true, 'model_id' => $modelId,
            'titles' => $titles, 'models' => $mdata['models'], 'image' => $mdata['image']
        ], JSON_UNESCAPED_UNICODE);
    } catch (\Throwable $error) {
        error_log('Mara model change: '.$error->getMessage());
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Szerverhiba történt a modellváltáskor. Ellenőrizd a PHP szervernaplót.'], JSON_UNESCAPED_UNICODE);
    }
  }

/**
 * Get selectable base models for the chosen provider.
 *
 * @return void
 */
public function providermodels(): void
  {
    User::loggedIn();

    header('Content-Type: application/json; charset=utf-8');

    $provider = trim((string)($_POST['provider'] ?? ''));

    if ($provider === '')
      {
        echo json_encode(['success' => false]);
        return;
      }

    try
      {
        $providers = new ProviderManager();
        $activeModel = App::get('model');

        $models = $providers->getModelOptions(
            $provider,
            is_array($activeModel)
                ? $activeModel
                : null
        );

        echo json_encode([
          'success' => true,
          'models'  => $models,
          'mmproj_options' => $provider === 'llamacpp'
              ? $providers->getLlamaCppMmprojOptions()
              : []
        ], JSON_UNESCAPED_UNICODE);
      }
    catch (\Throwable $exception)
      {
        error_log(
            'Provider model list error: '
            . $exception->getMessage()
        );

        echo json_encode([
          'success' => false
        ]);
      }
  }

/**
 * Get metadata for one selectable base model.
 *
 * @return void
 */
public function modelinfo(): void
  {
    User::loggedIn();

    header('Content-Type: application/json; charset=utf-8');

    $provider = trim((string)($_POST['provider'] ?? ''));
    $baseModel = trim((string)($_POST['basemodel'] ?? ''));

    if ($provider === '' || $baseModel === '')
      {
        echo json_encode(['success' => false]);
        return;
      }

    try
      {
        $providers = new ProviderManager();
        $activeModel = App::get('model');

        $modelinfo = $providers->getModelInfo(
            $provider,
            $baseModel,
            is_array($activeModel)
                ? $activeModel
                : null
        );

        echo json_encode([
          'success' => true,
          'modelinfo' => $modelinfo
        ], JSON_UNESCAPED_UNICODE);
      }
    catch (\Throwable $exception)
      {
        error_log(
            'Provider model info error: '
            . $exception->getMessage()
        );

        echo json_encode(['success' => false]);
      }
  }


}
?>
