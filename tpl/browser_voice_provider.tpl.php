<script type="application/json" id="browser-tts-i18n"><?= json_encode(array_filter(LANG,static fn($key)=>str_starts_with($key,'BROWSER_TTS_')||$key==='VOICE_ERROR_PLAYBACK',ARRAY_FILTER_USE_KEY),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR) ?></script>
<div class="voice-provider" id="browser-tts-provider">
  <div class="voice-provider-header">
    <div class="voice-provider-name">
      <strong><?= LANG['BROWSER_TTS_ENGINE'] ?></strong>
      <span class="service-status" id="browser-tts-status" role="status" aria-live="polite"><span class="status-dot"></span><span class="status-text">…</span></span>
    </div>
  </div>
  <div class="voice-provider-body">
    <p class="provider-hint"><?= LANG['BROWSER_TTS_HELP'] ?></p>
    <div class="settings-field">
      <label for="browser-tts-preview-voice"><?= LANG['BROWSER_TTS_VOICE'] ?></label>
      <select id="browser-tts-preview-voice" data-browser-voices></select>
    </div>
    <div class="settings-field">
      <label for="browser-tts-preview-text"><?= LANG['BROWSER_TTS_SAMPLE_LABEL'] ?></label>
      <input id="browser-tts-preview-text" type="text" maxlength="500" value="<?= htmlspecialchars(LANG['BROWSER_TTS_SAMPLE'],ENT_QUOTES,'UTF-8') ?>">
    </div>
    <div class="voice-provider-actions">
      <button type="button" class="btn btn-secondary" id="browser-tts-refresh"><?= LANG['BROWSER_TTS_REFRESH'] ?></button>
      <button type="button" class="btn btn-primary" id="browser-tts-test"><?= LANG['BROWSER_TTS_TEST'] ?></button>
      <button type="button" class="btn btn-secondary" data-browser-stop><?= LANG['BROWSER_TTS_STOP'] ?></button>
      <button type="button" class="btn btn-secondary" id="browser-tts-create"><?= LANG['BROWSER_TTS_CREATE'] ?></button>
    </div>
    <p class="provider-hint" id="browser-tts-note" role="status" aria-live="polite"></p>
  </div>
</div>
