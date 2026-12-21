const fs = require('fs');
const assert = require('assert');
const {JSDOM} = require('jsdom');
const path = require('path');
(async () => {
  const dom = new JSDOM(fs.readFileSync(process.argv[2], 'utf8'), {
    url:'http://mara.test/image/view',runScripts:'outside-only',pretendToBeVisual:true
  });
  const w = dom.window, d = w.document, el = id => d.getElementById(id);
  const pause = () => new Promise(resolve => setTimeout(resolve, 40));
  const sources = new Map(), revoked = [], exports = [], generated = [], generationDraws = [];
  let serial = 0, mode = 'normal', pendingEncode = null, available = true;
  w.URL.createObjectURL = blob => {
    const url = 'blob:http://mara.test/' + (++serial);
    sources.set(url,blob);return url;
  };
  w.URL.revokeObjectURL = url => {revoked.push(url);sources.delete(url);};
  w.HTMLDialogElement.prototype.showModal = function(){this.open=true;};
  w.HTMLDialogElement.prototype.close = function(){this.open=false;this.dispatchEvent(new w.Event('close'));};
  w.Image = class {
    set src(url) {
      this.source = url;
      const blob = sources.get(url);
      this.marker = blob?.fixtureMarker || blob?.name || 'server-image';
      this.naturalWidth = blob?.fixtureWidth || 1200;
      this.naturalHeight = blob?.fixtureHeight || 900;
      setTimeout(()=>this.onload(),0);
    }
  };
  const clone = obj => JSON.parse(JSON.stringify(obj, (_, value) => typeof value === 'number' ? Math.round(value * 1e6) / 1e6 : value));
  // Recording canvas mock: preserves source/layer provenance, path geometry,
  // compositing mode, opacity, fill/stroke and original-pixel transforms.
  w.HTMLCanvasElement.prototype.getContext = function() {
    if (this.recording) return this.recording;
    const canvas = this;
    const stack = [];
    let pathData = [];
    const ctx = {
      globalAlpha:1,globalCompositeOperation:'source-over',strokeStyle:'#000',
      fillStyle:'#000',lineWidth:1,font:'',textBaseline:'alphabetic',transform:[1,1],
      clearRect(){canvas.commands=[];},
      setTransform(a,b,c,d){this.transform=[a,d];},
      scale(x,y){this.transform=[this.transform[0]*x,this.transform[1]*y];},
      save(){stack.push(Object.fromEntries(['globalAlpha','globalCompositeOperation','strokeStyle','fillStyle','lineWidth','font','textBaseline','transform'].map(k=>[k,this[k]])));},
      restore(){Object.assign(this,stack.pop());},
      drawImage(input,...args){
        canvas.commands ??= [];
        canvas.commands.push(input instanceof w.HTMLCanvasElement
          ? {kind:'layer',args,commands:clone(input.commands||[])}
          : {kind:'base',marker:input.marker,args});
        canvas.lastInput=input.marker;
      },
      fillRect(){},strokeRect(){},
      beginPath(){pathData=[];},
      moveTo(...p){pathData.push(['move',...p]);},
      lineTo(...p){pathData.push(['line',...p]);},
      arc(...p){pathData.push(['arc',...p]);},
      ellipse(...p){pathData.push(['ellipse',...p]);},
      rect(...p){pathData.push(['rect',...p]);},
      record(kind,data){canvas.commands??=[];canvas.commands.push({
        kind,data:clone(data),mode:this.globalCompositeOperation,alpha:this.globalAlpha,
        color:kind==='stroke'?this.strokeStyle:this.fillStyle,width:this.lineWidth,font:this.font,
        transform:clone(this.transform)
      });},
      stroke(){this.record('stroke',pathData);},
      fill(){this.record('fill',pathData);},
      fillText(text,x,y){this.record('text',[text,x,y]);}
    };
    this.recording=ctx;this.commands=[];return ctx;
  };
  w.HTMLCanvasElement.prototype.toBlob = function(callback,type) {
    exports.push({width:this.width,height:this.height,type,commands:clone(this.commands||[])});
    const blob = mode==='null' ? null : new w.Blob([mode==='large'
      ? new Uint8Array(10*1024*1024+1) : 'annotated'],{type});
    if (blob) {
      blob.fixtureWidth=this.width;blob.fixtureHeight=this.height;
      blob.fixtureMarker='annotated:'+exports.length;
    }
    if(mode==='hold')pendingEncode=()=>callback(blob);
    else setTimeout(()=>callback(blob),0);
  };
  w.HTMLCanvasElement.prototype.toDataURL = function() {
    generationDraws.push({marker:this.lastInput,width:this.width,height:this.height});
    return 'data:image/png;base64,'+w.btoa(this.lastInput||'missing');
  };
  w.fetch = async (url,options={})=>{
    const u=new URL(url,w.location.href);
    if(u.protocol==='blob:'||u.pathname.startsWith('/genimages/')) {
      const blob=sources.get(url)||new w.Blob(['saved'],{type:'image/png'});
      return {ok:true,blob:async()=>blob};
    }
    const p=u.pathname.split('/').pop();let result;
    if(p==='options') {
      if(!available)return {ok:false,status:503,json:async()=>({success:false,error:'Backend offline'})};
      result={samplers:['Euler'],schedulers:[],models:[],upscalers:[]};
    } else if(p==='generate'){
      generated.push(JSON.parse(options.body));
      result={images:['http://mara.test/genimages/result.png'],seed:1};
    } else if(p==='progress')result={active:false};
    else throw Error('Unexpected request: '+p);
    return {ok:true,status:200,json:async()=>({success:true,...result})};
  };
  w.eval(fs.readFileSync(path.join(__dirname,'../../public/assets/js/image.js'),'utf8'));
  await pause();await pause();
  const canvas=el('image-mark-canvas'),dialog=el('image-mark-dialog');
  canvas.getBoundingClientRect=()=>({left:10,top:20,width:canvas.width/2,height:canvas.height/2});
  const pointer=(kind,x,y,id=1)=>{
    const b=canvas.getBoundingClientRect();
    const event=new w.MouseEvent(kind,{bubbles:true,cancelable:true,button:0,
      clientX:b.left+x/1200*b.width,clientY:b.top+y/900*b.height});
    Object.defineProperty(event,'pointerId',{value:id});canvas.dispatchEvent(event);
  };
  const drag=(x1,y1,x2,y2,cancel=false)=>{
    pointer('pointerdown',x1,y1);pointer('pointermove',x2,y2);
    pointer(cancel?'pointercancel':'pointerup',x2,y2);
  };
  const click=(x,y)=>{pointer('pointerdown',x,y);pointer('pointerup',x,y);};
  const tool=name=>dialog.querySelector('[data-mark-tool="'+name+'"]').click();
  const param=(name,value)=>{el('image-mark-'+name).value=value;el('image-mark-'+name).dispatchEvent(new w.Event('input'));};
  const color=value=>dialog.querySelector('[data-mark-color="'+value+'"]').click();
  const upload=async(id,files)=>{
    Object.defineProperty(el(id),'files',{value:files,configurable:true});
    el(id).dispatchEvent(new w.Event('change'));await pause();
  };
  const file=name=>new w.File(['original image'],name,{type:'image/png'});
  const open=async button=>{button.click();await pause();assert(dialog.open);};
  const backend=async value=>{el('image-backend').value=value;el('image-backend').dispatchEvent(new w.Event('change'));await pause();};
  const cards=()=>[...el('qwen-reference-list').children];
  const apply=async()=>{el('image-mark-apply').click();await pause();assert(!dialog.open);};
  const visibleOps=()=>canvas.commands.at(-1)?.kind==='layer'?canvas.commands.at(-1).commands:[];
  assert(el('image-mark-open').hidden);
  await upload('image-upload',[file('original.png')]);
  const original=el('result-image').getAttribute('src');
  await open(el('image-mark-open'));
  assert(el('startBtn').disabled && el('image-backend').disabled);
  assert(el('image-mark-undo').disabled && el('image-mark-redo').disabled);
  color('#168bff');param('width',12);param('opacity',45);
  drag(100,120,300,320);
  assert.equal(visibleOps().length,1);
  assert.deepEqual(visibleOps()[0].data,[['move',100,120],['line',300,320]]);
  assert.equal(visibleOps()[0].color,'#168bff');assert.equal(visibleOps()[0].alpha,.45);
  assert.equal(visibleOps()[0].width,12);
  tool('ellipse');color('#ff0000');param('opacity',100);
  drag(600,500,400,300);
  assert.deepEqual(visibleOps()[1].data[0].slice(0,5),['ellipse',500,400,100,100]);
  tool('rect');el('image-mark-fill').checked=true;drag(30,40,130,140);
  assert.equal(visibleOps()[2].kind,'fill');
  assert.deepEqual(visibleOps()[2].data,[['rect',30,40,100,100]]);
  tool('arrow');drag(500,500,800,550);
  assert.equal(visibleOps()[3].data.length,6);
  tool('text');click(400,200);
  assert(el('image-mark-status').classList.contains('error'));
  param('text','A');param('font',48);click(400,200);
  assert.deepEqual(visibleOps()[4].data,['A',400,200]);assert(visibleOps()[4].font.includes('48px'));
  tool('eraser');param('width',20);drag(100,120,150,170);
  assert.equal(visibleOps()[5].mode,'destination-out');
  assert.equal(visibleOps()[5].alpha,1);
  drag(10,10,20,20,true);assert.equal(visibleOps().length,6);
  el('image-mark-undo').click();assert.equal(visibleOps().length,5);
  dialog.dispatchEvent(new w.KeyboardEvent('keydown',{key:'z',ctrlKey:true,shiftKey:true,bubbles:true,cancelable:true}));
  assert.equal(visibleOps().length,6);
  el('image-mark-clear').click();assert.equal(visibleOps().length,0);
  el('image-mark-undo').click();assert.equal(visibleOps().length,6);
  el('image-mark-visible').click();assert.equal(visibleOps().length,0);
  drag(1,1,100,100);assert.equal(visibleOps().length,0);
  mode='null';el('image-mark-apply').click();await pause();
  assert(dialog.open);assert(el('image-mark-status').classList.contains('error'));
  assert.equal(el('result-image').getAttribute('src'),original);
  mode='large';el('image-mark-apply').click();await pause();
  assert(dialog.open);assert.equal(el('result-image').getAttribute('src'),original);
  mode='hold';el('image-mark-apply').click();
  assert(el('image-mark-cancel').disabled);
  dialog.dispatchEvent(new w.Event('cancel',{cancelable:true}));assert(dialog.open);
  pendingEncode();await pause();assert(!dialog.open);
  const mainMarked=el('result-image').getAttribute('src');
  assert.notEqual(mainMarked,original);assert(revoked.includes(original));
  const output=exports.at(-1);
  assert.equal(output.type,'image/png');assert.equal(output.width,1200);assert.equal(output.height,900);
  assert.equal(output.commands[0].marker,'original.png');
  assert.equal(output.commands[1].commands.length,6);
  assert(output.commands[1].commands.every(op=>op.transform[0]===1&&op.transform[1]===1));
  assert.equal(output.commands[1].commands[5].mode,'destination-out');
  // Reopen from unmarked original, undo/redo survives apply, cancel is atomic.
  await open(el('image-mark-open'));
  assert.equal(canvas.commands[0].marker,'original.png');assert.equal(visibleOps().length,6);
  el('image-mark-undo').click();assert.equal(visibleOps().length,5);
  el('image-mark-cancel').click();assert.equal(el('result-image').getAttribute('src'),mainMarked);
  await open(el('image-mark-open'));assert.equal(visibleOps().length,6);
  el('image-mark-clear').click();mode='normal';await apply();
  assert.equal(exports.at(-1).commands.length,1);assert.equal(exports.at(-1).commands[0].marker,'original.png');
  // Add main copy to list (including its undoable annotations); mark only second ref.
  el('img2img-mode').checked=true;el('img2img-mode').dispatchEvent(new w.Event('change'));
  el('qwen-reference-current').click();await pause();
  await upload('qwen-reference-files',[file('b.png')]);
  const urls=cards().map(c=>c.querySelector('img').getAttribute('src'));
  await open(cards()[0].querySelector('.reference-mark'));
  assert.equal(canvas.commands[0].marker,'original.png');
  assert.equal(visibleOps().length,0);assert(!el('image-mark-undo').disabled);
  el('image-mark-cancel').click();
  await open(cards()[1].querySelector('.reference-mark'));
  tool('ellipse');el('image-mark-fill').checked=false;drag(200,150,600,450);await apply();
  const markedUrls=cards().map(c=>c.querySelector('img').getAttribute('src'));
  assert.equal(markedUrls[0],urls[0]);assert.notEqual(markedUrls[1],urls[1]);
  assert(revoked.includes(urls[1]));assert(!revoked.includes(urls[0]));
  const refMarker=sources.get(markedUrls[1]).fixtureMarker;
  const firstMarker=sources.get(markedUrls[0]).fixtureMarker;
  assert.notEqual(el('result-image').getAttribute('src'),markedUrls[1]);
  el('prompt').value='Make the circled object blue';el('image_count').value='2';
  el('image-form').dispatchEvent(new w.Event('submit',{bubbles:true,cancelable:true}));
  await pause();await pause();
  assert.equal(generated.length,2);
  const expected=[firstMarker,refMarker].map(x=>'data:image/png;base64,'+w.btoa(x));
  assert(generated.every(g=>JSON.stringify(g.reference_images)===JSON.stringify(expected)));
  assert.equal(generationDraws[1].marker,refMarker);
  // Crop explicitly starts a new base from the shown, annotated working copy.
  cards()[1].querySelector('.reference-crop').click();await pause();
  assert(el('image-crop-dialog').open);assert(!el('image-crop-mark-note').hidden);
  el('image-crop-w').value='600';el('image-crop-w').dispatchEvent(new w.Event('change'));
  el('image-crop-apply').click();await pause();
  assert(!el('image-crop-dialog').open);
  await open(cards()[1].querySelector('.reference-mark'));
  assert.equal(visibleOps().length,0);
  el('image-mark-cancel').click();
  // Backend switch hides Qwen-only actions, and editing works without model connectivity.
  available=false;await backend('forge');assert(el('image-mark-open').hidden);
  await backend('qwen2');assert(!el('image-mark-open').hidden);assert(!el('image-mark-open').disabled);
  await open(el('image-mark-open'));dialog.dispatchEvent(new w.Event('cancel',{cancelable:true}));
  assert(!dialog.open);assert(el('startBtn').disabled);
  await open(el('image-mark-open'));
  tool('pen');
  for(let i=0;i<121;i++)click(10+i,20);
  assert.equal(visibleOps().length,120);
  assert(el('image-mark-status').classList.contains('error'));
  el('image-mark-clear').click();assert.equal(visibleOps().length,0);
  el('image-mark-undo').click();assert.equal(visibleOps().length,120);
  el('image-mark-cancel').click();
  w.close();
  console.log('Visual annotation UI: all tools, colors, opacity, eraser layer, history, cancel, PNG, visibility, re-edit, reference batches, crop and backend isolation: PASS');
})().catch(err=>{console.error(err);process.exit(1);});
