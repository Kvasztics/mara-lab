'use strict';

document.addEventListener('DOMContentLoaded', () => {
  const byId = id => document.getElementById(id);
  const texts = JSON.parse(byId('image-translations').textContent);
  const api = document.body.dataset.api;
  const form = byId('image-form');
  const backendSelect = byId('image-backend');
  const startButton = byId('startBtn');
  const status = byId('image-status');
  const profiles = new Map();
  const fields = [
    'negative_prompt', 'steps', 'cfg_scale', 'sampler_name',
    'scheduler', 'modelSelect', 'width', 'height', 'seed', 'image_count', 'denoising_strength', 'upscaler_select', 'upscale_factor'
  ];
  let currentBackend = backendSelect.value;
  let optionsReady = false;
  let generating = false;
  let optionsVersion = 0;
  let activeJob = null;
  let stopping = false;
  let selectedImage = '';
  let preparing = false;
  let imageLoadVersion = 0;

  function updateSizes() {
    const [width, height] = byId('image_size').value.split('x');
    byId('width').value = width;
    byId('height').value = height;
  }

  function updateEditing() {
    const forge = backendSelect.value === 'forge';
    byId('img2img-mode').disabled = !optionsReady || generating || preparing;
    updateSizes();
    byId('denoising-group').hidden = !forge || !byId('img2img-mode').checked;
    byId('denoising_strength').disabled =
      !forge || !byId('img2img-mode').checked || generating || preparing;
    const upscaleDisabled = !forge || !optionsReady || generating || preparing;
    byId('upscaler_select').disabled = upscaleDisabled;
    byId('upscale_factor').disabled = upscaleDisabled;
    byId('upscaleBtn').disabled = upscaleDisabled || !selectedImage ||
      !byId('upscaler_select').value;
  }

  byId('img2img-mode').addEventListener('change', () => {
    if (backendSelect.value === 'qwen2' && byId('img2img-mode').checked) {
      byId('steps').value = '40';
      updateRanges();
    }
    updateEditing();
  });

  async function imageDataURL(url) {
    const parsed = new URL(url, location.href);
    if (parsed.origin !== location.origin ||
        !['http:', 'https:', 'blob:'].includes(parsed.protocol)) {
      throw new Error(texts.IMG_ERROR_IMAGE_INVALID);
    }
    const response = await fetch(url, {
      credentials: 'same-origin',
      cache: 'no-store'
    });
    if (!response.ok) throw new Error(texts.IMG_ERROR_IMAGE_INVALID);
    const blob = await response.blob();
    if (blob.size > 10 * 1024 * 1024) {
      throw new Error(texts.IMG_ERROR_IMAGE_LIMIT);
    }
    if (!['image/png', 'image/jpeg', 'image/webp'].includes(blob.type)) {
      throw new Error(texts.IMG_ERROR_IMAGE_INVALID);
    }
    return new Promise((resolve, reject) => {
      const reader = new FileReader();
      reader.onload = () => resolve(reader.result);
      reader.onerror = () => reject(new Error(texts.IMG_ERROR_IMAGE_INVALID));
      reader.readAsDataURL(blob);
    });
  }

  async function prepareQwenReference(dataURL, width, height) {
    const image = new Image();
    await new Promise((resolve, reject) => {
      image.onload = resolve;
      image.onerror = () => reject(new Error(texts.IMG_ERROR_IMAGE_INVALID));
      image.src = dataURL;
    });
    if (!image.naturalWidth || !image.naturalHeight ||
        image.naturalWidth > 8192 || image.naturalHeight > 8192 ||
        image.naturalWidth * image.naturalHeight > 32000000) {
      throw new Error(texts.IMG_ERROR_IMAGE_LIMIT);
    }

    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    const context = canvas.getContext('2d');
    if (!context) throw new Error(texts.IMG_ERROR_IMAGE_INVALID);
    context.imageSmoothingEnabled = true;
    context.imageSmoothingQuality = 'high';
    const scale = Math.max(width / image.naturalWidth, height / image.naturalHeight);
    const cropWidth = width / scale;
    const cropHeight = height / scale;
    context.drawImage(
      image,
      (image.naturalWidth - cropWidth) / 2,
      (image.naturalHeight - cropHeight) / 2,
      cropWidth, cropHeight,
      0, 0, width, height
    );
    return canvas.toDataURL('image/png');
  }

  function clearImage() {
    imageLoadVersion++;
    if (selectedImage.startsWith('blob:')) URL.revokeObjectURL(selectedImage);
    selectedImage = '';
    byId('result-image').removeAttribute('src');
    byId('result-image').hidden = true;
    byId('placeholder').hidden = false;
    byId('image-download').removeAttribute('href');
    byId('image-download').hidden = true;
    updateEditing();
  }

  function chooseImage() {
    if (!generating && !preparing) byId('image-upload').click();
  }

  byId('imgContainer').addEventListener('click', chooseImage);
  byId('imgContainer').addEventListener('keydown', event => {
    if (event.key === 'Enter' || event.key === ' ') {
      event.preventDefault();
      chooseImage();
    }
  });

  byId('image-upload').addEventListener('change', event => {
    const file = event.target.files[0];
    event.target.value = '';
    if (!file || generating || preparing) return;

    if (!['image/png', 'image/jpeg', 'image/webp'].includes(file.type)) {
      message(status, texts.IMG_ERROR_IMAGE_INVALID, true);
      return;
    }
    if (file.size > 10 * 1024 * 1024) {
      message(status, texts.IMG_ERROR_IMAGE_LIMIT, true);
      return;
    }

    const version = ++imageLoadVersion;
    const url = URL.createObjectURL(file);
    const probe = new Image();
    probe.onload = () => {
      if (version !== imageLoadVersion || generating || preparing) {
        URL.revokeObjectURL(url);
        return;
      }
      if (probe.naturalWidth > 8192 || probe.naturalHeight > 8192 ||
          probe.naturalWidth * probe.naturalHeight > 32000000) {
        URL.revokeObjectURL(url);
        message(status, texts.IMG_ERROR_IMAGE_LIMIT, true);
        return;
      }
      showImage(url);
      message(status, '');
    };
    probe.onerror = () => {
      URL.revokeObjectURL(url);
      if (version === imageLoadVersion) {
        message(status, texts.IMG_ERROR_IMAGE_INVALID, true);
      }
    };
    probe.src = url;
  });

  byId('image_size').addEventListener('change', () => {
    const [width, height] = byId('image_size').value.split('x');
    byId('width').value = width;
    byId('height').value = height;
  });

  function updateRanges() {
    ['steps', 'cfg_scale', 'denoising_strength'].forEach(id => {
      byId(id + '-value').value = byId(id).value;
    });
  }

  ['steps', 'cfg_scale', 'denoising_strength'].forEach(id => {
    byId(id).addEventListener('input', updateRanges);
  });

  function message(element, text, error = false) {
    element.textContent = text;
    element.classList.toggle('error', error);
  }

  async function request(path, options = {}) {
    const response = await fetch(api + path, {
      credentials: 'same-origin',
      ...options,
      headers: {
        ...options.headers,
        'X-Requested-With': 'XMLHttpRequest'
      }
    });
    if (response.status === 401) {
      window.location.assign('/auth/login');
      return new Promise(() => {});
    }
    let data;
    try {
      data = await response.json();
    } catch {
      throw new Error(texts.IMG_ERROR_REQUEST);
    }
    if (!response.ok || !data.success) {
      throw new Error(data.error || texts.IMG_ERROR_REQUEST);
    }
    return data;
  }

  function rememberProfile() {
    profiles.set(currentBackend, Object.fromEntries(
      fields.map(id => [id, byId(id).value])
    ));
  }

  function fillSelect(id, values, preferred = '') {
    const select = byId(id);
    select.replaceChildren(...values.map(value => new Option(value, value)));
    const match = values.find(value => value === preferred)
      || values.find(value => value.toLowerCase() === preferred.toLowerCase());
    if (match) select.value = match;
  }

  async function loadBackend() {
    const version = ++optionsVersion;
    const backend = backendSelect.value;
    currentBackend = backend;
    optionsReady = false;
    startButton.disabled = true;

    const forge = backend === 'forge';
    byId('image_count').disabled = true;
    document.querySelectorAll('[data-forge-only]').forEach(element => {
      element.hidden = !forge;
      element.querySelectorAll('input, select').forEach(input => {
        input.disabled = !forge;
      });
    });

    const saved = profiles.get(backend);
    const defaults = {
      negative_prompt: forge
        ? 'blurry, low quality, distorted, extra limbs, bad anatomy, deformed'
        : '',
      steps: '20',
      cfg_scale: forge ? '7' : '1',
      sampler_name: forge ? 'DPM++ 2M' : 'Euler',
      scheduler: 'karras',
      modelSelect: '',
      width: '1024',
      height: '1024',
      seed: '-1',
      image_count: '1',
      denoising_strength: '0.55',
      upscaler_select: 'Lanczos',
      upscale_factor: '2'
    };
    const values = saved || defaults;
    fields.forEach(id => {
      if (byId(id).tagName !== 'SELECT') byId(id).value = values[id];
    });
    byId('image_size').value = values.width + 'x' + values.height;
    byId('image_count').querySelector('[value="6"]').disabled = !forge;
    byId('image_count').querySelector('[value="6"]').hidden = !forge;
    byId('image_count').value = !forge && values.image_count === '6' ? '1' : (values.image_count || '1');
    byId('qwen-batch-note').hidden = forge;
    byId('upscale_factor').value = values.upscale_factor || '2';
    updateRanges();

    message(status, '');
    try {
      const data = await request('/options?backend=' + encodeURIComponent(backend));
      if (version !== optionsVersion) return;
      fillSelect('sampler_name', data.samplers, values.sampler_name);
      fillSelect('scheduler', data.schedulers, values.scheduler);
      fillSelect('modelSelect', data.models, values.modelSelect);
      fillSelect('upscaler_select', data.upscalers || [], values.upscaler_select || 'Lanczos');
      optionsReady = true;
    } catch (error) {
      if (version !== optionsVersion) return;
      message(status, error.message || texts.IMG_ERROR_CAPABILITIES, true);
    } finally {
      if (version === optionsVersion) {
        startButton.disabled = !optionsReady || generating;
        byId('image_count').disabled = !optionsReady || generating;
        updateEditing();
      }
    }
  }

  function showImage(url) {
    imageLoadVersion++;
    if (selectedImage.startsWith('blob:') && selectedImage !== url) {
      URL.revokeObjectURL(selectedImage);
    }
    selectedImage = url;
    const image = byId('result-image');
    image.src = url;
    image.hidden = false;
    byId('placeholder').hidden = true;
    const link = byId('image-download');
    link.href = url;
    link.hidden = false;
    updateEditing();
  }

  function imageButton(url, name, className = '') {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = className;
    button.dataset.imageUrl = url;
    const image = document.createElement('img');
    image.src = url;
    image.alt = name;
    image.loading = 'lazy';
    button.append(image);
    button.addEventListener('click', () => {
      if (generating || preparing) return;
      showImage(url);
    });
    return button;
  }

  let imageInfoSequence = 0;
  let currentImageMetadata = null;

  async function showImageInfo(name) {
    const sequence = ++imageInfoSequence;
    currentImageMetadata = null;
    const target = byId('image-info-status');
    byId('image-info-details').hidden = true;
    byId('image-info-use').disabled = true;
    message(target, texts.IMG_INFO_LOADING);
    modalOpen('modal_imageinfo');

    try {
      const data = await request('/imageinfo?name=' + encodeURIComponent(name));
      if (sequence !== imageInfoSequence) return;
      const metadata = data.metadata;
      if (!metadata || typeof metadata.parameters !== 'string'
          || !metadata.parameters.trim()) {
        message(target, texts.IMG_INFO_EMPTY);
        return;
      }

      currentImageMetadata = metadata;
      byId('image-info-positive').textContent = metadata.positive_prompt || '';
      byId('image-info-negative').textContent = metadata.negative_prompt || '';
      byId('image-info-settings').textContent =
        metadata.settings || metadata.parameters;
      byId('image-info-details').hidden = false;
      byId('image-info-use').disabled =
        generating || preparing || !metadata.positive_prompt;
      message(target, '');
    } catch (error) {
      if (sequence !== imageInfoSequence) return;
      message(target, texts.IMG_ERROR_INFO, true);
    }
  }

  byId('image-info-use').addEventListener('click', () => {
    if (generating || preparing || !currentImageMetadata
        || !currentImageMetadata.positive_prompt) return;
    byId('prompt').value = currentImageMetadata.positive_prompt;
    byId('negative_prompt').value = currentImageMetadata.negative_prompt || '';
    rememberProfile();
    modalClose('modal_imageinfo');
    document.querySelector('[data-tab="generate"]').click();
    byId('prompt').focus();
  });

  const selectedGallery = new Map();
  let bulkBusy = false;
  const galleryItems = new Map();
  function updateSelection() {
    const count = selectedGallery.size;
    ['gallery-delete-selected','gallery-download-selected'].forEach(id => {
      byId(id).hidden = count === 0;
      byId(id).disabled = bulkBusy;
    });
    byId('gallery-selection-count').textContent = count
      ? texts.IMG_SELECTED_COUNT.replace('{count}', count) : '';
    byId('gallery-refresh').disabled = bulkBusy;
    const allSelected = galleryItems.size > 0 && [...galleryItems.keys()].every(name => selectedGallery.has(name));
    const allButton = byId('gallery-select-all');
    allButton.disabled = bulkBusy || galleryItems.size === 0;
    allButton.textContent = allSelected ? texts.IMG_DESELECT_ALL : texts.IMG_SELECT_ALL;
    allButton.setAttribute('aria-pressed', String(allSelected));
    document.querySelectorAll('.gallery-select').forEach(button => {
      const checked = selectedGallery.has(button.dataset.name);
      button.setAttribute('aria-pressed', String(checked));
      button.textContent = checked ? '☑' : '☐';
      button.closest('.gallery-card').classList.toggle('is-selected', checked);
      button.disabled = bulkBusy;
    });
    document.querySelectorAll('.image-delete').forEach(button => {button.disabled = bulkBusy;});
  }
  function forgetImage(name, url) {
    selectedGallery.delete(name);
    galleryItems.delete(name);
    document.querySelectorAll('[data-image-url]').forEach(element => {
      if (element.dataset.imageUrl === url) element.remove();
    });
    if (byId('result-image').getAttribute('src') === url) clearImage();
    updateSelection();
  }
  byId('gallery-select-all').addEventListener('click', () => {
    if (bulkBusy || !galleryItems.size) return;
    const allSelected = [...galleryItems.keys()].every(name => selectedGallery.has(name));
    if (allSelected) selectedGallery.clear();
    else for (const [name,url] of galleryItems) selectedGallery.set(name,url);
    updateSelection();
  });
  const csrf = () => document.querySelector('meta[name="csrf-token"]').content;
  byId('gallery-delete-selected').addEventListener('click', () => {
    if (bulkBusy || !selectedGallery.size) return;
    const items = [...selectedGallery];
    _confirm(texts.IMG_BULK_CONFIRM.replace('{count}', items.length), async () => {
      modalClose('modal_pconfirm');
      bulkBusy = true; updateSelection();
      let deleted = 0, failed = 0;
      try {
        for (const [name,url] of items) {
          try {
            await request('/deleteimage', {method:'POST', headers:{'Content-Type':'application/json'},
              body:JSON.stringify({csrf_token:csrf(),name})});
            forgetImage(name,url); deleted++;
          } catch {failed++;}
        }
        message(byId('gallery-status'),texts.IMG_BULK_DONE.replace('{done}',deleted).replace('{failed}',failed),failed>0);
      } finally {bulkBusy = false; updateSelection();}
    });
  });
  byId('gallery-download-selected').addEventListener('click', async () => {
    if (bulkBusy || !selectedGallery.size) return;
    bulkBusy = true; updateSelection();
    try {
      const response = await fetch(api+'/downloadselected', {method:'POST',credentials:'same-origin',
        headers:{'Content-Type':'application/json','X-Requested-With':'XMLHttpRequest'},
        body:JSON.stringify({csrf_token:csrf(),names:[...selectedGallery.keys()]})});
      if (!response.ok || !(response.headers.get('Content-Type') || '').includes('application/zip')) {
        throw new Error(texts.IMG_BULK_DOWNLOAD_ERROR);
      }
      const blob = await response.blob();
      const url = URL.createObjectURL(blob);
      const link = document.createElement('a'); link.href=url;link.download='mara-images.zip';
      document.body.append(link);link.click();link.remove();setTimeout(()=>URL.revokeObjectURL(url),60000);
    } catch (error) {message(byId('gallery-status'),error.message,true);}
    finally {bulkBusy = false; updateSelection();}
  });
  async function refreshImageLog() {
    const button = byId('image-log-refresh');button.disabled=true;
    try {
      const data=await request('/logs');
      byId('image-log-content').textContent=data.events.map(event => JSON.stringify(event)).join('\n');
      message(byId('image-log-status'),data.events.length ? '' : texts.IMG_LOG_EMPTY);
    } catch(error) {message(byId('image-log-status'),texts.IMG_LOG_ERROR,true);}
    finally {button.disabled=false;}
  }
  byId('image-log-refresh').addEventListener('click',refreshImageLog);

  function galleryCard(item) {
    const card = document.createElement('div');
    card.className = 'gallery-card';
    card.dataset.imageUrl = item.image;
    card.append(imageButton(item.image, item.name, 'gallery-image'));
    const select = document.createElement('button');
    select.type='button';select.className='gallery-select';select.dataset.name=item.name;
    select.title=texts.IMG_SELECT;select.setAttribute('aria-label',texts.IMG_SELECT+' '+item.name);
    select.addEventListener('click', () => {
      if (bulkBusy) return;
      if (selectedGallery.has(item.name)) selectedGallery.delete(item.name);
      else selectedGallery.set(item.name,item.image);
      updateSelection();
    });
    card.append(select);


    const info = document.createElement('button');
    info.type = 'button';
    info.className = 'image-info';
    info.textContent = 'ⓘ';
    info.title = texts.IMG_INFO;
    info.setAttribute('aria-label', texts.IMG_INFO);
    info.addEventListener('click', event => {
      event.stopPropagation();
      showImageInfo(item.name);
    });
    card.append(info);


    const remove = document.createElement('button');
    remove.type = 'button';
    remove.className = 'image-delete';
    remove.textContent = '×';
    remove.title = texts.IMG_DELETE;
    remove.setAttribute('aria-label', texts.IMG_DELETE);

    remove.addEventListener('click', event => {
      event.stopPropagation();
      if (remove.disabled) return;
      _confirm(texts.IMG_DELETE_CONFIRM, async () => {
        modalClose('modal_pconfirm');
        remove.disabled = true;
      const galleryStatus = byId('gallery-status');
      message(galleryStatus, '');

      try {
        await request('/deleteimage', {
          method: 'POST',
          headers: {'Content-Type': 'application/json'},
          body: JSON.stringify({
            csrf_token: document.querySelector('meta[name="csrf-token"]').content,
            name: item.name
          })
        });

        forgetImage(item.name,item.image);

        message(galleryStatus, byId('gallery').children.length
          ? texts.IMG_DELETED : texts.IMG_GALLERY_EMPTY
        );
      } catch (error) {
        message(galleryStatus, error.message || texts.IMG_ERROR_DELETE, true);
      } finally {
        remove.disabled = false;
      }
      });
    });

    card.append(remove);
    return card;
  }

  async function refreshGallery() {
    if (bulkBusy) return;
    const galleryStatus = byId('gallery-status');
    const button = byId('gallery-refresh');
    button.disabled = true;
    message(galleryStatus, '');
    try {
      const data = await request('/gallery');
      galleryItems.clear();
      for (const item of data.images) galleryItems.set(item.name,item.image);
      const names = new Set(data.images.map(item=>item.name));
      for (const name of selectedGallery.keys()) if (!names.has(name)) selectedGallery.delete(name);
      byId('gallery').replaceChildren(...data.images.map(galleryCard));
      updateSelection();
      if (!data.images.length) {
        message(galleryStatus, texts.IMG_GALLERY_EMPTY);
      }
    } catch (error) {
      message(galleryStatus, error.message, true);
    } finally {
      button.disabled = false;
    }
  }

  backendSelect.addEventListener('change', () => {
    rememberProfile();
    loadBackend();
  });

  startButton.addEventListener('click', async event => {
    if (!generating) return;
    event.preventDefault();
    if (stopping || !activeJob || backendSelect.value !== 'forge') return;

    const job = activeJob;
    stopping = true;
    startButton.disabled = true;
    message(status, texts.IMG_STOPPING);

    try {
      const data = await request('/interrupt', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({
          csrf_token: document.querySelector('meta[name="csrf-token"]').content,
          job_id: job
        })
      });
      if (activeJob !== job) return;
      if (data.cancel_requested) {
        message(status, texts.IMG_STOPPING);
      } else {
        stopping = false;
        startButton.disabled = false;
      }
    } catch (error) {
      if (activeJob !== job) return;
      stopping = false;
      startButton.disabled = false;
      message(status, error.message || texts.IMG_ERROR_INTERRUPT, true);
    }
  });

  form.addEventListener('submit', event => {
    event.preventDefault();
    runImageAction('generate');
  });

  byId('upscaleBtn').addEventListener('click', () => runImageAction('upscale'));
  byId('upscaler_select').addEventListener('change', updateEditing);

  async function runImageAction(action) {
    const upscaling = action === 'upscale';
    if (generating || preparing || !optionsReady ||
        (!upscaling && !form.reportValidity())) return;
    if (upscaling && backendSelect.value !== 'forge') return;

    const prompt = byId('prompt').value.trim();
    if (!prompt && !upscaling) {
      message(status, texts.IMG_ERROR_PROMPT, true);
      return;
    }

    const jobId = Array.from(
      crypto.getRandomValues(new Uint8Array(16)),
      value => value.toString(16).padStart(2, '0')
    ).join('');

    const payload = {
      job_id: jobId,
      csrf_token: document.querySelector('meta[name="csrf-token"]').content,
      backend: backendSelect.value,
      prompt,
      negative_prompt: byId('negative_prompt').value,
      steps: Number(byId('steps').value),
      cfg_scale: Number(byId('cfg_scale').value),
      width: Number(byId('width').value),
      height: Number(byId('height').value),
      seed: Number(byId('seed').value),
      image_count: Number(byId('image_count').value),
      sampler: byId('sampler_name').value
    };

    if (payload.width % 32 || payload.height % 32) {
      message(status, texts.IMG_ERROR_PARAMS, true);
      return;
    }

    if (payload.backend === 'forge') {
      payload.model = byId('modelSelect').value;
      payload.scheduler = byId('scheduler').value;
    }

    payload.mode = upscaling ? 'upscale'
      : byId('img2img-mode').checked ? 'img2img' : 'txt2img';

    if (upscaling) {
      payload.upscaler = byId('upscaler_select').value;
      payload.upscale_factor = Number(byId('upscale_factor').value);
    }

    if (payload.mode === 'img2img' || upscaling) {
      if (!selectedImage) {
        message(status, texts.IMG_ERROR_IMAGE_MISSING, true);
        return;
      }
      payload.denoising_strength = Number(byId('denoising_strength').value);
      preparing = true;
      startButton.disabled = true;
      backendSelect.disabled = true;
      byId('image_count').disabled = true;
      updateEditing();
      try {
        payload.init_image = await imageDataURL(selectedImage);
        if (payload.backend === 'qwen2' && payload.mode === 'img2img') {
          payload.init_image = await prepareQwenReference(
            payload.init_image, payload.width, payload.height
          );
        }
      } catch (error) {
        message(status, error.message || texts.IMG_ERROR_IMAGE_INVALID, true);
        return;
      } finally {
        preparing = false;
        backendSelect.disabled = false;
        startButton.disabled = !optionsReady;
        byId('image_count').disabled = !optionsReady;
        updateEditing();
      }
    }

    rememberProfile();
    generating = true;
    updateEditing();
    activeJob = jobId;
    stopping = false;
    const forgeJob = payload.backend === 'forge' && !upscaling;
    startButton.disabled = !forgeJob;
    startButton.textContent = forgeJob ? texts.IMG_GEN_STOP : texts.IMG_GEN_START;
    startButton.classList.toggle('is-stopping', forgeJob);
    byId('image-progress-box').hidden = upscaling;
    byId('image-progress').value = 0;
    byId('image-progress-value').textContent = '0%';
    backendSelect.disabled = true;
    byId('image_count').disabled = true;
    byId('imgContainer').setAttribute('aria-busy', 'true');
    const started = performance.now();
    let progressError = '';
    let batchIndex = 0;
    const batchCount = payload.backend === 'qwen2' && !upscaling ? payload.image_count : 1;
    let batchCompleted = 0;
    const updateTime = () => {
      if (stopping) {
        message(status, texts.IMG_STOPPING);
      } else if (progressError) {
        message(status, progressError, true);
      } else {
        message(status,
          `${upscaling ? texts.IMG_UPSCALING : texts.IMG_BUSY} ${Math.floor((performance.now() - started) / 1000)} ${texts.IMG_SECONDS}` + (batchCount > 1 ? ' · ' + texts.IMG_BATCH_PROGRESS.replace('{current}',batchIndex+1).replace('{total}',batchCount) : '')
        );
      }
    };
    updateTime();
    const timer = setInterval(updateTime, 1000);
    let progressTimer = null;
    let lastProgress = 0;

    async function pollProgress() {
      if (activeJob !== jobId) return;
      try {
        const data = await request('/progress?job_id=' + encodeURIComponent(jobId));
        if (activeJob !== jobId) return;
        progressError = '';
        if (data.active && typeof data.progress === 'number') {
          lastProgress = Math.max(lastProgress,
            Math.min(99, Math.floor((batchIndex + data.progress) / batchCount * 100))
          );
          byId('image-progress').value = lastProgress;
          byId('image-progress-value').textContent = lastProgress + '%';
        }
      } catch (error) {
        if (activeJob !== jobId) return;
        progressError = error.message || texts.IMG_ERROR_REQUEST;
      }
      if (activeJob === jobId) {
        progressTimer = setTimeout(pollProgress, 1200);
      }
    }

    if (!upscaling) progressTimer = setTimeout(pollProgress, 1200);

    try {
      let data;
      const allImages = [];
      for (batchIndex=0; batchIndex<batchCount; batchIndex++) {
        const part = {...payload};
        if (payload.backend === 'qwen2' && !upscaling) {
          part.image_count=1;
          // Increment an explicit seed; -1 remains independently random for each image.
          if (part.seed >= 0) part.seed=(part.seed+batchIndex)%2147483648;
        }
        data = await request(upscaling ? '/upscale' : '/generate', {
          method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify(part)
        });
        const ready=(Array.isArray(data.images) ? data.images : [data.image]).filter(Boolean);
        allImages.push(...ready);batchCompleted+=ready.length;
        if (batchCount>1) {
          if (ready.length) showImage(ready[0]);
          byId('batchGallery').prepend(...ready.map(url=>imageButton(url,prompt)));
        }
        if (data.cancelled) break;
      }
      data.images=allImages;
      data.elapsed=((performance.now()-started)/1000).toFixed(2);
      if (batchCount>1) data.seed=payload.seed >= 0 ? payload.seed : null;
      clearInterval(timer);
      const images = (Array.isArray(data.images)
        ? data.images : [data.image]
      ).filter(url => typeof url === 'string' && url !== '');
      if (images.length) {
        showImage(images[0]);
        if (!upscaling) byId('generated_seed').value = data.seed ?? '';
      }
      if (batchCount===1) {
      byId('batchGallery').prepend(
        ...images.map(url => imageButton(url, upscaling ? texts.IMG_UPSCALE_READY : prompt))
      );
      }
      while (byId('batchGallery').children.length > 20) {
        byId('batchGallery').lastElementChild.remove();
      }
      if (data.cancelled) {
        message(status, texts.IMG_CANCELLED);
      } else {
        byId('image-progress').value = 100;
        byId('image-progress-value').textContent = '100%';
        message(status, `${upscaling ? texts.IMG_UPSCALE_READY : texts.IMG_READY} ${data.elapsed} ${texts.IMG_SECONDS}`);
      }
    } catch (error) {
      clearInterval(timer);
      message(status, error.message + (batchCount>1 && batchCompleted ? ' ' + texts.IMG_BATCH_PARTIAL.replace('{count}',batchCompleted) : ''), true);
    } finally {
      clearInterval(timer);
      activeJob = null;
      clearTimeout(progressTimer);
      stopping = false;
      generating = false;
      updateEditing();
      startButton.textContent = texts.IMG_GEN_START;
      startButton.classList.remove('is-stopping');
      backendSelect.disabled = false;
      startButton.disabled = !optionsReady;
      byId('image_count').disabled = !optionsReady;
      byId('imgContainer').setAttribute('aria-busy', 'false');
    }
  }

  document.querySelectorAll('.settings-tab').forEach(tab => {
    tab.addEventListener('click', () => {
      document.querySelectorAll('.settings-tab').forEach(item => {
        item.classList.toggle('active', item === tab);
      });
      document.querySelectorAll('.settings-tab-panel').forEach(panel => {
        panel.hidden = panel.id !== 'tab-' + tab.dataset.tab;
      });
      if (tab.dataset.tab === 'gallery') refreshGallery();
      if (tab.dataset.tab === 'settings') refreshImageLog();
    });
  });

  document.querySelectorAll('[data-server-action]').forEach(button => {
    button.addEventListener('click', async () => {
      const backend = button.dataset.serverBackend;
      const action = button.dataset.serverAction;
      const target = byId('server-status-' + backend);
      const buttons = [...document.querySelectorAll('[data-server-action]')];
      buttons.forEach(item => { item.disabled = true; });
      message(target, texts.IMG_SERVER_WORKING);

      try {
        const data = await request('/server', {
          method: 'POST',
          headers: {'Content-Type': 'application/json'},
          body: JSON.stringify({
            csrf_token: document.querySelector('meta[name="csrf-token"]').content,
            backend,
            action
          })
        });

        if (action === 'start') {
          message(target, texts.IMG_SERVER_STARTING);
          const deadline = performance.now() + 90000;
          let ready = false;

          while (performance.now() < deadline) {
            await new Promise(resolve => setTimeout(resolve, 2000));
            const check = await request('/server', {
              method: 'POST',
              headers: {'Content-Type': 'application/json'},
              body: JSON.stringify({
                csrf_token: document.querySelector('meta[name="csrf-token"]').content,
                backend,
                action: 'test'
              })
            });

            if (check.reachable) {
              ready = true;
              message(target, check.message);
              break;
            }
          }

          if (!ready) {
            message(target, texts.IMG_SERVER_START_TIMEOUT, true);
          } else if (backend === backendSelect.value && !generating) {
            rememberProfile();
            await loadBackend();
          }
          return;
        }

        message(target, data.message, data.reachable === false);

        if (backend === backendSelect.value && !generating) {
          if (action === 'test' && data.reachable) {
            rememberProfile();
            await loadBackend();
          } else if (action === 'stop' || data.reachable === false) {
            optionsReady = false;
            startButton.disabled = true;
            byId('image_count').disabled = true;
            updateEditing();
          }
        }
      } catch (error) {
        message(target, error.message || texts.IMG_SERVER_CONTROL_ERROR, true);
      } finally {
        buttons.forEach(item => { item.disabled = false; });
      }
    });
  });

  byId('gallery-refresh').addEventListener('click', refreshGallery);
  loadBackend();
});
