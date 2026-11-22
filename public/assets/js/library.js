// User files are owned and stored by Memgine; base64 is transport-only.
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
    const dialog = document.getElementById('library-preview');
    const preview = document.getElementById('library-preview-body');
    let busy = false, maximum = 0, previewUrl;
    const errorText = code => LANG['LIB_ERR_' + String(code).replace(/^library_/, '').toUpperCase()] || LANG.LIB_ERR_CONNECTION;
    const bytes = value => (value / 1048576).toFixed(2) + ' MiB';
    const actionIcons = {"open": "<svg width=\"18\" height=\"18\" viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"1.7\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><path d=\"M14 3h7v7m0-7L10 14M10 3H4a1 1 0 0 0-1 1v16a1 1 0 0 0 1 1h16a1 1 0 0 0 1-1v-6\"/></svg>", "download": "<svg width=\"18\" height=\"18\" viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"1.7\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><path d=\"M12 3v13m-5-5 5 5 5-5M4 16v5h16v-5\"/></svg>", "delete": "<svg width=\"18\" height=\"18\" viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"1.7\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><path d=\"M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7m4-7v7\"/></svg>"};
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
        form.querySelectorAll('button, input').forEach(node => node.disabled = disabled);
        results.querySelectorAll('button').forEach(node => node.disabled = disabled);
    }
    async function list() {
        const data = await request('list');
        maximum = Math.min(data.max_file_bytes, Number(root.dataset.phpLimit));
        quota.textContent = `${LANG.LIB_USAGE}: ${bytes(data.used_bytes)} / ${bytes(data.quota_bytes)} · ${LANG.LIB_MAX_FILE}: ${bytes(maximum)}`;
        results.replaceChildren();
        if (!data.files.length) results.append(element('li', LANG.LIB_EMPTY));
        for (const file of data.files) {
            const row = element('li', undefined, 'library-file');
            const info = element('div', undefined, 'library-file-info');
            info.append(element('strong', file.name), element('small', `${bytes(file.size)} · ${new Date(file.created_at).toLocaleString()} · ${LANG.LIB_STORED}`));
            const actions = element('div', undefined, 'library-file-actions');
            for (const [action, label] of [['open', LANG.LIB_OPEN], ['download', LANG.LIB_DOWNLOAD], ['delete', LANG.LIB_DELETE]]) {
                const button = element('button', undefined, 'library-icon-button');
                // Only fixed SVG constants are inserted; names and labels use text/attributes.
                button.innerHTML = actionIcons[action];
                button.title = label;
                button.setAttribute('aria-label', label);
                button.type = 'button';
                button.dataset.fileAction = action;
                button.dataset.fileId = file.id;
                actions.append(button);
            }
            row.append(actions, info); results.append(row);
        }
    }
    function toBlob(data) {
        const raw = atob(data.content_base64);
        const buffer = new Uint8Array(raw.length);
        for (let i = 0; i < raw.length; i++) buffer[i] = raw.charCodeAt(i);
        return new Blob([buffer], {type:data.mime});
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
    results.addEventListener('click', async event => {
        const button = event.target.closest('[data-file-action]');
        if (!button || busy) return;
        const action = button.dataset.fileAction;
        if (action === 'delete' && !window.confirm(LANG.LIB_DELETE_CONFIRM)) return;
        controls(true); status.textContent = LANG.LIB_LOADING;
        try {
            if (action === 'delete') {
                await request('delete', {file_id:button.dataset.fileId});
                await list(); status.textContent = LANG.LIB_DELETED;
            } else {
                const data = await request('get', {file_id:button.dataset.fileId});
                const blob = toBlob(data);
                if (action === 'download' || data.file.preview === 'download') {
                    download(blob, data.file.name);
                    status.textContent = action === 'open' ? LANG.LIB_DOWNLOAD_ONLY : '';
                } else {
                    if (previewUrl) URL.revokeObjectURL(previewUrl);
                    previewUrl = null;
                    document.getElementById('library-preview-title').textContent = data.file.name;
                    preview.replaceChildren();
                    if (data.file.preview === 'image') {
                        const image = element('img'); image.alt = data.file.name;
                        image.onerror = () => { preview.replaceChildren(element('p', LANG.LIB_IMAGE_ERROR)); };
                        previewUrl = URL.createObjectURL(blob); image.src = previewUrl; preview.append(image);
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
    dialog.addEventListener('close', () => {
        if (previewUrl) URL.revokeObjectURL(previewUrl);
        previewUrl = null; preview.replaceChildren();
    });
    refresh.click();
})();
