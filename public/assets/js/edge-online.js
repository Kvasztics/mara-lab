(() => {
    'use strict';
    const node=document.getElementById('edge-tts-i18n');
    if(!node)return;
    const messages=JSON.parse(node.textContent);
    const own=key=>Object.prototype.hasOwnProperty.call(messages,key);
    const text=key=>messages[key] || messages.EDGE_TTS_FAILED;
    let rows=null,pending=null,draft={},audio=null,audioURL=null,playGeneration=0;
    const $=id=>document.getElementById(id);
    const status=key=>{for(const id of ['edge-status','voice-edge-status'])if($(id))$(id).textContent=text(key);};
    const stop=()=>{playGeneration++;if(audio){audio.pause();audio=null;}if(audioURL){URL.revokeObjectURL(audioURL);audioURL=null;}};
    async function request(url, data, binary=false) {
        const body=new FormData();body.set('csrf_token',$('voice-csrf')?.value || '');
        for(const [key,value] of Object.entries(data))body.set(key,value);
        const controller=new AbortController();const timer=setTimeout(()=>controller.abort(),65000);
        try {
            const response=await fetch(url,{method:'POST',body,signal:controller.signal,credentials:'same-origin'});
            if(response.redirected||response.status===401||response.status===403)throw new Error('VOICE_SAVE_REFRESH');
            if(binary&&response.ok&&response.headers.get('Content-Type')?.startsWith('audio/'))return await response.blob();
            const result=await response.json();
            if(!response.ok||!result.success)throw new Error(own(result.error)?result.error:'EDGE_TTS_FAILED');
            return result;
        } finally {clearTimeout(timer);}
    }
    function populate() {
        for(const select of document.querySelectorAll('[data-edge-voices]')) {
            const wanted=select.id==='voice-edge-voice'?(draft.voice || select.value):select.value;
            select.replaceChildren(new Option(text('EDGE_TTS_SELECT'),''));
            for(const row of rows || [])select.append(new Option(`${row.name} · ${row.language} · ${row.gender==='Female'?text('EDGE_TTS_FEMALE'):row.gender==='Male'?text('EDGE_TTS_MALE'):row.gender}`,row.name));
            if(wanted&&!(rows||[]).some(row=>row.name===wanted))select.append(new Option(`${wanted} · ${text('EDGE_TTS_MISSING')}`,wanted));
            select.value=wanted || '';
        }
    }
    async function ensureVoices(refresh=false) {
        if(rows&&!refresh){populate();return rows;}
        if(pending)return pending;
        status('EDGE_TTS_LOADING');
        pending=(async()=>{
            try {
                const result=await request('/main/edgevoices',{});
                rows=result.voices.filter(r=>typeof r.name==='string'&&typeof r.language==='string');
                rows.sort((a,b)=>Number(b.language.startsWith('hu'))-Number(a.language.startsWith('hu')) || a.name.localeCompare(b.name));
                populate();status('EDGE_TTS_READY');return rows;
            } catch(error) {status(own(error.message)?error.message:'EDGE_TTS_FAILED');return [];}
            finally {pending=null;}
        })();
        return pending;
    }
    function loadEditor(params={}) {
        draft={...params};populate();
        for(const field of ['rate','pitch','volume'])for(const suffix of ['','-number'])if($('voice-edge-'+field+suffix))$('voice-edge-'+field+suffix).value=params[field]??(field==='pitch'?0:1);
    }
    function readEditor() {
        const config={voice:$('voice-edge-voice').value};
        if(!config.voice)throw new Error(text('EDGE_TTS_SELECT'));
        for(const field of ['rate','pitch','volume'])config[field]=Number($('voice-edge-'+field).value);
        return config;
    }
    async function preview(params, sample) {
        stop();window.MaraBrowserSpeech?.stop();const token=playGeneration;status('EDGE_TTS_LOADING');
        try {
            const data={text:sample};for(const [key,value] of Object.entries(params))data['parameters['+key+']']=String(value);
            const blob=await request('/main/edgepreview',data,true);
            if(token!==playGeneration)return;
            audioURL=URL.createObjectURL(blob);audio=new Audio(audioURL);
            audio.addEventListener('ended',()=>{if(token===playGeneration){stop();status('EDGE_TTS_READY');}},{once:true});
            audio.addEventListener('error',()=>{if(token===playGeneration){stop();status('EDGE_TTS_FAILED');}},{once:true});
            await audio.play();status('EDGE_TTS_READY');
        } catch(error) {if(token===playGeneration){stop();status(own(error.message)?error.message:'EDGE_TTS_FAILED');}}
    }
    window.MaraEdgeOnline={ensureVoices,loadEditor,readEditor,stop};
    window.addEventListener('pagehide',stop);
    document.addEventListener('DOMContentLoaded',()=>{
        populate();
        $('edge-refresh').addEventListener('click',()=>ensureVoices(true));
        $('voice-edge-refresh').addEventListener('click',()=>ensureVoices(true));
        $('edge-stop').addEventListener('click',stop);
        $('edge-test').addEventListener('click',()=>{const voice=$('edge-preview-voice').value;if(voice)preview({voice},$('edge-preview-text').value);else status('EDGE_TTS_SELECT');});
        $('voice-edge-test').addEventListener('click',()=>{try{preview(readEditor(),$('edge-preview-text').value);}catch(_){status('EDGE_TTS_SELECT');}});
        $('voice-edge-voice').addEventListener('change',()=>{draft.voice=$('voice-edge-voice').value;});
        for(const field of ['rate','pitch','volume']) {
            const range=$('voice-edge-'+field),input=$('voice-edge-'+field+'-number');
            range.addEventListener('input',()=>{input.value=range.value;});input.addEventListener('input',()=>{range.value=input.value;});
        }
        $('edge-create').addEventListener('click',()=>{
            const voice=$('edge-preview-voice').value;
            document.querySelector('[data-tab="voices"]')?.click();$('voice-add').click();
            $('voice-provider').value='edge';$('voice-provider').dispatchEvent(new Event('change'));
            loadEditor(voice?{voice}:{});$('voice-name').value=Array.from(voice||text('EDGE_TTS_ENGINE')).slice(0,32).join('');
        });
    });
})();
