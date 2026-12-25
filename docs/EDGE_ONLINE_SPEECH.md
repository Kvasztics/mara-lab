# Edge online speech, voice saving and portrait deletion

## Install the optional speech environment

Apply the current application update first, then run on the Pi:

```sh
sudo bash /var/www/mara-lab-fresh/install/edge-tts.sh
```

The helper installs python3-venv/CA certificates and an isolated, root-owned
`/opt/mara-edge-tts` environment with `edge-tts==7.4.2`. Other Python environments
and local voice engines are unchanged. An unknown existing environment or a
symlink target is refused. A marked incomplete install can be retried. The main
package is pinned; transitive packages are resolved by pip, not fully locked.
No daemon, GPU backend, model weights, mpv or ffmpeg is required.

This is a third-party client for the online Edge speech service, not an official
Microsoft API integration or an offline speech engine. It depends on network
access and upstream compatibility. Speech text goes to that online service.
There is no promise that an unofficial endpoint will remain available.
Project: https://github.com/rany2/edge-tts
Release: https://pypi.org/project/edge-tts/7.4.2/

## Use in Mara

Refresh with Ctrl+F5 (on mobile close/reopen or reload the page). In Settings →
Voice management select **Edge online**. Connection test explicitly loads the
live voice catalogue. No online request is made just by opening Settings.
Hungarian voices are placed first and gender is displayed when supplied by the
service; voices are not invented or inferred from their names.

Choose a voice and run a test. New Edge voice opens a profile under Voices.
Name and save it there, then assign it to a character in the model editor.
Chat uses the normal server-audio playback path and therefore does not depend
on `speechSynthesis.getVoices()` in Chrome/Firefox or the viewing device's voices.
Browser autoplay restrictions still apply. The browser engine remains separate.

Rate uses a multiplier from 0.5 to 2, volume 0 to 1, and pitch is a signed Hz offset
from -50 to 50. These differ from the browser engine's pitch multiplier. The
worker converts them to the SDK's percent/Hz strings. Unknown or invalid voice
IDs produce a visible failure rather than substituting a different voice.

## Boundaries

PHP launches only the fixed Python executable and fixed checked-in bridge script,
using argv without a shell and a JSON stdin packet. No request can choose a URL,
file path, executable or arbitrary Python. The bridge imports the established SDK;
it implements no service authentication/cryptographic protocol of its own.
Requests are limited to 16 KiB, text to 2,000 characters (500 in the preview),
audio to 8 MiB and worker time to 55 seconds with an outer 60-second process bound.
Voice catalogue fields are bounded. No text or upstream error body is logged.
Raw MPEG data receives an empty ID3 header for Mara's MP3 response detection.
Temporary browser preview blob URLs are revoked on stop/navigation.

Connection tests and previews require the signed-in session's CSRF token.
There is no database migration: existing voice parameter JSON stores profiles.
Missing SDK, service errors and expired sessions get explicit localized messages.
An SDK/service failure never silently switches to the browser or a local engine.

## Voice-save feedback

Profile preparation and network/JSON failures are now inside the same handler.
The button is disabled while saving and always restored after failure; status
and alert feedback make rejection visible on mobile too. A missing/stale browser
module or an expired session asks for a refresh. Name/provider/parameters are
validated on the server. Script version URLs were updated for mobile caches.
This fixes silent failure paths; a physical-device test remains necessary to
identify any additional device-specific issue.

## Portrait gallery delete

Existing and newly uploaded images get keyboard/touch-accessible red X buttons
where deletion is permitted. Confirmation is required. The server independently
checks CSRF, a confined raster filename, symlinks, user/admin permission and saved
model references before unlinking, under the portrait gallery's file lock.
Ordinary users can delete their own `portrait_USER_RANDOM` uploads; administrators
can also delete unused legacy/shared portraits. `noimage.png` is protected.
Saved references are checked at deletion time; this is not a transactional lock
on future/concurrent model assignments. No model records are rewritten/deleted.
An unsaved selection of a deleted portrait resets to noimage.png in the editor.

## Verification

```sh
python3 tests/edge_speech.py
php tests/edge_provider.php
php tests/model_portrait.php
php tests/browser_speech_render.php hu > /tmp/edge-hu.html
node tests/edge_online_ui.cjs /tmp/edge-hu.html
node tests/browser_speech_ui.cjs /tmp/edge-hu.html
php tests/model_portrait_render.php hu > /tmp/portrait.html
node tests/model_portrait_ui.cjs /tmp/portrait.html
```

These are isolated SDK/process/repository/browser fixtures using production
components, not a live Microsoft service or real phone test. Verify catalogue,
preview, profile saving and one chat reply on the Pi after installation.
