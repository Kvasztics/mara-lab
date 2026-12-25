<?php if (!empty($edgeEditor)): ?>
<div class="voice-provider-group" id="voice-fields-edge" hidden>
  <p><?= LANG['EDGE_TTS_HELP'] ?></p>
  <div class="settings-field"><label for="voice-edge-voice"><?= LANG['BROWSER_TTS_VOICE'] ?></label><select id="voice-edge-voice" data-edge-voices></select></div>
  <?php foreach (['rate'=>[.5,2,.05,1],'pitch'=>[-50,50,1,0],'volume'=>[0,1,.05,1]] as $key=>[$min,$max,$step,$initial]): ?>
  <div class="parameter-item range-group"><div class="parameter-header">
    <label for="voice-edge-<?= $key ?>"><?= LANG['EDGE_TTS_'.strtoupper($key)] ?></label>
    <input class="range-number" id="voice-edge-<?= $key ?>-number" type="number" min="<?= $min ?>" max="<?= $max ?>" step="<?= $step ?>" value="<?= $initial ?>">
  </div><input id="voice-edge-<?= $key ?>" type="range" min="<?= $min ?>" max="<?= $max ?>" step="<?= $step ?>" value="<?= $initial ?>"></div>
  <?php endforeach; ?>
  <p id="voice-edge-status" role="status" aria-live="polite"></p>
  <button type="button" class="btn btn-secondary" id="voice-edge-refresh"><?= LANG['BROWSER_TTS_REFRESH'] ?></button>
  <button type="button" class="btn btn-secondary" id="voice-edge-test"><?= LANG['BROWSER_TTS_TEST'] ?></button>
</div>
<?php else: ?>
<script type="application/json" id="edge-tts-i18n"><?= json_encode(array_filter(LANG,static fn($key)=>str_starts_with($key,'EDGE_TTS_')||str_starts_with($key,'VOICE_SAVE_'),ARRAY_FILTER_USE_KEY),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR) ?></script>
<div class="voice-provider" id="edge-tts-provider">
  <div class="voice-provider-header"><div class="voice-provider-name"><strong><?= LANG['EDGE_TTS_ENGINE'] ?></strong></div></div>
  <div class="voice-provider-body">
    <p><?= LANG['EDGE_TTS_HELP'] ?></p>
    <div class="settings-field"><label for="edge-preview-voice"><?= LANG['BROWSER_TTS_VOICE'] ?></label><select id="edge-preview-voice" data-edge-voices></select></div>
    <div class="settings-field"><label for="edge-preview-text"><?= LANG['BROWSER_TTS_SAMPLE_LABEL'] ?></label><input id="edge-preview-text" type="text" maxlength="500" value="<?= htmlspecialchars(LANG['BROWSER_TTS_SAMPLE'],ENT_QUOTES,'UTF-8') ?>"></div>
    <div class="voice-provider-actions">
      <button type="button" class="btn btn-secondary" id="edge-refresh"><?= LANG['SETTINGS_CONNECTION_TEST'] ?></button>
      <button type="button" class="btn btn-primary" id="edge-test"><?= LANG['BROWSER_TTS_TEST'] ?></button>
      <button type="button" class="btn btn-secondary" id="edge-stop"><?= LANG['BROWSER_TTS_STOP'] ?></button>
      <button type="button" class="btn btn-secondary" id="edge-create"><?= LANG['EDGE_TTS_CREATE'] ?></button>
    </div>
    <p id="edge-status" role="status" aria-live="polite"></p>
  </div>
</div>
<?php endif; ?>
