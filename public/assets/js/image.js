'use strict';

document.addEventListener('DOMContentLoaded', () => {
  const byId = id => document.getElementById(id);
  const texts = JSON.parse(byId('image-translations').textContent);
  const api = document.body.dataset.api;
  const form = byId('image-form');
  const backendSelect = byId('image-backend');
  const sizeSelect = byId('image_size');
  const qwenLargeSizes = byId('qwen-large-sizes');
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
  let externalOptions = null;
  let externalMode = null;
  let externalChosen = {txt2img: '', img2img: ''};
  let selectedAnnotation = null;
  let preparing = false;
  let imageLoadVersion = 0;
  const references = [];
  const referenceControls = byId('qwen-reference-controls');
  const maxReferences = Number(referenceControls.dataset.maxCount);
  const maxReferenceBytes = Number(referenceControls.dataset.maxBytes);
  const maxReferenceEncoded = Number(referenceControls.dataset.maxEncoded);

  function updateSizes() {
    const [width, height] = sizeSelect.value.split('x');
    byId('width').value = width;
    byId('height').value = height;
    byId('qwen-large-size-note').hidden =
      backendSelect.value !== 'qwen2' ||
      ![...qwenLargeSizes.querySelectorAll('option')].some(option => option.value === sizeSelect.value);
  }

  function loadSizes(backend, preferred) {
    // Removing the entire group avoids browsers showing hidden optgroups.
    if (backend === 'qwen2') {
      qwenLargeSizes.hidden = false;
      qwenLargeSizes.disabled = false;
      sizeSelect.append(qwenLargeSizes);
    } else {
      qwenLargeSizes.remove();
    }
    sizeSelect.value = [...sizeSelect.options].some(option => option.value === preferred)
      ? preferred : '1024x1024';
    updateSizes();
  }

  function updateEditing() {
    const forge = backendSelect.value === 'forge';
    const remote = backendSelect.value === 'external';
    byId('img2img-mode').disabled = !optionsReady || generating || preparing;
    sizeSelect.disabled = generating || preparing;
    updateSizes();
    updateReferenceControls();
    byId('image-crop-open').hidden = !selectedImage;
    byId('image-crop-open').disabled = !selectedImage || generating || preparing;
    byId('image-mark-open').hidden = !selectedImage || forge || remote;
    byId('image-mark-open').disabled = !selectedImage || forge || remote || generating || preparing;
    const rgba = byId('transparent_background');
    byId('qwen-rgba-controls').hidden = forge || remote;
    rgba.disabled = forge || remote || !optionsReady || generating || preparing;
    byId('qwen-rgba-note').hidden = !rgba.checked;
    const vae = byId('vae_tiling');
    byId('qwen-vae-controls').hidden = forge || remote;
    vae.disabled = forge || remote || !optionsReady || generating || preparing;
    byId('vae-tile-size-group').hidden = !vae.checked;
    byId('vae_tile_size').disabled = vae.disabled || !vae.checked;
    byId('denoising-group').hidden = !forge || !byId('img2img-mode').checked;
    byId('denoising_strength').disabled =
      !forge || !byId('img2img-mode').checked || generating || preparing;
    const upscaleDisabled = !forge || !optionsReady || generating || preparing;
    byId('upscaler_select').disabled = upscaleDisabled;
    byId('upscale_factor').disabled = upscaleDisabled;
    byId('upscaleBtn').disabled = upscaleDisabled || !selectedImage ||
      !byId('upscaler_select').value;
    updateExternalControls();
  }

  byId('img2img-mode').addEventListener('change', () => {
    if (backendSelect.value === 'qwen2' && byId('img2img-mode').checked) {
      byId('steps').value = '40';
      updateRanges();
    }
    updateEditing();
  });

  byId('transparent_background').addEventListener('change', updateEditing);
  byId('vae_tiling').addEventListener('change', updateEditing);

  async function imageBlob(url) {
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
    validateImageBlob(blob);
    return blob;
  }

  function validateImageBlob(blob) {
    if (blob.size > 10 * 1024 * 1024) {
      throw new Error(texts.IMG_ERROR_IMAGE_LIMIT);
    }
    if (!['image/png', 'image/jpeg', 'image/webp'].includes(blob.type)) {
      throw new Error(texts.IMG_ERROR_IMAGE_INVALID);
    }
  }

  function blobDataURL(blob) {
    return new Promise((resolve, reject) => {
      const reader = new FileReader();
      reader.onload = () => resolve(reader.result);
      reader.onerror = () => reject(new Error(texts.IMG_ERROR_IMAGE_INVALID));
      reader.readAsDataURL(blob);
    });
  }

  async function imageDataURL(url) {
    return blobDataURL(await imageBlob(url));
  }

  async function loadReferenceImage(url) {
    const image = new Image();
    await new Promise((resolve, reject) => {
      image.onload = resolve;
      image.onerror = () => reject(new Error(texts.IMG_ERROR_IMAGE_INVALID));
      image.src = url;
    });
    if (!image.naturalWidth || !image.naturalHeight ||
        image.naturalWidth > 8192 || image.naturalHeight > 8192 ||
        image.naturalWidth * image.naturalHeight > 32000000) {
      throw new Error(texts.IMG_ERROR_IMAGE_LIMIT);
    }

    return image;
  }

  function decodedBytes(encoded) {
    const base64 = encoded.slice(encoded.indexOf(',') + 1);
    return Math.floor(base64.length * 3 / 4) -
      (base64.endsWith('==') ? 2 : base64.endsWith('=') ? 1 : 0);
  }

  async function prepareQwenReference(dataURL, width, height) {
    const image = await loadReferenceImage(dataURL);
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
    const encoded = canvas.toDataURL('image/png');
    if (decodedBytes(encoded) > 10 * 1024 * 1024) throw new Error(texts.IMG_ERROR_IMAGE_LIMIT);
    return encoded;
  }

  function referenceBusy() {
    return generating || preparing || !optionsReady ||
      backendSelect.value !== 'qwen2' || !byId('img2img-mode').checked;
  }

  function updateReferenceControls() {
    referenceControls.hidden = backendSelect.value !== 'qwen2' || !byId('img2img-mode').checked;
    const busy = referenceBusy();
    const full = references.length >= maxReferences;
    byId('qwen-reference-add').disabled = busy || full;
    byId('qwen-reference-files').disabled = busy || full;
    byId('qwen-reference-current').disabled = busy || full || !selectedImage;
    byId('qwen-reference-clear').disabled = busy || !references.length;
    byId('qwen-reference-count').textContent = references.length + ' / ' + maxReferences;
    byId('qwen-reference-memory').hidden = references.length < 2;
    byId('qwen-reference-list').querySelectorAll('button').forEach(button => {
      button.disabled = busy || button.dataset.boundary === 'true';
    });
  }

  function renderReferences() {
    const list = byId('qwen-reference-list');
    const cardButton = (text, label, action, boundary = false) => {
      const button = document.createElement('button');
      button.type = 'button';
      button.textContent = text;
      button.title = label;
      button.setAttribute('aria-label', label);
      button.dataset.boundary = String(boundary);
      button.addEventListener('click', () => {
        if (!referenceBusy() && !boundary) action();
      });
      return button;
    };
    list.replaceChildren(...references.map((ref, index) => {
      const tag = '<image' + (index + 1) + '>';
      const card = document.createElement('div');
      card.className = 'image-reference-card';
      const preview = cardButton('', texts.IMG_REFERENCE_PREVIEW + ' ' + tag,
        () => showImage(URL.createObjectURL(ref.blob), ref.annotation || null));
      preview.className = 'reference-preview';
      const thumb = document.createElement('img');
      thumb.src = ref.url;
      thumb.alt = tag;
      thumb.title = ref.name;
      preview.append(thumb);
      const label = document.createElement('code');
      label.textContent = tag;
      const order = document.createElement('div');
      order.className = 'reference-order';
      const move = offset => {
        [references[index], references[index + offset]] =
          [references[index + offset], references[index]];
        renderReferences();
      };
      order.append(
        cardButton('←', texts.IMG_REFERENCE_LEFT + ' ' + tag, () => move(-1), index === 0),
        cardButton('→', texts.IMG_REFERENCE_RIGHT + ' ' + tag, () => move(1), index === references.length - 1),
        cardButton('×', texts.IMG_REFERENCE_REMOVE + ' ' + tag, () => {
          URL.revokeObjectURL(ref.url);
          references.splice(index, 1);
          renderReferences();
        })
      );
      const crop = cardButton(texts.IMG_CROP, texts.IMG_CROP + ' ' + tag,
        () => openCrop(ref.url, ref, crop));
      crop.className = 'reference-crop';
      const mark = cardButton(texts.IMG_MARK, texts.IMG_MARK + ' ' + tag,
        () => openMark(ref.url, ref, mark));
      mark.className = 'reference-crop reference-mark';
      const editors = document.createElement('div');
      editors.className = 'image-reference-editor-actions';
      editors.append(crop, mark);
      card.append(preview, label, order, editors);
      return card;
    }));
    message(byId('qwen-reference-status'), '');
    updateReferenceControls();
  }

  // Commit an entire selection or none of it. Independent object URLs keep
  // references alive even when the main preview is replaced by a result.
  async function addReferences(count, getBlobs, annotation = null) {
    if (referenceBusy()) return;
    const feedback = byId('qwen-reference-status');
    if (references.length + count > maxReferences) {
      message(feedback, texts.IMG_REFERENCE_COUNT_LIMIT, true);
      return;
    }
    const pending = [];
    preparing = true;
    startButton.disabled = backendSelect.disabled = byId('image_count').disabled = true;
    updateEditing();
    try {
      const blobs = await getBlobs();
      for (const blob of blobs) {
        validateImageBlob(blob);
        const url = URL.createObjectURL(blob);
        pending.push({blob, url, name: blob.name || texts.IMG_REFERENCE_PREVIEW, annotation});
        await loadReferenceImage(url);
      }
      references.push(...pending);
      pending.length = 0;
      renderReferences();
    } catch (error) {
      for (const ref of pending) URL.revokeObjectURL(ref.url);
      message(feedback, error.message || texts.IMG_ERROR_IMAGE_INVALID, true);
    } finally {
      preparing = false;
      backendSelect.disabled = false;
      startButton.disabled = byId('image_count').disabled = !optionsReady;
      updateEditing();
    }
  }

  byId('qwen-reference-add').addEventListener('click', () => {
    if (!referenceBusy()) byId('qwen-reference-files').click();
  });
  byId('qwen-reference-files').addEventListener('change', event => {
    const files = Array.from(event.target.files);
    event.target.value = '';
    if (files.length) addReferences(files.length, async () => files);
  });
  byId('qwen-reference-current').addEventListener('click', () => {
    const url = selectedImage;
    if (url) addReferences(1, async () => [await imageBlob(url)], selectedAnnotation);
  });
  byId('qwen-reference-clear').addEventListener('click', () => {
    if (referenceBusy()) return;
    for (const ref of references) URL.revokeObjectURL(ref.url);
    references.length = 0;
    renderReferences();
  });

  // Local, non-destructive crop editor. All selection coordinates are original
  // image pixels, independent of the canvas's responsive display scale.
  const cropDialog = byId('image-crop-dialog');
  const cropCanvas = byId('image-crop-canvas');
  const cropRatio = byId('image-crop-ratio');
  const cropStatus = byId('image-crop-status');
  const cropFields = Object.fromEntries(['x', 'y', 'w', 'h'].map(key =>
    [key, byId('image-crop-' + key)]));
  let cropSession = null;
  const cropClamp = (value, min, max) => Math.min(max, Math.max(min, Math.round(value)));

  function cropAspect() {
    if (cropRatio.value === 'free') return null;
    const parts = cropRatio.value === 'output'
      ? [Number(byId('width').value), Number(byId('height').value)]
      : cropRatio.value.split(':').map(Number);
    const gcd = (a, b) => b ? gcd(b, a % b) : a;
    if (!parts.every(n => Number.isSafeInteger(n) && n > 0)) return null;
    const divisor = gcd(...parts);
    return {w: parts[0] / divisor, h: parts[1] / divisor};
  }

  // Snap to whole ratio units whenever the source is large enough; very
  // small selections use the closest in-bounds positive integer dimensions.
  function cropFit(width, height, aspect) {
    const w = Math.max(1, Math.floor(width));
    const h = Math.max(1, Math.floor(height));
    if (!aspect) return {w, h};
    const units = Math.floor(Math.min(w / aspect.w, h / aspect.h));
    if (units >= 1) return {w: units * aspect.w, h: units * aspect.h};
    const ratio = aspect.w / aspect.h;
    const fitWidth = Math.min(w, h * ratio);
    return {w: cropClamp(fitWidth, 1, w), h: cropClamp(fitWidth / ratio, 1, h)};
  }

  function cropReset() {
    const session = cropSession;
    if (!session || session.applying) return;
    const {w, h} = cropFit(session.width, session.height, cropAspect());
    session.rect = {
      x: Math.floor((session.width - w) / 2),
      y: Math.floor((session.height - h) / 2), w, h
    };
    drawCrop();
  }

  function drawCrop() {
    const session = cropSession;
    if (!session) return;
    const {image, rect, width, height} = session;
    const context = session.context;
    const W = cropCanvas.width, H = cropCanvas.height;
    const x = rect.x / width * W, y = rect.y / height * H;
    const w = rect.w / width * W, h = rect.h / height * H;
    // The alpha checkerboard lives underneath this transparent canvas.
    context.clearRect(0, 0, W, H);
    context.drawImage(image, 0, 0, W, H);
    context.fillStyle = 'rgba(0, 0, 0, 0.53)';
    context.fillRect(0, 0, W, y);
    context.fillRect(0, y + h, W, H - y - h);
    context.fillRect(0, y, x, h);
    context.fillRect(x + w, y, W - x - w, h);
    context.strokeStyle = '#fff';
    context.lineWidth = 2;
    context.strokeRect(x, y, w, h);
    context.strokeStyle = '#007bff';
    context.lineWidth = 1;
    context.strokeRect(x, y, w, h);
    context.strokeStyle = 'rgba(255,255,255,.7)';
    context.beginPath();
    for (const fraction of [1 / 3, 2 / 3]) {
      context.moveTo(x + w * fraction, y);
      context.lineTo(x + w * fraction, y + h);
      context.moveTo(x, y + h * fraction);
      context.lineTo(x + w, y + h * fraction);
    }
    context.stroke();
    context.fillStyle = '#007bff';
    context.strokeStyle = '#fff';
    for (const cx of [x, x + w]) for (const cy of [y, y + h]) {
      context.fillRect(cx - 5, cy - 5, 10, 10);
      context.strokeRect(cx - 5, cy - 5, 10, 10);
    }

    cropFields.x.max = width - rect.w;
    cropFields.y.max = height - rect.h;
    cropFields.w.max = width - rect.x;
    cropFields.h.max = height - rect.y;
    for (const key of Object.keys(cropFields)) cropFields[key].value = rect[key];
  }

  function cropSetCoordinate(key) {
    const session = cropSession;
    if (!session || session.applying) return;
    const rect = session.rect;
    const value = cropFields[key].valueAsNumber;
    if (!Number.isFinite(value)) { drawCrop(); return; }
    if (key === 'x') rect.x = cropClamp(value, 0, session.width - rect.w);
    else if (key === 'y') rect.y = cropClamp(value, 0, session.height - rect.h);
    else {
      const aspect = cropAspect();
      const availableW = session.width - rect.x;
      const availableH = session.height - rect.y;
      let w = key === 'w' ? cropClamp(value, 1, availableW) : rect.w;
      let h = key === 'h' ? cropClamp(value, 1, availableH) : rect.h;
      if (aspect) {
        if (key === 'w') h = Math.min(availableH, w * aspect.h / aspect.w);
        else w = Math.min(availableW, h * aspect.w / aspect.h);
      }
      Object.assign(rect, cropFit(w, h, aspect));
    }
    drawCrop();
  }

  function cropPoint(event) {
    const session = cropSession;
    const bounds = cropCanvas.getBoundingClientRect();
    return {
      x: cropClamp((event.clientX - bounds.left) / Math.max(1, bounds.width) * session.width, 0, session.width),
      y: cropClamp((event.clientY - bounds.top) / Math.max(1, bounds.height) * session.height, 0, session.height),
      toleranceX: 15 * session.width / Math.max(1, bounds.width),
      toleranceY: 15 * session.height / Math.max(1, bounds.height)
    };
  }

  function cropDragStart(event) {
    const session = cropSession;
    if (!session || session.applying || session.drag || event.button !== 0) return;
    const point = cropPoint(event);
    const r = session.rect;
    const toleranceX = Math.min(point.toleranceX, r.w / 3);
    const toleranceY = Math.min(point.toleranceY, r.h / 3);
    const edgeX = Math.abs(point.x - r.x) <= toleranceX ? -1
      : Math.abs(point.x - (r.x + r.w)) <= toleranceX ? 1 : 0;
    const edgeY = Math.abs(point.y - r.y) <= toleranceY ? -1
      : Math.abs(point.y - (r.y + r.h)) <= toleranceY ? 1 : 0;
    const inside = point.x >= r.x && point.x <= r.x + r.w &&
      point.y >= r.y && point.y <= r.y + r.h;
    const full = r.w === session.width && r.h === session.height;
    const drag = {id: event.pointerId, point, initial: {...r}, mode: 'new'};
    if (edgeX && edgeY) {
      drag.mode = 'resize';
      drag.anchorX = edgeX === -1 ? r.x + r.w : r.x;
      drag.anchorY = edgeY === -1 ? r.y + r.h : r.y;
      drag.dirX = edgeX;
      drag.dirY = edgeY;
    } else if (inside && !full) drag.mode = 'move';
    session.drag = drag;
    cropCanvas.setPointerCapture?.(event.pointerId);
    event.preventDefault();
  }

  function cropDragMove(event) {
    const session = cropSession;
    const drag = session?.drag;
    if (!drag || drag.id !== event.pointerId) return;
    const point = cropPoint(event);
    if (drag.mode === 'move') {
      session.rect = {
        ...drag.initial,
        x: cropClamp(drag.initial.x + point.x - drag.point.x, 0, session.width - drag.initial.w),
        y: cropClamp(drag.initial.y + point.y - drag.point.y, 0, session.height - drag.initial.h)
      };
    } else {
      const ax = drag.anchorX ?? drag.point.x;
      const ay = drag.anchorY ?? drag.point.y;
      let dx = drag.dirX ?? (point.x < ax ? -1 : 1);
      let dy = drag.dirY ?? (point.y < ay ? -1 : 1);
      // A new selection beginning exactly on an edge must extend inwards.
      if (ax === 0) dx = 1;
      if (ax === session.width) dx = -1;
      if (ay === 0) dy = 1;
      if (ay === session.height) dy = -1;
      const limitW = dx === 1 ? session.width - ax : ax;
      const limitH = dy === 1 ? session.height - ay : ay;
      const w = cropClamp((point.x - ax) * dx, 1, limitW);
      const h = cropClamp((point.y - ay) * dy, 1, limitH);
      const size = cropFit(w, h, cropAspect());
      session.rect = {
        x: dx === 1 ? ax : ax - size.w,
        y: dy === 1 ? ay : ay - size.h,
        ...size
      };
    }
    drawCrop();
    event.preventDefault();
  }

  function cropDragEnd(event, cancel = false) {
    const drag = cropSession?.drag;
    if (!drag || drag.id !== event.pointerId) return;
    if (cancel) {
      cropSession.rect = drag.initial;
      drawCrop();
    }
    cropSession.drag = null;
    if (cropCanvas.hasPointerCapture?.(event.pointerId)) cropCanvas.releasePointerCapture(event.pointerId);
  }
  cropCanvas.addEventListener('pointerdown', cropDragStart);
  cropCanvas.addEventListener('pointermove', cropDragMove);
  cropCanvas.addEventListener('pointerup', event => cropDragEnd(event));
  cropCanvas.addEventListener('pointercancel', event => cropDragEnd(event, true));
  cropCanvas.addEventListener('lostpointercapture', event => cropDragEnd(event));

  function cropSetApplying(applying) {
    if (!cropSession) return;
    cropSession.applying = applying;
    for (const input of [...Object.values(cropFields), cropRatio,
      byId('image-crop-reset'), byId('image-crop-apply'), byId('image-crop-cancel')]) {
      input.disabled = applying;
    }
  }

  function finishCrop() {
    const session = cropSession;
    if (!session) return;
    cropSetApplying(false);
    cropSession = null;
    if (cropDialog.open) cropDialog.close();
    cropCanvas.width = cropCanvas.height = 1;
    preparing = false;
    backendSelect.disabled = false;
    startButton.disabled = byId('image_count').disabled = !optionsReady;
    updateEditing();
    if (session.opener?.isConnected && !session.opener.disabled) session.opener.focus();
    else if (!byId('image-crop-open').disabled) byId('image-crop-open').focus();
  }

  async function openCrop(source, reference = null, opener = null) {
    if (!source || generating || preparing) return;
    if (reference && referenceBusy()) return;
    const feedback = reference ? byId('qwen-reference-status') : status;
    preparing = true;
    startButton.disabled = backendSelect.disabled = byId('image_count').disabled = true;
    updateEditing();
    message(feedback, texts.IMG_CROP_LOADING);
    try {
      const parsed = new URL(source, location.href);
      if (parsed.origin !== location.origin ||
          !['http:', 'https:', 'blob:'].includes(parsed.protocol)) {
        throw new Error(texts.IMG_ERROR_IMAGE_INVALID);
      }
      const image = await loadReferenceImage(source);
      if (reference ? !references.includes(reference) || reference.url !== source : selectedImage !== source) {
        throw new Error(texts.IMG_CROP_SOURCE_CHANGED);
      }
      const width = image.naturalWidth, height = image.naturalHeight;
      const scale = Math.min(1, 960 / width, 640 / height);
      cropCanvas.width = Math.max(1, Math.round(width * scale));
      cropCanvas.height = Math.max(1, Math.round(height * scale));
      const context = cropCanvas.getContext('2d');
      if (!context) throw new Error(texts.IMG_CROP_FAILED);
      cropSession = {image, context, width, height, source, reference, opener, rect: null, drag: null, applying: false};
      byId('image-crop-mark-note').hidden = !(reference ? reference.annotation : selectedAnnotation);
      cropRatio.value = 'free';
      cropSetApplying(false);
      message(cropStatus, '');
      cropReset();
      cropDialog.showModal();
      message(feedback, '');
    } catch (error) {
      if (cropSession) finishCrop();
      else {
        preparing = false;
        backendSelect.disabled = false;
        startButton.disabled = byId('image_count').disabled = !optionsReady;
        updateEditing();
      }
      const known = [texts.IMG_CROP_FAILED, texts.IMG_CROP_SOURCE_CHANGED,
        texts.IMG_ERROR_IMAGE_LIMIT, texts.IMG_ERROR_IMAGE_INVALID];
      message(feedback, known.includes(error.message) ? error.message : texts.IMG_CROP_FAILED, true);
    }
  }

  async function applyCrop() {
    const session = cropSession;
    if (!session || session.applying) return;
    session.drag = null;
    cropSetApplying(true);
    message(cropStatus, '');
    let output;
    try {
      const {x, y, w, h} = session.rect;
      output = document.createElement('canvas');
      output.width = w;
      output.height = h;
      const context = output.getContext('2d');
      if (!context) throw new Error(texts.IMG_CROP_FAILED);
      // Encode only original pixels, with alpha intact, never the guides.
      context.drawImage(session.image, x, y, w, h, 0, 0, w, h);
      const blob = await new Promise(resolve => output.toBlob(resolve, 'image/png'));
      if (cropSession !== session) return;
      if (!blob || !blob.size || blob.type !== 'image/png') throw new Error(texts.IMG_CROP_FAILED);
      validateImageBlob(blob);
      const ref = session.reference;
      if (ref ? !references.includes(ref) || ref.url !== session.source : selectedImage !== session.source) {
        throw new Error(texts.IMG_CROP_SOURCE_CHANGED);
      }
      if (ref) {
        const url = URL.createObjectURL(blob);
        URL.revokeObjectURL(ref.url);
        ref.blob = blob;
        ref.url = url;
        ref.annotation = null; // An explicit crop starts a new working pixel source.
        renderReferences();
        // Keep the inspection preview independent of the list entry.
        showImage(URL.createObjectURL(blob));
        message(byId('qwen-reference-status'), texts.IMG_CROP_READY);
      } else {
        showImage(URL.createObjectURL(blob));
      }
      message(status, texts.IMG_CROP_READY);
      finishCrop();
    } catch (error) {
      if (cropSession === session) {
        const known = [texts.IMG_CROP_FAILED, texts.IMG_CROP_SOURCE_CHANGED,
          texts.IMG_ERROR_IMAGE_LIMIT, texts.IMG_ERROR_IMAGE_INVALID];
        message(cropStatus, known.includes(error.message) ? error.message : texts.IMG_CROP_FAILED, true);
        cropSetApplying(false);
      }
    } finally {
      if (output) output.width = output.height = 1;
    }
  }

  byId('image-crop-open').addEventListener('click', event => openCrop(selectedImage, null, event.currentTarget));
  byId('image-crop-reset').addEventListener('click', cropReset);
  cropRatio.addEventListener('change', cropReset);
  for (const [key, input] of Object.entries(cropFields)) {
    input.addEventListener('change', () => cropSetCoordinate(key));
  }
  byId('image-crop-apply').addEventListener('click', applyCrop);
  byId('image-crop-cancel').addEventListener('click', () => {
    if (!cropSession?.applying) finishCrop();
  });
  cropDialog.addEventListener('cancel', event => {
    event.preventDefault();
    if (!cropSession?.applying) finishCrop();
  });
  cropDialog.addEventListener('close', () => {
    if (!cropDialog.open && cropSession) finishCrop();
  });

  // Visual prompting stores vector operations in original image coordinates.
  // The committed and live annotation layers remain separate from image pixels.
  const markDialog = byId('image-mark-dialog');
  const markCanvas = byId('image-mark-canvas');
  const markStatus = byId('image-mark-status');
  const markColor = byId('image-mark-color');
  const markVisible = byId('image-mark-visible');
  const markTools = [...markDialog.querySelectorAll('[data-mark-tool]')];
  const markSwatches = [...markDialog.querySelectorAll('[data-mark-color]')];
  const maxMarks = 120, maxMarkHistory = 80, maxStrokePoints = 2048;
  let markSession = null;
  let markTool = 'pen';

  function markOperations(session = markSession) { return session.history[session.index]; }

  function markUpdateControls() {
    const session = markSession;
    if (!session) return;
    const busy = session.applying;
    const dragging = !!session.live;
    const locked = busy || dragging;
    for (const button of markTools) {
      button.disabled = locked;
      button.setAttribute('aria-pressed', String(button.dataset.markTool === markTool));
    }
    const erasing = markTool === 'eraser', text = markTool === 'text';
    byId('image-mark-color-group').hidden = erasing;
    byId('image-mark-width-group').hidden = text;
    byId('image-mark-opacity-group').hidden = erasing;
    byId('image-mark-fill-group').hidden = !['rect', 'ellipse'].includes(markTool);
    byId('image-mark-text-group').hidden = byId('image-mark-font-group').hidden = !text;
    for (const id of ['image-mark-color', 'image-mark-width', 'image-mark-opacity',
      'image-mark-font', 'image-mark-text', 'image-mark-fill', 'image-mark-visible']) {
      byId(id).disabled = locked;
    }
    const color = markColor.value.toLowerCase();
    for (const button of markSwatches) {
      button.disabled = locked;
      button.setAttribute('aria-pressed', String(button.dataset.markColor === color));
    }
    for (const name of ['width', 'opacity', 'font']) {
      byId('image-mark-' + name + '-value').value = byId('image-mark-' + name).value;
    }
    byId('image-mark-undo').disabled = locked || session.index === 0;
    byId('image-mark-redo').disabled = locked || session.index === session.history.length - 1;
    byId('image-mark-clear').disabled = locked || !markOperations(session).length;
    byId('image-mark-apply').disabled = locked;
    byId('image-mark-cancel').disabled = busy;
    markCanvas.dataset.hiddenMarks = String(!markVisible.checked);
  }

  // This renderer never receives the base-image context. Erasing therefore
  // removes only annotation pixels, including overlapping earlier strokes.
  function paintMark(context, operation) {
    const op = operation;
    context.save();
    context.globalCompositeOperation = op.tool === 'eraser' ? 'destination-out' : 'source-over';
    context.globalAlpha = op.tool === 'eraser' ? 1 : op.opacity;
    context.strokeStyle = context.fillStyle = op.color;
    context.lineWidth = op.width;
    context.lineCap = context.lineJoin = 'round';
    const a = op.start, b = op.end;
    if (op.tool === 'pen' || op.tool === 'eraser') {
      const points = op.points;
      context.beginPath();
      if (points.length === 1) {
        context.arc(points[0].x, points[0].y, op.width / 2, 0, Math.PI * 2);
        context.fill();
      } else {
        context.moveTo(points[0].x, points[0].y);
        for (let i = 1; i < points.length; i++) context.lineTo(points[i].x, points[i].y);
        context.stroke();
      }
    } else if (op.tool === 'ellipse' || op.tool === 'rect') {
      const x = Math.min(a.x, b.x), y = Math.min(a.y, b.y);
      const width = Math.abs(b.x - a.x), height = Math.abs(b.y - a.y);
      if (width > 0 && height > 0) {
        context.beginPath();
        if (op.tool === 'ellipse') {
          context.ellipse(x + width / 2, y + height / 2, width / 2, height / 2, 0, 0, Math.PI * 2);
        } else context.rect(x, y, width, height);
        if (op.filled) context.fill(); else context.stroke();
      }
    } else if (op.tool === 'arrow') {
      const length = Math.hypot(b.x - a.x, b.y - a.y);
      if (length > 0) {
        const angle = Math.atan2(b.y - a.y, b.x - a.x);
        const head = Math.min(length * .45, Math.max(12, op.width * 4));
        context.beginPath();
        context.moveTo(a.x, a.y);
        context.lineTo(b.x, b.y);
        for (const side of [-1, 1]) {
          context.moveTo(b.x, b.y);
          context.lineTo(b.x - head * Math.cos(angle + side * Math.PI / 6),
            b.y - head * Math.sin(angle + side * Math.PI / 6));
        }
        context.stroke();
      }
    } else if (op.tool === 'text') {
      context.font = 'bold ' + op.font + 'px sans-serif';
      context.textBaseline = 'top';
      context.fillText(op.text, a.x, a.y);
    }
    context.restore();
  }

  function paintMarks(canvas, context, session, operations) {
    context.setTransform(1, 0, 0, 1, 0, 0);
    context.clearRect(0, 0, canvas.width, canvas.height);
    context.save();
    context.scale(canvas.width / session.width, canvas.height / session.height);
    for (const op of operations) paintMark(context, op);
    context.restore();
  }

  function markDrawPreview() {
    const session = markSession;
    if (!session) return;
    const {viewContext: context, layer, scratch, scratchContext, width, height} = session;
    context.clearRect(0, 0, markCanvas.width, markCanvas.height);
    context.drawImage(session.image, 0, 0, markCanvas.width, markCanvas.height);
    if (!markVisible.checked) return;
    if (!session.live) {
      context.drawImage(layer, 0, 0);
      return;
    }
    // Draw only the active stroke onto a temporary copy of the cached layer.
    // In particular, a live eraser can transparently subtract prior marks.
    scratchContext.setTransform(1, 0, 0, 1, 0, 0);
    scratchContext.clearRect(0, 0, scratch.width, scratch.height);
    scratchContext.drawImage(layer, 0, 0);
    scratchContext.save();
    scratchContext.scale(scratch.width / width, scratch.height / height);
    paintMark(scratchContext, session.live.operation);
    scratchContext.restore();
    context.drawImage(scratch, 0, 0);
  }

  function markRedraw() {
    const session = markSession;
    if (!session) return;
    paintMarks(session.layer, session.layerContext, session, markOperations(session));
    markDrawPreview();
    markUpdateControls();
  }

  function markSchedulePreview() {
    const session = markSession;
    if (!session || session.frame !== null) return;
    session.frame = requestAnimationFrame(() => {
      if (markSession !== session) return;
      session.frame = null;
      markDrawPreview();
    });
  }

  function markCommit(operations) {
    const session = markSession;
    if (!session || session.applying) return;
    // Snapshots share immutable operations, avoiding full bitmap history copies.
    session.history = [...session.history.slice(0, session.index + 1), operations];
    if (session.history.length > maxMarkHistory) session.history.shift();
    session.index = session.history.length - 1;
    message(markStatus, '');
    markRedraw();
  }

  function markHistoryMove(offset) {
    const session = markSession;
    if (!session || session.applying || session.live) return;
    const next = session.index + offset;
    if (next >= 0 && next < session.history.length) {
      session.index = next;
      message(markStatus, '');
      markRedraw();
    }
  }

  function markPoint(event, session) {
    const bounds = markCanvas.getBoundingClientRect();
    const clamp = (n, max) => Math.max(0, Math.min(max, n));
    return {
      x: clamp((event.clientX - bounds.left) / Math.max(1, bounds.width) * session.width, session.width),
      y: clamp((event.clientY - bounds.top) / Math.max(1, bounds.height) * session.height, session.height)
    };
  }

  function markStart(event) {
    const session = markSession;
    if (!session || session.applying || session.live || !markVisible.checked || event.button !== 0) return;
    if (markOperations(session).length >= maxMarks) {
      message(markStatus, texts.IMG_MARK_LIMIT, true);
      return;
    }
    const point = markPoint(event, session);
    const op = {
      tool: markTool, color: markColor.value, width: Number(byId('image-mark-width').value),
      opacity: Number(byId('image-mark-opacity').value) / 100,
      filled: byId('image-mark-fill').checked,
      font: Number(byId('image-mark-font').value),
      text: byId('image-mark-text').value.trim().slice(0, 80),
      start: point, end: point, points: [point]
    };
    if (markTool === 'text') {
      if (!op.text) { message(markStatus, texts.IMG_MARK_TEXT_MISSING, true); return; }
      markCommit([...markOperations(session), op]);
    } else {
      session.live = {id: event.pointerId, operation: op};
      markCanvas.setPointerCapture?.(event.pointerId);
      markUpdateControls();
      markSchedulePreview();
    }
    event.preventDefault();
  }

  function markAddPoint(session, event) {
    const op = session.live.operation;
    const point = markPoint(event, session);
    op.end = point;
    if (op.tool !== 'pen' && op.tool !== 'eraser') return;
    const last = op.points[op.points.length - 1];
    if (Math.hypot(point.x - last.x, point.y - last.y) < .25) return;
    // Thin very long strokes rather than allowing unlimited pointer history.
    if (op.points.length >= maxStrokePoints) op.points = op.points.filter((_, i) => i % 2 === 0);
    op.points.push(point);
  }

  function markMove(event) {
    const session = markSession;
    if (!session?.live || session.live.id !== event.pointerId) return;
    const points = event.getCoalescedEvents?.() || [];
    for (const sample of points) markAddPoint(session, sample);
    markAddPoint(session, event);
    markSchedulePreview();
    event.preventDefault();
  }

  function markEnd(event, cancel = false) {
    const session = markSession;
    if (!session?.live || session.live.id !== event.pointerId) return;
    const op = session.live.operation;
    if (!cancel) markAddPoint(session, event);
    session.live = null;
    if (markCanvas.hasPointerCapture?.(event.pointerId)) markCanvas.releasePointerCapture(event.pointerId);
    if (!cancel && (
      ['pen', 'eraser'].includes(op.tool) ||
      (op.tool === 'arrow' ? Math.hypot(op.end.x - op.start.x, op.end.y - op.start.y) >= 1 :
        Math.abs(op.end.x - op.start.x) >= 1 && Math.abs(op.end.y - op.start.y) >= 1)
    )) {
      markCommit([...markOperations(session), op]);
    } else {
      markDrawPreview();
      markUpdateControls();
    }
  }

  markCanvas.addEventListener('pointerdown', markStart);
  markCanvas.addEventListener('pointermove', markMove);
  markCanvas.addEventListener('pointerup', event => markEnd(event));
  markCanvas.addEventListener('pointercancel', event => markEnd(event, true));
  markCanvas.addEventListener('lostpointercapture', event => markEnd(event, true));

  function markUnlock() {
    preparing = false;
    backendSelect.disabled = false;
    startButton.disabled = byId('image_count').disabled = !optionsReady;
    updateEditing();
  }

  function finishMark() {
    const session = markSession;
    if (!session) return;
    markSession = null;
    if (session.frame !== null) cancelAnimationFrame(session.frame);
    if (markDialog.open) markDialog.close();
    for (const canvas of [markCanvas, session.layer, session.scratch]) canvas.width = canvas.height = 1;
    URL.revokeObjectURL(session.sourceURL);
    markUnlock();
    if (session.opener?.isConnected && !session.opener.disabled) session.opener.focus();
    else if (!byId('image-mark-open').disabled) byId('image-mark-open').focus();
  }

  async function openMark(source, reference = null, opener = null) {
    if (!source || generating || preparing || backendSelect.value !== 'qwen2') return;
    if (reference && referenceBusy()) return;
    const feedback = reference ? byId('qwen-reference-status') : status;
    const previous = reference ? reference.annotation : selectedAnnotation;
    preparing = true;
    startButton.disabled = backendSelect.disabled = byId('image_count').disabled = true;
    updateEditing();
    message(feedback, texts.IMG_MARK_LOADING);
    let sourceURL = '';
    try {
      // Reopening an applied working copy starts from its original image and
      // previous vector history, not from already flattened annotation pixels.
      const sourceBlob = previous?.sourceBlob || reference?.blob || await imageBlob(source);
      validateImageBlob(sourceBlob);
      sourceURL = URL.createObjectURL(sourceBlob);
      const image = await loadReferenceImage(sourceURL);
      if (reference ? !references.includes(reference) || reference.url !== source : selectedImage !== source) {
        throw new Error(texts.IMG_MARK_SOURCE_CHANGED);
      }
      const width = image.naturalWidth, height = image.naturalHeight;
      const scale = Math.min(1, 960 / width, 640 / height);
      markCanvas.width = Math.max(1, Math.round(width * scale));
      markCanvas.height = Math.max(1, Math.round(height * scale));
      const layer = document.createElement('canvas'), scratch = document.createElement('canvas');
      for (const canvas of [layer, scratch]) {
        canvas.width = markCanvas.width;
        canvas.height = markCanvas.height;
      }
      const viewContext = markCanvas.getContext('2d'), layerContext = layer.getContext('2d'),
        scratchContext = scratch.getContext('2d');
      if (!viewContext || !layerContext || !scratchContext) throw new Error(texts.IMG_MARK_FAILED);
      markSession = {
        source, sourceURL, sourceBlob, reference, opener, image, width, height,
        layer, scratch, viewContext, layerContext, scratchContext,
        history: previous ? previous.history.slice() : [[]], index: previous?.index ?? 0,
        applying: false, live: null, frame: null
      };
      markVisible.checked = true;
      message(markStatus, '');
      markRedraw();
      markDialog.showModal();
      message(feedback, '');
    } catch (error) {
      if (markSession) finishMark();
      else {
        if (sourceURL) URL.revokeObjectURL(sourceURL);
        markCanvas.width = markCanvas.height = 1;
        markUnlock();
      }
      const known = [texts.IMG_MARK_FAILED, texts.IMG_MARK_SOURCE_CHANGED,
        texts.IMG_ERROR_IMAGE_LIMIT, texts.IMG_ERROR_IMAGE_INVALID];
      message(feedback, known.includes(error.message) ? error.message : texts.IMG_MARK_FAILED, true);
    }
  }

  async function applyMark() {
    const session = markSession;
    if (!session || session.applying || session.live) return;
    session.applying = true;
    markUpdateControls();
    message(markStatus, '');
    let output, layer;
    try {
      output = document.createElement('canvas');
      output.width = session.width; output.height = session.height;
      const context = output.getContext('2d');
      if (!context) throw new Error(texts.IMG_MARK_FAILED);
      context.drawImage(session.image, 0, 0);
      const operations = markOperations(session);
      if (operations.length) {
        layer = document.createElement('canvas');
        layer.width = session.width; layer.height = session.height;
        const layerContext = layer.getContext('2d');
        if (!layerContext) throw new Error(texts.IMG_MARK_FAILED);
        paintMarks(layer, layerContext, session, operations);
        context.drawImage(layer, 0, 0);
      }
      // Visibility is preview-only. PNG export never includes checkerboard UI.
      const blob = await new Promise(resolve => output.toBlob(resolve, 'image/png'));
      if (markSession !== session) return;
      if (!blob || !blob.size || blob.type !== 'image/png') throw new Error(texts.IMG_MARK_FAILED);
      validateImageBlob(blob);
      const ref = session.reference;
      if (ref ? !references.includes(ref) || ref.url !== session.source : selectedImage !== session.source) {
        throw new Error(texts.IMG_MARK_SOURCE_CHANGED);
      }
      const annotation = {sourceBlob: session.sourceBlob, history: session.history.slice(), index: session.index};
      if (ref) {
        const url = URL.createObjectURL(blob);
        const previewURL = URL.createObjectURL(blob);
        URL.revokeObjectURL(ref.url);
        ref.blob = blob; ref.url = url; ref.annotation = annotation;
        renderReferences();
        showImage(previewURL, annotation);
        message(byId('qwen-reference-status'), texts.IMG_MARK_READY);
      } else showImage(URL.createObjectURL(blob), annotation);
      message(status, texts.IMG_MARK_READY);
      finishMark();
    } catch (error) {
      if (markSession === session) {
        const known = [texts.IMG_MARK_FAILED, texts.IMG_MARK_SOURCE_CHANGED,
          texts.IMG_ERROR_IMAGE_LIMIT, texts.IMG_ERROR_IMAGE_INVALID];
        message(markStatus, known.includes(error.message) ? error.message : texts.IMG_MARK_FAILED, true);
        session.applying = false;
        markUpdateControls();
      }
    } finally {
      for (const canvas of [output, layer]) if (canvas) canvas.width = canvas.height = 1;
    }
  }

  byId('image-mark-open').addEventListener('click', event => openMark(selectedImage, null, event.currentTarget));
  for (const button of markTools) button.addEventListener('click', () => {
    if (!markSession || markSession.applying || markSession.live) return;
    markTool = button.dataset.markTool;
    message(markStatus, '');
    markUpdateControls();
  });
  for (const button of markSwatches) button.addEventListener('click', () => {
    markColor.value = button.dataset.markColor;
    markUpdateControls();
  });
  for (const id of ['image-mark-color', 'image-mark-width', 'image-mark-opacity', 'image-mark-font']) {
    byId(id).addEventListener('input', markUpdateControls);
  }
  markVisible.addEventListener('change', () => { markUpdateControls(); markDrawPreview(); });
  byId('image-mark-undo').addEventListener('click', () => markHistoryMove(-1));
  byId('image-mark-redo').addEventListener('click', () => markHistoryMove(1));
  byId('image-mark-clear').addEventListener('click', () => {
    if (markSession && !markSession.live && markOperations().length) markCommit([]);
  });
  byId('image-mark-apply').addEventListener('click', applyMark);
  byId('image-mark-cancel').addEventListener('click', () => {
    if (!markSession?.applying) finishMark();
  });
  markDialog.addEventListener('cancel', event => {
    event.preventDefault();
    if (!markSession?.applying) finishMark();
  });
  markDialog.addEventListener('close', () => {
    if (!markDialog.open && markSession) finishMark();
  });
  markDialog.addEventListener('keydown', event => {
    if (event.target.matches?.('input, textarea, select')) return;
    if ((event.ctrlKey || event.metaKey) && !event.altKey) {
      if (event.key.toLowerCase() === 'z') {
        event.preventDefault(); markHistoryMove(event.shiftKey ? 1 : -1);
      } else if (event.key.toLowerCase() === 'y') {
        event.preventDefault(); markHistoryMove(1);
      }
    }
  });

  function clearImage() {
    imageLoadVersion++;
    if (selectedImage.startsWith('blob:')) URL.revokeObjectURL(selectedImage);
    selectedImage = '';
    selectedAnnotation = null;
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

  sizeSelect.addEventListener('change', updateSizes);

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
    if (currentBackend === 'external' && externalMode) externalChosen[externalMode] = byId('api-model-id').value.trim();
    const values = Object.fromEntries(fields.map(id => [id, byId(id).value]));
    if (currentBackend === 'qwen2') {
      values.transparent_background = byId('transparent_background').checked;
      values.vae_tiling = byId('vae_tiling').checked;
      values.vae_tile_size = byId('vae_tile_size').value;
    }
    profiles.set(currentBackend, values);
  }

  function fillSelect(id, values, preferred = '') {
    const select = byId(id);
    select.replaceChildren(...values.map(value => new Option(value, value)));
    const match = values.find(value => value === preferred)
      || values.find(value => value.toLowerCase() === preferred.toLowerCase());
    if (match) select.value = match;
  }

  function externalSelect(id, values, withDefault = false) {
    const control = byId(id);
    const list = withDefault ? ['', ...values] : values;
    if (JSON.stringify([...control.options].map(option => option.value)) === JSON.stringify(list)) return;
    const previous = control.value;
    control.replaceChildren(...list.map(value => new Option(value || texts.IMG_API_DEFAULT, value)));
    if (list.includes(previous)) control.value = previous;
  }

  function updateExternalControls() {
    const remote = backendSelect.value === 'external';
    const native = externalOptions?.profile === 'venice';
    const edit = byId('img2img-mode').checked;
    const mode = edit ? 'img2img' : 'txt2img';
    const controls = byId('image-api-controls');
    controls.hidden = !remote;
    controls.querySelectorAll('input,select').forEach(control => { control.disabled = !remote || !optionsReady || generating || preparing; });
    byId('api-model-id').required = remote;
    const modelGroup = document.querySelector('[data-image-model]');
    if (modelGroup) modelGroup.hidden = !remote && backendSelect.value !== 'forge';
    byId('modelSelect').disabled = (!remote && backendSelect.value !== 'forge') || !optionsReady || generating || preparing;
    if (remote && externalOptions && externalMode !== mode) {
      if (externalMode) externalChosen[externalMode] = byId('api-model-id').value.trim();
      const list = edit ? externalOptions.edit_models : externalOptions.models;
      fillSelect('modelSelect', list || [], externalChosen[mode]);
      byId('api-model-id').value = externalChosen[mode] || byId('modelSelect').value;
      externalMode = mode;
    }
    const id = byId('api-model-id').value.trim();
    const info = (edit ? externalOptions?.edit_model_info : externalOptions?.model_info)?.[id] || {};
    const ratios = info.aspectRatios || info.aspect_ratios || [];
    externalSelect('api-ratio', ratios.length ? ratios : ['1:1','4:3','3:4','16:9','9:16','3:2','2:3']);
    externalSelect('api-resolution', Array.isArray(info.resolutions) ? info.resolutions : ['1K','2K','4K'], true);
    externalSelect('api-quality', native ? (!edit && Array.isArray(info.qualities) ? info.qualities : []) : ['auto','low','medium','high','standard','hd'], true);
    byId('api-sizing').querySelector('[value="pixels"]').disabled = edit || ratios.length > 0;
    if ((edit || ratios.length) && byId('api-sizing').value === 'pixels') byId('api-sizing').value = 'auto';
    byId('api-size-group').hidden = !remote || native;
    byId('api-sizing-group').hidden = !remote || !native;
    byId('api-ratio-group').hidden = !remote || !native || byId('api-sizing').value !== 'ratio';
    byId('api-pixels-group').hidden = !remote || !native || byId('api-sizing').value !== 'pixels';
    byId('api-resolution-group').hidden = !remote || !native;
    byId('api-safe-group').hidden = !remote || !native;
    byId('api-quality-group').hidden = !remote || (native && (edit || !(info.qualities || []).length));
    byId('api-advanced-label').hidden = !remote || !native || edit;
    if (!native || edit) byId('api-advanced').checked = false;
    const advanced = remote && native && !edit && byId('api-advanced').checked;
    for (const field of ['steps','cfg_scale','seed','negative_prompt']) {
      const control = byId(field);
      control.closest('.form-group').hidden = remote && !advanced;
      control.disabled = remote ? (!advanced || generating || preparing) : false;
    }
    byId('cfg_scale').max = advanced ? '20' : '30';
    byId('seed').max = advanced ? '999999999' : '2147483647';
    if (advanced && Number(byId('seed').value) > 999999999) byId('seed').value = '-1';
    byId('sampler_name').closest('.form-group').hidden = remote;
    byId('sampler_name').disabled = remote;
    sizeSelect.closest('.form-group').hidden = remote;
    byId('generated_seed').closest('.form-group').hidden = remote;
    sizeSelect.disabled = remote || generating || preparing;
  }

  byId('modelSelect').addEventListener('change', () => {
    if (backendSelect.value !== 'external') return;
    byId('api-model-id').value = byId('modelSelect').value;
    updateExternalControls();
  });
  byId('api-model-id').addEventListener('input', updateExternalControls);
  byId('api-sizing').addEventListener('change', updateExternalControls);
  byId('api-advanced').addEventListener('change', updateExternalControls);

  async function loadBackend() {
    const version = ++optionsVersion;
    const backend = backendSelect.value;
    currentBackend = backend;
    optionsReady = false;
    startButton.disabled = true;

    const forge = backend === 'forge';
    const remote = backend === 'external';
    externalMode = null;
    externalOptions = null;
    byId('modelSelect').replaceChildren();
    byId('api-model-id').value = '';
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
    loadSizes(backend, values.width + 'x' + values.height);
    byId('image_count').querySelector('[value="6"]').disabled = !forge;
    byId('image_count').querySelector('[value="6"]').hidden = !forge;
    byId('image_count').value = !forge && values.image_count === '6' ? '1' : (values.image_count || '1');
    byId('qwen-batch-note').hidden = forge || remote;
    byId('transparent_background').checked = !forge && values.transparent_background === true;
    byId('vae_tiling').checked = !forge && values.vae_tiling === true;
    byId('vae_tile_size').value = values.vae_tile_size || '256';
    updateEditing();
    byId('upscale_factor').value = values.upscale_factor || '2';
    updateRanges();

    message(status, '');
    try {
      const data = await request('/options?backend=' + encodeURIComponent(backend));
      if (version !== optionsVersion) return;
      if (remote) { externalOptions = data; externalMode = null; }
      fillSelect('sampler_name', data.samplers, values.sampler_name);
      fillSelect('scheduler', data.schedulers, values.scheduler);
      fillSelect('modelSelect', data.models, remote ? externalChosen[byId('img2img-mode').checked ? 'img2img' : 'txt2img'] : values.modelSelect);
      fillSelect('upscaler_select', data.upscalers || [], values.upscaler_select || 'Lanczos');
      optionsReady = true;
    } catch (error) {
      if (version !== optionsVersion) return;
      message(status, error.message || texts.IMG_ERROR_CAPABILITIES, true);
    } finally {
      if (version === optionsVersion) {
        startButton.disabled = !optionsReady || generating || preparing;
        byId('image_count').disabled = !optionsReady || generating || preparing;
        updateEditing();
      }
    }
  }

  function showImage(url, annotation = null) {
    imageLoadVersion++;
    if (selectedImage.startsWith('blob:') && selectedImage !== url) {
      URL.revokeObjectURL(selectedImage);
    }
    selectedImage = url;
    selectedAnnotation = annotation;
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
    } else if (payload.backend === 'qwen2') {
      payload.transparent_background = byId('transparent_background').checked;
      payload.vae_tiling = byId('vae_tiling').checked;
      if (payload.vae_tiling) payload.vae_tile_size = Number(byId('vae_tile_size').value);
    }

    payload.mode = upscaling ? 'upscale'
      : byId('img2img-mode').checked ? 'img2img' : 'txt2img';
    if (payload.backend === 'external') {
      payload.model = byId('api-model-id').value.trim();
      payload.api_size = byId('api-size').value;
      payload.api_sizing = byId('api-sizing').value;
      payload.api_ratio = byId('api-ratio').value;
      payload.api_resolution = byId('api-resolution').value;
      payload.api_quality = byId('api-quality').value;
      payload.api_format = byId('api-format').value;
      payload.api_safe_mode = byId('api-safe-mode').value;
      payload.api_advanced = byId('api-advanced').checked;
      if (externalOptions?.profile === 'venice' && payload.api_sizing === 'pixels') {
        [payload.width,payload.height] = byId('api-pixels').value.split('x').map(Number);
      }
    }


    if (upscaling) {
      payload.upscaler = byId('upscaler_select').value;
      payload.upscale_factor = Number(byId('upscale_factor').value);
    }

    if (payload.mode === 'img2img' || upscaling) {
      const multiReference = payload.backend === 'qwen2' &&
        payload.mode === 'img2img' && references.length > 0;
      if (!selectedImage && !multiReference) {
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
        if (multiReference) {
          payload.reference_images = [];
          let totalBytes = 0, totalEncoded = 0;
          for (const ref of references) {
            const encoded = await prepareQwenReference(
              ref.url, payload.width, payload.height
            );
            totalBytes += decodedBytes(encoded);
            totalEncoded += encoded.length;
            if (totalBytes > maxReferenceBytes || totalEncoded > maxReferenceEncoded) {
              throw new Error(texts.IMG_REFERENCE_TOTAL_LIMIT);
            }
            payload.reference_images.push(encoded);
          }
        } else {
          payload.init_image = await imageDataURL(selectedImage);
          if (payload.backend === 'qwen2' && payload.mode === 'img2img') {
            payload.init_image = await prepareQwenReference(
              payload.init_image, payload.width, payload.height
            );
          }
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
    byId('image-progress-box').hidden = upscaling || payload.backend === 'external';
    byId('image-progress').value = 0;
    byId('image-progress-value').textContent = '0%';
    backendSelect.disabled = true;
    byId('image_count').disabled = true;
    byId('imgContainer').setAttribute('aria-busy', 'true');
    const started = performance.now();
    let progressError = '';
    let batchIndex = 0;
    const batchCount = ['qwen2','external'].includes(payload.backend) && !upscaling ? payload.image_count : 1;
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

    if (!upscaling && payload.backend !== 'external') progressTimer = setTimeout(pollProgress, 1200);

    try {
      let data;
      const allImages = [];
      for (batchIndex=0; batchIndex<batchCount; batchIndex++) {
        const part = {...payload};
        if (['qwen2','external'].includes(payload.backend) && !upscaling) {
          part.image_count=1;
          // Increment an explicit seed; -1 remains independently random for each image.
          if (part.seed >= 0) part.seed=(part.seed+batchIndex)%(payload.backend === 'external' ? 1000000000 : 2147483648);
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

  const apiSettings = byId('image-api-settings');
  if (apiSettings) {
    const target = byId('image-api-settings-status');
    const profile = byId('image-api-profile');
    profile.addEventListener('change', () => {
      const url = byId('image-api-url');
      if (['https://api.venice.ai/api/v1','https://api.openai.com/v1'].includes(url.value.trim())) {
        url.value = profile.value === 'venice' ? 'https://api.venice.ai/api/v1' : 'https://api.openai.com/v1';
      }
    });
    async function configure(action) {
      if (generating || preparing || (action === 'save' && !apiSettings.reportValidity())) return;
      const buttons = [...apiSettings.querySelectorAll('button')];
      buttons.forEach(button => { button.disabled = true; });
      message(target,texts.IMG_SERVER_WORKING);
      try {
        const body = {action,csrf_token:document.querySelector('meta[name="csrf-token"]').content};
        if (action === 'save') body.settings = {
          profile: profile.value, url:byId('image-api-url').value,
          api_key:byId('image-api-key').value, clear_key:byId('image-api-clear-key').checked,
          timeout:Number(byId('image-api-timeout').value), tool_model:byId('image-api-tool-model').value.trim()
        };
        const data = await request('/externalsettings',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(body)});
        if (action === 'save') {
          byId('image-api-key').value = '';
          byId('image-api-clear-key').checked = false;
          byId('image-api-key-state').textContent = data.settings.key_configured ? texts.IMG_API_KEY_SAVED : texts.IMG_API_KEY_EMPTY;
          rememberProfile();profiles.delete('external');externalChosen={txt2img:'',img2img:''};externalMode=null;externalOptions=null;
          backendSelect.value='external';await loadBackend();
          message(target,texts.IMG_API_SAVED);
        } else message(target,texts.IMG_API_TEST_OK);
      } catch(error) { message(target,error.message || texts.IMG_API_ERROR_CONFIG,true); }
      finally { buttons.forEach(button => { button.disabled=false; }); }
    }
    apiSettings.addEventListener('submit',event => {event.preventDefault();configure('save');});
    byId('image-api-test').addEventListener('click',()=>configure('test'));
  }

  document.querySelectorAll('[data-runtime-backend]').forEach(settings => {
    const backend = settings.dataset.runtimeBackend;
    const launch = settings.querySelector('[data-launch-settings]');
    const defaults = launch ? JSON.parse(launch.dataset.defaults) : null;
    const field = name => settings.elements.namedItem(name);
    const input = field('timeout');
    const output = settings.querySelector('output[for="' + input.id + '"]');
    const target = settings.querySelector('.image-runtime-status');
    let saving = false;

    const readLaunch = () => defaults && Object.fromEntries(Object.keys(defaults).map(name => {
      const control = field(name);
      return [name, control.type === 'checkbox' ? control.checked :
        control.type === 'range' ? Number(control.value) : control.value];
    }));
    const setLaunch = values => {
      for (const name of Object.keys(defaults)) {
        const control = field(name);
        if (control.type === 'checkbox') control.checked = values[name];
        else control.value = String(values[name]);
      }
    };
    const sync = () => {
      output.value = input.value;
      if (launch && backend === 'qwen2') {
        launch.querySelector('output').value = String(Number(field('vram_half_gib').value) / 2);
        field('cache_type').disabled = saving || !field('prefix_cache').checked;
      }
    };
    let savedLaunch = readLaunch();
    let savedTimeout = Number(input.value);
    const changed = () => {
      if (!saving) { sync(); message(target, ''); }
    };
    settings.addEventListener('input', changed);
    settings.addEventListener('change', changed);
    settings.querySelector('.image-runtime-reset').addEventListener('click', () => {
      if (saving) return;
      if (defaults) setLaunch(defaults);
      input.value = input.dataset.default;
      sync();
      message(target, '');
    });
    const save = payload => request('/server', {
      method: 'POST',
      headers: {'Content-Type': 'application/json'},
      body: JSON.stringify({
        csrf_token: document.querySelector('meta[name="csrf-token"]').content,
        backend,
        ...payload
      })
    });
    settings.addEventListener('submit', async event => {
      event.preventDefault();
      if (saving) return;
      const values = readLaunch();
      const timeout = Number(input.value);
      const launchChanged = JSON.stringify(values) !== JSON.stringify(savedLaunch);
      const timeoutChanged = timeout !== savedTimeout;
      if (!launchChanged && !timeoutChanged) {
        message(target, texts.IMG_SETTINGS_NO_CHANGES);
        return;
      }

      const controls = [...settings.elements].filter(control => control.matches('input, select, button'));
      const originalDisabled = controls.map(control => control.disabled);
      saving = true;
      controls.forEach(control => { control.disabled = true; });
      message(target, texts.IMG_SERVER_WORKING);
      const results = [];
      let hadError = false;
      try {
        // Launch and timeout use separate stores. Attempt both changed groups,
        // retain successful saves, and retry only the failed group next time.
        if (launchChanged) {
          try {
            const data = await save({
              action: backend === 'qwen2' ? 'save-qwen-launch' : 'save-forge-launch',
              settings: values
            });
            setLaunch(data.settings);
            savedLaunch = readLaunch();
            results.push(texts.IMG_LAUNCH_SETTINGS + ': ' + data.message);
          } catch (error) {
            hadError = true;
            results.push(texts.IMG_LAUNCH_SETTINGS + ': ' + (error.message ||
              (backend === 'qwen2' ? texts.IMG_LAUNCH_ERROR : texts.IMG_FORGE_LAUNCH_ERROR)));
          }
        }
        if (timeoutChanged) {
          try {
            const data = await save({action: 'save-timeout', timeout});
            input.value = String(data.timeout);
            savedTimeout = Number(input.value);
            results.push(texts.IMG_RUNTIME_SETTINGS + ': ' + data.message);
          } catch (error) {
            hadError = true;
            results.push(texts.IMG_RUNTIME_SETTINGS + ': ' + (error.message || texts.IMG_SERVER_CONTROL_ERROR));
          }
        }
        message(target, results.join(' · '), hadError);
      } finally {
        saving = false;
        controls.forEach((control, index) => { control.disabled = originalDisabled[index]; });
        sync();
      }
    });
    sync();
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
