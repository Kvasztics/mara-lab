<?php
$escape = static fn(string $value): string =>
    htmlspecialchars($value, ENT_QUOTES, 'UTF-8');

$imageTexts = [];
foreach (LANG as $key => $value) if (str_starts_with($key, 'IMG_API_')) $imageTexts[$key] = $value;
foreach ([
    'IMG_INFO', 'IMG_INFO_LOADING', 'IMG_INFO_EMPTY',
    'IMG_LOG_TITLE', 'IMG_LOG_NOTE', 'IMG_LOG_REFRESH', 'IMG_LOG_EMPTY', 'IMG_LOG_ERROR', 'IMG_ERROR_MEMORY', 'IMG_SELECT', 'IMG_BULK_DELETE', 'IMG_BULK_DOWNLOAD', 'IMG_BULK_CONFIRM', 'IMG_SELECTED_COUNT', 'IMG_BULK_DONE', 'IMG_BULK_DOWNLOAD_ERROR', 'IMG_BATCH_PROGRESS', 'IMG_BATCH_NOTE', 'IMG_BATCH_PARTIAL', 'IMG_SELECT_ALL', 'IMG_DESELECT_ALL',
    'IMG_ERROR_INFO', 'IMG_USE_PROMPT', 'IMG_INFO_PARAMETERS',
] as $key) {
    $imageTexts[$key] = LANG[$key];
}
foreach ([
    'IMG_BUSY', 'IMG_ERROR_REQUEST', 'IMG_ERROR_PROMPT',
    'IMG_ERROR_PARAMS', 'IMG_ERROR_CAPABILITIES',
    'IMG_GALLERY_EMPTY', 'IMG_READY', 'IMG_SECONDS',
    'IMG_SERVER_READY', 'IMG_SERVER_UNAVAILABLE',
    'IMG_SERVER_START_SENT', 'IMG_SERVER_STOP_SENT',
    'IMG_SERVER_WORKING', 'IMG_SERVER_CONTROL_ERROR',
    'IMG_SERVER_STARTING', 'IMG_SERVER_START_TIMEOUT', 'IMG_LAUNCH_ERROR', 'IMG_FORGE_LAUNCH_ERROR',
    'IMG_LAUNCH_SETTINGS', 'IMG_RUNTIME_SETTINGS', 'IMG_SETTINGS_NO_CHANGES',
    'IMG_GEN_START', 'IMG_GEN_STOP', 'IMG_STOPPING',
    'IMG_CANCELLED', 'IMG_ERROR_INTERRUPT', 'IMG_ERROR_BACKEND_BUSY',
    'IMG_DELETE', 'IMG_DELETED', 'IMG_ERROR_DELETE', 'IMG_DELETE_CONFIRM',
    'IMG_ERROR_IMAGE_MISSING', 'IMG_ERROR_IMAGE_INVALID', 'IMG_ERROR_IMAGE_LIMIT',
    'IMG_REFERENCE_COUNT_LIMIT', 'IMG_REFERENCE_TOTAL_LIMIT',
    'IMG_REFERENCE_PREVIEW', 'IMG_REFERENCE_REMOVE', 'IMG_REFERENCE_LEFT', 'IMG_REFERENCE_RIGHT',
    'IMG_CROP', 'IMG_CROP_LOADING', 'IMG_CROP_FAILED', 'IMG_CROP_READY', 'IMG_CROP_SOURCE_CHANGED',
    'IMG_MARK', 'IMG_MARK_LOADING', 'IMG_MARK_FAILED', 'IMG_MARK_READY',
    'IMG_MARK_SOURCE_CHANGED', 'IMG_MARK_LIMIT', 'IMG_MARK_TEXT_MISSING', 'IMG_MARK_PALETTE_CUSTOM',
    'IMG_UPSCALING', 'IMG_UPSCALE_READY', 'IMG_ERROR_UPSCALE', 'IMG_ERROR_UPSCALE_SIZE',
] as $key) {
    $imageTexts[$key] = LANG[$key];
}
?>
<script type="application/json" id="image-translations"><?= json_encode(
    $imageTexts,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
    | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
) ?></script>

<main class="image-layout">
  <section class="left-panel">
    <div id="image-status" role="status" aria-live="polite"></div>
    <div id="image-progress-box" class="image-progress-box" hidden>
      <progress id="image-progress" max="100" value="0"
                aria-label="<?= $escape(LANG['IMG_BUSY']) ?>"></progress>
      <span id="image-progress-value">0%</span>
    </div>
    <div class="image-container" id="imgContainer" aria-busy="false"
         role="button" tabindex="0"
         title="<?= $escape(LANG['IMG_UPLOAD']) ?>"
         aria-label="<?= $escape(LANG['IMG_UPLOAD']) ?>">
      <p id="placeholder"><?= $escape(LANG['IMG_EMPTY']) ?></p>
      <img id="result-image" alt="" hidden>
    </div>
    <input type="file" id="image-upload"
           accept="image/png,image/jpeg,image/webp" hidden>
    <div class="image-preview-actions">
      <a id="image-download" class="image-link" target="_blank"
         rel="noopener" hidden><?= $escape(LANG['IMG_DOWNLOAD']) ?></a>
      <button type="button" class="image-button" id="image-crop-open" hidden disabled><?= $escape(LANG['IMG_CROP']) ?></button>
      <button type="button" class="image-button" id="image-mark-open" hidden disabled><?= $escape(LANG['IMG_MARK']) ?></button>
    </div>
    <div id="batchGallery" class="image-thumbnails"></div>
  </section>

  <section class="right-panel">
    <header class="image-header">
      <h1>MaraImg</h1>
      <a href="<?= $escape(DIR_HOST) ?>"><?= $escape(LANG['IMG_BACK_TO_CHAT']) ?></a>
    </header>

    <nav class="settings-tabs">
      <button type="button" class="settings-tab active"
              data-tab="generate"><?= $escape(LANG['IMG_GENERATE']) ?></button>
      <button type="button" class="settings-tab"
              data-tab="gallery"><?= $escape(LANG['IMG_GALLERY']) ?></button>

      <button type="button" class="settings-tab"
              data-tab="settings"><?= $escape(LANG['IMG_SETTINGS']) ?></button>
    </nav>

    <section id="tab-generate" class="settings-tab-panel">
      <form id="image-form">
        <div class="form-group">
          <label for="image-backend"><?= $escape(LANG['IMG_BACKEND']) ?></label>
          <select id="image-backend" name="backend">
            <option value="qwen2" <?= $backend === 'qwen2' ? 'selected' : '' ?>>Qwen Image 2.1</option>
            <option value="forge" <?= $backend === 'forge' ? 'selected' : '' ?>>Forge</option>
            <option value="external" <?= $backend === 'external' ? 'selected' : '' ?>><?= $escape(LANG['IMG_API_BACKEND']) ?></option>
          </select>
        </div>

        <div class="form-group">
          <label for="prompt"><?= $escape(LANG['IMG_POS_PROMPT']) ?></label>
          <textarea id="prompt" name="prompt" required rows="3"></textarea>
        </div>

        <div class="form-group">
          <label for="negative_prompt"><?= $escape(LANG['IMG_NEG_PROMPT']) ?></label>
          <textarea id="negative_prompt" name="negative_prompt" rows="2"></textarea>
        </div>

        <div class="form-group" data-image-model hidden>
          <label for="modelSelect"><?= $escape(LANG['IMG_BASIC_MODEL']) ?></label>
          <select id="modelSelect" name="model" disabled></select>
        </div>

        <section id="image-api-controls" class="image-api-controls" hidden>
          <div class="form-group">
            <label for="api-model-id"><?= $escape(LANG['IMG_API_MODEL_ID']) ?></label>
            <input id="api-model-id" type="text" maxlength="256" autocomplete="off" disabled>
            <small><?= $escape(LANG['IMG_API_MODEL_HELP']) ?></small>
          </div>
          <div class="settings-grid">
            <div class="form-group" id="api-size-group">
              <label for="api-size"><?= $escape(LANG['IMG_IMAGE_SIZE']) ?></label>
              <select id="api-size" disabled>
                <option value="auto"><?= $escape(LANG['IMG_API_DEFAULT']) ?></option>
                <?php foreach (['1024x1024'=>'1:1','1536x1024'=>'3:2','1024x1536'=>'2:3','1792x1024'=>'7:4','1024x1792'=>'4:7','512x512'=>'1:1'] as $size=>$ratio): ?>
                <option value="<?= $escape($size) ?>"><?= $escape(str_replace('x',' × ',$size).' ('.$ratio.')') ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="form-group" id="api-sizing-group">
              <label for="api-sizing"><?= $escape(LANG['IMG_API_SIZING']) ?></label>
              <select id="api-sizing" disabled>
                <option value="auto"><?= $escape(LANG['IMG_API_DEFAULT']) ?></option>
                <option value="ratio"><?= $escape(LANG['IMG_API_RATIO']) ?></option>
                <option value="pixels"><?= $escape(LANG['IMG_API_PIXELS']) ?></option>
              </select>
            </div>
            <div class="form-group" id="api-ratio-group">
              <label for="api-ratio"><?= $escape(LANG['IMG_API_RATIO']) ?></label>
              <select id="api-ratio" disabled><option>1:1</option><option>4:3</option><option>3:4</option><option>16:9</option><option>9:16</option><option>3:2</option><option>2:3</option></select>
            </div>
            <div class="form-group" id="api-pixels-group">
              <label for="api-pixels"><?= $escape(LANG['IMG_API_PIXELS']) ?></label>
              <select id="api-pixels" disabled>
                <?php foreach (\mara\core\integration\ImageSizes::COMMON as $size=>$ratio): ?>
                <option value="<?= $escape($size) ?>" <?= $size==='1024x1024'?'selected':'' ?>><?= $escape(str_replace('x',' × ',$size).' ('.$ratio.')') ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="form-group" id="api-resolution-group">
              <label for="api-resolution"><?= $escape(LANG['IMG_API_RESOLUTION']) ?></label>
              <select id="api-resolution" disabled><option value=""><?= $escape(LANG['IMG_API_DEFAULT']) ?></option><option>1K</option><option>2K</option><option>4K</option></select>
            </div>
            <div class="form-group" id="api-quality-group">
              <label for="api-quality"><?= $escape(LANG['IMG_API_QUALITY']) ?></label>
              <select id="api-quality" disabled><option value=""><?= $escape(LANG['IMG_API_DEFAULT']) ?></option></select>
            </div>
            <div class="form-group">
              <label for="api-format"><?= $escape(LANG['IMG_API_FORMAT']) ?></label>
              <select id="api-format" disabled><option value=""><?= $escape(LANG['IMG_API_DEFAULT']) ?></option><option value="png">PNG</option><option value="jpeg">JPEG</option><option value="webp">WebP</option></select>
            </div>
            <div class="form-group" id="api-safe-group">
              <label for="api-safe-mode"><?= $escape(LANG['IMG_API_SAFE_MODE']) ?></label>
              <select id="api-safe-mode" disabled><option value=""><?= $escape(LANG['IMG_API_DEFAULT']) ?></option><option value="on"><?= $escape(LANG['IMG_API_ON']) ?></option><option value="off"><?= $escape(LANG['IMG_API_OFF']) ?></option></select>
            </div>
          </div>
          <label class="image-api-advanced" id="api-advanced-label"><input id="api-advanced" type="checkbox" disabled> <?= $escape(LANG['IMG_API_ADVANCED']) ?></label>
          <small><?= $escape(LANG['IMG_API_PARAMS_NOTE']) ?></small>
          <small><?= $escape(LANG['IMG_API_BATCH_NOTE']) ?></small>
        </section>

        <div class="settings-grid">
          <div class="form-group image-range-group">
            <label for="steps"><?= $escape(LANG['IMG_STEPS']) ?></label>
            <div class="image-range">
              <input type="range" id="steps" name="steps"
                     min="1" max="150" step="1" value="20">
              <output id="steps-value" for="steps">20</output>
            </div>
          </div>
          <div class="form-group image-range-group">
            <label for="cfg_scale"><?= $escape(LANG['IMG_CFG']) ?></label>
            <div class="image-range">
              <input type="range" id="cfg_scale" name="cfg_scale"
                     min="1" max="30" step="0.1" value="1">
              <output id="cfg_scale-value" for="cfg_scale">1</output>
            </div>
          </div>
          <div class="form-group">
            <label for="sampler_name"><?= $escape(LANG['IMG_SAMPLER']) ?></label>
            <select id="sampler_name" name="sampler">
              <option value="Euler">Euler</option>
            </select>
          </div>
          <div class="form-group" data-forge-only hidden>
            <label for="scheduler"><?= $escape(LANG['IMG_SCHEDULER']) ?></label>
            <select id="scheduler" name="scheduler" disabled></select>
          </div>
          <div class="form-group">
            <label for="image_count"><?= $escape(LANG['IMG_IMAGE_COUNT']) ?></label>
            <select id="image_count" name="image_count" disabled>
              <option value="1">1</option>
              <option value="2">2</option>
              <option value="4">4</option>
              <option value="6">6</option>
            </select>
            <small id="qwen-batch-note"><?= $escape(LANG['IMG_BATCH_NOTE']) ?></small>
          </div>
          <div class="form-group">
            <label for="image_size"><?= $escape(LANG['IMG_IMAGE_SIZE']) ?></label>
            <select id="image_size" name="image_size">
              <?php foreach (\mara\core\integration\ImageSizes::COMMON as $size => $ratio):
                  [$sizeWidth, $sizeHeight] = explode('x', $size); ?>
                <option value="<?= $escape($size) ?>" <?= $size === '1024x1024' ? 'selected' : '' ?>><?= $escape($sizeWidth . ' × ' . $sizeHeight . ' (' . $ratio . ')') ?></option>
              <?php endforeach; ?>
              <optgroup id="qwen-large-sizes" label="<?= $escape(LANG['IMG_QWEN_LARGE_SIZES']) ?>" <?= $backend === 'qwen2' ? '' : 'hidden disabled' ?>>
                <?php foreach (\mara\core\integration\ImageSizes::QWEN_LARGE as $size => $ratio):
                    [$sizeWidth, $sizeHeight] = explode('x', $size); ?>
                  <option value="<?= $escape($size) ?>"><?= $escape($sizeWidth . ' × ' . $sizeHeight . ' (' . $ratio . ')') ?></option>
                <?php endforeach; ?>
              </optgroup>
            </select>
            <small id="qwen-large-size-note" hidden><?= $escape(LANG['IMG_QWEN_LARGE_NOTE']) ?></small>
            <input type="hidden" id="width" name="width" value="1024">
            <input type="hidden" id="height" name="height" value="1024">
          </div>
          <div class="form-group">
            <label for="seed"><?= $escape(LANG['IMG_SEED']) ?></label>
            <input type="number" id="seed" name="seed" min="-1"
                   max="2147483647" step="1" value="-1"
                   placeholder="<?= $escape(LANG['IMG_RANDOM_SEED']) ?>" required>
          </div>
          <div class="form-group">
            <label for="generated_seed"><?= $escape(LANG['IMG_LAST_SEED']) ?></label>
            <input type="text" id="generated_seed" readonly>
          </div>
        </div>

        <div class="image-edit-controls">
          <label class="image-mode-toggle" for="img2img-mode">
            <span><?= $escape(LANG['IMG_IMG2IMG']) ?></span>
            <input type="checkbox" id="img2img-mode" role="switch" disabled>
            <span class="image-switch" aria-hidden="true"></span>
          </label>
          <div id="denoising-group" class="form-group" hidden>
            <label for="denoising_strength"><?= $escape(LANG['IMG_DENOISING']) ?></label>
            <div class="image-range">
              <input type="range" id="denoising_strength"
                     min="0" max="1" step="0.01" value="0.55" disabled>
              <output id="denoising_strength-value" for="denoising_strength">0.55</output>
            </div>
          </div>
        </div>

        <section class="image-edit-controls image-reference-controls" id="qwen-reference-controls"
                 data-max-count="<?= \mara\core\integration\ImageInput::MAX_REFERENCES ?>"
                 data-max-bytes="<?= \mara\core\integration\ImageInput::MAX_REFERENCE_BYTES ?>"
                 data-max-encoded="<?= \mara\core\integration\ImageInput::MAX_REFERENCE_ENCODED ?>" hidden>
          <div class="image-reference-heading">
            <strong><?= $escape(LANG['IMG_REFERENCES']) ?></strong>
            <output id="qwen-reference-count">0 / <?= \mara\core\integration\ImageInput::MAX_REFERENCES ?></output>
          </div>
          <div class="image-reference-actions">
            <button type="button" class="image-button" id="qwen-reference-add"><?= $escape(LANG['IMG_REFERENCE_ADD']) ?></button>
            <input type="file" id="qwen-reference-files" accept="image/png,image/jpeg,image/webp" multiple hidden>
            <button type="button" class="image-button" id="qwen-reference-current"><?= $escape(LANG['IMG_REFERENCE_CURRENT']) ?></button>
            <button type="button" class="image-button" id="qwen-reference-clear"><?= $escape(LANG['IMG_REFERENCE_CLEAR']) ?></button>
          </div>
          <div id="qwen-reference-list" class="image-reference-list"></div>
          <small><?= $escape(LANG['IMG_REFERENCE_NOTE']) ?></small>
          <small id="qwen-reference-memory" hidden><?= $escape(LANG['IMG_REFERENCE_MEMORY']) ?></small>
          <div id="qwen-reference-status" role="status" aria-live="polite"></div>
        </section>

        <div class="image-edit-controls" id="qwen-rgba-controls" <?= $backend === 'qwen2' ? '' : 'hidden' ?>>
          <label class="image-mode-toggle" for="transparent_background">
            <span><?= $escape(LANG['IMG_TRANSPARENT_BACKGROUND']) ?></span>
            <input type="checkbox" id="transparent_background" role="switch" disabled>
            <span class="image-switch" aria-hidden="true"></span>
          </label>
          <small id="qwen-rgba-note" hidden><?= $escape(LANG['IMG_TRANSPARENT_NOTE']) ?></small>
        </div>

        <div class="image-edit-controls" id="qwen-vae-controls" <?= $backend === 'qwen2' ? '' : 'hidden' ?>>
          <label class="image-mode-toggle" for="vae_tiling">
            <span><?= $escape(LANG['IMG_VAE_TILING']) ?></span>
            <input type="checkbox" id="vae_tiling" role="switch" disabled>
            <span class="image-switch" aria-hidden="true"></span>
          </label>
          <div class="form-group" id="vae-tile-size-group" hidden>
            <label for="vae_tile_size"><?= $escape(LANG['IMG_VAE_TILE_SIZE']) ?></label>
            <select id="vae_tile_size" disabled>
              <?php foreach (\mara\core\integration\QwenGenerationSettings::TILE_SIZES as $tileSize): ?>
                <option value="<?= $tileSize ?>" <?= $tileSize === \mara\core\integration\QwenGenerationSettings::DEFAULT_TILE_SIZE ? 'selected' : '' ?>><?= $tileSize ?> × <?= $tileSize ?> px</option>
              <?php endforeach; ?>
            </select>
          </div>
          <small><?= $escape(LANG['IMG_VAE_TILING_NOTE']) ?></small>
        </div>

        <button type="submit" class="btn-start" id="startBtn">
          <?= $escape(LANG['IMG_GEN_START']) ?>
        </button>

        <div class="image-upscale-controls" data-forge-only hidden>
          <div class="settings-grid">
            <div class="form-group">
              <label for="upscaler_select"><?= $escape(LANG['IMG_UPSCALER']) ?></label>
              <select id="upscaler_select" disabled></select>
            </div>
            <div class="form-group">
              <label for="upscale_factor"><?= $escape(LANG['IMG_UPSCALE_FACTOR']) ?></label>
              <select id="upscale_factor" disabled>
                <option value="2">2×</option>
                <option value="4">4×</option>
              </select>
            </div>
          </div>
          <button type="button" class="btn-start btn-upscale"
                  id="upscaleBtn" disabled>
            <?= $escape(LANG['IMG_UPSCALE']) ?>
          </button>
        </div>
      </form>
    </section>

    <section id="tab-settings" class="settings-tab-panel" hidden>
      <section class="image-server-card" id="image-api-settings-card">
        <h2><?= $escape(LANG['IMG_API_BACKEND']) ?></h2>
        <p><?= $escape(LANG['IMG_API_SETTINGS_NOTE']) ?></p>
        <?php if (\mara\core\User::isAdmin()):
            $externalImage = $externalImage ?? ['profile'=>'venice','url'=>'https://api.venice.ai/api/v1','timeout'=>300,'key_configured'=>false]; ?>
        <form id="image-api-settings" autocomplete="off">
          <div class="form-group">
            <label for="image-api-profile"><?= $escape(LANG['IMG_API_PROFILE']) ?></label>
            <select id="image-api-profile">
              <option value="openai" <?= $externalImage['profile']==='openai'?'selected':'' ?>>OpenAI-compatible</option>
              <option value="venice" <?= $externalImage['profile']==='venice'?'selected':'' ?>>Venice</option>
            </select>
          </div>
          <div class="form-group">
            <label for="image-api-url"><?= $escape(LANG['IMG_API_URL']) ?></label>
            <input type="url" id="image-api-url" required maxlength="2048" value="<?= $escape($externalImage['url']) ?>">
          </div>
          <div class="form-group">
            <label for="image-api-key"><?= $escape(LANG['IMG_API_KEY']) ?></label>
            <input type="password" id="image-api-key" value="" autocomplete="new-password" maxlength="4096">
            <small id="image-api-key-state"><?= $escape(LANG[$externalImage['key_configured']?'IMG_API_KEY_SAVED':'IMG_API_KEY_EMPTY']) ?></small>
            <small><?= $escape(LANG['IMG_API_KEY_HELP']) ?></small>
          </div>
          <div class="form-group">
            <label for="image-api-tool-model"><?= $escape(LANG['IMG_API_TOOL_MODEL']) ?></label>
            <input id="image-api-tool-model" type="text" maxlength="256" value="<?= $escape($externalImage['tool_model'] ?? '') ?>">
            <small><?= $escape(LANG['IMG_API_TOOL_MODEL_HELP']) ?></small>
          </div>
          <label class="image-api-advanced"><input type="checkbox" id="image-api-clear-key"> <?= $escape(LANG['IMG_API_CLEAR_KEY']) ?></label>
          <div class="form-group">
            <label for="image-api-timeout"><?= $escape(LANG['IMG_API_TIMEOUT']) ?></label>
            <input type="number" id="image-api-timeout" min="30" max="1800" required value="<?= (int)$externalImage['timeout'] ?>">
          </div>
          <div class="image-server-actions">
            <button type="submit" class="image-button"><?= $escape(LANG['IMG_API_SAVE']) ?></button>
            <button type="button" class="image-button" id="image-api-test"><?= $escape(LANG['IMG_SERVER_TEST']) ?></button>
          </div>
          <p id="image-api-settings-status" role="status" aria-live="polite"></p>
        </form>
        <?php else: ?>
        <p><?= $escape(LANG['IMG_SERVER_ADMIN_ONLY']) ?></p>
        <?php endif; ?>
      </section>
      <p><?= $escape(LANG['IMG_SERVER_LOCAL_NOTE']) ?></p>

      <?php foreach ([
          'qwen2' => 'Qwen Image 2.1',
          'forge' => 'Forge',
      ] as $serverBackend => $serverTitle): ?>
        <div class="image-server-card">
          <h2><?= $escape($serverTitle) ?></h2>
          <p class="image-server-url"><?= $escape(
              (string)\mara\core\App::get(
                  'system.' . $serverBackend . '_url',
                  ''
              )
          ) ?></p>

          <div class="image-server-actions">
            <button type="button" class="image-button"
                    data-server-backend="<?= $escape($serverBackend) ?>"
                    data-server-action="test">
              <?= $escape(LANG['IMG_SERVER_TEST']) ?>
            </button>

            <?php if (\mara\core\User::isAdmin()): ?>
              <button type="button" class="image-button"
                      data-server-backend="<?= $escape($serverBackend) ?>"
                      data-server-action="start">
                <?= $escape(LANG['IMG_SERVER_START']) ?>
              </button>
              <button type="button" class="image-button"
                      data-server-backend="<?= $escape($serverBackend) ?>"
                      data-server-action="stop">
                <?= $escape(LANG['IMG_SERVER_STOP']) ?>
              </button>
            <?php endif; ?>
          </div>

          <p id="server-status-<?= $escape($serverBackend) ?>"
             role="status" aria-live="polite"></p>

          <?php if (\mara\core\User::isAdmin()):
              $runtimeClass = \mara\core\integration\ImageRuntimeSettings::class;
              $timeout = $runtimeClass::timeout($serverBackend);
              $timeoutDefault = $runtimeClass::defaultTimeout($serverBackend);
          ?>
            <form class="image-server-settings" data-runtime-backend="<?= $escape($serverBackend) ?>">

              <?php if ($serverBackend === 'qwen2'): ?>
                <?php if (isset($qwenLaunch)):
                    $launch = $qwenLaunch['settings'];
                    $defaultsJson = json_encode($qwenLaunch['defaults'], JSON_THROW_ON_ERROR);
                ?>
                  <section class="image-runtime-settings image-launch-settings" id="qwen-launch-settings" data-launch-settings
                        data-defaults="<?= $escape($defaultsJson) ?>">
                    <h3><?= $escape(LANG['IMG_LAUNCH_SETTINGS']) ?></h3>
                    <div class="form-group image-range-group">
                      <label for="qwen-vram"><?= $escape(LANG['IMG_LAUNCH_VRAM']) ?></label>
                      <div class="image-range">
                        <input type="range" id="qwen-vram" name="vram_half_gib" min="2" max="128" step="1"
                               value="<?= $launch['vram_half_gib'] ?>">
                        <output for="qwen-vram"><?= $launch['vram_half_gib'] / 2 ?></output><span>GiB</span>
                      </div>
                      <small><?= $escape(LANG['IMG_LAUNCH_VRAM_NOTE']) ?></small>
                    </div>
                    <?php foreach ([
                        'cpu_offload' => 'IMG_LAUNCH_OFFLOAD',
                        'diffusion_fa' => 'IMG_LAUNCH_FA',
                        'prefix_cache' => 'IMG_LAUNCH_CACHE',
                    ] as $key => $label): ?>
                      <label class="image-mode-toggle" for="qwen-<?= $escape($key) ?>">
                        <span><?= $escape(LANG[$label]) ?></span>
                        <input type="checkbox" role="switch" id="qwen-<?= $escape($key) ?>"
                               name="<?= $escape($key) ?>" <?= $launch[$key] ? 'checked' : '' ?>>
                        <span class="image-switch" aria-hidden="true"></span>
                      </label>
                    <?php endforeach; ?>
                    <div class="form-group">
                      <label for="qwen-cache-type"><?= $escape(LANG['IMG_LAUNCH_CACHE_TYPE']) ?></label>
                      <select id="qwen-cache-type" name="cache_type" <?= $launch['prefix_cache'] ? '' : 'disabled' ?>>
                        <?php foreach (\mara\core\integration\QwenLaunchSettings::CACHE_TYPES as $type): ?>
                          <option value="<?= $escape($type) ?>" <?= $launch['cache_type'] === $type ? 'selected' : '' ?>><?= $escape($type === 'auto' ? LANG['IMG_LAUNCH_AUTO'] : $type) ?></option>
                        <?php endforeach; ?>
                      </select>
                    </div>
                    <div class="form-group">
                      <label for="qwen-rng"><?= $escape(LANG['IMG_LAUNCH_RNG']) ?></label>
                      <select id="qwen-rng" name="rng">
                        <?php foreach (\mara\core\integration\QwenLaunchSettings::RNG_TYPES as $rng): ?>
                          <option value="<?= $escape($rng) ?>" <?= $launch['rng'] === $rng ? 'selected' : '' ?>><?= $escape($rng === 'auto' ? LANG['IMG_LAUNCH_AUTO'] : ($rng === 'std_default' ? 'std_default' : strtoupper($rng))) ?></option>
                        <?php endforeach; ?>
                      </select>
                      <small><?= $escape(LANG['IMG_LAUNCH_RNG_NOTE']) ?></small>
                    </div>
                    <label class="image-mode-toggle" for="qwen-verbose">
                      <span><?= $escape(LANG['IMG_LAUNCH_VERBOSE']) ?></span>
                      <input type="checkbox" id="qwen-verbose" name="verbose" role="switch" <?= $launch['verbose'] ? 'checked' : '' ?>>
                      <span class="image-switch" aria-hidden="true"></span>
                    </label>
                    <p class="image-launch-note"><?= $escape(LANG['IMG_LAUNCH_NOTE']) ?></p>
                  </section>
                <?php else: ?>
                  <p class="image-launch-note"><?= $escape(LANG['IMG_LAUNCH_NOT_INSTALLED']) ?></p>
                <?php endif; ?>
              <?php endif; ?>

              <?php if ($serverBackend === 'forge'): ?>
                <?php if (isset($forgeLaunch)):
                    $launch = $forgeLaunch['settings'];
                    $defaultsJson = json_encode($forgeLaunch['defaults'], JSON_THROW_ON_ERROR);
                    $modeLabels = [
                        'vram_mode' => ['IMG_FORGE_VRAM', [
                            'auto' => 'IMG_LAUNCH_AUTO', 'high' => 'IMG_FORGE_VRAM_HIGH',
                            'normal' => 'IMG_FORGE_VRAM_NORMAL', 'low' => 'IMG_FORGE_VRAM_LOW',
                            'none' => 'IMG_FORGE_VRAM_NONE',
                        ]],
                        'attention' => ['IMG_FORGE_ATTENTION', [
                            'auto' => 'IMG_LAUNCH_AUTO', 'split' => 'IMG_FORGE_ATTN_SPLIT',
                            'quad' => 'IMG_FORGE_ATTN_QUAD', 'pytorch' => 'IMG_FORGE_ATTN_PYTORCH',
                        ]],
                        'upcast' => ['IMG_FORGE_UPCAST', [
                            'auto' => 'IMG_LAUNCH_AUTO', 'force' => 'IMG_FORGE_UPCAST_FORCE',
                            'disable' => 'IMG_FORGE_UPCAST_DISABLE',
                        ]],
                    ];
                ?>
                  <section class="image-runtime-settings image-launch-settings" id="forge-launch-settings" data-launch-settings
                        data-defaults="<?= $escape($defaultsJson) ?>">
                    <h3><?= $escape(LANG['IMG_LAUNCH_SETTINGS']) ?></h3>
                    <?php foreach ($modeLabels as $key => [$label, $options]): ?>
                      <div class="form-group">
                        <label for="forge-<?= $escape($key) ?>"><?= $escape(LANG[$label]) ?></label>
                        <select id="forge-<?= $escape($key) ?>" name="<?= $escape($key) ?>">
                          <?php foreach ($options as $value => $optionLabel): ?>
                            <option value="<?= $escape($value) ?>" <?= $launch[$key] === $value ? 'selected' : '' ?>><?= $escape(LANG[$optionLabel]) ?></option>
                          <?php endforeach; ?>
                        </select>
                      </div>
                    <?php endforeach; ?>
                    <?php foreach ([
                        'offload' => 'IMG_FORGE_OFFLOAD',
                        'cuda_malloc' => 'IMG_FORGE_MALLOC',
                        'cuda_stream' => 'IMG_FORGE_STREAM',
                        'pin_shared_memory' => 'IMG_FORGE_PIN',
                        'disable_xformers' => 'IMG_FORGE_DISABLE_XFORMERS',
                    ] as $key => $label): ?>
                      <label class="image-mode-toggle" for="forge-<?= $escape($key) ?>">
                        <span><?= $escape(LANG[$label]) ?></span>
                        <input type="checkbox" role="switch" id="forge-<?= $escape($key) ?>"
                               name="<?= $escape($key) ?>" <?= $launch[$key] ? 'checked' : '' ?>>
                        <span class="image-switch" aria-hidden="true"></span>
                      </label>
                    <?php endforeach; ?>
                    <small><?= $escape(LANG['IMG_FORGE_OPT_NOTE']) ?></small>
                    <p class="image-launch-note"><?= $escape(LANG['IMG_LAUNCH_NOTE']) ?></p>
                  </section>
                <?php else: ?>
                  <p class="image-launch-note"><?= $escape(LANG['IMG_FORGE_NOT_INSTALLED']) ?></p>
                <?php endif; ?>
              <?php endif; ?>

              <section class="image-runtime-settings">
                <h3><?= $escape(LANG['IMG_RUNTIME_SETTINGS']) ?></h3>
                <div class="form-group image-range-group">
                  <label for="runtime-timeout-<?= $escape($serverBackend) ?>"><?= $escape(LANG['IMG_RUNTIME_TIMEOUT']) ?></label>
                  <div class="image-range">
                    <input type="range" id="runtime-timeout-<?= $escape($serverBackend) ?>"
                           name="timeout" min="<?= $runtimeClass::MIN_TIMEOUT ?>"
                           max="<?= $runtimeClass::MAX_TIMEOUT ?>" step="<?= $runtimeClass::TIMEOUT_STEP ?>"
                           value="<?= $timeout ?>" data-default="<?= $timeoutDefault ?>">
                    <output for="runtime-timeout-<?= $escape($serverBackend) ?>"><?= $timeout ?></output>
                    <span><?= $escape(LANG['IMG_SECONDS']) ?></span>
                  </div>
                  <small><?= $escape(LANG['IMG_RUNTIME_NOTE']) ?></small>
                </div>
              </section>
              <div class="image-server-actions">
                <button type="submit" class="image-button"><?= $escape(LANG['SAVE']) ?></button>
                <button type="button" class="image-button image-runtime-reset"><?= $escape(LANG['IMG_RUNTIME_RESET']) ?></button>
              </div>
              <p class="image-runtime-status" role="status" aria-live="polite"></p>
            </form>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>

      <section class="image-log-card">
        <h2><?= $escape(LANG['IMG_LOG_TITLE']) ?></h2>
        <p><?= $escape(LANG['IMG_LOG_NOTE']) ?></p>
        <button type="button" class="image-button" id="image-log-refresh"><?= $escape(LANG['IMG_LOG_REFRESH']) ?></button>
        <p id="image-log-status" role="status" aria-live="polite"></p>
        <pre id="image-log-content" tabindex="0"></pre>
      </section>

      <?php if (!\mara\core\User::isAdmin()): ?>
        <p><?= $escape(LANG['IMG_SERVER_ADMIN_ONLY']) ?></p>
      <?php endif; ?>
    </section>

    <section id="tab-gallery" class="settings-tab-panel" hidden>
      <div class="image-gallery-actions">
      <button type="button" class="image-button" id="gallery-refresh">
        <?= $escape(LANG['IMG_REFRESH']) ?>
      </button>
        <button type="button" class="image-button" id="gallery-select-all" aria-pressed="false" disabled><?= $escape(LANG['IMG_SELECT_ALL']) ?></button>
        <button type="button" class="image-button image-danger" id="gallery-delete-selected" hidden><?= $escape(LANG['IMG_BULK_DELETE']) ?></button>
        <button type="button" class="image-button" id="gallery-download-selected" hidden><?= $escape(LANG['IMG_BULK_DOWNLOAD']) ?></button>
        <span id="gallery-selection-count" aria-live="polite"></span>
      </div>
      <p id="gallery-status" role="status" aria-live="polite"></p>
      <div id="gallery" class="main-gallery-grid"></div>
    </section>
  </section>
</main>
<dialog id="image-crop-dialog" class="image-crop-dialog" aria-labelledby="image-crop-title">
  <h2 id="image-crop-title"><?= $escape(LANG['IMG_CROP']) ?></h2>
  <div class="image-crop-toolbar">
    <label for="image-crop-ratio"><?= $escape(LANG['IMG_CROP_RATIO']) ?></label>
    <select id="image-crop-ratio">
      <option value="free"><?= $escape(LANG['IMG_CROP_FREE']) ?></option>
      <option value="output"><?= $escape(LANG['IMG_CROP_OUTPUT_RATIO']) ?></option>
      <option value="1:1">1:1</option>
      <option value="4:3">4:3</option>
      <option value="3:4">3:4</option>
      <option value="16:9">16:9</option>
      <option value="9:16">9:16</option>
    </select>
    <button type="button" class="image-button image-crop-secondary" id="image-crop-reset"><?= $escape(LANG['IMG_CROP_RESET']) ?></button>
  </div>
  <div class="image-crop-stage">
    <canvas id="image-crop-canvas" width="1" height="1" aria-label="<?= $escape(LANG['IMG_CROP_SELECTION']) ?>"></canvas>
  </div>
  <div class="image-crop-coordinates">
    <?php foreach (['x' => 'IMG_CROP_X', 'y' => 'IMG_CROP_Y', 'w' => 'IMG_CROP_WIDTH', 'h' => 'IMG_CROP_HEIGHT'] as $coordinate => $label): ?>
      <div class="form-group">
        <label for="image-crop-<?= $coordinate ?>"><?= $escape(LANG[$label]) ?> (px)</label>
        <input type="number" id="image-crop-<?= $coordinate ?>" min="<?= in_array($coordinate, ['w', 'h'], true) ? 1 : 0 ?>" step="1" inputmode="numeric">
      </div>
    <?php endforeach; ?>
  </div>
  <small><?= $escape(LANG['IMG_CROP_NOTE']) ?></small>
  <small id="image-crop-mark-note" hidden><?= $escape(LANG['IMG_CROP_MARK_NOTE']) ?></small>
  <div id="image-crop-status" role="status" aria-live="polite"></div>
  <div class="image-crop-actions">
    <button type="button" class="image-button image-crop-secondary" id="image-crop-cancel"><?= $escape(LANG['IMG_CROP_CANCEL']) ?></button>
    <button type="button" class="image-button" id="image-crop-apply"><?= $escape(LANG['IMG_CROP_APPLY']) ?></button>
  </div>
</dialog>

<dialog id="image-mark-dialog" class="image-crop-dialog image-mark-dialog" aria-labelledby="image-mark-title">
  <h2 id="image-mark-title"><?= $escape(LANG['IMG_MARK']) ?></h2>
  <div class="image-mark-tools" role="group" aria-label="<?= $escape(LANG['IMG_MARK_TOOLS']) ?>">
    <?php foreach (['pen' => 'IMG_MARK_PEN', 'ellipse' => 'IMG_MARK_ELLIPSE', 'rect' => 'IMG_MARK_RECT', 'arrow' => 'IMG_MARK_ARROW', 'eraser' => 'IMG_MARK_ERASER', 'text' => 'IMG_MARK_TEXT'] as $tool => $label): ?>
      <button type="button" class="image-button image-mark-tool" data-mark-tool="<?= $tool ?>" aria-pressed="<?= $tool === 'pen' ? 'true' : 'false' ?>"><?= $escape(LANG[$label]) ?></button>
    <?php endforeach; ?>
  </div>
  <div class="image-mark-options">
    <div class="form-group" id="image-mark-color-group">
      <label for="image-mark-color"><?= $escape(LANG['IMG_MARK_COLOR']) ?></label>
      <div class="image-mark-palette">
        <?php foreach (['#ff0000'=>'IMG_MARK_RED','#ffdc00'=>'IMG_MARK_YELLOW','#00a040'=>'IMG_MARK_GREEN','#168bff'=>'IMG_MARK_BLUE','#ffffff'=>'IMG_MARK_WHITE','#000000'=>'IMG_MARK_BLACK'] as $color => $name): ?>
          <button type="button" class="image-mark-swatch" data-mark-color="<?= $color ?>"
                  style="--swatch:<?= $color ?>" title="<?= $escape(LANG[$name]) ?>"
                  aria-label="<?= $escape(LANG[$name]) ?>" aria-pressed="<?= $color === '#ff0000' ? 'true' : 'false' ?>"></button>
        <?php endforeach; ?>
        <input id="image-mark-color" type="color" value="#ff0000" title="<?= $escape(LANG['IMG_MARK_PALETTE_CUSTOM']) ?>" aria-label="<?= $escape(LANG['IMG_MARK_PALETTE_CUSTOM']) ?>">
      </div>
    </div>
    <div class="form-group" id="image-mark-width-group">
      <label for="image-mark-width"><?= $escape(LANG['IMG_MARK_WIDTH']) ?> (px)</label>
      <div class="image-range"><input id="image-mark-width" type="range" min="1" max="40" step="1" value="6"><output id="image-mark-width-value" for="image-mark-width">6</output></div>
    </div>
    <div class="form-group" id="image-mark-opacity-group">
      <label for="image-mark-opacity"><?= $escape(LANG['IMG_MARK_OPACITY']) ?> (%)</label>
      <div class="image-range"><input id="image-mark-opacity" type="range" min="10" max="100" step="5" value="100"><output id="image-mark-opacity-value" for="image-mark-opacity">100</output></div>
    </div>
    <label class="image-mark-check" id="image-mark-fill-group" hidden>
      <input id="image-mark-fill" type="checkbox"> <?= $escape(LANG['IMG_MARK_FILLED']) ?>
    </label>
    <div class="form-group" id="image-mark-text-group" hidden>
      <label for="image-mark-text"><?= $escape(LANG['IMG_MARK_LABEL']) ?></label>
      <input id="image-mark-text" type="text" maxlength="80" autocomplete="off" placeholder="<?= $escape(LANG['IMG_MARK_LABEL_PLACEHOLDER']) ?>">
    </div>
    <div class="form-group" id="image-mark-font-group" hidden>
      <label for="image-mark-font"><?= $escape(LANG['IMG_MARK_FONT']) ?> (px)</label>
      <div class="image-range"><input id="image-mark-font" type="range" min="12" max="128" step="2" value="36"><output id="image-mark-font-value" for="image-mark-font">36</output></div>
    </div>
  </div>
  <div class="image-crop-stage">
    <canvas id="image-mark-canvas" width="1" height="1" aria-label="<?= $escape(LANG['IMG_MARK_CANVAS']) ?>"></canvas>
  </div>
  <div class="image-mark-history">
    <button type="button" class="image-button image-crop-secondary" id="image-mark-undo"><?= $escape(LANG['IMG_MARK_UNDO']) ?></button>
    <button type="button" class="image-button image-crop-secondary" id="image-mark-redo"><?= $escape(LANG['IMG_MARK_REDO']) ?></button>
    <button type="button" class="image-button image-crop-secondary" id="image-mark-clear"><?= $escape(LANG['IMG_MARK_CLEAR']) ?></button>
    <label class="image-mark-check">
      <input id="image-mark-visible" type="checkbox" checked> <?= $escape(LANG['IMG_MARK_VISIBLE']) ?>
    </label>
  </div>
  <small><?= $escape(LANG['IMG_MARK_NOTE']) ?></small>
  <div id="image-mark-status" role="status" aria-live="polite"></div>
  <div class="image-crop-actions">
    <button type="button" class="image-button image-crop-secondary" id="image-mark-cancel"><?= $escape(LANG['IMG_CROP_CANCEL']) ?></button>
    <button type="button" class="image-button" id="image-mark-apply"><?= $escape(LANG['IMG_MARK_APPLY']) ?></button>
  </div>
</dialog>

<?php require DIR_TPL . '/modals.tpl.php'; ?>

<div id="modal_imageinfo" class="modal common-modal image-info-modal"
     role="dialog" aria-modal="true" aria-labelledby="image-info-title">
  <div class="modal-content">
    <button type="button" class="close"
            aria-label="<?= $escape(LANG['MODAL_CLOSE']) ?>"
            onclick="modalClose('modal_imageinfo');">&times;</button>
    <div class="content">
      <h2 id="image-info-title"><?= $escape(LANG['IMG_INFO']) ?></h2>
      <p id="image-info-status" role="status" aria-live="polite"></p>
      <div id="image-info-details" hidden>
        <h3><?= $escape(LANG['IMG_POS_PROMPT']) ?></h3>
        <pre id="image-info-positive"></pre>
        <h3><?= $escape(LANG['IMG_NEG_PROMPT']) ?></h3>
        <pre id="image-info-negative"></pre>
        <h3><?= $escape(LANG['IMG_INFO_PARAMETERS']) ?></h3>
        <pre id="image-info-settings"></pre>
      </div>
      <div class="modal-actions">
        <button type="button" id="image-info-use" disabled>
          <?= $escape(LANG['IMG_USE_PROMPT']) ?>
        </button>
        <button type="button" onclick="modalClose('modal_imageinfo');">
          <?= $escape(LANG['MODAL_CLOSE']) ?>
        </button>
      </div>
    </div>
  </div>
</div>

</body>
</html>
