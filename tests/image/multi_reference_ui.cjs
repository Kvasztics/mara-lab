const fs = require('fs');
const assert = require('assert');
const {JSDOM} = require('jsdom');
const path = require('path');
(async () => {
  const dom = new JSDOM(fs.readFileSync(process.argv[2], 'utf8'), {
    url: 'http://mara.test/image/view', runScripts: 'outside-only'
  });
  const w = dom.window, d = w.document, el = id => d.getElementById(id);
  const pause = () => new Promise(resolve => setTimeout(resolve, 35));
  const sources = new Map(), revoked = [], generated = [], draws = [];
  let serial = 0, hold = false, finish;
  w.URL.createObjectURL = blob => {
    const url = 'blob:http://mara.test/' + (++serial);
    sources.set(url, blob);
    return url;
  };
  w.URL.revokeObjectURL = url => { revoked.push(url); sources.delete(url); };
  w.Image = class {
    set src(url) {
      this.source = url;
      this.naturalWidth = 1200;
      this.naturalHeight = 900;
      setTimeout(() => {
        if (sources.get(url)?.name === 'broken.png') this.onerror();
        else this.onload();
      }, 0);
    }
  };
  w.HTMLCanvasElement.prototype.getContext = function() {
    return {drawImage: (input, ...args) => {
      const file = sources.get(input.source);
      this.marker = file?.name || 'single';
      draws.push([this.marker, this.width, this.height, ...args]);
    }};
  };
  w.HTMLCanvasElement.prototype.toDataURL = function() {
    return 'data:image/png;base64,' + w.btoa(this.marker);
  };
  w.fetch = async (url, options = {}) => {
    const u = new URL(url, w.location.href);
    if (u.protocol === 'blob:' || u.pathname.startsWith('/genimages/')) {
      const blob = sources.get(url) || new w.Blob(['saved'], {type: 'image/png'});
      return {ok:true, blob:async()=>blob};
    }
    const p = u.pathname.split('/').pop();
    let result;
    if (p === 'options') result = {samplers: ['Euler'], schedulers: [], models: [], upscalers: []};
    else if (p === 'generate') {
      generated.push(JSON.parse(options.body));
      if (hold) await new Promise(resolve => {finish = resolve;});
      result = {images: ['http://mara.test/genimages/result.png'], seed: 1};
    } else if (p === 'progress') result = {active:false};
    else throw Error('Unexpected request: ' + p);
    return {ok:true,status:200,json:async()=>({success:true,...result})};
  };
  w.eval(fs.readFileSync(path.join(__dirname, '../../public/assets/js/image.js'),'utf8'));
  await pause(); await pause();
  const controls = el('qwen-reference-controls');
  const edit = enable => {
    el('img2img-mode').checked = enable;
    el('img2img-mode').dispatchEvent(new w.Event('change'));
  };
  const upload = async files => {
    const input = el('qwen-reference-files');
    Object.defineProperty(input, 'files', {value: files, configurable: true});
    input.dispatchEvent(new w.Event('change'));
    await pause();
  };
  const file = name => new w.File(['image'],name,{type:'image/png'});
  const cards = () => [...el('qwen-reference-list').children];
  const submit = () => el('image-form').dispatchEvent(new w.Event('submit',{cancelable:true,bubbles:true}));
  const backend = async value => {
    el('image-backend').value = value;
    el('image-backend').dispatchEvent(new w.Event('change'));
    await pause();
  };
  assert(controls.hidden); edit(true); assert(!controls.hidden);
  await upload([file('a.png'),file('b.png')]);
  assert.equal(cards().length,2);
  assert.deepEqual(cards().map(c=>c.querySelector('code').textContent),['<image1>','<image2>']);
  assert(cards()[0].querySelector('.reference-order button').disabled);
  assert(!el('qwen-reference-memory').hidden);
  await upload([file('broken.png'),file('c.png')]);
  assert.equal(cards().length,2);
  assert(el('qwen-reference-status').classList.contains('error'));
  await upload([file('c.png'),file('d.png'),file('e.png')]);
  assert.equal(cards().length,2);
  cards()[1].querySelector('.reference-order button').click();
  assert.equal(cards()[0].querySelector('img').title,'b.png');
  cards()[0].querySelector('.reference-preview').click();
  const previewURL = el('result-image').getAttribute('src');
  assert(previewURL.startsWith('blob:'));
  assert.notEqual(previewURL,cards()[0].querySelector('img').getAttribute('src'));
  el('prompt').value='Combine <image1> with <image2>';
  el('image_size').value='768x768'; el('image_size').dispatchEvent(new w.Event('change'));
  el('image_count').value='2';
  hold = true; submit(); await pause();
  assert.equal(generated.length,1);
  assert(el('qwen-reference-clear').disabled);
  assert(cards()[0].querySelector('.reference-preview').disabled);
  hold=false;finish();await pause();await pause();
  assert.equal(generated.length,2);
  const refs=['b.png','a.png'].map(x=>'data:image/png;base64,'+w.btoa(x));
  assert(generated.every(g=>JSON.stringify(g.reference_images)===JSON.stringify(refs) && !('init_image' in g)));
  assert.deepEqual(draws.map(x=>x.slice(0,3)),[['b.png',768,768],['a.png',768,768]]);
  assert(revoked.includes(previewURL));
  assert.equal(cards().length,2);
  // Add a saved result as an independent reference, remove it, switch backends.
  el('qwen-reference-current').click();await pause();
  assert.equal(cards().length,3);
  const removedURL=cards()[2].querySelector('img').getAttribute('src');
  cards()[2].querySelectorAll('.reference-order button')[2].click();
  assert(revoked.includes(removedURL));
  await backend('forge');assert(controls.hidden);
  el('image_count').value='1'; submit(); await pause();await pause();
  assert.equal(generated[2].backend,'forge');assert(!('reference_images' in generated[2]));
  assert(generated[2].init_image);
  await backend('qwen2');assert(!controls.hidden);assert.equal(cards().length,2);
  edit(false);assert(controls.hidden);el('image_count').value='1';submit();await pause();
  assert(!('reference_images' in generated[3])&&!('init_image' in generated[3]));
  edit(true);
  // Force a low aggregate limit through large encoded canvases; no generation.
  const encoder=w.HTMLCanvasElement.prototype.toDataURL;
  w.HTMLCanvasElement.prototype.toDataURL=()=> 'data:image/png;base64,' + 'a'.repeat(7*1024*1024);
  submit();await pause();await pause();
  assert.equal(generated.length,4);assert(el('image-status').classList.contains('error'));
  w.HTMLCanvasElement.prototype.toDataURL=encoder;
  el('qwen-reference-clear').click();assert.equal(cards().length,0);
  submit();await pause();await pause();
  assert.equal(generated.length,5);assert(generated[4].init_image);assert(!('reference_images' in generated[4]));
  assert.equal(sources.size,0);
  w.close();
  console.log('Multi-reference selection, atomic validation, order, independent preview, batch, aggregate cap, Forge isolation, fallback and cleanup: PASS');
})().catch(err=>{console.error(err);process.exit(1);});
