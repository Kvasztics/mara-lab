// User files use the configured private backend; base64 is transport-only.
(() => {
    const root = document.getElementById('user-library');
    if (!root) return;
    const form = document.getElementById('library-upload-form');
    const input = document.getElementById('library-files');
    const upload = document.getElementById('library-upload');
    const status = document.getElementById('library-status');
    const quota = document.getElementById('library-quota');
    const results = document.getElementById('library-results');
    const refresh = document.getElementById('library-refresh');
    const tagFilter = document.getElementById('library-tag-filter');
    const tagsInput = document.getElementById('library-tags');
    const tagSuggestions = document.getElementById('library-tag-suggestions');
    let availableTags = [], tagsVersion = null, listGeneration = 0;
    function suggestTags() {
        const value = tagsInput.value, caret = tagsInput.selectionStart ?? value.length;
        const start = value.lastIndexOf(',', Math.max(0,caret-1)) + 1;
        const next = value.indexOf(',',caret), end = next < 0 ? value.length : next;
        const part = value.slice(start,end).trim().normalize('NFC').toLocaleLowerCase();
        const used = new Set((value.slice(0,start)+value.slice(end)).split(',').map(t=>t.trim().normalize('NFC').toLocaleLowerCase()));
        const matches = availableTags.filter(tag=>!used.has(tag.normalize('NFC').toLocaleLowerCase()) && tag.toLocaleLowerCase().includes(part)).slice(0,12);
        tagSuggestions.replaceChildren(...matches.map(tag=>new Option(tag, value.slice(0,start)+(start?' ':'')+tag+value.slice(end))));
    }
    tagsInput.addEventListener('input',suggestTags);
    tagsInput.addEventListener('click',suggestTags);
    tagsInput.addEventListener('focus',suggestTags);
    const dialog = document.getElementById('library-preview');
    const preview = document.getElementById('library-preview-body');
    const descriptionDialog = document.getElementById('library-description-dialog');
    const descriptionForm = descriptionDialog.querySelector('form');
    const descriptionText = descriptionDialog.querySelector('textarea');
    const descriptionStatus = descriptionDialog.querySelector('[data-description-status]');
    const descriptionSave = descriptionDialog.querySelector('[data-description-save]');
    const descriptionCancel = descriptionDialog.querySelector('[data-description-cancel]');
    let descriptionId, descriptionVersion, descriptionGeneration = 0, descriptionSaving = false;
    let busy = false, maximum = 0, previewUrl, pendingAnalysis = false, nextPoll = 0;
    const errorText = code => LANG['LIB_ERR_' + String(code).replace(/^library_/, '').toUpperCase()] || LANG.LIB_ERR_CONNECTION;
    const bytes = value => (value / 1048576).toFixed(2) + ' MiB';
    const actionIcons = {"open": "<svg width=\"18\" height=\"18\" viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"1.7\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><path d=\"M14 3h7v7m0-7L10 14M10 3H4a1 1 0 0 0-1 1v16a1 1 0 0 0 1 1h16a1 1 0 0 0 1-1v-6\"/></svg>", "download": "<svg width=\"18\" height=\"18\" viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"1.7\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><path d=\"M12 3v13m-5-5 5 5 5-5M4 16v5h16v-5\"/></svg>", "delete": "<svg width=\"18\" height=\"18\" viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"1.7\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><path d=\"M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7m4-7v7\"/></svg>"};
    actionIcons.analyze = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="16" height="16" rx="2"/><circle cx="8" cy="9" r="1.5"/><path d="m3 17 5-5 4 4 3-3 4 4M20 1v6m-3-3h6"/></svg>';
    actionIcons.description = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 3H5v18h14V8zM14 3v5h5M8 12h8M8 16h6"/></svg>';
    const documentStates = {queued:LANG.LIB_DOCUMENT_QUEUED, processing:LANG.LIB_DOCUMENT_PROCESSING,
        ready:LANG.LIB_DOCUMENT_READY, failed:LANG.LIB_DOCUMENT_FAILED};
    const states = {queued: LANG.LIB_VISION_QUEUED, processing: LANG.LIB_VISION_PROCESSING,
                    ready: LANG.LIB_VISION_READY, failed: LANG.LIB_VISION_FAILED};
    function element(tag, text, className) {
        const node = document.createElement(tag);
        if (text !== undefined) node.textContent = text;
        if (className) node.className = className;
        return node;
    }
    async function request(operation, fields = {}, file) {
        const body = new FormData();
        body.set('token', root.dataset.token);
        body.set('operation', operation);
        for (const [key, value] of Object.entries(fields)) body.set(key, value);
        if (file) body.set('file', file);
        const response = await chatFetch('/library_ajax/action', {method:'POST', body});
        let data;
        try { data = await response.json(); }
        catch { throw new Error(LANG.LIB_ERR_REQUEST); }
        if (!response.ok) throw new Error(errorText(data.error));
        return data;
    }
    function controls(disabled) {
        busy = disabled;
        form.querySelectorAll('button, input, select').forEach(node => node.disabled = disabled);
        results.querySelectorAll('button').forEach(node => node.disabled = disabled || node.dataset.analysisBusy === '1');
    }
    async function list() {
        const ticket = ++listGeneration;
        const selectedTag = tagFilter.value;
        const data = await request('list', selectedTag ? {tag:selectedTag} : {});
        if (ticket !== listGeneration) return;
        availableTags = data.tags || [];
        tagFilter.replaceChildren(new Option(LANG.LIB_TAG_ALL,''), ...availableTags.map(tag=>new Option(tag,tag)));
        const canonicalTag = availableTags.find(t=>t.toLocaleLowerCase()===selectedTag.toLocaleLowerCase()) || selectedTag;
        if (selectedTag && !availableTags.includes(canonicalTag)) tagFilter.append(new Option(selectedTag,selectedTag));
        tagFilter.value = canonicalTag;
        maximum = Math.min(data.max_file_bytes, Number(root.dataset.phpLimit));
        quota.textContent = `${LANG.LIB_USAGE}: ${bytes(data.used_bytes)} / ${bytes(data.quota_bytes)} · ${LANG.LIB_MAX_FILE}: ${bytes(maximum)}`;
        pendingAnalysis = data.files.some(file => ['queued','processing'].includes(file.analysis?.status));
        const focused = document.activeElement?.closest('[data-file-action]');
        const focusId = focused?.dataset.fileId, focusAction = focused?.dataset.fileAction;
        results.replaceChildren();
        if (!data.files.length) results.append(element('li', selectedTag ? LANG.LIB_TAG_EMPTY : LANG.LIB_EMPTY));
        for (const file of data.files) {
            const row = element('li', undefined, 'library-file');
            const info = element('div', undefined, 'library-file-info');
            const stateLabels = file.processing_type === 'image' ? states : documentStates;
            const heading = element('strong', undefined, 'library-file-name');
            heading.append(element('span',file.name));
            if (file.tags?.length) heading.append(element('span',file.tags.join(', '),'library-file-tags'));
            info.append(heading, element('small', `${bytes(file.size)} · ${new Date(file.created_at).toLocaleString()} · ${stateLabels[file.analysis?.status] || LANG.LIB_STORED}`));
            const actions = element('div', undefined, 'library-file-actions');
            const choices = [['open', LANG.LIB_OPEN], ['download', LANG.LIB_DOWNLOAD]];
            if (file.analyzable) choices.push(['analyze', file.analysis?.status === 'ready' ? LANG.LIB_FILE_AGAIN : LANG.LIB_FILE_ANALYZE]);
            choices.push(['description', LANG.LIB_DESCRIPTION_TITLE], ['delete', LANG.LIB_DELETE]);
            for (const [action, label] of choices) {
                const button = element('button', undefined, 'library-icon-button');
                // Only fixed SVG constants are inserted; names and labels use text/attributes.
                button.innerHTML = actionIcons[action];
                button.title = label;
                button.setAttribute('aria-label', label);
                button.type = 'button';
                button.dataset.fileAction = action;
                button.dataset.fileId = file.id;
                if (file.analysis?.coverage?.partial) info.append(element('small', LANG.LIB_DOCUMENT_PARTIAL));
            if (file.description?.source === 'manual') button.dataset.manualVersion = file.description.version;
                if (action === 'analyze' && ['queued','processing'].includes(file.analysis?.status)) {
                    button.dataset.analysisBusy = '1'; button.disabled = true;
                }
                actions.append(button);
            }
            if (file.description?.source === 'manual') info.append(element('small', LANG.LIB_DESCRIPTION_MANUAL));
            if (file.analysis?.error) {
                const reason = LANG['LIB_' + file.analysis.error.toUpperCase()] || file.analysis.error;
                info.append(element('small', `${stateLabels.failed}: ${reason}`, 'library-analysis-error'));
            }
            row.append(actions, info); results.append(row);
        }
        if (focusId) Array.from(results.querySelectorAll('[data-file-action]')).find(node => node.dataset.fileId === focusId && node.dataset.fileAction === focusAction)?.focus({preventScroll:true});
    }
    function toBlob(data) {
        const raw = atob(data.content_base64);
        const buffer = new Uint8Array(raw.length);
        for (let i = 0; i < raw.length; i++) buffer[i] = raw.charCodeAt(i);
        return new Blob([buffer], {type:data.mime});
    }
    function clearPreview() {
        for (const video of preview.querySelectorAll('video')) {
            video.pause();
            video.removeAttribute('src');
            video.load();
        }
        for (const frame of preview.querySelectorAll('iframe')) frame.src = 'about:blank';
        if (previewUrl) URL.revokeObjectURL(previewUrl);
        previewUrl = null;
        preview.replaceChildren();
    }
    function download(blob, name) {
        const url = URL.createObjectURL(blob);
        const link = element('a'); link.href = url; link.download = name;
        document.body.append(link); link.click(); link.remove();
        setTimeout(() => URL.revokeObjectURL(url), 10000);
    }
    upload.addEventListener('click', () => { if (!busy) input.click(); });
    input.addEventListener('change', () => {
        if (!busy && input.files.length) form.requestSubmit();
    });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (busy) return;
        const files = Array.from(input.files);
        if (!files.length) { status.textContent = LANG.LIB_SELECT_FIRST; return; }
        controls(true);
        let saved = 0, duplicates = 0;
        const errors = [];
        try {
            for (const [index, file] of files.entries()) {
                status.textContent = `${LANG.LIB_UPLOADING} ${index + 1}/${files.length}: ${file.name}`;
                try {
                    if (maximum && file.size > maximum) throw new Error(LANG.LIB_ERR_SIZE);
                    const data = await request('upload', {}, file);
                    if (data.duplicate) duplicates++; else saved++;
                } catch (error) { errors.push(`${file.name}: ${error.message}`); }
            }
            await list();
            input.value = '';
            status.textContent = `${LANG.LIB_UPLOADED}: ${saved}. ${LANG.LIB_DUPLICATES}: ${duplicates}.` + (errors.length ? ' ' + errors.join(' | ') : '');
        } catch (error) { status.textContent = error.message; }
        finally { controls(false); }
    });
    refresh.addEventListener('click', async () => {
        if (busy) return;
        controls(true);
        status.textContent = LANG.LIB_LOADING;
        try { await list(); status.textContent = ''; }
        catch (error) { status.textContent = error.message; }
        finally { controls(false); }
    });
    tagFilter.addEventListener('change', () => { if (!busy) refresh.click(); });
    results.addEventListener('click', async event => {
        const button = event.target.closest('[data-file-action]');
        if (!button || busy) return;
        const action = button.dataset.fileAction;
        if (action === 'delete' && !window.confirm(LANG.LIB_DELETE_CONFIRM)) return;
        controls(true); status.textContent = LANG.LIB_LOADING;
        try {
            if (action === 'description') {
                await openDescription(button.dataset.fileId);
                status.textContent = '';
            } else if (action === 'analyze') {
                const fields = {file_id:button.dataset.fileId};
                if (button.dataset.manualVersion) {
                    if (!window.confirm(LANG.LIB_DESCRIPTION_OVERWRITE)) { status.textContent = ''; return; }
                    fields.overwrite_manual = '1';
                    fields.description_version = button.dataset.manualVersion;
                }
                await request('analyze', fields);
                await list(); status.textContent = LANG.LIB_FILE_QUEUED;
            } else if (action === 'delete') {
                await request('delete', {file_id:button.dataset.fileId});
                await list(); status.textContent = LANG.LIB_DELETED;
            } else {
                const data = await request('get', {file_id:button.dataset.fileId});
                const blob = toBlob(data);
                if (action === 'download' || data.file.preview === 'download') {
                    download(blob, data.file.name);
                    status.textContent = action === 'open' ? LANG.LIB_DOWNLOAD_ONLY : '';
                } else {
                    clearPreview();
                    document.getElementById('library-preview-title').textContent = data.file.name;
                    const toolbar = element('div', undefined, 'library-preview-toolbar');
                    const fallback = element('button', LANG.LIB_DOWNLOAD, 'btn');
                    fallback.type = 'button';
                    fallback.addEventListener('click', () => download(blob, data.file.name));
                    toolbar.append(fallback); preview.append(toolbar);
                    if (data.file.preview === 'image') {
                        const image = element('img'); image.alt = data.file.name;
                        image.onerror = () => { image.replaceWith(element('p', LANG.LIB_IMAGE_ERROR)); };
                        previewUrl = URL.createObjectURL(blob); image.src = previewUrl; preview.append(image);
                    } else if (data.file.preview === 'video') {
                        const video = element('video');
                        video.controls = true;
                        video.preload = 'metadata';
                        video.playsInline = true;
                        video.setAttribute('aria-label', data.file.name);
                        const error = element('p', LANG.LIB_VIDEO_ERROR);
                        error.hidden = true;
                        video.addEventListener('error', () => { error.hidden = false; });
                        previewUrl = URL.createObjectURL(blob); video.src = previewUrl;
                        preview.append(video, error);
                    } else if (data.file.preview === 'pdf') {
                        const frame = element('iframe');
                        frame.className = 'library-pdf-frame';
                        frame.title = data.file.name;
                        previewUrl = URL.createObjectURL(blob); frame.src = previewUrl;
                        preview.append(frame, element('p', LANG.LIB_PDF_FALLBACK));
                    } else {
                        const content = await blob.text();
                        preview.append(element('pre', content));
                    }
                    dialog.showModal(); status.textContent = '';
                }
            }
        } catch (error) { status.textContent = error.message; }
        finally { controls(false); }
    });
    async function openDescription(fileId) {
        descriptionId = fileId;
        descriptionVersion = tagsVersion = null;
        const ticket = ++descriptionGeneration;
        descriptionText.value = '';
        tagsInput.value = '';
        tagsInput.disabled = true;
        tagSuggestions.replaceChildren();
        descriptionText.disabled = descriptionSave.disabled = true;
        descriptionStatus.textContent = LANG.LIB_DESCRIPTION_LOADING;
        descriptionDialog.querySelector('[data-description-name]').textContent = '';
        descriptionDialog.showModal();
        try {
            const data = await request('description', {file_id:fileId});
            if (ticket !== descriptionGeneration || !descriptionDialog.open) return;
            descriptionDialog.querySelector('[data-description-name]').textContent = data.name;
            descriptionText.value = data.description.text;
            descriptionVersion = data.description.version;
            tagsInput.value = (data.tags || []).join(', ');
            tagsVersion = data.tags_version;
            availableTags = data.available_tags || availableTags;
            tagsInput.disabled = data.busy;
            suggestTags();
            descriptionText.disabled = descriptionSave.disabled = data.busy;
            descriptionStatus.textContent = data.busy ? LANG.LIB_ERR_DESCRIPTION_BUSY :
                data.description.source === 'manual' ? LANG.LIB_DESCRIPTION_MANUAL : '';
            if (!data.busy) descriptionText.focus();
        } catch (error) {
            if (ticket === descriptionGeneration && descriptionDialog.open) descriptionStatus.textContent = error.message;
        }
    }
    descriptionForm.addEventListener('submit', async event => {
        event.preventDefault();
        if (descriptionSaving || descriptionText.disabled || !descriptionVersion) return;
        descriptionSaving = true;
        tagsInput.disabled = true;
        descriptionText.disabled = descriptionSave.disabled = descriptionCancel.disabled = true;
        descriptionStatus.textContent = LANG.LIB_DESCRIPTION_SAVING;
        try {
            const data = await request('description-save', {file_id:descriptionId, version:descriptionVersion, description:descriptionText.value, tags:tagsInput.value, tags_version:tagsVersion});
            descriptionVersion = data.description.version;
            tagsVersion = data.tags_version;
            tagsInput.value = (data.tags || []).join(', ');
            descriptionStatus.textContent = LANG.LIB_DESCRIPTION_SAVED;
            try { await list(); } catch (error) { status.textContent = error.message; }
        } catch (error) { descriptionStatus.textContent = error.message; }
        finally {
            descriptionSaving = false;
            tagsInput.disabled = false;
            descriptionText.disabled = descriptionSave.disabled = descriptionCancel.disabled = false;
        }
    });
    descriptionCancel.addEventListener('click', () => { if (!descriptionSaving) descriptionDialog.close(); });
    descriptionDialog.addEventListener('cancel', event => { if (descriptionSaving) event.preventDefault(); });
    descriptionDialog.addEventListener('close', () => {
        descriptionGeneration++;
        const fileId = descriptionId;
        descriptionId = descriptionVersion = tagsVersion = null;
        tagSuggestions.replaceChildren();
        Array.from(results.querySelectorAll('[data-file-action="description"]')).find(button => button.dataset.fileId === fileId)?.focus();
    });
    dialog.addEventListener('close', clearPreview);
    async function pollAnalysis() {
        if (!pendingAnalysis || busy || descriptionDialog.open || document.hidden || Date.now() < nextPoll) return;
        controls(true);
        try { await list(); }
        catch (error) { status.textContent = error.message; nextPoll = Date.now() + 60000; }
        finally { controls(false); }
    }
    setInterval(pollAnalysis, 5000);
    document.addEventListener('visibilitychange', pollAnalysis);
    refresh.click();
})();
