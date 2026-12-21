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
  const sources = new Map(), revoked = [], exports = [], generated = [], generationDraws = [];
  let serial = 0, exportMode = 'normal', pendingEncode = null, available = true;
  w.URL.createObjectURL = blob => {
    const url = 'blob:http://mara.test/' + (++serial);
    sources.set(url, blob);
    return url;
  };
  w.URL.revokeObjectURL = url => { revoked.push(url); sources.delete(url); };
  w.HTMLDialogElement.prototype.showModal = function() { this.open = true; };
  w.HTMLDialogElement.prototype.close = function() {
    this.open = false; this.dispatchEvent(new w.Event('close'));
  };
  w.Image = class {
    set src(url) {
      this.source = url;
      const blob = sources.get(url);
      this.naturalWidth = blob?.fixtureWidth || 1200;
      this.naturalHeight = blob?.fixtureHeight || 900;
      setTimeout(() => this.onload(), 0);
    }
  };
  const ctxNoop = () => {};
  w.HTMLCanvasElement.prototype.getContext = function() {
    return {
      drawImage: (input, ...args) => { this.lastDraw = {input, args}; },
      clearRect:ctxNoop, fillRect:ctxNoop, strokeRect:ctxNoop,
      beginPath:ctxNoop, moveTo:ctxNoop, lineTo:ctxNoop, stroke:ctxNoop
    };
  };
  w.HTMLCanvasElement.prototype.toBlob = function(callback, type) {
    const {input, args} = this.lastDraw;
    exports.push({args, width:this.width, height:this.height, type, source:input.source});
    const blob = exportMode === 'null' ? null :
      new w.Blob([exportMode === 'large' ? new Uint8Array(10*1024*1024+1) : 'crop'],{type});
    if (blob) {
      blob.fixtureWidth = this.width; blob.fixtureHeight = this.height;
      blob.fixtureMarker = 'crop:' + this.width + 'x' + this.height;
    }
    if (exportMode === 'hold') pendingEncode = () => callback(blob);
    else setTimeout(() => callback(blob), 0);
  };
  w.HTMLCanvasElement.prototype.toDataURL = function() {
    const {input, args} = this.lastDraw;
    const blob = sources.get(input.source);
    const marker = blob?.fixtureMarker || blob?.name || 'single';
    generationDraws.push({marker,args,width:this.width,height:this.height});
    return 'data:image/png;base64,' + w.btoa(marker);
  };
  w.fetch = async (url, options = {}) => {
    const u = new URL(url, w.location.href);
    if (u.protocol === 'blob:' || u.pathname.startsWith('/genimages/')) {
      const blob = sources.get(url) || new w.Blob(['saved'],{type:'image/png'});
      return {ok:true,blob:async()=>blob};
    }
    const p = u.pathname.split('/').pop();
    let result;
    if (p === 'options') {
      if (!available) return {ok:false,status:503,json:async()=>({success:false,error:'Backend offline'})};
      result = {samplers:['Euler'],schedulers:[],models:[],upscalers:[]};
    } else if (p === 'generate') {
      generated.push(JSON.parse(options.body));
      result = {images:['http://mara.test/genimages/result.png'],seed:1};
    } else if (p === 'progress') result = {active:false};
    else throw Error('Unexpected request: ' + p);
    return {ok:true,status:200,json:async()=>({success:true,...result})};
  };
  w.eval(fs.readFileSync(path.join(__dirname, '../../public/assets/js/image.js'),'utf8'));
  await pause(); await pause();
  const canvas = el('image-crop-canvas'), dialog = el('image-crop-dialog');
  // Simulate responsive canvas at half its intrinsic display resolution.
  canvas.getBoundingClientRect = () => ({
    left:10,top:20,width:canvas.width/2,height:canvas.height/2,
    right:10+canvas.width/2,bottom:20+canvas.height/2
  });
  const coords = () => ['x','y','w','h'].map(k => Number(el('image-crop-'+k).value));
  const field = (k,v) => {el('image-crop-'+k).value = v; el('image-crop-'+k).dispatchEvent(new w.Event('change'));};
  const ratio = value => {el('image-crop-ratio').value=value; el('image-crop-ratio').dispatchEvent(new w.Event('change'));};
  const pointer = (kind,x,y,id=1) => {
    const bounds = canvas.getBoundingClientRect();
    const event = new w.MouseEvent(kind,{bubbles:true,cancelable:true,button:0,
      clientX:bounds.left+x/1200*bounds.width,clientY:bounds.top+y/900*bounds.height});
    Object.defineProperty(event,'pointerId',{value:id});
    canvas.dispatchEvent(event);
  };
  const drag = (x1,y1,x2,y2,cancel=false) => {
    pointer('pointerdown',x1,y1);pointer('pointermove',x2,y2);
    pointer(cancel?'pointercancel':'pointerup',x2,y2);
  };
  const file = name => new w.File(['original image'],name,{type:'image/png'});
  const upload = async (id,files) => {
    const input=el(id);
    Object.defineProperty(input,'files',{value:files,configurable:true});
    input.dispatchEvent(new w.Event('change'));await pause();
  };
  const cards = () => [...el('qwen-reference-list').children];
  const backend = async value => {
    el('image-backend').value=value;el('image-backend').dispatchEvent(new w.Event('change'));await pause();
  };
  const open = async button => {button.click();await pause();assert(dialog.open);};
  const close = () => el('image-crop-cancel').click();
  assert(el('image-crop-open').hidden);
  assert(el('image-crop-open').disabled);
  await upload('image-upload',[file('original.png')]);
  const original=el('result-image').getAttribute('src');
  assert(!el('image-crop-open').hidden);
  await open(el('image-crop-open'));
  assert.deepEqual(coords(),[0,0,1200,900]);
  assert(el('startBtn').disabled && el('image-backend').disabled);
  drag(200,150,800,600);
  assert.deepEqual(coords(),[200,150,600,450]);
  drag(500,350,600,400);
  assert.deepEqual(coords(),[300,200,600,450]);
  drag(0,0,150,150,true);
  assert.deepEqual(coords(),[300,200,600,450]);
  drag(900,650,1100,800);
  assert.deepEqual(coords(),[300,200,800,600]);
  field('x',-10);field('y',10000);
  assert.deepEqual(coords(),[0,300,800,600]);
  field('w',12345);field('h',0);
  assert.deepEqual(coords(),[0,300,1200,1]);
  ratio('1:1');assert.deepEqual(coords(),[150,0,900,900]);
  field('w',400);assert.deepEqual(coords(),[150,0,400,400]);
  field('h',300);assert.deepEqual(coords(),[150,0,300,300]);
  drag(150,0,200,50);
  assert.deepEqual(coords(),[200,50,250,250]);
  ratio('free');assert.deepEqual(coords(),[0,0,1200,900]);
  close();assert(!dialog.open);
  assert.equal(el('result-image').getAttribute('src'),original);
  assert.equal(exports.length,0);
  assert(!revoked.includes(original));
  // Generation aspect ratio and a real pixel crop. Encoder failures do not replace the source.
  el('image_size').value='832x1216';el('image_size').dispatchEvent(new w.Event('change'));
  await open(el('image-crop-open'));ratio('output');
  assert.equal(coords()[2]*1216,coords()[3]*832);
  ratio('free');
  field('w',400);field('h',300);field('x',50);field('y',100);
  exportMode='null';el('image-crop-apply').click();await pause();
  assert(dialog.open);assert(el('image-crop-status').classList.contains('error'));
  assert.equal(el('result-image').getAttribute('src'),original);
  exportMode='large';el('image-crop-apply').click();await pause();
  assert(dialog.open);assert(el('image-crop-status').classList.contains('error'));
  exportMode='hold';el('image-crop-apply').click();
  assert(el('image-crop-cancel').disabled);
  dialog.dispatchEvent(new w.Event('cancel',{cancelable:true}));
  assert(dialog.open);
  pendingEncode();await pause();
  assert(!dialog.open);
  const mainCrop=el('result-image').getAttribute('src');
  assert.notEqual(mainCrop,original);
  assert(revoked.includes(original));
  assert.deepEqual(exports.at(-1),{args:[50,100,400,300,0,0,400,300],width:400,height:300,type:'image/png',source:original});
  assert.equal(el('image-download').getAttribute('href'),mainCrop);
  // Crop reference 2 directly without modifying reference 1; order remains stable.
  el('img2img-mode').checked=true;el('img2img-mode').dispatchEvent(new w.Event('change'));
  await upload('qwen-reference-files',[file('a.png'),file('b.png')]);
  const urls=cards().map(c=>c.querySelector('img').getAttribute('src'));
  await open(cards()[1].querySelector('.reference-crop'));
  field('w',600);field('h',600);field('x',300);field('y',150);
  exportMode='normal';el('image-crop-apply').click();await pause();
  const refUrls=cards().map(c=>c.querySelector('img').getAttribute('src'));
  assert.equal(refUrls[0],urls[0]);assert.notEqual(refUrls[1],urls[1]);
  assert(revoked.includes(urls[1]));assert(!revoked.includes(urls[0]));
  const refPreview=el('result-image').getAttribute('src');
  assert.notEqual(refPreview,refUrls[1]);
  assert.equal(cards()[1].querySelector('code').textContent,'<image2>');
  el('image_size').value='768x768';el('image_size').dispatchEvent(new w.Event('change'));
  el('prompt').value='Combine images';el('image_count').value='2';
  el('image-form').dispatchEvent(new w.Event('submit',{bubbles:true,cancelable:true}));
  await pause();await pause();
  const expected=['a.png','crop:600x600'].map(s=>'data:image/png;base64,'+w.btoa(s));
  assert.equal(generated.length,2);
  assert(generated.every(g=>JSON.stringify(g.reference_images)===JSON.stringify(expected)));
  assert.equal(generationDraws[1].marker,'crop:600x600');
  assert.deepEqual(generationDraws[1].args,[0,0,600,600,0,0,768,768]);
  assert(revoked.includes(refPreview));assert(!revoked.includes(refUrls[1]));
  // Works offline and with Forge; the crop does not silently alter references.
  available=false;await backend('forge');
  assert(el('startBtn').disabled);assert(!el('image-crop-open').disabled);
  await open(el('image-crop-open'));dialog.dispatchEvent(new w.Event('cancel',{cancelable:true}));
  assert(!dialog.open);
  assert(el('startBtn').disabled);
  assert.equal(cards()[1].querySelector('img').getAttribute('src'),refUrls[1]);
  w.close();
  console.log('Crop UI: responsive pointer geometry, move/resize/cancel, ratios, numeric bounds, PNG export, errors, independent references, batch and offline use: PASS');
})().catch(err=>{console.error(err);process.exit(1);});
