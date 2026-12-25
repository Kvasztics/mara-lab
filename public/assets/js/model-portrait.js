document.addEventListener('DOMContentLoaded', () => {
    const modal=document.getElementById('modelImageModal');
    const button=document.getElementById('model-portrait-upload');
    const input=document.getElementById('model-portrait-file');
    const status=document.getElementById('model-portrait-status');
    if (!modal || !button || !input || !status) return;
    let busy=false;
    const grid=modal.querySelector('.main-gallery-grid');
    const choose=image=>{if(image)loadGalleryImage(image.dataset.portraitUrl);};
    grid.addEventListener('click',event=>{if(!event.target.closest('[data-portrait-delete]'))choose(event.target.closest('img[data-portrait-url]'));});
    grid.addEventListener('keydown',event=>{if((event.key==='Enter'||event.key===' ')&&event.target.matches('img[data-portrait-url]')){event.preventDefault();choose(event.target);}});
    function deleteButton(filename) {
        const remove=document.createElement('button');remove.type='button';remove.className='gallery-delete-btn';remove.dataset.portraitDelete=filename;
        remove.textContent='×';remove.title=status.dataset.delete;remove.setAttribute('aria-label',status.dataset.delete);return remove;
    }
    grid.addEventListener('click',async event=>{
        const remove=event.target.closest('[data-portrait-delete]');
        if(!remove||busy)return;
        event.preventDefault();event.stopPropagation();
        if(!window.confirm(status.dataset.deleteConfirm))return;
        busy=true;remove.disabled=true;
        try {
            const body=new FormData();body.set('filename',remove.dataset.portraitDelete);body.set('token',status.dataset.token);
            const send=typeof chatFetch==='function'?chatFetch:fetch;
            const response=await send('/model_ajax/deleteportrait',{method:'POST',body});const result=await response.json();
            if(!response.ok||!result.success)throw new Error(result.error||status.dataset.deleteError);
            if(document.getElementById('hidden-image-input')?.value===remove.dataset.portraitDelete)loadGalleryImage(result.fallback);
            remove.closest('.gallery-item-wrapper').remove();status.textContent='';
        } catch(error) {status.textContent=error.message||status.dataset.deleteError;}
        finally {busy=false;remove.disabled=false;}
    });

    button.addEventListener('click',()=>{if(!busy)input.click();});
    input.addEventListener('change',async()=>{
        const file=input.files?.[0];
        if (!file || busy) return;
        if (file.size<1 || file.size>10*1024*1024) {status.textContent=status.dataset.limit;input.value='';return;}
        busy=true;button.disabled=input.disabled=true;status.textContent=status.dataset.uploading;
        const controller=new AbortController();const timer=setTimeout(()=>controller.abort(),60000);
        try {
            const body=new FormData();body.set('image',file);body.set('token',status.dataset.token);body.set('model_id',status.dataset.modelId);
            const send=typeof chatFetch==='function'?chatFetch:fetch;
            const response=await send('/model_ajax/uploadportrait',{method:'POST',body,signal:controller.signal});
            const data=await response.json();
            if (!response.ok || !data.success) throw new Error(data.error||status.dataset.error);
            if (typeof data.filename!=='string' || !/^portrait_\d+_[a-f0-9]{32}\.(png|jpg|webp)$/.test(data.filename) || typeof data.url!=='string') throw new Error(status.dataset.error);
            const grid=modal.querySelector('.main-gallery-grid');
            const wrapper=document.createElement('div');wrapper.className='gallery-item-wrapper';
            const image=document.createElement('img');image.src=data.url;image.dataset.portraitUrl=data.url;image.alt=file.name;image.tabIndex=0;
            wrapper.append(image,deleteButton(data.filename));grid.prepend(wrapper);loadGalleryImage(data.url);
            modal.querySelector('.image-modal-body').scrollTop=0;
            status.textContent=status.dataset.success;
        } catch (error) {status.textContent=error.name==='AbortError'?status.dataset.error:(error.message||status.dataset.error);}
        finally {clearTimeout(timer);busy=false;button.disabled=input.disabled=false;input.value='';}
    });
});
