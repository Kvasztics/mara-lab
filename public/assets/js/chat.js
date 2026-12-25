// Handle expired sessions consistently for chat requests.
async function chatFetch(url, options = {}) {
    const headers = new Headers(options.headers || {});
    headers.set('X-Requested-With', 'XMLHttpRequest');

    const response = await fetch(url, {
        ...options,
        credentials: 'same-origin',
        headers
    });

    if (response.status === 401) {
        window.location.assign('/auth/login');
        throw new Error('LOGIN_REQUIRED');
    }

    return response;
}

// Emotional Ball uses the existing state; rendering never invokes the model.
const emotionalAxes = [
    ['joy', 'Öröm', '#e9b900'], ['trust', 'Bizalom', '#63ad46'],
    ['fear', 'Félelem', '#26866b'], ['surprise', 'Meglepetés', '#25a9cb'],
    ['sadness', 'Szomorúság', '#4775cc'], ['disgust', 'Undor', '#9a5aba'],
    ['anger', 'Harag', '#dc5252'], ['anticipation', 'Várakozás', '#e58b35']
];
let emotionalReadVersion = 0;
function renderEmotionalChart(state) {
    const svg = document.getElementById('emotional_radar');
    const status = document.getElementById('emotional_chart_status');
    if (!svg || !status) return;
    svg.replaceChildren();
    if (!state || !emotionalAxes.every(([key]) => Number.isInteger(state[key]) && state[key] >= 0 && state[key] <= 10)) {
        status.textContent = 'Az érzelmi állapot nem érhető el.';
        return;
    }
    status.textContent = '0–10';
    const point = (index, radius) => {
        const angle = -Math.PI / 2 + index * Math.PI / 4;
        return [100 + Math.cos(angle) * radius, 100 + Math.sin(angle) * radius];
    };
    const element = (tag, attributes, parent = svg) => {
        const node = document.createElementNS('http://www.w3.org/2000/svg', tag);
        Object.entries(attributes).forEach(([key, value]) => node.setAttribute(key, value));
        parent.appendChild(node);
        return node;
    };
    for (const radius of [14, 28, 42, 56, 70]) {
        element('polygon', {points: emotionalAxes.map((_, i) => point(i, radius).join(',')).join(' '), class: 'emotion-grid'});
    }
    emotionalAxes.forEach((_, i) => {
        const [x, y] = point(i, 70);
        element('line', {x1: 100, y1: 100, x2: x, y2: y, class: 'emotion-grid'});
    });
    element('polygon', {points: emotionalAxes.map(([key], i) => point(i, state[key] * 7).join(',')).join(' '), class: 'emotion-area'});
    emotionalAxes.forEach(([key, label, color], i) => {
        const description = `${label} ${state[key]}`;
        const [x, y] = point(i, 87);
        const dot = element('circle', {cx: x, cy: y, r: 4, fill: color, tabindex: 0, 'aria-label': description, class: 'emotion-label-dot'});
        element('title', {}, dot).textContent = description;
        const [vx, vy] = point(i, state[key] * 7);
        element('circle', {cx: vx, cy: vy, r: 2, fill: color});
        dot.addEventListener('mouseenter', () => { status.textContent = description; });
        dot.addEventListener('focus', () => { status.textContent = description; });
        dot.addEventListener('mouseleave', () => { status.textContent = '0–10'; });
        dot.addEventListener('blur', () => { status.textContent = '0–10'; });
    });
    svg.setAttribute('aria-label', emotionalAxes.map(([key, label]) => `${label} ${state[key]}`).join(', '));
}
function updateEmotionalVisibility() {
    const chart = document.getElementById('emotional_chart');
    const enabled = !!document.getElementById('emotional_ball')?.checked;
    if (chart) {
        chart.hidden = !enabled;
        // Inline display also handles themes overriding the hidden attribute.
        chart.style.display = enabled ? '' : 'none';
    }
    if (enabled) refreshEmotionalChart();
    else emotionalReadVersion++;
}

async function refreshEmotionalChart() {
    if (!document.getElementById('emotional_radar') || !document.getElementById('emotional_ball')?.checked) return;
    const version = ++emotionalReadVersion;
    renderEmotionalChart(null);
    try {
        const response = await chatFetch('/chat_ajax/emotionalstate', {cache: 'no-store'});
        const result = await response.json();
        if (version === emotionalReadVersion) renderEmotionalChart(response.ok && result.success ? result.state : null);
    } catch (_) {
        if (version === emotionalReadVersion) renderEmotionalChart(null);
    }
}

// Attachments: prepare a preview before sending.
let chatAttachment = null;
let attachmentUploading = false;
let chatSending = false;
let attachmentVersion = 0;

let toolErrorToken = '';
let toolStatusEpoch = 0;
function showToolErrors(errors = []) {
    const box = document.getElementById('tool_feedback');
    if (!box) return;
    box.replaceChildren();
    const items = Array.isArray(errors) ? errors.filter(e=>e && typeof e.tool==='string' && typeof e.error==='string') : [];
    box.hidden = !items.length;
    if (!items.length) return;
    const title = document.createElement('strong');
    title.textContent = LANG.CHAT_TOOL_ERRORS;
    const list = document.createElement('ul');
    for (const error of items) {
        const row = document.createElement('li');
        row.textContent = error.tool + ': ' + error.error;
        list.append(row);
    }
    box.append(title,list);
}
function beginToolFeedback() {
    toolErrorToken = globalThis.crypto?.randomUUID?.() || ('turn_' + Date.now() + '_' + Math.random().toString(36).slice(2));
    showToolErrors();
}

function attachmentFeedback(text = '') {
    const element = document.getElementById('attachment_feedback');
    if (element) { element.textContent = text; }
}
function closeAttachmentMenu() {
    const menu = document.getElementById('attachment_menu');
    if (menu) { menu.hidden = true; }
    document.getElementById('chat_add')?.setAttribute('aria-expanded', 'false');
}
function clearAttachment() {
    attachmentVersion++;
    chatAttachment = null;
    const preview = document.getElementById('attachment_preview');
    if (preview) { preview.hidden = true; }
    const image = document.getElementById('attachment_thumbnail');
    if (image) { image.removeAttribute('src'); image.hidden = true; }
    const documentPreview = document.getElementById('document_preview');
    if (documentPreview) { documentPreview.hidden = true; }
    const documentText = document.getElementById('document_text');
    if (documentText) { documentText.textContent = ''; }
    const documentInput = document.getElementById('document_file');
    if (documentInput) { documentInput.value = ''; }
    const input = document.getElementById('attachment_file');
    if (input) { input.value = ''; }
    attachmentFeedback();
}
function attachmentBusy() {
    for (const id of ['chat_add', 'attachment_file', 'document_file', 'attachment_remove', 'chat_send', 'model_list']) {
        const element = document.getElementById(id);
        if (element) { element.disabled = attachmentUploading || chatSending; }
    }
}
async function uploadChatImage(file) {
    if (!file || attachmentUploading || chatSending) { return; }
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 8 * 1024 * 1024) {
        attachmentFeedback('JPEG, PNG vagy WebP kép szükséges, legfeljebb 8 MB.');
        return;
    }
    const version = ++attachmentVersion;
    attachmentUploading = true;
    attachmentBusy();
    attachmentFeedback('Kép feltöltése…');
    try {
        const data = new FormData();
        data.append('image', file);
        const response = await chatFetch('/chat_ajax/uploadimage', {method: 'POST', body: data});
        const result = await response.json();
        if (!response.ok || !result.success || !result.path) {
            throw new Error(result.error || 'A feltöltés sikertelen.');
        }
        if (version !== attachmentVersion) { return; }
        clearAttachment();
        chatAttachment = {path: result.path, name: file.name};
        const thumbnail = document.getElementById('attachment_thumbnail');
        thumbnail.hidden = false;
        thumbnail.src = result.path;
        document.getElementById('attachment_name').textContent = file.name;
        document.getElementById('attachment_preview').hidden = false;
        attachmentFeedback();
    } catch (error) {
        if (version === attachmentVersion) { attachmentFeedback(error.message); }
    } finally {
        attachmentUploading = false;
        attachmentBusy();
    }
}
async function previewChatDocument(file, input) {
    if (!file || attachmentUploading || chatSending) return;

    const version = ++attachmentVersion;
    attachmentUploading = true;
    attachmentBusy();
    attachmentFeedback(input.dataset.loading);
    try {
        const data = new FormData();
        data.append('document', file);
        data.append('csrf_token', input.dataset.token);
        const response = await chatFetch('/chat_ajax/uploaddocument', {method: 'POST', body: data});
        const result = await response.json();
        if (!response.ok || !result.success || typeof result.text !== 'string') {
            throw new Error(result.error || input.dataset.error);
        }
        if (version !== attachmentVersion) return;

        clearAttachment();
        chatAttachment = {name: result.name, text: result.text};
        document.getElementById('attachment_name').textContent = result.name;
        document.getElementById('attachment_preview').hidden = false;
        document.getElementById('document_text').textContent = result.text;
        const preview = document.getElementById('document_preview');
        preview.open = true;
        preview.hidden = false;
    } catch (error) {
        if (version === attachmentVersion) attachmentFeedback(error.message || input.dataset.error);
    } finally {
        input.value = '';
        attachmentUploading = false;
        attachmentBusy();
    }
}
document.addEventListener('DOMContentLoaded', () => {
    document.getElementById('chat_add')?.addEventListener('click', () => {
        const menu = document.getElementById('attachment_menu');
        if (!menu) { return; }
        const open = menu.hidden;
        closeChatMenus();
        menu.hidden = !open;
        document.getElementById('chat_add').setAttribute('aria-expanded', String(open));
        if (open) { document.getElementById('attach_image')?.focus(); }
    });
    document.getElementById('attach_image')?.addEventListener('click', () => {
        closeAttachmentMenu();
        document.getElementById('attachment_file').click();
    });
    document.getElementById('attachment_file')?.addEventListener('change', event => {
        uploadChatImage(event.target.files[0]);
    });
    const documentInput = document.getElementById('document_file');
    document.getElementById('attach_document')?.addEventListener('click', () => {
        closeAttachmentMenu();
        documentInput.click();
    });
    documentInput?.addEventListener('change', () => {
        previewChatDocument(documentInput.files[0], documentInput);
    });
    document.getElementById('attachment_remove')?.addEventListener('click', clearAttachment);
});
document.addEventListener('click', event => {
    if (!event.target.closest('.attachment-actions')) { closeAttachmentMenu(); }
});
document.addEventListener('keydown', event => {
    if (event.key === 'Escape') { closeAttachmentMenu(); }
});

function showLoader()
  {
    const loader = document.getElementById('_loader');

    if (loader)
      {
        loader.classList.remove('done');
        loader.classList.add('loader');
      }
  }


function hideLoader()
  {
    const loader = document.getElementById('_loader');

    if (loader)
      {
        loader.classList.add('done');

        setTimeout(() =>
          {
            loader.classList.remove('loader', 'done');
          }, 300);
      }
  }

let activeVoiceAudio = null;
let voicePlaybackToken = 0;
let voiceEnabled = false;
let sttRecognition = null;
let sttRecognitionActive = false;
let sttRecorder = null;
let sttStream = null;
let sttChunks = [];

function updateVoiceToggle(button)
  {
    if (!button)
      {
        return;
      }

    button.classList.toggle('active', voiceEnabled);
    button.setAttribute('aria-pressed', voiceEnabled ? 'true' : 'false');
  }

function sttMessage(key)
  {
    return window.LANG && LANG[key] ? LANG[key] : '';
  }

function sttSettings()
  {
    const chat = document.querySelector('.chat-layout');

    return {
      provider: (chat?.dataset.sttProvider || '').toLowerCase(),
      language: chat?.dataset.sttLanguage || 'hu'
    };
  }

function browserLanguage(language)
  {
    const value = String(language || '').trim();

    if (value === '' || value.toLowerCase() === 'auto')
      {
        return navigator.language || 'hu-HU';
      }

    return value.includes('-')
      ? value
      : value + '-' + value.toUpperCase();
  }

function setMicState(active)
  {
    const button = document.getElementById('btn_mic');

    if (!button)
      {
        return;
      }

    button.classList.toggle('active', active);
    button.setAttribute('aria-pressed', active ? 'true' : 'false');
  }

function appendTranscription(text)
  {
    const input = document.getElementById('chat_message');
    const value = String(text || '').trim();

    if (!input || value === '')
      {
        return;
      }

    input.value += (input.value.trim() === '' ? '' : ' ') + value;
    input.focus();
  }

function toggleSpeechInput()
  {
    const settings = sttSettings();
    console.log(settings);
    if (settings.provider === 'browser')
      {
        toggleBrowserRecognition(browserLanguage(settings.language));
        return;
      }

    if (settings.provider === 'whisper')
      {
        toggleWhisperRecording();
        return;
      }

    setStatus(sttMessage('STT_ERROR_PROVIDER'));
  }

function toggleBrowserRecognition(language)
  {
    if (sttRecognitionActive && sttRecognition)
      {
        sttRecognitionActive = false;
        sttRecognition.stop();
        return;
      }

    const Recognition = window.SpeechRecognition || window.webkitSpeechRecognition;

    if (!Recognition)
      {
        setStatus(sttMessage('STT_ERROR_BROWSER_UNAVAILABLE'));
        return;
      }

    if (!sttRecognition)
      {
        sttRecognition = new Recognition();
        sttRecognition.continuous = true;
        sttRecognition.interimResults = false;
        sttRecognition.lang = language;

        sttRecognition.onstart = function()
          {
            console.log('[STT] Browser recognition started');
            sttRecognitionActive = true;
            setMicState(true);
            setStatus(sttMessage('STT_BROWSER_LISTENING'));
          };

        sttRecognition.onresult = function(event)
          {
            for (let index = event.resultIndex; index < event.results.length; index++)
              {
                if (event.results[index].isFinal)
                  {
                    appendTranscription(event.results[index][0].transcript);
                  }
              }
          };

        sttRecognition.onerror = function(event)
          {
            console.error('[STT] Browser recognition error:', event.error, event.message);
            if (event.error !== 'no-speech')
              {
                console.error('Browser STT error:', event.error);
                setStatus(sttMessage('STT_ERROR_BROWSER'));
              }
          };

        sttRecognition.onend = function()
          {
            console.log('[STT] Browser recognition ended');

            if (sttRecognitionActive)
              {
                setTimeout(function()
                  {
                    if (!sttRecognitionActive)
                      {
                        return;
                      }

                    try
                      {
                        sttRecognition.start();
                      }
                    catch (error)
                      {
                        sttRecognitionActive = false;
                        setMicState(false);
                        console.error('Browser STT restart failed:', error);
                      }
                  }, 200);

                return;
              }

            setMicState(false);
            setStatus('');
          };
      }

    try
      {
        sttRecognition.lang = language;
        sttRecognitionActive = true;
        sttRecognition.start();
      }
    catch (error)
      {
        sttRecognitionActive = false;
        console.error('Browser STT start failed:', error);
        setMicState(false);
      }
  }

async function toggleWhisperRecording()
  {
    if (sttRecorder && sttRecorder.state === 'recording')
      {
        sttRecorder.stop();
        return;
      }

    try
      {
        sttStream = await navigator.mediaDevices.getUserMedia({
          audio: {
            channelCount: 1,
            echoCancellation: true,
            noiseSuppression: true
          }
        });

        const mimeType = MediaRecorder.isTypeSupported('audio/webm;codecs=opus')
          ? 'audio/webm;codecs=opus'
          : '';

        sttRecorder = mimeType === ''
          ? new MediaRecorder(sttStream)
          : new MediaRecorder(sttStream, {mimeType});

        sttChunks = [];

        sttRecorder.addEventListener('dataavailable', function(event)
          {
            if (event.data.size > 0)
              {
                sttChunks.push(event.data);
              }
          });

        sttRecorder.addEventListener('stop', submitWhisperRecording, {once: true});
        sttRecorder.start();
        setMicState(true);
        setStatus(sttMessage('STT_WHISPER_RECORDING'));
      }
    catch (error)
      {
        console.error('Microphone access failed:', error);
        setMicState(false);
        setStatus(sttMessage('STT_ERROR_MICROPHONE'));
      }
  }

async function submitWhisperRecording()
  {
    const mimeType = sttRecorder?.mimeType || 'audio/webm';
    const blob = new Blob(sttChunks, {type: mimeType});

    sttChunks = [];
    setMicState(false);

    if (sttStream)
      {
        sttStream.getTracks().forEach(function(track)
          {
            track.stop();
          });
        sttStream = null;
      }

    if (blob.size === 0)
      {
        setStatus(sttMessage('STT_ERROR_AUDIO'));
        return;
      }

    setStatus(sttMessage('STT_WHISPER_STARTING'));

    const processingTimer = window.setTimeout(function()
      {
        setStatus(sttMessage('STT_WHISPER_TRANSCRIBING'));
      }, 350);

    try
      {
        const data = new FormData();
        data.append('audio_blob', blob, 'recording.webm');

        const response = await chatFetch('/main/transcribe', {
          method: 'POST',
          body: data
        });

        const result = await response.json();

        if (!result.success)
          {
            window.clearTimeout(processingTimer);
            setStatus(sttMessage(result.error || 'STT_ERROR_SERVER'));
            return;
          }

        window.clearTimeout(processingTimer);
        appendTranscription(result.text || '');
        setStatus('');
      }
    catch (error)
      {
        window.clearTimeout(processingTimer);
        console.error('Whisper STT failed:', error);
        setStatus(sttMessage('STT_ERROR_SERVER'));
      }
  }

function voiceWarning(key) {
    const message = sttMessage(key) || sttMessage('VOICE_ERROR_PLAYBACK') ||
        'Speech playback is unavailable.';
    if (typeof window._alert === 'function') {
        window._alert(message);
    } else {
        window.alert(message);
    }
}

let currentVoiceDescriptor = null;

async function requireVoice() {
    try {
        const response = await chatFetch('/main/voiceavailable');
        if (!response.ok) throw new Error('Voice check failed.');
        const result = await response.json();
        currentVoiceDescriptor = result;
        if (result.success && result.available === true) {
            if (result.provider === 'browser' && !window.MaraBrowserSpeech?.supported()) {
                voiceWarning('BROWSER_TTS_UNSUPPORTED');return false;
            }
            return true;
        }
        voiceWarning('VOICE_ERROR_MISSING');
    } catch (error) {
        if (error.message !== 'LOGIN_REQUIRED') {
            voiceWarning('VOICE_ERROR_PLAYBACK');
        }
    }
    return false;
}

async function toggleSpeakerState()
  {
    const button = document.getElementById('btn_speaker');

    if (!voiceEnabled && !(await requireVoice())) return;
    voiceEnabled = !voiceEnabled;
    updateVoiceToggle(button);

    if (!voiceEnabled)
      {
        stopVoicePlayback();
      }
  }

function initializeVoiceToggle()
  {
    const button = document.getElementById('btn_speaker');

    if (!button)
      {
        return;
      }

    voiceEnabled = button.classList.contains('active');
    button.setAttribute('aria-pressed', voiceEnabled ? 'true' : 'false');

    /* Older markup already calls toggleSpeakerState() inline. */
    if (!button.hasAttribute('onclick'))
      {
        button.addEventListener('click', toggleSpeakerState);
      }
  }

function voiceChunks(text, maxLength = 220)
  {
    const sentences = String(text || '')
      .trim()
      .match(/[^.!?]+(?:[.!?]+|$)/gu) || [];

    const chunks = [];
    let chunk = '';

    function pushChunk(value)
      {
        const cleaned = value.trim();

        if (cleaned !== '')
          {
            chunks.push(cleaned);
          }
      }

    sentences.forEach(function(sentence)
      {
        sentence = sentence.trim();

        if (sentence === '')
          {
            return;
          }

        if ((chunk + ' ' + sentence).trim().length <= maxLength)
          {
            chunk = (chunk + ' ' + sentence).trim();
            return;
          }

        pushChunk(chunk);
        chunk = '';

        while (sentence.length > maxLength)
          {
            const splitAt = sentence.lastIndexOf(' ', maxLength);
            const index = splitAt > 0 ? splitAt : maxLength;

            pushChunk(sentence.slice(0, index));
            sentence = sentence.slice(index).trim();
          }

        chunk = sentence;
      });

    pushChunk(chunk);

    return chunks;
  }

function stopVoicePlayback()
  {
    voicePlaybackToken += 1;
    window.MaraBrowserSpeech?.stop();
    window.MaraEdgeOnline?.stop();

    if (activeVoiceAudio)
      {
        activeVoiceAudio.pause();
        activeVoiceAudio = null;
      }
  }

async function playVoiceText(text)
  {
    const chunks = voiceChunks(text);

    if (chunks.length === 0)
      {
        return;
      }

    stopVoicePlayback();

    const token = voicePlaybackToken;
    if (!(await requireVoice()) || token !== voicePlaybackToken) return;
    let warned = false;
    const failPlayback = function() {
        if (warned || token !== voicePlaybackToken) return;
        warned = true;
        stopVoicePlayback();
        voiceEnabled = false;
        updateVoiceToggle(document.getElementById('btn_speaker'));
        voiceWarning('VOICE_ERROR_PLAYBACK');
    };
    if (currentVoiceDescriptor?.provider === 'browser') {
        window.MaraBrowserSpeech.speak(chunks, currentVoiceDescriptor.browser || {}, {onError: failPlayback});
        return;
    }
    const createAudio = function(index)
      {
        const verify = index === 0 ? '&verify=1' : '';
        const audio = new Audio(
            '/main/voice?text=' + encodeURIComponent(chunks[index]) + verify
        );

        audio.preload = 'auto';

        return audio;
      };

    let index = 0;
    let currentAudio = createAudio(index);
    let nextAudio = null;

    const preloadNext = function()
      {
        const nextIndex = index + 1;

        if (nextIndex < chunks.length)
          {
            nextAudio = createAudio(nextIndex);
            nextAudio.load();
          }
      };

    const playCurrent = function()
      {
        if (token !== voicePlaybackToken || !currentAudio)
          {
            activeVoiceAudio = null;
            return;
          }

        const audio = currentAudio;
        activeVoiceAudio = audio;

        audio.addEventListener('ended', function()
          {
            if (token !== voicePlaybackToken)
              {
                return;
              }

            index += 1;
            currentAudio = nextAudio;
            nextAudio = null;
            preloadNext();
            playCurrent();
          }, {once: true});
        audio.addEventListener('error', function()
          {
            if (token === voicePlaybackToken)
              {
                console.error('Voice playback failed.');
                failPlayback();
              }
          }, {once: true});

        audio.play().catch(function(error)
          {
            console.error('Voice playback could not start:', error);
            failPlayback();
          });
      };

    playCurrent();
    preloadNext();
  }

document.addEventListener('DOMContentLoaded', () =>
  {
    initializeVoiceToggle();

    const micButton = document.getElementById('btn_mic');

    if (micButton)
      {
        //micButton.addEventListener('click', toggleSpeechInput);
micButton.addEventListener('click', () =>
  {
    console.log('[STT] Mic button clicked');
    toggleSpeechInput();
  });
      }

    const modelList = document.getElementById('model_list');

    if (!modelList)
      {
        return;
      }

    modelList.addEventListener('change', () =>
      {
        changeModel(modelList.value);
      });
  });


let modelChanging = false;
let activeModelSelection = null;
document.addEventListener("DOMContentLoaded", () => { activeModelSelection = document.getElementById("model_list")?.value ?? null; });

async function changeModel(modelId)
  {
    stopVoicePlayback();
    const selector = document.getElementById('model_list');
    if (chatSending || attachmentUploading || modelChanging || chatChanging || newChatStarting) {
        if (selector && activeModelSelection !== null) selector.value = activeModelSelection;
        return;
    }
    modelChanging = true;
    if (selector) selector.disabled = true;
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 270000);
    clearAttachment();

    const data = new FormData();
    data.append('id', modelId);

    setStatus('');
    showLoader();

    try
      {
        const response = await chatFetch('/model_ajax/changemodel',
          {
            method: 'POST',
            body: data,
            signal: controller.signal
          });

        let result;
        try { result = await response.json(); }
        catch (_) { throw new Error('A modellváltás nem adott érvényes választ (HTTP ' + response.status + '). Ellenőrizd a llama.cpp és a webszerver naplóját.'); }

        if (!response.ok || !result.success)
          {
            throw new Error(result.error || 'A modellváltás sikertelen.');
          }

        document.getElementById('model_list').innerHTML    = result.models;
        document.getElementById('chat_list').innerHTML     = result.titles;
        document.getElementById('modelimage').src          = result.image;
        activeModelSelection = String(result.model_id ?? modelId);
        refreshEmotionalChart();
        document.getElementById('chat_messages').innerHTML = '';
        document.getElementById('chat_message').value       = '';
      }
    catch (error)
      {
        console.error('Model change failed:', error);
        if (selector && activeModelSelection !== null) selector.value = activeModelSelection;
        setStatus(error.name === 'AbortError' ? 'A modellváltás válasza nem érkezett meg időben. Ellenőrizd a naplót, majd frissítsd az oldalt; a szerver még dolgozhat.' : (error.message || 'A modellváltás sikertelen.'));
      }
    finally
      {
        clearTimeout(timeout);
        modelChanging = false;
        if (selector) selector.disabled = false;
        hideLoader();
      }
  }

let chatChanging = false;
let newChatStarting = false;

async function changeChat(chatId)
  {
    stopVoicePlayback();
    const messages = document.getElementById('chat_messages');
    if (!messages || chatSending || attachmentUploading || modelChanging || chatChanging || newChatStarting) {
        return;
    }
    chatChanging = true;
    clearAttachment();

    showLoader();

    try
      {
        const data = new FormData();
        data.append('id', chatId);

        const response = await chatFetch('/chat_ajax/changechat',
          {
            method: 'POST',
            body: data
          });

        const result = await response.json();

        if (!response.ok || !result.success || typeof result.messages !== 'string')
          {
            return;
          }

        messages.innerHTML = result.messages;
        messages.querySelectorAll('.model-message-content').forEach(renderCode);
        messages.scrollTop = messages.scrollHeight;

        const input = document.getElementById('chat_message');
        if (input)
          {
            input.value = '';
          }

        document.querySelectorAll('.chat-item.active')
          .forEach(function(item)
            {
              item.classList.remove('active');
            });

        document.getElementById('chat_session_' + chatId)
          ?.classList.add('active');
      }
    catch (error)
      {
        console.error('Chat change error:', error);
      }
    finally
      {
        chatChanging = false;
        hideLoader();
      }
  }

async function newChat({navigate = true} = {})
  {
    if (chatSending || attachmentUploading || modelChanging || chatChanging || newChatStarting) {
        return;
    }
    newChatStarting = true;
    clearAttachment();
    showLoader();

    try
      {
        const response = await chatFetch('/chat_ajax/newchat', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        const result = await response.json();

        if (response.status === 401 && result.redirect) {
            window.location.assign(result.redirect);
            return;
        }
        if (!response.ok || !result.success) {
            if (result.error && typeof _alert === 'function') {
                _alert(result.error);
            }
            return;
        }

        const messages = document.getElementById('chat_messages');
        if (!messages && navigate) {
            window.location.assign('/main/view');
            return;
        }
        const input = document.getElementById('chat_message');

        document.querySelectorAll('.chat-item.active').forEach((item) => {
            item.classList.remove('active');
        });

        if (typeof result.titles === 'string') {
            const list = document.getElementById('chat_list');
            if (list) list.innerHTML = result.titles;
        }

        if (messages) {
            messages.innerHTML = result.messages || '';
            messages.querySelectorAll('.model-message-content').forEach((element) => {
                renderCode(element);
            });
            messages.scrollTop = messages.scrollHeight;
        }

        if (input) {
            input.value = '';
            input.focus();
        }
      }
    catch (error)
      {
        console.error('New chat error:', error);
      }
    finally
      {
        newChatStarting = false;
        hideLoader();
      }
  }

async function exportChat(chatId, button) {
    if (!Number.isInteger(chatId) || chatId <= 0) return;
    button.disabled = true;
    try {
        const response = await chatFetch(`/chat_ajax/exportchat?id=${chatId}`, {cache: 'no-store'});
        if (!response.ok) {
            const result = await response.json();
            throw new Error(result.error || 'Az exportálás sikertelen.');
        }
        const blob = await response.blob();
        // Reject sign-in HTML instead of saving it as a misleading JSON file.
        const parsed = JSON.parse(await blob.text());
        if (!Array.isArray(parsed) || !Array.isArray(parsed[0]?.conversations)) {
            throw new Error('Nem érkezett érvényes ShareGPT export.');
        }
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = `mara-chat-${chatId}-sharegpt.json`;
        document.body.appendChild(link);
        link.click();
        link.remove();
        window.setTimeout(() => URL.revokeObjectURL(url), 1000);
    } catch (error) {
        setStatus(error.message || 'Az exportálás sikertelen.');
    } finally {
        button.disabled = false;
    }
}

function closeChatMenus(except = null)
  {
    document.querySelectorAll('.chat-item-dropdown')
      .forEach(function(menu)
        {
          if (menu !== except)
            {
              menu.hidden = true;
            }
        });
  }

function cancelChatRename(input)
  {
    const item = input.closest('.chat-item');

    if (!item)
      {
        return;
      }

    input.hidden = true;
    item.querySelector('.chat-item-main').hidden = false;
  }

function startChatRename(item)
  {
    const input = item.querySelector('.chat-rename-input');
    const main = item.querySelector('.chat-item-main');

    if (!input || !main)
      {
        return;
      }

    closeChatMenus();
    main.hidden = true;
    input.hidden = false;
    input.focus();
    input.select();
  }

async function saveChatRename(input)
  {
    const chatId = Number(input.dataset.chatId || 0);
    const name = input.value.trim();

    if (chatId <= 0 || name === '')
      {
        cancelChatRename(input);
        return;
      }

    try
      {
        const data = new FormData();
        data.append('id', chatId);
        data.append('name', name);

        const response = await chatFetch('/chat_ajax/renamechat',
          {
            method: 'POST',
            body: data
          });

        const result = await response.json();

        if (!result.success)
          {
            return;
          }

        const item = input.closest('.chat-item');
        const title = item?.querySelector('.chat-title');

        if (title)
          {
            title.textContent = result.name;
          }

        input.value = result.name;
        cancelChatRename(input);
      }
    catch (error)
      {
        console.error('Chat rename error:', error);
      }
  }

async function deleteChat(chatId, item)
  {
    if (chatId <= 0 || !item)
      {
        return;
      }

    try
      {
        const data = new FormData();
        data.append('id', chatId);

        const response = await chatFetch('/chat_ajax/deletechat',
          {
            method: 'POST',
            body: data
          });

        const result = await response.json();

        if (!result.success)
          {
            return;
          }

        item.remove();

        if (result.was_active)
          {
            newChat({navigate: false});
          }
      }
    catch (error)
      {
        console.error('Chat delete error:', error);
      }
  }

let chatStatusTimer = null;

/**
 * Start chat status polling.
 */
function startChatStatus()
  {
    stopChatStatus();
    const statusEpoch = toolStatusEpoch;

    chatStatusTimer = setInterval(
      async () =>
        {
          try
            {
              const response = await chatFetch(
                '/status_ajax/getstatus',
                {
                  method: 'GET',
                  cache: 'no-store'
                }
              );

              const result = await response.json();
              if (statusEpoch !== toolStatusEpoch) return;
              if (result.tool_feedback?.token === toolErrorToken) showToolErrors(result.tool_feedback.errors);

              if (
                  result.success &&
                  result.status
              )
                {
                  setStatus(result.status);
                }
            }
          catch (error)
            {
              console.error(
                  'Status polling error:',
                  error
              );
            }
        },
      500
    );
  }

/**
 * Stop chat status polling.
 */
function stopChatStatus()
  {
    toolStatusEpoch++;
    if (chatStatusTimer !== null)
      {
        clearInterval(chatStatusTimer);
        chatStatusTimer = null;
      }
  }

function setStatus(message = '')
  {
    const status = document.getElementById('status');

    if (status)
      {
        status.textContent = message;
      }
  }

async function readChatStream(response, onText) {
    if (!response.headers.get('Content-Type')?.includes('application/x-ndjson')) {
        return response.json();
    }
    const reader = response.body.getReader();
    const decoder = new TextDecoder();
    let buffer = '';
    let result;
    try {
        while (true) {
            const {value, done} = await reader.read();
            buffer += decoder.decode(value, {stream: !done});
            const lines = buffer.split('\n');
            buffer = lines.pop();
            for (const line of lines) {
                if (!line.trim()) continue;
                const event = JSON.parse(line);
                if (typeof event.delta === 'string') onText(event.delta);
                if (event.result) result = event.result;
            }
            if (done) break;
        }
    } finally {
        reader.releaseLock();
    }
    if (!result) throw new Error(LANG.CHAT_STREAM_INTERRUPTED);
    return result;
}

async function sendMessage()
  {
    if (chatSending || attachmentUploading || modelChanging || chatChanging || newChatStarting) { return; }

    const input    = document.getElementById('chat_message');
    const messages = document.getElementById('chat_messages');

    if (!input || !messages)
      {
        return;
      }

    const message = input.value.trim();

    if (message === '' && !chatAttachment?.text)
      {
        return;
      }

    chatSending = true;
    beginToolFeedback();
    attachmentBusy();
    const sentAttachment = chatAttachment;

    /*
     * Temporary user message.
     * This is displayed immediately while Mara is working.
     */
    const pendingUserRow = document.createElement('div');
    pendingUserRow.className = 'message-row user';

    const pendingText = document.createElement('div');
    pendingText.className = 'message-text';
    pendingText.textContent = message || sentAttachment.name;

    pendingUserRow.appendChild(pendingText);
    messages.appendChild(pendingUserRow);
    let partialReply = null;

    /*
     * Clear input immediately.
     */
    input.value = '';
    input.focus();

    messages.scrollTop = messages.scrollHeight;

    showLoader();
    setStatus(LANG.STATUS_WORKING);
    startChatStatus();

    try
      {
        const data = new FormData();

        data.append('message', message);
        data.append('tool_error_token', toolErrorToken);
        if (typeof ReadableStream !== 'undefined' && typeof TextDecoder !== 'undefined') {
            data.append('stream', '1');
        }
        if (sentAttachment?.path) {
            data.append('image_path', sentAttachment.path);
        } else if (sentAttachment?.text) {
            data.append('document_name', sentAttachment.name);
            data.append('document_text', sentAttachment.text);
        }

        const emotionalBall = document.getElementById('emotional_ball');
        data.append('emotional_ball', emotionalBall?.checked ? '1' : '0');

        const rateUser = document.getElementById('rate_user');

        data.append(
          'rate_user',
          rateUser && rateUser.checked ? '1' : '0'
        );

        const response = await chatFetch(
          '/chat_ajax/sendmessage',
          {
            method: 'POST',
            body: data
          }
        );

        const result = await readChatStream(response, delta => {
            if (!partialReply) {
                partialReply = document.createElement('div');
                partialReply.className = 'message-row model';
                const text = document.createElement('div');
                text.className = 'message-text';
                text.style.whiteSpace = 'pre-wrap';
                partialReply.appendChild(text);
                messages.appendChild(partialReply);
            }
            partialReply.firstChild.append(document.createTextNode(delta));
            messages.scrollTop = messages.scrollHeight;
        });
        showToolErrors(result.tool_errors);
        if (result.success) partialReply?.remove();

        if (!result.success)
          {
            if (result.user_html && pendingUserRow.isConnected) {
                pendingUserRow.outerHTML = result.user_html;
                clearAttachment();
                const chatList = document.getElementById('chat_list');
                if (chatList && typeof result.titles === 'string') chatList.innerHTML = result.titles;
            }
            throw new Error(result.error || 'Az üzenetküldés sikertelen.');
          }

        refreshEmotionalChart();
        clearAttachment();
        if (typeof result.titles === 'string') {
            const chatList = document.getElementById('chat_list');
            if (chatList) chatList.innerHTML = result.titles;
        }
        /*
         * Replace temporary user message with
         * the server-rendered message template.
         */
        if (
            result.user_html &&
            pendingUserRow.isConnected
        )
          {
            pendingUserRow.outerHTML = result.user_html;
          }

        /*
         * Add assistant response.
         */
        if (result.model_html)
          {
            messages.insertAdjacentHTML(
              'beforeend',
              result.model_html
            );
          }
        if (result.rating_html)
          {
            showRating(result.rating_html);
          }
        const testMode = document.getElementById('test_mode');
        if (
            testMode?.checked &&
            result.metrics_html
        )
          {
            showMetrics(result.metrics_html);
          }
        /*
         * Text format & syntax
         */
        messages
          .querySelectorAll('.model-message-content')
          .forEach(function(element)
            {
              renderCode(element);
            });

        messages.scrollTop = messages.scrollHeight;

        if (voiceEnabled && result.voice_text)
          {
            playVoiceText(result.voice_text);
          }

        if (result.rating_html)
          {
            showRating(result.rating_html);
          }
      }
    catch (error)
      {
        console.error('Send message error:', error);
        if (partialReply?.isConnected) {
            const notice = document.createElement('small');
            notice.textContent = LANG.CHAT_STREAM_PARTIAL;
            partialReply.appendChild(notice);
        }
        attachmentFeedback(error.message);
        if (pendingUserRow.isConnected) {
            pendingUserRow.classList.add('message-send-error');
            pendingUserRow.title = 'A feldolgozás nem fejeződött be. Ellenőrizd a beszélgetést újraküldés előtt.';
        }
      }
    finally
      {
        stopChatStatus();
        setStatus('');
        hideLoader();
        chatSending = false;
        attachmentBusy();
      }
  }

function renderCode(element)
  {
    if (!element)
      {
        return;
      }
    const markdown = element.dataset.markdown ?? element.textContent;
    element.dataset.markdown = markdown;
    const renderer = new marked.Renderer();
    const escapes = {'&': '&amp;', '<': '&lt;', '>': '&gt;'};
    renderer.html = ({text}) => text.replace(/[&<>]/g, char => escapes[char]);
    const formatted = document.createElement('template');
    formatted.innerHTML = marked.parse(markdown, {renderer});
    for (const node of formatted.content.querySelectorAll('a[href], img[src]')) {
        const attribute = node.tagName === 'A' ? 'href' : 'src';
        try {
            const url = new URL(node.getAttribute(attribute), document.baseURI);
            const protocols = attribute === 'href' ? ['http:', 'https:', 'mailto:', 'tel:'] : ['http:', 'https:'];
            if (!protocols.includes(url.protocol)) node.removeAttribute(attribute);
        } catch {
            node.removeAttribute(attribute);
        }
    }
    element.replaceChildren(formatted.content);

    element.querySelectorAll('pre code').forEach(function(code)
      {
        const copyText = code.textContent;
        const lang = (code.className || '')
            .replace('language-', '')
            .toLowerCase();

        switch (lang)
          {
            case 'php':
              w3CodeColor(code, 'php');
              break;

            case 'js':
            case 'javascript':
              w3CodeColor(code, 'js');
              break;

            case 'html':
              w3CodeColor(code, 'html');
              break;

            case 'css':
              w3CodeColor(code, 'css');
              break;
          }
        const copy = document.createElement('button');
        copy.type = 'button';
        copy.className = 'code-copy-button';
        copy.dataset.copyCode = copyText;
        copy.textContent = LANG.CHAT_COPY_CODE;
        copy.setAttribute('aria-label', LANG.CHAT_COPY_CODE);
        code.parentElement.appendChild(copy);
      });
  }

async function getUserRating(messageId)
  {
    try
      {
        const formData = new FormData();

        formData.append('id', messageId);

        const response = await chatFetch('/chat_ajax/getUserRating',
          {
            method: 'POST',
            body: formData
          });

        const data = await response.json();

        if (!data.success)
          {
            return;
          }

        showRating(data.html || '');
      }
    catch (error)
      {
        console.error('User rating error:', error);
      }
  }

  function showRating(html = '')
  {
    const rating = document.getElementById('user_rating');

    if (!rating)
      {
        return;
      }

    rating.innerHTML = html;
  }

  function showMetrics(html = '')
  {
    const metrics = document.getElementById('model_metrics');

    if (!metrics)
      {
        return;
      }

    metrics.innerHTML = html;
    pollMemoryDiagnostics();
  }

  let memoryDiagnosticsTimer = null;
  let memoryDiagnosticsGeneration = 0;

  function pollMemoryDiagnostics()
  {
    clearTimeout(memoryDiagnosticsTimer);
    const generation = ++memoryDiagnosticsGeneration;
    const panel = document.querySelector('#model_metrics [data-memory-job]');
    const target = panel?.querySelector('[data-memory-save]');
    const job = panel?.dataset.memoryJob;
    if (!job || !target || !document.getElementById('test_mode')?.checked) return;
    let attempts = 0;
    const poll = async () => {
      if (generation !== memoryDiagnosticsGeneration || !panel.isConnected ||
          !document.getElementById('test_mode')?.checked) return;
      attempts++;
      try {
        const response = await fetch('/chat_ajax/memorystatus', {
          method: 'POST',
          body: new URLSearchParams({job_id: job, model_id: panel.dataset.memoryModel,
                                    token: panel.dataset.memoryToken}),
        });
        const result = await response.json();
        if (generation !== memoryDiagnosticsGeneration || !panel.isConnected) return;
        target.textContent = result.text;
        if (result.done || !response.ok) return;
      } catch (error) {
        if (generation !== memoryDiagnosticsGeneration) return;
      }
      if (attempts < 60) memoryDiagnosticsTimer = setTimeout(poll, 5000);
    };
    void poll();
  }

  function updateTestMode()
  {
    const testMode = document.getElementById('test_mode');
    const metrics  = document.getElementById('model_metrics');

    if (!testMode || !metrics)
      {
        return;
      }

    metrics.style.display = testMode.checked
        ? ''
        : 'none';
    pollMemoryDiagnostics();
  }








const sendButton = document.getElementById('chat_send');

if (sendButton)
  {
    sendButton.addEventListener('click', sendMessage);
  }

document.addEventListener('DOMContentLoaded', function()
  {
    document.getElementById('emotional_ball')?.addEventListener('change', updateEmotionalVisibility);
    updateEmotionalVisibility();
    const chatInput = document.getElementById('chat_message');

    if (!chatInput)
      {
        return;
      }

    chatInput.addEventListener('keydown', function(event)
      {
        if (event.key === 'Enter' && !event.shiftKey)
          {
            event.preventDefault();
            sendMessage();
          }
      });
  });

document.addEventListener('click', function(event)
  {
    const speakButton = event.target.closest('[data-message-action="speak"]');

    if (speakButton)
      {
        event.preventDefault();
        playVoiceText(speakButton.dataset.voiceText || '');
        return;
      }

    const menuButton = event.target.closest('[data-chat-menu]');

    if (menuButton)
      {
        event.preventDefault();
        event.stopPropagation();

        const menu = menuButton.parentElement
          ?.querySelector('.chat-item-dropdown');

        if (menu)
          {
            if (!menu.querySelector('[data-chat-export]')) {
                const exportButton = document.createElement('button');
                exportButton.type = 'button';
                exportButton.dataset.chatExport = '';
                exportButton.textContent = 'Exportálás (ShareGPT JSON)';
                menu.appendChild(exportButton);
            }
            const open = menu.hidden;
            closeChatMenus(menu);
            menu.hidden = !open;
          }

        return;
      }

    const exportButton = event.target.closest('[data-chat-export]');
    if (exportButton) {
        event.preventDefault();
        event.stopPropagation();
        const item = exportButton.closest('.chat-item');
        const chatId = Number(item?.querySelector('.chat-rename-input')?.dataset.chatId || 0);
        closeChatMenus();
        exportChat(chatId, exportButton);
        return;
    }

    const renameButton = event.target.closest('[data-chat-rename]');

    if (renameButton)
      {
        event.preventDefault();
        event.stopPropagation();
        startChatRename(renameButton.closest('.chat-item'));
        return;
      }

    const deleteButton = event.target.closest('[data-chat-delete]');

    if (deleteButton)
      {
        event.preventDefault();
        event.stopPropagation();

        const item = deleteButton.closest('.chat-item');
        const chatId = Number(
          item?.querySelector('.chat-rename-input')?.dataset.chatId || 0
        );

        if (window.confirm(deleteButton.dataset.deleteConfirm || 'Delete this chat?'))
          {
            deleteChat(chatId, item);
          }

        return;
      }

    closeChatMenus();
  });

document.addEventListener('keydown', function(event)
  {
    const input = event.target.closest('.chat-rename-input');

    if (!input || input.hidden)
      {
        return;
      }

    if (event.key === 'Enter')
      {
        event.preventDefault();
        saveChatRename(input);
      }

    if (event.key === 'Escape')
      {
        event.preventDefault();
        cancelChatRename(input);
      }
  });

document.addEventListener('DOMContentLoaded', () =>
  {
    const testMode = document.getElementById('test_mode');

    updateTestMode();

    if (testMode)
      {
        testMode.addEventListener('change', updateTestMode);
      }
  });

/* Update the actions available for each saved turn. */
function refreshTurnActions() {
    const container = document.getElementById('chat_messages');
    if (!container) return;
    const rows = [...container.querySelectorAll('.message-row')];
    let hasUser = false;
    const busy = chatSending || attachmentUploading || modelChanging;
    rows.forEach((row, index) => {
        if (row.classList.contains('user')) {
            hasUser = true;
            const retry = row.querySelector('[data-message-action="retry"]');
            if (retry) {
                retry.hidden = Number(row.dataset.messageId) <= 0 || index !== rows.length - 1;
                retry.disabled = busy || retry.hidden;
            }
        }
        if (!row.classList.contains('model')) return;
        const valid = hasUser && Number(row.dataset.messageId) > 0;
        const regenerate = row.querySelector('[data-message-action="regenerate"]');
        const remove = row.querySelector('[data-message-action="delete-turn"]');
        const edit = row.querySelector('[data-message-action="edit"]');
        if (edit) {
            edit.hidden = Number(row.dataset.messageId) <= 0 || index !== rows.length - 1;
            edit.disabled = busy || edit.hidden;
        }
        if (regenerate) regenerate.disabled = busy || !valid || index !== rows.length - 1;
        if (remove) remove.disabled = busy || !valid;
    });
}

async function runTurnAction(button) {
    if (chatSending || attachmentUploading || modelChanging || chatChanging || newChatStarting) return;
    const action = button.dataset.messageAction;
    const generatesReply = action !== 'delete-turn';
    const row = button.closest('.message-row');
    const container = document.getElementById('chat_messages');
    if (!row || !container || !row.isConnected || button.disabled) return;
    chatSending = true;
    if (generatesReply) beginToolFeedback();
    attachmentFeedback();
    attachmentBusy();
    refreshTurnActions();
    showLoader();
    if (generatesReply) {
        setStatus(LANG.STATUS_WORKING);
        startChatStatus();
    }
    try {
        const data = new FormData();
        data.append('id', row.dataset.messageId);
        data.append('csrf_token', button.dataset.csrf || '');
        data.append('tool_error_token', toolErrorToken);
        data.append('rate_user', document.getElementById('rate_user')?.checked ? '1' : '0');
        data.append('emotional_ball', document.getElementById('emotional_ball')?.checked ? '1' : '0');
        const response = await chatFetch(
            '/chat_ajax/' + (generatesReply ? action : 'deleteturn'),
            {
                method: 'POST', body: data, credentials: 'same-origin',
                headers: {'X-Requested-With': 'XMLHttpRequest'}
            }
        );
        const result = await response.json();
        if (generatesReply) showToolErrors(result.tool_errors);
        if (response.status === 401 && result.redirect) {
            window.location.assign(result.redirect);
            return;
        }
        if (!response.ok || !result.success) {
            throw new Error(result.error || button.title);
        }
        if (generatesReply) {
            if (!result.model_html) throw new Error(button.title);
            const holder = document.createElement('div');
            holder.innerHTML = result.model_html;
            const replacement = holder.querySelector('.message-row.model');
            if (!replacement) throw new Error(button.title);
            if (action === 'retry') row.after(replacement);
            else row.replaceWith(replacement);
            replacement.querySelectorAll('.model-message-content').forEach(renderCode);
            const ratingButton = container.querySelector(
                `.message-row.user[data-message-id="${Number(result.user_message_id)}"] .message-rating`
            );
            ratingButton?.classList.toggle('has-rating', Boolean(result.rating_html));
            showRating(result.rating_html || '');
            if (document.getElementById('test_mode')?.checked && result.metrics_html) {
                showMetrics(result.metrics_html);
            }
        } else {
            container.innerHTML = result.messages || '';
            container.querySelectorAll('.model-message-content').forEach(renderCode);
        }
        if (typeof result.titles === 'string') {
            const list = document.getElementById('chat_list');
            if (list) list.innerHTML = result.titles;
        }
        refreshEmotionalChart();
        container.scrollTop = container.scrollHeight;
    } catch (error) {
        attachmentFeedback(error.message);
    } finally {
        stopChatStatus();
        setStatus('');
        hideLoader();
        chatSending = false;
        attachmentBusy();
        refreshTurnActions();
    }
}

function openReplyEditor(button) {
    if (chatSending || attachmentUploading || modelChanging || chatChanging || newChatStarting) return;
    const row = button.closest('.message-row.model');
    const message = row?.querySelector('.model-message-content');
    const dialog = document.getElementById('chat-reply-editor');
    if (!message || !dialog) return;

    const form = dialog.querySelector('form');
    const input = dialog.querySelector('textarea');
    const errorBox = dialog.querySelector('[role="alert"]');
    const cancel = dialog.querySelector('[data-cancel]');
    const save = dialog.querySelector('[type="submit"]');
    input.value = message.dataset.markdown ?? message.textContent;
    errorBox.hidden = true;
    cancel.onclick = () => dialog.close();
    dialog.oncancel = event => {
        if (save.disabled) event.preventDefault();
    };
    form.onsubmit = async event => {
        event.preventDefault();
        if (save.disabled) return;
        chatSending = true;
        save.disabled = cancel.disabled = input.readOnly = true;
        errorBox.hidden = true;
        try {
            const body = new FormData();
            body.append('id', row.dataset.messageId);
            body.append('csrf_token', button.dataset.csrf || '');
            body.append('version', row.dataset.messageVersion);
            body.append('content', input.value);
            const response = await chatFetch('/chat_ajax/editreply', {method: 'POST', body});
            const result = await response.json();
            if (!response.ok || !result.success) throw new Error(result.error || button.title);
            row.dataset.messageVersion = result.version;
            message.dataset.markdown = result.content;
            renderCode(message);
            const speaker = row.querySelector('[data-message-action="speak"]');
            if (speaker) speaker.dataset.voiceText = result.voice_text;
            dialog.close();
        } catch (error) {
            errorBox.textContent = error.message;
            errorBox.hidden = false;
        } finally {
            save.disabled = cancel.disabled = input.readOnly = false;
            chatSending = false;
            refreshTurnActions();
        }
    };
    dialog.showModal();
    input.focus();
}

document.addEventListener('click', function (event) {
    const button = event.target.closest(
        '[data-message-action="retry"], [data-message-action="regenerate"], [data-message-action="delete-turn"], [data-message-action="edit"]'
    );
    if (!button || button.disabled) return;
    event.preventDefault();
    if (button.dataset.messageAction === 'edit') {
        openReplyEditor(button);
    } else if (button.dataset.messageAction !== 'delete-turn') {
        runTurnAction(button);
    } else {
        _confirm(button.dataset.confirm, function () {
            modalClose('modal_pconfirm');
            runTurnAction(button);
        });
    }
});

document.addEventListener('DOMContentLoaded', function () {
    const container = document.getElementById('chat_messages');
    if (!container) return;
    new MutationObserver(refreshTurnActions).observe(container, {
        childList: true, subtree: true
    });
    refreshTurnActions();
    const activeChatId = Number(container.dataset.activeChatId);
    if (activeChatId > 0) changeChat(activeChatId);
});

// Persistent per-message memory details, supplied by the Memgine API.
(() => {
    const dialog = document.getElementById('memory-details-dialog');
    const messages = document.getElementById('chat_messages');
    if (!dialog || !messages) return;
    const body = dialog.querySelector('[data-memory-detail-body]');
    const status = dialog.querySelector('[data-memory-detail-status]');
    const refresh = dialog.querySelector('[data-memory-refresh]');
    let selected = null;
    let generation = 0;
    let opener = null;
    let presenceBusy = false;
    let presenceTimer;
    let nextPresence = 0;

    function node(tag, text, className) {
        const element = document.createElement(tag);
        if (text !== undefined) element.textContent = text;
        if (className) element.className = className;
        return element;
    }

    async function request(fields) {
        const response = await chatFetch('/chat_ajax/memorydetails', {
            method: 'POST',
            body: new URLSearchParams({token: dialog.dataset.token, ...fields}),
        });
        const result = await response.json();
        if (!response.ok) throw new Error(dialog.dataset.error);
        return result;
    }

    function render(data) {
        body.replaceChildren();
        const searches = node('section');
        searches.append(node('h3', dialog.dataset.searches));
        if (!data.searches?.length) searches.append(node('p', dialog.dataset.empty));
        for (const trace of data.searches || []) {
            const article = node('article');
            article.append(node('h4', trace.created_at), node('p', trace.query));
            const summary = {
                configured_engine: trace.configured_engine,
                actual_engine: trace.actual_engine,
                fallback_error: trace.fallback_error,
                elapsed_ms: trace.elapsed_ms,
                eligible_count: trace.eligible_count,
                limit: trace.limit,
                selected_ids: trace.selected_ids,
                injected_ids: trace.injected_ids,
                assistant_message_id: trace.assistant_message_id,
                ranking_policy: trace.ranking_policy,
            };
            article.append(node('pre', JSON.stringify(summary, null, 2)));
            const table = node('table');
            const headings = node('tr');
            for (const label of JSON.parse(dialog.dataset.columns)) {
                headings.append(node('th', label));
            }
            const head = node('thead'); head.append(headings); table.append(head);
            const rows = node('tbody');
            for (const candidate of trace.candidates || []) {
                const row = node('tr');
                for (const value of [
                    candidate.id, candidate.kind, candidate.text, candidate.lexical_overlap,
                    candidate.splade_indexed ? candidate.splade_score : '—',
                    candidate.selected ? '✓' : '—',
                    trace.injected_ids === null ? '?' : trace.injected_ids.includes(candidate.id) ? '✓' : '—',
                ]) row.append(node('td', String(value)));
                rows.append(row);
            }
            table.append(rows);
            const scroll = node('div', undefined, 'memory-candidate-scroll'); scroll.append(table);
            article.append(scroll);
            const full = node('details');
            full.append(node('summary', 'JSON'), node('pre', JSON.stringify(trace, null, 2)));
            article.append(full);
            searches.append(article);
        }
        const job = node('section');
        job.append(node('h3', dialog.dataset.job),
                   node('pre', data.job ? JSON.stringify(data.job, null, 2) : dialog.dataset.empty));
        body.append(searches, job, node('p', dialog.dataset.usage));
    }

    async function load() {
        if (!selected) return;
        const ticket = ++generation;
        const selection = {...selected};
        refresh.disabled = true;
        status.textContent = dialog.dataset.loading;
        body.replaceChildren();
        try {
            const result = await request(selection);
            if (ticket !== generation || !dialog.open) return;
            render(result);
            status.textContent = '';
        } catch (error) {
            if (ticket === generation && dialog.open) status.textContent = dialog.dataset.error;
        } finally {
            if (ticket === generation) refresh.disabled = false;
        }
    }

    document.addEventListener('click', event => {
        const button = event.target.closest('[data-memory-details]');
        if (!button || !messages.contains(button)) return;
        event.preventDefault();
        const row = button.closest('[data-message-id]');
        const chat = messages.dataset.activeChatId;
        if (!row || !chat || chat === '0') return;
        opener = button;
        selected = {chat_id: chat, message_id: row.dataset.messageId};
        if (!dialog.open) dialog.showModal();
        void load();
    });

    refresh.addEventListener('click', load);
    dialog.addEventListener('close', () => {
        generation++;
        selected = null;
        refresh.disabled = false;
        opener?.focus();
    });

    async function presence() {
        if (presenceBusy || document.hidden || dialog.dataset.enabled !== '1' ||
            Date.now() < nextPresence) return;
        const chat = messages.dataset.activeChatId;
        if (!chat || chat === '0') return;
        presenceBusy = true;
        try {
            const result = await request({chat_id: chat, presence: '1'});
            if (messages.dataset.activeChatId !== chat) return;
            const saved = new Set(result.saved_message_ids);
            for (const button of messages.querySelectorAll('.message-row.user [data-memory-details]')) {
                button.hidden = !saved.has(button.closest('[data-message-id]').dataset.messageId);
            }
        } catch (error) {
            nextPresence = Date.now() + 60000;
        } finally {
            presenceBusy = false;
        }
    }

    new MutationObserver(() => {
        clearTimeout(presenceTimer);
        presenceTimer = setTimeout(presence, 300);
    }).observe(messages, {childList: true, subtree: true, attributes: true, attributeFilter: ['data-active-chat-id']});
    setInterval(presence, 5000);
    void presence();
})();


// Copy the original message Markdown or a single unmodified code block.
async function copyChatText(text) {
    if (window.isSecureContext && navigator.clipboard?.writeText) {
        try {
            await navigator.clipboard.writeText(text);
            return;
        } catch (error) {
            // Local HTTP installations can use the synchronous fallback below.
        }
    }
    const active = document.activeElement;
    const selection = window.getSelection();
    const ranges = selection ? Array.from({length: selection.rangeCount}, (_, i) => selection.getRangeAt(i).cloneRange()) : [];
    const input = document.createElement('textarea');
    input.value = text;
    input.readOnly = true;
    input.className = 'chat-copy-buffer';
    document.body.appendChild(input);
    try {
        input.focus({preventScroll: true});
        input.select();
        if (!document.execCommand('copy')) throw new Error('Clipboard unavailable');
    } finally {
        input.remove();
        active?.focus({preventScroll: true});
        if (selection) {
            selection.removeAllRanges();
            ranges.forEach(range => selection.addRange(range));
        }
    }
}

document.addEventListener('click', async event => {
    const button = event.target.closest('[data-copy-message], [data-copy-code]');
    if (!button || !button.closest('#chat_messages')) return;
    event.preventDefault();
    const message = button.closest('.message-row')?.querySelector('.model-message-content, .message-text');
    const text = button.hasAttribute('data-copy-code') ? button.dataset.copyCode :
        message ? (message.dataset.markdown ?? message.textContent) : null;
    if (text === null || button.disabled) return;
    const oldLabel = button.getAttribute('aria-label');
    const oldTitle = button.getAttribute('title');
    const oldText = button.textContent;
    const isCode = button.hasAttribute('data-copy-code');
    button.disabled = true;
    let copied = false;
    try {
        await copyChatText(text);
        copied = true;
    } catch (error) {
        console.error('Clipboard copy failed:', error);
    }
    const label = copied ? LANG.CHAT_COPY_DONE : LANG.CHAT_COPY_FAILED;
    button.setAttribute('title', label);
    button.setAttribute('aria-label', label);
    button.classList.toggle('copy-success', copied);
    if (isCode) button.textContent = label;
    let notice = document.getElementById('chat-copy-status');
    if (!notice) {
        notice = document.createElement('span');
        notice.id = 'chat-copy-status';
        notice.className = 'chat-copy-status';
        notice.setAttribute('role', 'status');
        document.body.appendChild(notice);
    }
    notice.textContent = label;
    setTimeout(() => {
        button.disabled = false;
        button.classList.remove('copy-success');
        if (oldTitle === null) button.removeAttribute('title');
        else button.setAttribute('title', oldTitle);
        button.setAttribute('aria-label', oldLabel || '');
        if (isCode) button.textContent = oldText;
        if (notice.textContent === label) notice.textContent = '';
    }, 1800);
});


// Editable, user-owned conversation notes. Not sent to any model.
(() => {
    const dialog = document.getElementById('chat-notes-dialog');
    if (!dialog) return;
    const form = dialog.querySelector('form');
    const text = dialog.querySelector('textarea');
    const status = dialog.querySelector('[data-notes-status]');
    const save = dialog.querySelector('[data-notes-save]');
    const cancel = dialog.querySelector('[data-notes-cancel]');
    let chatId = null, version = null, generation = 0, saving = false, opener;
    async function request(fields) {
        const response = await chatFetch('/chat_ajax/notes', {
            method: 'POST', body: new URLSearchParams({token: dialog.dataset.token, chat_id: chatId, ...fields})
        });
        const result = await response.json();
        if (!response.ok) throw new Error(result.error || LANG.CHAT_NOTES_ERROR);
        return result;
    }
    document.addEventListener('click', async event => {
        const button = event.target.closest('[data-chat-notes]');
        if (!button || dialog.open) return;
        event.preventDefault();
        const item = button.closest('.chat-item');
        chatId = item?.querySelector('.chat-rename-input')?.dataset.chatId;
        if (!chatId) return;
        closeChatMenus();
        opener = button;
        version = null;
        const ticket = ++generation;
        text.value = '';
        text.disabled = save.disabled = true;
        status.textContent = LANG.CHAT_NOTES_LOADING;
        dialog.querySelector('[data-notes-chat-title]').textContent = item.querySelector('.chat-title')?.textContent.trim() || '';
        dialog.showModal();
        try {
            const data = await request({action: 'read'});
            if (ticket !== generation || !dialog.open) return;
            text.value = data.notes;
            version = data.version;
            text.disabled = save.disabled = false;
            status.textContent = '';
            text.focus();
        } catch (error) {
            if (ticket === generation && dialog.open) status.textContent = error.message;
        }
    });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (saving || version === null || text.disabled) return;
        if (new TextEncoder().encode(text.value).length > 65536) {
            status.textContent = LANG.CHAT_NOTES_LIMIT;
            return;
        }
        saving = true;
        text.disabled = save.disabled = cancel.disabled = true;
        status.textContent = LANG.CHAT_NOTES_SAVING;
        try {
            const data = await request({action: 'save', notes: text.value, version});
            version = data.version;
            status.textContent = LANG.CHAT_NOTES_SAVED;
        } catch (error) {
            status.textContent = error.message;
        } finally {
            saving = false;
            text.disabled = save.disabled = cancel.disabled = false;
        }
    });
    cancel.addEventListener('click', () => { if (!saving) dialog.close(); });
    dialog.addEventListener('cancel', event => { if (saving) event.preventDefault(); });
    dialog.addEventListener('close', () => {
        generation++;
        chatId = version = null;
        if (opener?.isConnected) opener.closest('.chat-item')?.querySelector('[data-chat-menu]')?.focus();
    });
})();

// Raw tool replies are rendered by the server, independently of model text.
document.addEventListener('click', async event => {
    const button = event.target.closest('[data-copy-tool-response]');
    if (!button) return;
    const text = button.closest('.tool-response')?.querySelector('pre')?.textContent;
    if (typeof text !== 'string') return;
    try {
        await copyChatText(text);
        button.textContent = LANG.CHAT_TOOL_COPIED;
    } catch (_) {
        button.textContent = LANG.CHAT_TOOL_COPY_FAILED;
    }
});
