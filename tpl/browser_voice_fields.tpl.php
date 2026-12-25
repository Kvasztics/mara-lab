<div class="voice-provider-group" id="voice-fields-browser" hidden>
  <p class="provider-hint"><?= LANG['BROWSER_TTS_ASSIGN'] ?></p>
  <div class="settings-field">
    <label for="voice-browser-voice"><?= LANG['BROWSER_TTS_VOICE'] ?></label>
    <select id="voice-browser-voice" data-browser-voices></select>
  </div>
  <div class="settings-field">
    <label for="voice-browser-language"><?= LANG['BROWSER_TTS_LANGUAGE'] ?></label>
    <input id="voice-browser-language" type="text" maxlength="64" value="<?= htmlspecialchars(LANG['BROWSER_TTS_DEFAULT_LANG'],ENT_QUOTES,'UTF-8') ?>">
  </div>
  <?php foreach (['rate'=>[0.5,2,0.05],'pitch'=>[0,2,0.05],'volume'=>[0,1,0.05]] as $field=>[$min,$max,$step]): ?>
    <div class="parameter-item range-group">
      <div class="parameter-header">
        <label for="voice-browser-<?= $field ?>"><?= LANG['BROWSER_TTS_'.strtoupper($field)] ?></label>
        <input type="number" class="range-number" id="voice-browser-<?= $field ?>-number" min="<?= $min ?>" max="<?= $max ?>" step="<?= $step ?>" value="1">
      </div>
      <input type="range" id="voice-browser-<?= $field ?>" min="<?= $min ?>" max="<?= $max ?>" step="<?= $step ?>" value="1">
    </div>
  <?php endforeach; ?>
  <div class="voice-provider-actions">
    <button type="button" class="btn btn-secondary" id="voice-browser-test"><?= LANG['BROWSER_TTS_TEST'] ?></button>
    <button type="button" class="btn btn-secondary" data-browser-stop><?= LANG['BROWSER_TTS_STOP'] ?></button>
  </div>
</div>
