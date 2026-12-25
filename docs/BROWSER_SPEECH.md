# Browser speech synthesis

## Configure

1. Settings → Voice management (`Hang kezelése`) now includes a Browser engine
   card alongside the existing local engines. Its status and voice list refer to
   the device opening Mara, not the Pi. Refresh the list if it loads late.
2. Select a voice, enter a short test sentence and click Test speech. Hungarian
   voices are listed first; the label includes the language and local/network flag.
   This is a playback test, not a server connection test.
3. Click New browser voice to open a new profile in the Voices tab, or create one
   there and select Browser as its provider. Set a name, language, voice, rate,
   pitch and volume, then use the profile's Save button.
4. Edit a Mara character, select that saved voice in its voice selector and save.
   The existing message speaker and automatic-reply speaker toggle use it.

The provider card's selection is a test/draft, not a second global voice setting.
The top Settings Save button does not create a voice profile. A character without
a voice still reports that no voice is assigned; enabling this engine does not
silently override other characters' XTTS/Piper/eSpeak profiles.

Voice profiles remain in the existing shared voices catalogue; this change adds
no per-user voice-ownership model. Profile save/delete requires the signed-in
session's CSRF token. Browser parameter fields are validated independently from
server voice settings. Browser sample/reference paths are discarded.

## Device differences and playback

The saved URI identifies a preferred voice, not an installed voice on the Pi.
Playback tries that URI, then the same name/language, exact language, base language,
and finally the browser's language default. A missing saved voice is shown in
the editor without silently overwriting its preference. The browser may not have
a Hungarian voice; the UI reports that situation rather than promising one.
Install/enable appropriate voices in the viewing device's speech settings where
available. A voice working on one laptop is not guaranteed on another phone.

Mara passes text to `window.speechSynthesis`, with no request to Mara's audio
endpoint, no speech server on the Pi, and no Mara speech API token. Local-service
and network-service voices depend on the browser/OS. A network voice may send
text to that speech provider; this is not an offline guarantee.

Long replies are split into bounded sequential utterances. Stop, a new playback,
character/conversation switches and leaving the page cancel the current queue.
Late events from cancelled utterances cannot restart it. User-gesture/autoplay
rules still depend on the browser; denied playback reports an error and disables
automatic reading rather than silently switching providers. This implementation
does not generate or download an audio file. The existing server-generated
speech-friendly text is used for chat responses.

Rate: 0.5–2; pitch: 0–2; volume: 0–1. Fractional pitch is preserved. These ranges
are intentionally bounded; actual pronunciation and acoustic effect depend on
the voice. The existing server-audio path remains for local-engine profiles.

## Install and checks

No package, model, daemon or database migration is needed. The provider is added
to the selector automatically; the existing voices parameters JSON stores it.
Refresh with Ctrl+F5 after applying the code/template/language changes together.

```sh
php tests/browser_speech.php
php tests/browser_speech_render.php hu > /tmp/browser-tts-hu.html
php tests/browser_speech_render.php en > /tmp/browser-tts-en.html
node tests/browser_speech_ui.cjs /tmp/browser-tts-hu.html
node tests/browser_speech_ui.cjs /tmp/browser-tts-en.html
```

PHP tests use an in-memory repository fixture with the actual Voices/controller
methods; browser tests use the real templates and scripts with mocked device APIs.
They do not synthesize audio or claim a particular installed Hungarian voice.
Test a real voice preview and reply on each target device after deployment.

API references:
- https://developer.mozilla.org/en-US/docs/Web/API/SpeechSynthesis
- https://developer.mozilla.org/en-US/docs/Web/API/SpeechSynthesisUtterance
