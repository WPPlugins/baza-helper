(function ($) {
    'use strict';
    var cfg = window.bazaHelperSiteTools || {}, inFlight = new Map(), uploader = null;
    function notice(message, error) { if (window.BazaHelperNotice) BazaHelperNotice(message,error); }
    function collect(root) {
        var data=new FormData();
        root.querySelectorAll('[name]').forEach(function(input){if(input.type!=='file'&&!input.disabled&&(input.type!=='checkbox'||input.checked))data.append(input.name,input.value);});
        return data;
    }
    function renderPng(xml) {
        return new Promise(function(resolve,reject){
            var url=URL.createObjectURL(new Blob([xml],{type:'image/svg+xml'})),image=new Image();
            var timer=setTimeout(function(){URL.revokeObjectURL(url);reject(new Error(cfg.rasterError));},15000);
            image.onload=function(){
                clearTimeout(timer);
                try{var canvas=document.createElement('canvas');canvas.width=canvas.height=512;canvas.getContext('2d').drawImage(image,0,0,512,512);canvas.toBlob(function(blob){URL.revokeObjectURL(url);if(blob)resolve(blob);else reject(new Error(cfg.rasterError));},'image/png');}
                catch(error){URL.revokeObjectURL(url);reject(error);}
            };
            image.onerror=function(){clearTimeout(timer);URL.revokeObjectURL(url);reject(new Error(cfg.rasterError));};image.src=url;
        });
    }
    function process(response) {
        if(response&&response.fields){Object.keys(response.fields).forEach(function(name){var input=document.querySelector('[name="'+name+'"]');if(input)input.value=response.fields[name];});}
        if(!response.render_request)return response;
        var render=response.render_request;
        // Only sanitized XML returned by our authorized endpoint reaches the canvas.
        return $.when(Promise.all([renderPng(render.light),renderPng(render.dark)])).then(function(blobs){
            var data=new FormData();data.set('svg_token',render.token);data.set('svg_light_png',blobs[0],'light.png');data.set('svg_dark_png',blobs[1],'dark.png');
            return request('baza_helper_favicon_upload',data);
        });
    }
    function request(action,values) {
        var data=values||new FormData();data.set('action',action);data.set('nonce',cfg.nonce||'');
        return $.ajax({url:cfg.ajaxUrl,type:'POST',timeout:120000,data:data,processData:false,contentType:false}).then(function(response){
            return response&&response.success?process(response.data):$.Deferred().reject({responseJSON:response}).promise();
        });
    }
    // A failed request says why: the server's own message, else the HTTP status and the start of what the server answered (a PHP warning, a firewall page), so "Request failed." is never the whole story.
    function describe(error){
        if(error&&error.responseJSON&&error.responseJSON.data&&error.responseJSON.data.message)return error.responseJSON.data.message;
        if(error&&error.message)return error.message;
        var status=error&&typeof error.status==='number'?error.status:null,text='';
        if(error&&typeof error.responseText==='string')text=error.responseText.replace(/<[^>]*>/g,' ').replace(/\s+/g,' ').trim().slice(0,140);
        return (cfg.error||'Request failed.')+(status!==null?' ('+(status===0?'no answer from the server':'HTTP '+status)+(text?': '+text:'')+')':'');
    }
    function fail(error){notice(describe(error),true);}
    function gallery(rows){
        var gallery=document.getElementById('baza-helper-icon-gallery');if(!gallery)return;
        gallery.querySelectorAll('[data-icon-group]').forEach(function(group){
            var mode=group.dataset.iconGroup,list=group.querySelector('.baza-helper-icon-preview-grid');list.replaceChildren();
            rows.filter(function(row){return row.theme===mode;}).forEach(function(row){
                var figure=document.createElement('figure'),stage=document.createElement('div'),image=document.createElement('img'),caption=document.createElement('figcaption');
                figure.className='baza-helper-icon-preview-card';stage.className='baza-helper-icon-preview-stage'+(mode==='dark'?' is-dark':'');
                image.src=row.url;image.alt='';image.width=image.height=/^\d+$/.test(row.kind)?Math.min(96,Number(row.kind)):64;image.loading='lazy';stage.append(image);
                var size=document.createElement('strong'),purpose=document.createElement('span'),link=document.createElement('a');size.textContent=row.size;purpose.textContent=row.label;link.textContent=cfg.openFile;link.href=row.url;link.target='_blank';link.rel='noopener noreferrer';caption.append(size,purpose,link);figure.append(stage,caption);list.append(figure);
            });group.hidden=!list.children.length;
        });document.getElementById('baza-helper-icon-preview-empty').hidden=!!rows.length;
    }
    function syncAppearance(root) {
        var recolor=root.querySelector('[name="baza_helper_site_identity[svg_recolor]"]');
        if(recolor)recolor.disabled=root.dataset.iconSvg!=='true';
        ['light','dark'].forEach(function(mode){
            var color=root.querySelector('[name="baza_helper_site_identity[svg_color_'+mode+']"]');
            if(color){color.disabled=!recolor||recolor.disabled||!recolor.checked;var button=color.parentElement.querySelector('button');if(button)button.disabled=color.disabled;var row=color.closest('.baza-helper-field');if(row)row.hidden=color.disabled;}
        });
    }
    function update(response){
        var root=document.querySelector('[data-site-tools-section="site-identity"]');if(!root)return;
        if(uploader&&Object.prototype.hasOwnProperty.call(response,'preview')){uploader.url=response.preview||'';uploader.preview(uploader.url);}
        if(Object.prototype.hasOwnProperty.call(response,'source_is_svg'))root.dataset.iconSvg=response.source_is_svg?'true':'false';
        if(response.settings)Object.entries(response.settings).forEach(function(entry){var input=root.querySelector('[name="baza_helper_site_identity['+entry[0]+']"]');if(input){if(input.type==='checkbox')input.checked=!!entry[1];else input.value=entry[1];}});
        if(response.icons)gallery(response.icons);
        syncAppearance(root);
        document.getElementById('baza-helper-icon-preview-status').textContent=cfg.previewSaved;
    }
    function lockFields(root) {
        var fields=Array.from(root.querySelectorAll('input:not([type=file]),select,textarea')),states=fields.map(function(field){return field.disabled;});
        fields.forEach(function(field){field.disabled=true;});
        return function(){fields.forEach(function(field,index){field.disabled=states[index];});syncAppearance(root);};
    }
    var unlockUpload=null;
    function save(section){
        var root=document.querySelector('[data-site-tools-section="'+section+'"]');if(!root)return;
        if(uploader&&uploader.pending&&section==='site-identity')return uploader.pending;
        if(inFlight.has(section))return inFlight.get(section);
        var invalid=Array.from(root.querySelectorAll('[name]')).find(function(input){return !input.disabled&&input.willValidate&&!input.checkValidity();});
        if(invalid){invalid.reportValidity();return $.Deferred().reject({}).promise();}
        var button=document.querySelector('#baza-helper-settings-form input[type="submit"]');if(button)button.disabled=true;notice(cfg.saving,false);
        var values=collect(root),unlock=section==='site-identity'?lockFields(root):function(){};
        var pending=request(root.dataset.siteToolsAction,values);inFlight.set(section,pending);
        if(section==='site-identity'&&uploader){uploader.input.disabled=uploader.remove.disabled=true;uploader.$root.addClass('is-saving').attr('aria-busy','true');}
        pending.done(function(response){if(section==='site-identity')update(response);notice(response.message||cfg.saved,false);}).fail(fail).always(function(){
            inFlight.delete(section);unlock();if(button)button.disabled=false;
            if(section==='site-identity'&&uploader){uploader.input.disabled=uploader.remove.disabled=false;uploader.$root.removeClass('is-saving').attr('aria-busy','false');}
        });return pending;
    }
    window.BazaHelperSiteTools={save:save};
    $(function(){
        var root=document.querySelector('[data-site-tools-section="site-identity"]');if(!root||!window.BazaHelperMediaUpload)return;
        var inset=root.querySelector('[name="baza_helper_site_identity[icon_padding]"]');if(inset){inset.min=0;inset.max=30;inset.step=1;}
        uploader=BazaHelperMediaUpload.mount(root.querySelector('[data-theme-media-upload="favicon"]'),{
            url:cfg.ajaxUrl,nonce:cfg.nonce,action:'baza_helper_favicon_upload',removeAction:'baza_helper_favicon_remove',field:'favicon',data:function(){return collect(root);},
            accept:function(file){if(inFlight.has('site-identity'))return false;if(!/\.(png|jpe?g|webp|avif|svg)$/i.test(file.name)){notice(cfg.invalidFile,true);return false;}return true;},
            preview:function(response){return response.preview;},process:process,
            before:function(){unlockUpload=lockFields(root);notice(cfg.generating,false);},after:function(){if(unlockUpload)unlockUpload();unlockUpload=null;},success:function(response){update(response);notice(response.message||cfg.saved,false);},error:fail
        });
        syncAppearance(root);
        root.querySelectorAll('[name]').forEach(function(input){if(input.type!=='file')input.addEventListener('change',function(){syncAppearance(root);document.getElementById('baza-helper-icon-preview-status').textContent=cfg.previewPending;});});
    });
})(jQuery);
