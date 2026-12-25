/* Client-device speech synthesis. No Mara audio request, server process or API key. */
(() => {
    'use strict';
    let generation = 0;
    let activeUtterance = null; // Keep a strong reference until completion/cancellation.
    let savedEditor = {};
    let messages = {};
    try { messages = JSON.parse(document.getElementById('browser-tts-i18n')?.textContent || '{}'); } catch (_) {}
    const text = key => messages[key] || (typeof LANG !== 'undefined' && LANG[key]) || key;
    const supported = () => !!(window.speechSynthesis && typeof window.SpeechSynthesisUtterance === 'function' && typeof window.speechSynthesis.getVoices === 'function' && typeof window.speechSynthesis.speak === 'function');
    const number = (v, min, max) => Number.isFinite(Number(v)) ? Math.min(max, Math.max(min, Number(v))) : 1;
    const lang = () => text('BROWSER_TTS_DEFAULT_LANG') === 'BROWSER_TTS_DEFAULT_LANG' ? 'hu-HU' : text('BROWSER_TTS_DEFAULT_LANG');
    const voices = () => {
        if (!supported()) return [];
        try { return Array.from(window.speechSynthesis.getVoices() || []); } catch (_) { return []; }
    };
    const normalizeLang = value => String(value || '').replace(/_/g, '-').toLowerCase();
    function chooseVoice(list, config) {
        const language = normalizeLang(config.language || lang());
        return list.find(v => config.voice_uri && v.voiceURI === config.voice_uri)
            || list.find(v => config.voice_name && v.name === config.voice_name && normalizeLang(v.lang) === language)
            || list.find(v => normalizeLang(v.lang) === language)
            || list.find(v => normalizeLang(v.lang).split('-')[0] === language.split('-')[0])
            || null; // Let the browser use utterance.lang if no matching voice is listed.
    }
    function stop() {
        generation++;
        activeUtterance = null;
        if (supported()) { try { window.speechSynthesis.cancel(); } catch (_) {} }
    }
    function splitText(input, max = 220) {
        const output = [];
        for (let part of (Array.isArray(input) ? input : [input])) {
            part = String(part || '').trim();
            while (part.length > max) {
                let cut = part.lastIndexOf(' ', max);
                if (cut < 1) cut = max;
                // Never split a UTF-16 surrogate pair.
                if (/^[\uDC00-\uDFFF]$/.test(part[cut])) cut--;
                output.push(part.slice(0, cut));part = part.slice(cut).trim();
            }
            if (part) output.push(part);
        }
        return output;
    }
    function speak(input, config = {}, callbacks = {}) {
        stop();window.MaraEdgeOnline?.stop();
        const token = generation;
        if (!supported()) { callbacks.onError?.('unsupported');return false; }
        const queue = splitText(input);
        if (!queue.length) return false;
        const synth = window.speechSynthesis;
        let index = 0;
        const next = () => {
            if (token !== generation) return;
            if (index >= queue.length) { activeUtterance = null;callbacks.onEnd?.();return; }
            const utterance = new window.SpeechSynthesisUtterance(queue[index++]);
            activeUtterance = utterance;
            utterance.lang = config.language || lang();
            utterance.rate = number(config.rate ?? 1, 0.5, 2);
            utterance.pitch = number(config.pitch ?? 1, 0, 2);
            utterance.volume = number(config.volume ?? 1, 0, 1);
            const voice = chooseVoice(voices(), config);
            if (voice) utterance.voice = voice;
            utterance.onend = next;
            utterance.onerror = event => {
                if (token !== generation) return;
                stop();callbacks.onError?.(event.error || 'speech-error');
            };
            try { synth.speak(utterance); } catch (_) { if (token === generation) {stop();callbacks.onError?.('speech-error');} }
        };
        next();return true;
    }
    function optionConfig(select) {
        const option = select?.selectedOptions?.[0];
        return {voice_uri: option?.value || '',voice_name: option?.dataset.name || '',language: option?.dataset.lang || lang()};
    }
    function fill(select, config = {}) {
        if (!select) return;
        const wanted = config.voice_uri ?? select.value;
        const list = voices().sort((a,b) => Number(normalizeLang(b.lang).startsWith('hu')) - Number(normalizeLang(a.lang).startsWith('hu')) || a.name.localeCompare(b.name));
        select.replaceChildren(new Option(text('BROWSER_TTS_AUTO'), ''));
        for (const voice of list) {
            const label = `${voice.name} · ${voice.lang} · ${text(voice.localService ? 'BROWSER_TTS_LOCAL' : 'BROWSER_TTS_REMOTE')}`;
            const option = new Option(label, voice.voiceURI);
            option.dataset.name = voice.name;option.dataset.lang = voice.lang;
            select.append(option);
        }
        if (wanted && !list.some(v => v.voiceURI === wanted)) {
            const missing = new Option(`${config.voice_name || wanted} · ${text('BROWSER_TTS_MISSING')}`, wanted);
            missing.dataset.name = config.voice_name || '';
            missing.dataset.lang = config.language || lang();
            select.append(missing);
        }
        select.value = wanted || '';
        select.disabled = !supported();
    }
    function loadEditor(config = {}) {
        savedEditor = {...config};
        fill(document.getElementById('voice-browser-voice'), config);
        const language = document.getElementById('voice-browser-language');
        if (language) language.value = config.language || lang();
        for (const field of ['rate','pitch','volume']) {
            for (const suffix of ['', '-number']) {
                const input = document.getElementById('voice-browser-'+field+suffix);
                if (input) input.value = config[field] ?? 1;
            }
        }
    }
    function readEditor() {
        const config = optionConfig(document.getElementById('voice-browser-voice'));
        config.language = document.getElementById('voice-browser-language')?.value.trim() || lang();
        for (const field of ['rate','pitch','volume']) config[field] = Number(document.getElementById('voice-browser-'+field)?.value ?? 1);
        return config;
    }
    function initialize() {
        const card = document.getElementById('browser-tts-provider');
        if (!card) return;
        const preview = document.getElementById('browser-tts-preview-voice');
        const editorSelect = document.getElementById('voice-browser-voice');
        const note = document.getElementById('browser-tts-note');
        function refresh() {
            fill(preview, optionConfig(preview));
            const config = {...savedEditor, ...readEditor()};
            fill(editorSelect, config);
            const list = voices();
            const ready = supported() && list.length > 0;
            const status = document.getElementById('browser-tts-status');
            status.classList.toggle('running', ready);status.classList.toggle('stopped', !ready);
            status.querySelector('.status-text').textContent = text(!supported() ? 'BROWSER_TTS_UNSUPPORTED' : ready ? 'BROWSER_TTS_READY' : 'BROWSER_TTS_WAITING');
            note.textContent = text(!supported() ? 'BROWSER_TTS_UNSUPPORTED' : list.some(v => normalizeLang(v.lang).startsWith('hu')) ? 'BROWSER_TTS_ASSIGN' : 'BROWSER_TTS_NO_HU');
            document.getElementById('browser-tts-test').disabled = !supported();
            document.getElementById('voice-browser-test').disabled = !supported();
        }
        const showError = () => {note.textContent = text('VOICE_ERROR_PLAYBACK');window._alert?.(note.textContent);};
        document.getElementById('browser-tts-test').addEventListener('click', () => {
            speak(document.getElementById('browser-tts-preview-text').value, optionConfig(preview), {onError: showError});
        });
        document.getElementById('voice-browser-test').addEventListener('click', () => speak(text('BROWSER_TTS_SAMPLE'), readEditor(), {onError: showError}));
        document.getElementById('browser-tts-refresh').addEventListener('click', refresh);
        document.querySelectorAll('[data-browser-stop]').forEach(button => button.addEventListener('click', stop));
        editorSelect.addEventListener('change', () => {
            const config = optionConfig(editorSelect);
            if (config.voice_uri) document.getElementById('voice-browser-language').value = config.language;
            savedEditor = readEditor();
        });
        for (const field of ['rate','pitch','volume']) {
            const range = document.getElementById('voice-browser-'+field);
            const input = document.getElementById('voice-browser-'+field+'-number');
            range.addEventListener('input', () => {input.value = range.value;});
            input.addEventListener('input', () => {range.value = input.value;});
        }
        document.getElementById('browser-tts-create').addEventListener('click', () => {
            document.querySelector('[data-tab="voices"]')?.click();
            document.getElementById('voice-add').click();
            const provider = document.getElementById('voice-provider');
            provider.value = 'browser';provider.dispatchEvent(new Event('change'));
            const config = optionConfig(preview);loadEditor(config);
            document.getElementById('voice-name').value = Array.from(config.voice_name || text('BROWSER_TTS_ENGINE')).slice(0,32).join('');
            document.getElementById('voice-editor').scrollIntoView?.({block:'nearest'});
        });
        loadEditor();refresh();
        if (supported()) window.speechSynthesis.addEventListener('voiceschanged', refresh);
    }
    window.MaraBrowserSpeech = {supported, voices, chooseVoice, speak, stop, loadEditor, readEditor, splitText};
    window.addEventListener('pagehide', stop);
    document.addEventListener('DOMContentLoaded', initialize);
})();
