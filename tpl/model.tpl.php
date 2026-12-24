<!-- ==========================================================
     MODEL EDITOR
     ========================================================== -->
<main class="app-content">
<section class="model-editor">

<!-- ======================================================
      LEFT / PORTRAIT
      ====================================================== -->

    <aside class="model-editor-side">

        <div class="model-editor-image">

            <button
                type="button"
                class="model-image-delete"
                title="<?php echo htmlspecialchars(LANG['MODEL_IMAGE_DELETE']); ?>"
                aria-label="<?php echo htmlspecialchars(LANG['MODEL_IMAGE_DELETE']); ?>">
                ×
            </button>

            <button
                type="button"
                class="model-image-button"
                title="<?php echo htmlspecialchars(LANG['MODEL_IMAGE_SELECT']); ?>" onclick="addImage('modelImageModal')">

                <img
                    id="model-avatar" 
                    src="<?php echo DIR_HOST.'/assets/img/models/'.htmlspecialchars($image ?? 'noimage.png'); ?>"
                    alt="<?php echo htmlspecialchars($name ?? ''); ?>"
                    class="model-editor-avatar">

            </button>

        </div>

        <p class="model-image-help">
            <?php echo LANG['MODEL_IMAGE_HELP']; ?>
        </p>

    </aside>


    <!-- ======================================================
         MAIN
         ====================================================== -->

    <div class="model-editor-main">

        <form class="model-editor-form" method="post" action="<?php echo DIR_HOST; ?>/main/savemodel">

            <?php if (!empty($card_import_token)): ?>
                <input type="hidden" name="card_import_token"
                       value="<?= htmlspecialchars($card_import_token, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="card_csrf_token"
                       value="<?= htmlspecialchars($card_csrf_token, ENT_QUOTES, 'UTF-8') ?>">
                <p class="character-card-notice">
                    <?= htmlspecialchars(LANG['CARD_IMPORT_NOTICE'], ENT_QUOTES, 'UTF-8') ?>
                </p>
            <?php endif; ?>


            <input type="hidden" name="id" value="<?php echo (int)($id ?? 0); ?>">
            <input type="hidden" name="image_path" id="hidden-image-input" value="<?= htmlspecialchars((string)($image ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
            <input
                type="hidden"
                id="modelinfo"
                name="modelinfo"
                value="<?php echo htmlspecialchars(json_encode($modelinfo ?? [], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8'); ?>">

            <!-- HEADER -->

            <header class="model-editor-header">

                <div>
                    <h1 class="model-editor-title">
                        <?php echo htmlspecialchars($name ?? ''); ?>
                    </h1>

                    <p class="model-editor-description">
                        <?php echo htmlspecialchars($name ?? ''); ?> <?php echo LANG['MODEL_SETTINGS_SUFFIX']; ?>
                    </p>
                </div>

                <button
                    type="submit"
                    class="btn btn-primary">
                    <?php echo LANG['SAVE']; ?>
                </button>

            </header>


            <!-- ==================================================
                 TABS
                 ================================================== -->

            <nav class="settings-tabs model-tabs">

                <button
                    type="button"
                    class="settings-tab active"
                    data-model-tab="general">
                    <?php echo LANG['MODEL_TAB_GENERAL']; ?>
                </button>

                <button
                    type="button"
                    class="settings-tab"
                    data-model-tab="behavior">
                    <?php echo LANG['MODEL_TAB_BEHAVIOR']; ?>
                </button>

                <button
                    type="button"
                    class="settings-tab"
                    data-model-tab="parameters">
                    <?php echo LANG['MODEL_TAB_PARAMETERS']; ?>
                </button>

                <button
                    type="button"
                    class="settings-tab"
                    data-model-tab="capabilities">
                    <?php echo LANG['MODEL_TAB_CAPABILITIES']; ?>
                </button>

                <button
                    type="button"
                    class="settings-tab"
                    data-model-tab="rag">
                    RAG
                </button>

                <button
                    type="button"
                    class="settings-tab"
                    data-model-tab="runtime">
                    <?php echo LANG['MODEL_TAB_RUNTIME']; ?>
                </button>

            </nav>


            <!-- ==================================================
                 GENERAL
                 ================================================== -->

            <section
                class="model-tab-panel"
                data-model-panel="general">

                <div class="settings-section">

                    <div class="settings-section-title">
                        <h2><?php echo LANG['MODEL_TAB_GENERAL']; ?></h2>
                        <p>
                            <?php echo LANG['MODEL_GENERAL_HELP']; ?>
                        </p>
                    </div>


                    <!-- NAME -->

                    <div class="settings-field">

                        <label for="model-name">
                            <?php echo LANG['NAME']; ?>
                        </label>

                        <input
                            type="text"
                            id="model-name"
                            name="name"
                            value="<?php echo htmlspecialchars($name ?? ''); ?>"
                            placeholder="<?php echo htmlspecialchars(LANG['MODEL_NAME_PLACEHOLDER']); ?>">

                    </div>


                    <!-- PROVIDER -->

                    <div class="settings-field">

                        <label for="model-provider">
                            <?php echo LANG['MODEL_PROVIDER']; ?>
                        </label>

                        <select
                            id="model-provider"
                            name="provider">

                            <?php foreach (\mara\core\provider\OpenAICompatibleProvider::supported() as $providerName) { ?>
                              <option
                                value="<?php echo htmlspecialchars($providerName); ?>"
                                <?php echo (($provider ?? '') === $providerName) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($providerName === 'openai' ? LANG['EXTERNAL_PROVIDER'] : $providerName); ?>
                              </option>
                            <?php } ?>

                        </select>

                    </div>


                                        <!-- BASE MODEL -->

                    <div class="settings-field">

                        <label for="base-model">
                            <?php echo LANG['MODEL_BASE_MODEL']; ?>
                        </label>

                        <select
                            id="base-model"
                            name="basemodel">

                            <option value="<?php echo htmlspecialchars($basemodel ?? ''); ?>" selected>
                                <?php echo htmlspecialchars($basemodel ?? ''); ?>
                            </option>

                        </select>

                    </div>

                    <div class="settings-field" id="remote-model-field" <?= ($provider ?? '') === 'openai' ? '' : 'hidden' ?>>
                        <label for="remote-model-id"><?= LANG['EXTERNAL_MODEL_ID'] ?></label>
                        <div>
                          <div class="remote-model-entry">
                          <input type="text" id="remote-model-id" maxlength="256" value="<?= htmlspecialchars(($provider ?? '') === 'openai' ? ($basemodel ?? '') : '', ENT_QUOTES, 'UTF-8') ?>" placeholder="Qwen/Qwen2.5-7B-Instruct">
                          <button type="button" class="btn" id="remote-model-apply"><?= LANG['EXTERNAL_USE_MODEL'] ?></button>
                          </div>
                          <small class="external-api-help"><?= LANG['EXTERNAL_MODEL_HELP'] ?></small>
                        </div>
                    </div>

                    <!-- MMPROJ -->

                    <div id="model-mmproj-field" <?= ($provider ?? '') === 'llamacpp' ? '' : 'hidden' ?>>
                        <div class="settings-field">
                            <label for="model-mmproj">
                                <?= htmlspecialchars(LANG['MODEL_MMPROJ']) ?>
                            </label>

                            <select id="model-mmproj" name="mmproj">
                                <option value=""><?= htmlspecialchars(LANG['MODEL_MMPROJ_NONE']) ?></option>
                                <?php if (($mmproj ?? '') !== ''): ?>
                                    <option value="<?= htmlspecialchars($mmproj) ?>" selected><?= htmlspecialchars($mmproj) ?></option>
                                <?php endif; ?>
                            </select>
                        </div>
                    </div>
                                        <!-- MODEL INFORMATION -->
                    <div class="model-base-info-row">
                      <div class="model-base-info">

                          <div class="model-base-info-header">
                              <?php echo LANG['MODEL_BASE_MODEL']; ?> tulajdonságai
                          </div>

                          <div class="model-base-properties">

                              <div>
                                  <span><?php echo LANG['MODEL_PARAMETERS']; ?></span>
                                  <strong id="modelinfo-size"><?php echo htmlspecialchars($modelinfo['size'] ?? '-'); ?></strong>
                              </div>

                              <div>
                                  <span><?php echo LANG['MODEL_QUANTIZATION']; ?></span>
                                  <strong id="modelinfo-quantization"><?php echo htmlspecialchars($modelinfo['quantization'] ?? '-'); ?></strong>
                              </div>

                              <div>
                                  <span>Context</span>
                                  <strong id="modelinfo-context">
                                    <?php
                                      echo !empty($modelinfo['context'])
                                        ? number_format((int)$modelinfo['context'], 0, '', ' ')
                                        : '-';
                                    ?>
                                  </strong>
                              </div>

                          </div>

                          <?php
                            $baseCapabilities = [];

                            if (!empty($modelinfo['vision']))   $baseCapabilities[] = 'Vision';
                            if (!empty($modelinfo['video']))    $baseCapabilities[] = 'Video';
                            if (!empty($modelinfo['audio']))    $baseCapabilities[] = 'Audio';
                            if (!empty($modelinfo['tools']))    $baseCapabilities[] = 'Tools';
                            if (!empty($modelinfo['thinking'])) $baseCapabilities[] = 'Thinking';
                          ?>

                            <?php $externalMetaLabels = [
                                'yes'=>LANG['API_META_YES'], 'no'=>LANG['API_META_NO'], 'unknown'=>LANG['API_META_UNKNOWN'],
                                'fields'=>[
                                    'display_name'=>LANG['API_META_NAME'], 'owned_by'=>LANG['API_META_OWNER'],
                                    'description'=>LANG['API_META_DESCRIPTION'], 'context'=>LANG['API_META_CONTEXT'],
                                    'max_output'=>LANG['API_META_OUTPUT'], 'size'=>LANG['MODEL_PARAMETERS'],
                                    'quantization'=>LANG['MODEL_QUANTIZATION'], 'active_parameters'=>LANG['API_META_ACTIVE'],
                                    'tools'=>LANG['API_META_TOOLS'], 'vision'=>LANG['API_META_VISION'],
                                    'video'=>LANG['API_META_VIDEO'], 'audio'=>LANG['API_META_AUDIO'],
                                    'thinking'=>LANG['API_META_THINKING'], 'provider_web_search'=>LANG['API_META_WEB'],
                                    'structured_output'=>LANG['API_META_STRUCTURED'], 'privacy'=>LANG['API_META_PRIVACY'],
                                    'available_on_current_plan'=>LANG['API_META_PLAN'], 'gated'=>LANG['API_META_GATED'],
                                    'offline'=>LANG['API_META_OFFLINE'], 'status'=>LANG['API_META_STATUS'],
                                    'availability'=>LANG['API_META_AVAILABILITY'], 'model_class'=>LANG['API_META_CLASS'],
                                    'license'=>LANG['API_META_LICENSE'], 'input_usd_per_million'=>LANG['API_META_PRICE_INPUT'],
                                    'output_usd_per_million'=>LANG['API_META_PRICE_OUTPUT'], 'metadata_endpoint'=>LANG['API_META_SOURCE'],
                                    'metadata_checked_at'=>LANG['API_META_CHECKED'],
                                ],
                            ]; ?>
                            <details <?= ($provider ?? '') === 'openai' ? '' : 'hidden' ?> class="model-api-metadata">
                              <summary><?= htmlspecialchars(LANG['API_META_TITLE'], ENT_QUOTES, 'UTF-8') ?></summary>
                              <p><?= htmlspecialchars(LANG['API_META_HELP'], ENT_QUOTES, 'UTF-8') ?></p>
                              <dl id="modelinfo-provider-details" data-labels="<?= htmlspecialchars(json_encode($externalMetaLabels, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>"></dl>
                            </details>
                            <div class="model-base-capabilities" id="modelinfo-capabilities">
                          <?php if (empty($baseCapabilities) && (($modelinfo['capabilities_known'] ?? (($provider ?? '') === 'llamacpp' ? false : true)) === false)) { ?>
                              <span>Capabilities not detected</span>
                          <?php } ?>
                          <?php if (!empty($baseCapabilities)) { ?>
                              <?php foreach ($baseCapabilities as $capability) { ?>
                                <span><?php echo $capability; ?></span>
                              <?php } ?>
                          <?php } ?>
                            </div>

                      </div>
                    </div>


                                        <!-- NOTE -->

                    <div class="settings-field settings-field-textarea">

                        <label for="model-note">
                            <?php echo LANG['NOTE']; ?>
                        </label>

                        <textarea
                            id="model-note"
                            name="note"
                            rows="3"
                            placeholder="<?php echo htmlspecialchars(LANG['MODEL_NOTE_PLACEHOLDER']); ?>"><?php echo htmlspecialchars($note ?? ''); ?></textarea>

                    </div>


                    <!-- VOICE -->

                    <div class="settings-field">

                        <label for="voice-id">
                            <?php echo LANG['VOICE']; ?>
                        </label>

                        <select
                            id="voice-id"
                            name="voice_id">
                            <option value="0">
                                <?php echo LANG['NO_VOICE']; ?>
                            </option>
                            <?php echo $voiceselect; ?>
                        </select>

                    </div>


                    <div class="settings-field">
                        <label for="model-stream"><?= LANG['MODEL_STREAM'] ?></label>
                        <div class="model-private-control">
                            <input type="hidden" name="stream_reply" value="0">
                            <label class="switch">
                                <input type="checkbox" id="model-stream" name="stream_reply" value="1"
                                    <?= filter_var($parameters['stream_reply'] ?? true, FILTER_VALIDATE_BOOLEAN) ? 'checked' : '' ?>>
                                <span class="switch-slider"></span>
                            </label>
                        </div>
                    </div>

                    <div class="settings-field">
                        <label for="model-memory"><?= LANG['MODEL_MEMORY_ENABLED'] ?></label>
                        <div class="model-private-control">
                            <input type="hidden" name="memory_enabled" value="0">
                            <label class="switch">
                                <input type="checkbox" id="model-memory" name="memory_enabled" value="1"
                                    <?= filter_var($parameters['memory_enabled'] ?? false, FILTER_VALIDATE_BOOLEAN) ? 'checked' : '' ?>>
                                <span class="switch-slider"></span>
                            </label>
                        </div>
                    </div>

                    <div class="settings-field" id="memory-review-setting" style="display:none">
                        <label for="model-memory-review"><?= LANG['MODEL_MEMORY_REVIEW'] ?></label>
                        <div class="model-private-control">
                            <input type="hidden" name="memory_review" value="0">
                            <label class="switch">
                                <input type="checkbox" id="model-memory-review" name="memory_review" value="1"
                                    <?= filter_var($parameters['memory_review'] ?? true, FILTER_VALIDATE_BOOLEAN) ? 'checked' : '' ?>>
                                <span class="switch-slider"></span>
                            </label>
                        </div>
                    </div>
                    <script>
                    (() => {
                        const memory = document.getElementById('model-memory');
                        const setting = document.getElementById('memory-review-setting');
                        const sync = () => { setting.style.display = memory.checked ? '' : 'none'; };
                        memory.addEventListener('change', sync);
                        sync();
                    })();
                    </script>

                    <!-- PRIVATE / OWN MODEL -->
                    <div class="settings-field model-private-field">
                        <label>
                            <?php echo LANG['MODEL_PRIVATE']; ?>
                        </label>

                        <div class="model-private-control">

                            <label class="switch">
                                <input
                                    type="checkbox"
                                    name="private_model"
                                    value="1"
                                    <?php echo ((int)($user_id ?? 0) > 0) ? 'checked' : ''; ?>>
                                <span class="switch-slider"></span>
                            </label>

                            <span class="model-private-description">
                                <?php echo LANG['MODEL_PRIVATE_HELP']; ?>
                            </span>
                        </div>
                    </div>

                    <div class="settings-field">
                        <label for="context_limit">Context limit</label>

                        <div class="rag-range range-group">
                            <input
                                type="range"
                                id="context_limit"
                                name="context_limit"
                                min="60"
                                max="95"
                                step="1"
                                value="<?php echo (int)($parameters['context_limit'] ?? 75); ?>">

                            <input
                                type="number"
                                class="range-number"
                                min="60"
                                max="95"
                                step="1"
                                value="<?php echo (int)($parameters['context_limit'] ?? 75); ?>">
                        </div>
                    </div>                    

                </div>

            </section>


            <!-- ==================================================
                 BEHAVIOR
                 ================================================== -->

<section
    class="model-tab-panel"
    data-model-panel="behavior"
    hidden>

    <div class="settings-section">

        <div class="settings-section-title">
            <h2><?php echo LANG['MODEL_TAB_BEHAVIOR']; ?></h2>
            <p>
                <?php echo LANG['MODEL_BEHAVIOR_HELP']; ?>
            </p>
        </div>


        <!-- SYSTEM PROMPT -->

        <div class="settings-field settings-field-textarea model-prompt-field">

            <label for="model-system-prompt">
                <?php echo LANG['MODEL_SYSTEM_PROMPT']; ?>
            </label>

            <textarea
                id="model-system-prompt"
                name="system_prompt"
                rows="8"
                placeholder="<?php echo htmlspecialchars(LANG['MODEL_SYSTEM_PROMPT_PLACEHOLDER']); ?>"><?php echo htmlspecialchars($prompt ?? ''); ?></textarea>

        </div>


        <!-- PSYCHE SWITCH -->

        <div class="settings-field model-psyche-switch">

            <label>
                <?php echo LANG['MODEL_PSYCHE']; ?>
            </label>

            <div class="model-switch-control">

                <label class="switch">
                    <input
                        type="checkbox"
                        id="model-psyche-enabled"
                        name="psyche"
                        value="1"
                        <?php echo !empty($psyche) ? 'checked' : ''; ?>>

                    <span class="switch-slider"></span>
                </label>

                <span class="model-switch-description">
                    <?php echo LANG['MODEL_PSYCHE_HELP']; ?>
                </span>

            </div>

        </div>

        <!-- PSYCHE CONTENT -->

        <div
            class="model-psyche-content"
            id="model-psyche-content">

          <!-- PSYCHE HISTORY -->

          <div class="psyche-history">

              <div class="psyche-history-header">
                  <?php echo LANG['MODEL_PSYCHE_HISTORY']; ?>
              </div>

              <div class="psyche-history-list">

                  <input type="hidden" id="psyche-id" name="psyche_id" value="<?= (int)($psyche_data['id'] ?? 0) ?>">
                  <input type="hidden" id="psyche-version" name="psyche_version" value="<?= htmlspecialchars($psyche_data['version'] ?? '') ?>">
                  <?php foreach (empty($psyche_data) ? [] : [$psyche_data, ...($past ?? [])] as $index => $record) { ?>
                    <button
                        type="button"
                        class="psyche-history-item<?= $index === 0 ? ' active' : '' ?>"
                        aria-pressed="<?= $index === 0 ? 'true' : 'false' ?>"
                        data-current="<?= $index === 0 ? '1' : '0' ?>"
                        data-psyche="<?= htmlspecialchars(json_encode([
                            'id' => (int)$record['id'],
                            'version' => $record['version'],
                            'prompt' => (string)$record['prompt'],
                            'memory' => (string)$record['memory'],
                            'reason' => (string)$record['reason'],
                        ], JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR), ENT_QUOTES, 'UTF-8') ?>">
                        <span>#<?= (int)$record['id'] ?> · <?= htmlspecialchars($record['prompt_modify']) ?>
                            <?= $index === 0 ? ' · '.htmlspecialchars(LANG['MODEL_PSYCHE_ACTIVE']) : '' ?></span>
                    </button>
                  <?php } ?>

              </div>

          </div>            

            <!-- PSYCHE PROMPT -->

            <div class="settings-field settings-field-textarea model-psyche-prompt">

                <label for="psyche-prompt">
                    <?= htmlspecialchars(LANG['MODEL_PSYCHE_PROMPT']) ?>
                </label>

                <textarea
                    id="psyche-prompt"
                    name="psyche_prompt"
                    rows="10"
                    placeholder="<?php echo htmlspecialchars(LANG['MODEL_PSYCHE_PROMPT_PLACEHOLDER']); ?>"><?= "\n".htmlspecialchars($psyche_data['prompt'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>

            </div>


            <!-- MEMORY -->

            <div class="settings-field settings-field-textarea">

                <label for="psyche-memory">
                    <?= htmlspecialchars(LANG['MODEL_PSYCHE_MEMORY']) ?>
                </label>

                <textarea
                    id="psyche-memory"
                    name="psyche_memory"
                    rows="4"
                    placeholder="<?php echo htmlspecialchars(LANG['MODEL_PSYCHE_MEMORY_PLACEHOLDER']); ?>"><?= "\n".htmlspecialchars($psyche_data['memory'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>

            </div>


            <!-- REASON -->

            <div class="settings-field settings-field-textarea">

                <label for="psyche-reason">
                    <?= htmlspecialchars(LANG['MODEL_PSYCHE_REASON']) ?>
                </label>

                <textarea
                    id="psyche-reason"
                    name="psyche_reason"
                    rows="4"
                    placeholder="<?php echo htmlspecialchars(LANG['MODEL_PSYCHE_REASON_PLACEHOLDER']); ?>"><?= "\n".htmlspecialchars($psyche_data['reason'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>

            </div>


            <!-- INSERT -->

            <div class="settings-field">

                <label>
                    <?php echo LANG['MODEL_PSYCHE_NEW']; ?>
                </label>

                <div class="model-switch-control">

                    <label class="switch">
                        <input
                            type="checkbox"
                            id="psyche-insert"
                            name="psyche_insert"
                            value="1">

                        <span class="switch-slider"></span>
                    </label>

                    <span class="model-switch-description">
                        <?php echo LANG['MODEL_PSYCHE_INSERT_HELP']; ?>
                    </span>

                </div>

            </div>

        </div>

    </div>

</section>


            <!-- ==================================================
                 PARAMETERS
                 ================================================== -->
<!-- ==================================================
     PARAMETERS
     ================================================== -->

<section
    class="model-tab-panel"
    data-model-panel="parameters"
    hidden>

    <div class="settings-section">

        <div class="settings-section-title">
            <h2><?php echo LANG['MODEL_TAB_PARAMETERS']; ?></h2>
            <p>
                <?php echo LANG['MODEL_PARAMETERS_HELP']; ?>
            </p>
        </div>


        <div class="model-parameters-grid">


            <!-- TEMPERATURE -->

            <div class="parameter-item range-group">

                <div class="parameter-header">
                    <div>
                        <label for="param-temperature">
                            <?php echo LANG['MODEL_PARAM_TEMPERATURE']; ?>
                        </label>

                        <span class="parameter-help">
                            <?php echo LANG['MODEL_PARAM_TEMPERATURE_HELP']; ?>
                        </span>
                    </div>

                    <input
                        type="number"
                        class="range-number"
                        min="0"
                        max="2"
                        step="0.05"
                        value="<?php echo htmlspecialchars($parameters['temperature'] ?? 0.7); ?>">
                </div>

                <input
                    type="range"
                    id="param-temperature"
                    name="temperature"
                    min="0"
                    max="2"
                    step="0.05"
                    value="<?php echo htmlspecialchars($parameters['temperature'] ?? 0.7); ?>">
            </div>


            <!-- NUM CTX -->

            <div class="parameter-item range-group">

                <div class="parameter-header">
                    <div>
                        <label for="param-num-ctx">
                            <?php echo LANG['MODEL_PARAM_NUM_CTX']; ?>
                        </label>

                        <span class="parameter-help">
                            <?php echo LANG['MODEL_PARAM_NUM_CTX_HELP']; ?>
                        </span>
                    </div>

                    <input
                        type="number"
                        class="range-number"
                        min="1024"
                        max="131072"
                        step="1024"
                        value="<?php echo (int)($parameters['num_ctx'] ?? 4096); ?>">
                </div>

                <input
                    type="range"
                    id="param-num-ctx"
                    name="num_ctx"
                    min="1024"
                    max="131072"
                    step="1024"
                    value="<?php echo (int)($parameters['num_ctx'] ?? 4096); ?>">
            </div>


            <?php foreach ([
                ['dynatemp_range', 'RANGE', '0', 2],
                ['dynatemp_exponent', 'EXPONENT', '1', 5],
            ] as [$key, $label, $default, $max]):
                $value = htmlspecialchars((string)($parameters[$key] ?? ''), ENT_QUOTES, 'UTF-8');
                $disabled = ($provider ?? '') === 'llamacpp' ? '' : 'disabled';
            ?>
                <div class="parameter-item range-group" data-llamacpp-sampler data-range-optional
                     <?= $disabled === '' ? '' : 'hidden' ?>>
                    <div class="parameter-header">
                        <div>
                            <label for="param-<?= $key ?>"><?= LANG['MODEL_DYNATEMP_' . $label] ?></label>
                            <span class="parameter-help"><?= LANG['MODEL_DYNATEMP_' . $label . '_HELP'] ?></span>
                        </div>
                        <input type="number" class="range-number" id="param-<?= $key ?>" name="<?= $key ?>"
                               min="0" step="any" placeholder="<?= $default ?>"
                               value="<?= $value ?>" <?= $disabled ?>>
                    </div>
                    <input type="range" min="0" max="<?= $max ?>" step="0.01"
                           aria-label="<?= htmlspecialchars(LANG['MODEL_DYNATEMP_' . $label], ENT_QUOTES, 'UTF-8') ?>"
                           data-default="<?= $default ?>" value="<?= $value !== '' ? $value : $default ?>"
                           <?= $disabled ?>>
                </div>
            <?php endforeach; ?>

            <!-- REPEAT PENALTY -->

            <div class="parameter-item range-group">

                <div class="parameter-header">
                    <div>
                        <label for="param-repeat-penalty">
                            <?php echo LANG['MODEL_PARAM_REPEAT_PENALTY']; ?>
                        </label>

                        <span class="parameter-help">
                            <?php echo LANG['MODEL_PARAM_REPEAT_PENALTY_HELP']; ?>
                        </span>
                    </div>

                    <input
                        type="number"
                        class="range-number"
                        min="0"
                        max="2"
                        step="0.05"
                        value="<?php echo htmlspecialchars($parameters['repeat_penalty'] ?? 1.1); ?>">
                </div>

                <input
                    type="range"
                    id="param-repeat-penalty"
                    name="repeat_penalty"
                    min="0"
                    max="2"
                    step="0.05"
                    value="<?php echo htmlspecialchars($parameters['repeat_penalty'] ?? 1.1); ?>">
            </div>


            <!-- DRY: llama.cpp -->
            <?php foreach ([
                ['dry_multiplier', 'MULTIPLIER', 0, 5, 0.05, 0],
                ['dry_base', 'BASE', 1, 4, 0.05, 1.75],
                ['dry_allowed_length', 'LENGTH', 0, 20, 1, 2],
            ] as [$dryKey, $dryLabel, $dryMin, $dryMax, $dryStep, $dryDefault]): ?>
                <div class="parameter-item range-group">
                    <div class="parameter-header">
                        <div>
                            <label for="param-<?= $dryKey ?>">
                                <?= LANG['MODEL_DRY_' . $dryLabel] ?>
                            </label>
                            <span class="parameter-help">
                                <?= LANG['MODEL_DRY_' . $dryLabel . '_HELP'] ?>
                            </span>
                        </div>
                        <input type="number" class="range-number"
                               aria-label="<?= htmlspecialchars(LANG['MODEL_DRY_' . $dryLabel], ENT_QUOTES, 'UTF-8') ?>"
                               min="<?= $dryMin ?>" max="<?= $dryMax ?>" step="<?= $dryStep ?>"
                               value="<?= htmlspecialchars((string)($parameters[$dryKey] ?? $dryDefault), ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                    <input type="range" id="param-<?= $dryKey ?>" name="<?= $dryKey ?>"
                           min="<?= $dryMin ?>" max="<?= $dryMax ?>" step="<?= $dryStep ?>"
                           value="<?= htmlspecialchars((string)($parameters[$dryKey] ?? $dryDefault), ENT_QUOTES, 'UTF-8') ?>">
                </div>
            <?php endforeach; ?>

            <?php
                $dryWindow = (int)($parameters['dry_penalty_last_n'] ?? 64);
                $drySlider = $dryWindow === -1 ? 64 : max(0, min(8192, $dryWindow));
            ?>
            <div class="parameter-item range-group">
                <div class="parameter-header">
                    <div>
                        <label for="param-dry-last-n"><?= LANG['MODEL_DRY_LAST_N'] ?></label>
                        <span class="parameter-help"><?= LANG['MODEL_DRY_LAST_N_HELP'] ?></span>
                    </div>
                    <input type="number" class="range-number" id="number-dry-last-n"
                           aria-label="<?= htmlspecialchars(LANG['MODEL_DRY_LAST_N'], ENT_QUOTES, 'UTF-8') ?>"
                           min="0" max="8192" step="64" value="<?= $drySlider ?>">
                </div>
                <input type="range" id="param-dry-last-n" name="dry_penalty_last_n"
                       min="0" max="8192" step="64" value="<?= $drySlider ?>">
                <div class="parameter-option">
                    <label class="switch">
                        <input type="checkbox" id="dry-last-auto" name="dry_last_auto"
                               value="1" <?= $dryWindow === -1 ? 'checked' : '' ?>>
                        <span class="switch-slider"></span>
                    </label>
                    <span><?= LANG['MODEL_PARAM_FULL_CONTEXT'] ?></span>
                </div>
            </div>

            <!-- TOP P -->

            <div class="parameter-item range-group">

                <div class="parameter-header">
                    <div>
                        <label for="param-top-p">
                            <?php echo LANG['MODEL_PARAM_TOP_P']; ?>
                        </label>

                        <span class="parameter-help">
                            <?php echo LANG['MODEL_PARAM_TOP_P_HELP']; ?>
                        </span>
                    </div>

                    <input
                        type="number"
                        class="range-number"
                        min="0"
                        max="1"
                        step="0.01"
                        value="<?php echo htmlspecialchars($parameters['top_p'] ?? 0.9); ?>">
                </div>

                <input
                    type="range"
                    id="param-top-p"
                    name="top_p"
                    min="0"
                    max="1"
                    step="0.01"
                    value="<?php echo htmlspecialchars($parameters['top_p'] ?? 0.9); ?>">
            </div>


            <!-- TOP K -->

            <div class="parameter-item range-group">

                <div class="parameter-header">
                    <div>
                        <label for="param-top-k">
                            <?php echo LANG['MODEL_PARAM_TOP_K']; ?>
                        </label>

                        <span class="parameter-help">
                            <?php echo LANG['MODEL_PARAM_TOP_K_HELP']; ?>
                        </span>
                    </div>

                    <input
                        type="number"
                        class="range-number"
                        min="0"
                        max="200"
                        step="1"
                        value="<?php echo (int)($parameters['top_k'] ?? 40); ?>">
                </div>

                <input
                    type="range"
                    id="param-top-k"
                    name="top_k"
                    min="0"
                    max="200"
                    step="1"
                    value="<?php echo (int)($parameters['top_k'] ?? 40); ?>">
            </div>


            <!-- MIN P -->

            <div class="parameter-item range-group">

                <div class="parameter-header">
                    <div>
                        <label for="param-min-p">
                            <?php echo LANG['MODEL_PARAM_MIN_P']; ?>
                        </label>

                        <span class="parameter-help">
                            <?php echo LANG['MODEL_PARAM_MIN_P_HELP']; ?>
                        </span>
                    </div>

                    <input
                        type="number"
                        class="range-number"
                        min="0"
                        max="1"
                        step="0.01"
                        value="<?php echo htmlspecialchars($parameters['min_p'] ?? 0.05); ?>">
                </div>

                <input
                    type="range"
                    id="param-min-p"
                    name="min_p"
                    min="0"
                    max="1"
                    step="0.01"
                    value="<?php echo htmlspecialchars($parameters['min_p'] ?? 0.05); ?>">
            </div>


            <!-- PRESENCE PENALTY -->

            <div class="parameter-item range-group">

                <div class="parameter-header">
                    <div>
                        <label for="param-presence-penalty">
                            <?php echo LANG['MODEL_PARAM_PRESENCE_PENALTY']; ?>
                        </label>

                        <span class="parameter-help">
                            <?php echo LANG['MODEL_PARAM_PRESENCE_PENALTY_HELP']; ?>
                        </span>
                    </div>

                    <input
                        type="number"
                        class="range-number"
                        min="-2"
                        max="2"
                        step="0.05"
                        value="<?php echo htmlspecialchars($parameters['presence_penalty'] ?? 0); ?>">
                </div>

                <input
                    type="range"
                    id="param-presence-penalty"
                    name="presence_penalty"
                    min="-2"
                    max="2"
                    step="0.05"
                    value="<?php echo htmlspecialchars($parameters['presence_penalty'] ?? 0); ?>">
            </div>


            <!-- FREQUENCY PENALTY -->

            <div class="parameter-item range-group">

                <div class="parameter-header">
                    <div>
                        <label for="param-frequency-penalty">
                            <?php echo LANG['MODEL_PARAM_FREQUENCY_PENALTY']; ?>
                        </label>

                        <span class="parameter-help">
                            <?php echo LANG['MODEL_PARAM_FREQUENCY_PENALTY_HELP']; ?>
                        </span>
                    </div>

                    <input
                        type="number"
                        class="range-number"
                        min="-2"
                        max="2"
                        step="0.05"
                        value="<?php echo htmlspecialchars($parameters['frequency_penalty'] ?? 0); ?>">
                </div>

                <input
                    type="range"
                    id="param-frequency-penalty"
                    name="frequency_penalty"
                    min="-2"
                    max="2"
                    step="0.05"
                    value="<?php echo htmlspecialchars($parameters['frequency_penalty'] ?? 0); ?>">
            </div>


            <!-- MAX TOKENS -->

            <div class="parameter-item parameter-max-tokens range-group">

                <div class="parameter-header">

                    <div>
                        <label for="param-max-tokens">
                            <?php echo LANG['MODEL_PARAM_MAX_TOKENS']; ?>
                        </label>

                        <span class="parameter-help">
                            <?php echo LANG['MODEL_PARAM_MAX_TOKENS_HELP']; ?>
                        </span>
                    </div>

                    <input
                        type="number"
                        class="range-number"
                        id="number-max-tokens"
                        min="1"
                        max="32768"
                        step="1"
                        value="<?php echo ((int)($parameters['max_tokens'] ?? 600) === -1) ? 600 : (int)($parameters['max_tokens'] ?? 600); ?>">
                </div>

                <input
                    type="range"
                    id="param-max-tokens"
                    name="max_tokens"
                    min="1"
                    max="32768"
                    step="1"
                    value="<?php echo ((int)($parameters['max_tokens'] ?? 600) === -1) ? 600 : (int)($parameters['max_tokens'] ?? 600); ?>">

                <div class="parameter-option">

                    <label class="switch">
                        <input
                            type="checkbox"
                            id="max-tokens-auto"
                            name="max_tokens_auto"
                            value="1"
                            <?php echo ((int)($parameters['max_tokens'] ?? 600) === -1) ? 'checked' : ''; ?>>

                        <span class="switch-slider"></span>
                    </label>

                    <span>
                        <?php echo LANG['MODEL_PARAM_UNLIMITED']; ?>
                    </span>

                </div>

            </div>


            <!-- REPEAT LAST N -->

            <div class="parameter-item parameter-repeat-last range-group">

                <div class="parameter-header">

                    <div>
                        <label for="param-repeat-last-n">
                            <?php echo LANG['MODEL_PARAM_REPEAT_LAST_N']; ?>
                        </label>

                        <span class="parameter-help">
                            <?php echo LANG['MODEL_PARAM_REPEAT_LAST_N_HELP']; ?>
                        </span>
                    </div>

                    <input
                        type="number"
                        class="range-number"
                        id="number-repeat-last-n"
                        min="0"
                        max="4096"
                        step="64"
                        value="<?php echo ((int)($parameters['repeat_last_n'] ?? 64) === -1) ? 64 : (int)($parameters['repeat_last_n'] ?? 64); ?>">
                </div>

                <input
                    type="range"
                    id="param-repeat-last-n"
                    name="repeat_last_n"
                    min="0"
                    max="4096"
                    step="64"
                    value="<?php echo ((int)($parameters['repeat_last_n'] ?? 64) === -1) ? 64 : (int)($parameters['repeat_last_n'] ?? 64); ?>">

                <div class="parameter-option">

                    <label class="switch">
                        <input
                            type="checkbox"
                            id="repeat-last-auto"
                            name="repeat_last_auto"
                            value="1"
                            <?php echo ((int)($parameters['repeat_last_n'] ?? 64) === -1) ? 'checked' : ''; ?>>

                        <span class="switch-slider"></span>
                    </label>

                    <span>
                        <?php echo LANG['MODEL_PARAM_FULL_CONTEXT']; ?>
                    </span>

                </div>

            </div>


        </div>

    </div>

</section>


            <!-- ==================================================
                 CAPABILITIES
                 ================================================== -->

<?php
    $capabilities = $parameters['capabilities'] ?? [];
    $builtinTools = $parameters['builtin_tools'] ?? [];

    if (!is_array($capabilities)) $capabilities = [];
    if (!is_array($builtinTools)) $builtinTools = [];

    $unknownCapabilities = ($modelinfo['capabilities_known'] ?? (($provider ?? '') === 'llamacpp' ? false : true)) === false;
    $supportsThinking = $unknownCapabilities || !empty($modelinfo['thinking']);
    $supportsTools    = $unknownCapabilities || !empty($modelinfo['tools']);
    if (($provider ?? '') === 'openai') {
        $supportsThinking = ($modelinfo['thinking'] ?? null) !== false;
        $supportsTools = ($modelinfo['tools'] ?? null) !== false;
    }
?>

<section
    class="model-tab-panel"
    data-model-panel="capabilities"
    hidden>

    <div class="settings-section">

        <div class="settings-section-title">
            <h2><?php echo LANG['MODEL_CAPABILITIES']; ?></h2>
            <p><?php echo LANG['MODEL_CAPABILITIES_HELP']; ?></p>
        </div>

        <!-- THINKING -->
        <div class="settings-field model-capability-field">
            <label><?php echo LANG['MODEL_CAP_THINKING']; ?></label>
            <div class="model-switch-control">
                <label class="switch">
                    <input
                        type="checkbox"
                        id="cap-thinking"
                        name="param_think"
                        value="1"
                        <?php echo !empty($parameters['think']) ? 'checked' : ''; ?>
                        <?php echo !$supportsThinking ? 'disabled' : ''; ?>>
                    <span class="switch-slider"></span>
                </label>
                <span class="model-switch-description">
                    <?php echo LANG['MODEL_CAP_THINKING_HELP']; ?>
                </span>
            </div>
        </div>

        <!-- WEB SEARCH -->
        <div class="settings-field model-capability-field">
            <label><?php echo LANG['MODEL_CAP_WEB_SEARCH']; ?></label>
            <div class="model-switch-control">
                <label class="switch">
                    <input
                        type="checkbox"
                        id="cap-web-search"
                        data-native-service="<?= strtolower((string)parse_url((string)\mara\core\App::get('provider.openai.url', ''), PHP_URL_HOST)) === 'api.venice.ai' && parse_url((string)\mara\core\App::get('provider.openai.url', ''), PHP_URL_PATH) === '/api/v1' ? 'venice' : '' ?>"
                        name="cap_web_search"
                        value="1"
                        <?php echo !empty($capabilities['web_search']) ? 'checked' : ''; ?>>
                    <span class="switch-slider"></span>
                </label>
                <span class="model-switch-description">
                    <?php echo LANG['MODEL_NATIVE_HELP']; ?>
                </span>
            </div>
        </div>

        <!-- CODE INTERPRETER -->
        <div class="settings-field model-capability-field">
            <label><?php echo LANG['MODEL_CAP_CODE']; ?></label>
            <div class="model-switch-control">
                <label class="switch">
                    <input
                        type="checkbox"
                        id="cap-code-interpreter"
                        name="cap_code_interpreter"
                        value="1"
                        <?php echo !empty($capabilities['code_interpreter']) ? 'checked' : ''; ?>>
                    <span class="switch-slider"></span>
                </label>
                <span class="model-switch-description">
                    <?php echo LANG['MODEL_CAP_CODE_HELP']; ?>
                </span>
            </div>
        </div>

        <!-- TOOLS -->
        <div class="settings-field model-capability-field">
            <label><?php echo LANG['MODEL_CAP_TOOLS']; ?></label>
            <div class="model-switch-control">
                <label class="switch">
                    <input
                        type="checkbox"
                        id="cap-tools"
                        name="cap_tools"
                        value="1"
                        <?php echo !empty($capabilities['tools']) ? 'checked' : ''; ?>
                        <?php echo !$supportsTools ? 'disabled' : ''; ?>>
                    <span class="switch-slider"></span>
                </label>
                <span class="model-switch-description">
                    <?php echo LANG['MODEL_CAP_TOOLS_HELP']; ?>
                </span>
            </div>
        </div>

        <!-- TOOL CONFIGURATION -->
        <div class="model-tools" id="model-tools">
            <div class="model-tools-header">
                <div>
                    <strong><?php echo LANG['MODEL_ENABLED_TOOLS']; ?></strong>
                    <span><?php echo LANG['MODEL_ENABLED_TOOLS_HELP']; ?></span>
                </div>
            </div>

            <div class="model-tool-add">
                <select id="tool-select">
                    <option value=""><?php echo LANG['MODEL_ADD_TOOL']; ?></option>
                    <option value="cad_program">cad_program</option>
                    <option value="create_cad">create_cad</option>
                    <option value="show_results">show_results</option>
                    <option value="search_file">search_file</option>
                    <option value="agrifood_query">agrifood_query</option>
                    <option value="openplantdb_lookup">openplantdb_lookup</option>
                    <option value="plantsolve_lookup">plantsolve_lookup</option>
                    <option value="trefle_lookup">trefle_lookup</option>
                    <option value="openfarmplanner_query">openfarmplanner_query</option>
                    <option value="mcp_connect">mcp_connect</option>
                    <option value="search_web">search_web</option>
                    <option value="visit_webpage">visit_webpage</option>
                    <option value="search_images">search_images</option>
                    <option value="generate_image">generate_image</option>
                    <option value="update_memory">update_memory</option>
                    <option value="get_last_response_feedback">get_last_response_feedback</option>
                    <option value="rate_user">rate_user</option>
                    <option value="update_emotional_state">update_emotional_state</option>
                </select>

                <button type="button" class="btn btn-dark" id="tool-add">
                    <?php echo LANG['ADD']; ?>
                </button>
            </div>

            <?php
              $toolDefinitions = \mara\core\ToolSettings::definitions();
              foreach ($toolDefinitions as &$definition) foreach ($definition['parameters'] as &$parameter) {
                  $parameter['label'] = LANG[$parameter['langvalue']] ?? $parameter['name'];
                  if (!empty($parameter['secret'])) {
                      $parameter['saved_label'] = LANG['TOOL_SECRET_SAVED'];
                      $parameter['clear_label'] = LANG['TOOL_SECRET_CLEAR'];
                  }
              }
              unset($definition, $parameter);
              $toolEditor = ['tools'=>$toolDefinitions] + \mara\core\ToolSettings::forEditor(\mara\core\ToolSettings::values((int)($id ?? 0)));
            ?>
            <script type="application/json" id="tool-settings-data"><?php echo json_encode($toolEditor, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR); ?></script>
            <input type="hidden" name="tool_settings" id="tool-settings-value" value="{}">
            <div class="model-tool-list" id="active-tools">
                <?php foreach ($builtinTools as $tool) { ?>
                  <div class="model-tool-item" data-tool="<?php echo htmlspecialchars($tool); ?>">
                      <span><?php echo htmlspecialchars($tool); ?></span>
                      <button
                          type="button"
                          class="model-tool-remove"
                          title="<?php echo htmlspecialchars(LANG['MODEL_REMOVE_TOOL']); ?>">×</button>
                  </div>
                <?php } ?>
            </div>

            <div id="tool-settings-panels"></div>
            <input
                type="hidden"
                id="builtin-tools"
                name="builtin_tools"
                value="<?php echo htmlspecialchars(json_encode(array_values($builtinTools), JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8'); ?>">
        </div>

    </div>
</section>


            <!-- ==================================================
                 RUNTIME
                 ================================================== -->

<section
    class="model-tab-panel"
    data-model-panel="runtime"
    hidden>

    <div class="settings-section">
        <div class="settings-section-title">
            <h2><?php echo LANG['MODEL_TAB_RUNTIME']; ?></h2>
            <p><?php echo LANG['MODEL_RUNTIME_HELP']; ?></p>
        </div>
        <?php $runtime = is_array($parameters['runtime'] ?? null)
            ? $parameters['runtime'] : []; ?>
        <div class="model-parameters-grid">
            <div class="parameter-item"><div class="parameter-header" style="margin-bottom:0"><div><label for="runtime-gpu_layers"><?php echo LANG['MODEL_RUNTIME_GPU_LAYERS']; ?></label><span class="parameter-help"><?php echo LANG['MODEL_RUNTIME_GPU_LAYERS_HELP']; ?></span></div><input type="number" class="range-number" id="runtime-gpu_layers"
                       name="runtime_gpu_layers" min="0" max="999" step="1"
                       value="<?php echo htmlspecialchars((string)($runtime['gpu_layers'] ?? 99), ENT_QUOTES, 'UTF-8'); ?>"></div></div>
            <div class="parameter-item"><div class="parameter-header" style="margin-bottom:0"><div><label for="runtime-batch_size"><?php echo LANG['MODEL_RUNTIME_BATCH_SIZE']; ?></label><span class="parameter-help"><?php echo LANG['MODEL_RUNTIME_BATCH_SIZE_HELP']; ?></span></div><input type="number" class="range-number" id="runtime-batch_size"
                       name="runtime_batch_size" min="1" max="8192" step="1"
                       value="<?php echo htmlspecialchars((string)($runtime['batch_size'] ?? 128), ENT_QUOTES, 'UTF-8'); ?>"></div></div>
            <div class="parameter-item"><div class="parameter-header" style="margin-bottom:0"><div><label for="runtime-ubatch_size"><?php echo LANG['MODEL_RUNTIME_UBATCH_SIZE']; ?></label><span class="parameter-help"><?php echo LANG['MODEL_RUNTIME_UBATCH_SIZE_HELP']; ?></span></div><input type="number" class="range-number" id="runtime-ubatch_size"
                       name="runtime_ubatch_size" min="1" max="8192" step="1"
                       value="<?php echo htmlspecialchars((string)($runtime['ubatch_size'] ?? 128), ENT_QUOTES, 'UTF-8'); ?>"></div></div>
            <div class="parameter-item"><div class="parameter-header" style="margin-bottom:0"><div><label for="runtime-threads"><?php echo LANG['MODEL_RUNTIME_THREADS']; ?></label><span class="parameter-help"><?php echo LANG['MODEL_RUNTIME_THREADS_HELP']; ?></span></div><input type="number" class="range-number" id="runtime-threads"
                       name="runtime_threads" min="-1" max="256" step="1"
                       value="<?php echo htmlspecialchars((string)($runtime['threads'] ?? -1), ENT_QUOTES, 'UTF-8'); ?>"></div></div>
            <div class="parameter-item"><div class="parameter-header" style="margin-bottom:0"><div><label for="runtime-threads_batch"><?php echo LANG['MODEL_RUNTIME_THREADS_BATCH']; ?></label><span class="parameter-help"><?php echo LANG['MODEL_RUNTIME_THREADS_BATCH_HELP']; ?></span></div><input type="number" class="range-number" id="runtime-threads_batch"
                       name="runtime_threads_batch" min="-1" max="256" step="1"
                       value="<?php echo htmlspecialchars((string)($runtime['threads_batch'] ?? -1), ENT_QUOTES, 'UTF-8'); ?>"></div></div>
            <div class="parameter-item"><div class="parameter-header" style="margin-bottom:0"><div><label for="runtime-n_cpu_moe"><?php echo LANG['MODEL_RUNTIME_N_CPU_MOE']; ?></label><span class="parameter-help"><?php echo LANG['MODEL_RUNTIME_N_CPU_MOE_HELP']; ?></span></div><input type="number" class="range-number" id="runtime-n_cpu_moe"
                       name="runtime_n_cpu_moe" min="0" max="999" step="1"
                       value="<?php echo htmlspecialchars((string)($runtime['n_cpu_moe'] ?? 0), ENT_QUOTES, 'UTF-8'); ?>"></div></div>
            <div class="parameter-item"><div class="parameter-header" style="margin-bottom:0"><div><label for="runtime-n_cpu_ffn"><?php echo LANG['MODEL_RUNTIME_N_CPU_FFN']; ?></label><span class="parameter-help"><?php echo LANG['MODEL_RUNTIME_N_CPU_FFN_HELP']; ?></span></div><input type="number" class="range-number" id="runtime-n_cpu_ffn"
                       name="runtime_n_cpu_ffn" min="0" max="999" step="1"
                       value="<?php echo htmlspecialchars((string)($runtime['n_cpu_ffn'] ?? 0), ENT_QUOTES, 'UTF-8'); ?>"></div></div>
            <div class="parameter-item"><div class="parameter-header" style="margin-bottom:0"><div><label for="runtime-flash_attn"><?php echo LANG['MODEL_RUNTIME_FLASH_ATTN']; ?></label><span class="parameter-help"><?php echo LANG['MODEL_RUNTIME_FLASH_ATTN_HELP']; ?></span></div><div class="range-number" style="width:auto;min-width:95px;padding:0;display:flex;align-items:center"><select id="runtime-flash_attn" name="runtime_flash_attn">
                    <option value="auto" <?php echo (($runtime['flash_attn'] ?? 'auto') === 'auto') ? 'selected' : ''; ?>>auto</option>
                    <option value="on" <?php echo (($runtime['flash_attn'] ?? 'auto') === 'on') ? 'selected' : ''; ?>>on</option>
                    <option value="off" <?php echo (($runtime['flash_attn'] ?? 'auto') === 'off') ? 'selected' : ''; ?>>off</option>
                </select></div></div></div>
            <div class="parameter-item"><div class="parameter-header" style="margin-bottom:0"><div><label for="runtime-cache_type_k"><?php echo LANG['MODEL_RUNTIME_CACHE_TYPE_K']; ?></label><span class="parameter-help"><?php echo LANG['MODEL_RUNTIME_CACHE_TYPE_K_HELP']; ?></span></div><div class="range-number" style="width:auto;min-width:95px;padding:0;display:flex;align-items:center"><select id="runtime-cache_type_k" name="runtime_cache_type_k">
                    <option value="f32" <?php echo (($runtime['cache_type_k'] ?? 'f16') === 'f32') ? 'selected' : ''; ?>>f32</option>
                    <option value="f16" <?php echo (($runtime['cache_type_k'] ?? 'f16') === 'f16') ? 'selected' : ''; ?>>f16</option>
                    <option value="bf16" <?php echo (($runtime['cache_type_k'] ?? 'f16') === 'bf16') ? 'selected' : ''; ?>>bf16</option>
                    <option value="q8_0" <?php echo (($runtime['cache_type_k'] ?? 'f16') === 'q8_0') ? 'selected' : ''; ?>>q8_0</option>
                    <option value="q4_0" <?php echo (($runtime['cache_type_k'] ?? 'f16') === 'q4_0') ? 'selected' : ''; ?>>q4_0</option>
                    <option value="q4_1" <?php echo (($runtime['cache_type_k'] ?? 'f16') === 'q4_1') ? 'selected' : ''; ?>>q4_1</option>
                    <option value="q5_0" <?php echo (($runtime['cache_type_k'] ?? 'f16') === 'q5_0') ? 'selected' : ''; ?>>q5_0</option>
                    <option value="q5_1" <?php echo (($runtime['cache_type_k'] ?? 'f16') === 'q5_1') ? 'selected' : ''; ?>>q5_1</option>
                </select></div></div></div>
            <div class="parameter-item"><div class="parameter-header" style="margin-bottom:0"><div><label for="runtime-cache_type_v"><?php echo LANG['MODEL_RUNTIME_CACHE_TYPE_V']; ?></label><span class="parameter-help"><?php echo LANG['MODEL_RUNTIME_CACHE_TYPE_V_HELP']; ?></span></div><div class="range-number" style="width:auto;min-width:95px;padding:0;display:flex;align-items:center"><select id="runtime-cache_type_v" name="runtime_cache_type_v">
                    <option value="f32" <?php echo (($runtime['cache_type_v'] ?? 'f16') === 'f32') ? 'selected' : ''; ?>>f32</option>
                    <option value="f16" <?php echo (($runtime['cache_type_v'] ?? 'f16') === 'f16') ? 'selected' : ''; ?>>f16</option>
                    <option value="bf16" <?php echo (($runtime['cache_type_v'] ?? 'f16') === 'bf16') ? 'selected' : ''; ?>>bf16</option>
                    <option value="q8_0" <?php echo (($runtime['cache_type_v'] ?? 'f16') === 'q8_0') ? 'selected' : ''; ?>>q8_0</option>
                    <option value="q4_0" <?php echo (($runtime['cache_type_v'] ?? 'f16') === 'q4_0') ? 'selected' : ''; ?>>q4_0</option>
                    <option value="q4_1" <?php echo (($runtime['cache_type_v'] ?? 'f16') === 'q4_1') ? 'selected' : ''; ?>>q4_1</option>
                    <option value="q5_0" <?php echo (($runtime['cache_type_v'] ?? 'f16') === 'q5_0') ? 'selected' : ''; ?>>q5_0</option>
                    <option value="q5_1" <?php echo (($runtime['cache_type_v'] ?? 'f16') === 'q5_1') ? 'selected' : ''; ?>>q5_1</option>
                </select></div></div></div>
            <div class="parameter-item"><div class="parameter-header" style="margin-bottom:0"><div><label for="runtime-cpu_moe"><?php echo LANG['MODEL_RUNTIME_CPU_MOE']; ?></label><span class="parameter-help"><?php echo LANG['MODEL_RUNTIME_CPU_MOE_HELP']; ?></span></div><input type="hidden" name="runtime_cpu_moe_present" value="1"><label class="switch" for="runtime-cpu-moe"><input type="checkbox" id="runtime-cpu-moe" name="runtime_cpu_moe" value="1"
                        <?php echo !empty($runtime['cpu_moe']) ? 'checked' : ''; ?>><span class="switch-slider"></span></label></div></div>
        </div>
    </div>

    <?php if (($provider ?? '') === 'llamacpp'): ?>
    <div style="display:flex;justify-content:flex-end;margin-top:20px">
        <button type="submit"
                name="restart_provider"
                value="1"
                class="btn">
            Újraindítás
        </button>
    </div>
    <?php endif; ?>

</section>


            <!-- ==================================================
                 RAG
                 ================================================== -->

<section
    class="model-tab-panel"
    data-model-panel="rag"
    hidden>

    <?php
      $selectedRagIds = $rag_ids ?? [];

      if (is_string($selectedRagIds))
        {
          $selectedRagIds = json_decode($selectedRagIds, true) ?? [];
        }

      $selectedRagIds = array_values(array_unique(array_map('intval', $selectedRagIds)));
      $ragDocuments    = $ragdocuments ?? [];
    ?>

    <div class="settings-section">

        <div class="settings-section-title">
            <h2>RAG</h2>
            <p><?php echo LANG['MODEL_RAG_DESCRIPTION']; ?></p>
        </div>

        <div class="settings-field">
            <label>RAG</label>

            <div class="model-switch-control">
                <label class="switch">
                    <input
                        type="checkbox"
                        id="rag-enabled"
                        name="rag"
                        value="1"
                        <?php echo !empty($rag) ? 'checked' : ''; ?>>
                    <span class="switch-slider"></span>
                </label>

                <span class="model-switch-description">
                    <?php echo LANG['MODEL_RAG_ENABLE_HELP']; ?>
                </span>
            </div>
        </div>

        <div id="rag-settings">

            <div class="settings-field">
                <label for="rag-similarity"><?php echo LANG['MODEL_RAG_SIMILARITY']; ?></label>

                <div class="rag-range range-group">
                    <input
                        type="range"
                        id="rag-similarity"
                        name="rag_similarity"
                        min="0"
                        max="1"
                        step="0.01"
                        value="<?php echo htmlspecialchars((string)($rag_similarity ?? 0.35)); ?>">

                    <input
                        type="number"
                        class="range-number"
                        min="0"
                        max="1"
                        step="0.01"
                        value="<?php echo htmlspecialchars((string)($rag_similarity ?? 0.35)); ?>">
                </div>
            </div>

            <div class="settings-field">
                <label for="rag-limit">
                    <?php echo LANG['MODEL_RAG_LIMIT']; ?>
                </label>

                <div class="rag-range range-group">
                    <input
                        type="range"
                        id="rag-limit"
                        name="rag_limit"
                        min="1"
                        max="20"
                        step="1"
                        value="<?php echo (int)($rag_limit ?? 3); ?>">

                    <input
                        type="number"
                        class="range-number"
                        min="1"
                        max="20"
                        step="1"
                        value="<?php echo (int)($rag_limit ?? 3); ?>">
                </div>
            </div>

            <div class="model-rag-knowledge">
                <div class="model-tools-header">
                    <div>
                        <strong><?php echo LANG['MODEL_RAG_ASSIGNED']; ?></strong>
                        <span><?php echo LANG['MODEL_RAG_ASSIGNED_HELP']; ?></span>
                    </div>
                </div>

                <div class="model-tool-add">
                    <select id="rag-item-select">
                        <option value="">
                            <?php echo LANG['MODEL_RAG_ADD']; ?>
                        </option>

                        <?php foreach ($ragDocuments as $document) { ?>
                          <?php if (!in_array((int)$document['id'], $selectedRagIds, true)) { ?>
                            <option value="<?php echo (int)$document['id']; ?>">
                                <?php echo htmlspecialchars($document['title'] ?? ''); ?>
                            </option>
                          <?php } ?>
                        <?php } ?>
                    </select>

                    <button
                        type="button"
                        class="btn btn-dark"
                        id="rag-item-add">
                        <?php echo LANG['ADD']; ?>
                    </button>
                </div>

                <div class="model-tool-list" id="rag-item-list">
                    <?php foreach ($ragDocuments as $document) { ?>
                      <?php if (in_array((int)$document['id'], $selectedRagIds, true)) { ?>
                        <div
                            class="model-tool-item"
                            data-rag-id="<?php echo (int)$document['id']; ?>">

                            <span><?php echo htmlspecialchars($document['title'] ?? ''); ?></span>

                            <button
                                type="button"
                                class="model-tool-remove"
                                title="<?php echo htmlspecialchars(LANG['MODEL_RAG_REMOVE']); ?>">
                                ×
                            </button>
                        </div>
                      <?php } ?>
                    <?php } ?>
                </div>

                <input
                    type="hidden"
                    id="rag-items"
                    name="rag_ids"
                    value="<?php echo htmlspecialchars(json_encode($selectedRagIds), ENT_QUOTES, 'UTF-8'); ?>">
            </div>

        </div>

    </div>

</section>

        </form>

    </div>

</section>

</main><!-- /.app-content -->





<?php include DIR_TPL.'/model_portrait.tpl.php'; ?>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const automatic = document.getElementById('dry-last-auto');
    const range = document.getElementById('param-dry-last-n');
    const number = document.getElementById('number-dry-last-n');
    if (!automatic || !range || !number) return;
    function updateDryWindow() {
        range.disabled = automatic.checked;
        number.disabled = automatic.checked;
        range.closest('.parameter-item').classList.toggle('is-auto', automatic.checked);
    }
    automatic.addEventListener('change', updateDryWindow);
    updateDryWindow();
});
</script>
