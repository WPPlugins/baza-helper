(function($){
    'use strict';
    var config=window.bazaHelperCacheAdmin||{}, L=config.perf||{};
    function el(tag,cls,text){var n=document.createElement(tag);if(cls)n.className=cls;if(text!=null)n.textContent=text;return n;}
    function badge(status){var b=el('span','baza-helper-perf-badge',L[status]||status);b.dataset.status=status;return b;}
    function span(n,key){return String(L[key]||'%d').replace('%d',n);}
    function age(seconds){
        seconds=Number(seconds);if(!isFinite(seconds))return L.unknown||'';
        if(seconds<=0)return L.none||'0';
        if(seconds<60)return span(seconds,'sec');if(seconds<3600)return span(Math.round(seconds/60),'min');
        if(seconds<86400)return span(Math.round(seconds/3600),'hour');return span(Math.round(seconds/86400),'day');
    }
    function path(url){try{var u=new URL(url);return (u.host!==location.host?u.host:'')+u.pathname;}catch(e){return url;}}
    function section(title){var s=el('section','baza-helper-perf-section');s.append(el('h4',null,title));return s;}
    function check(status,title,detail){
        var row=el('div','baza-helper-perf-check'),body=el('div','baza-helper-perf-body');
        body.append(el('strong',null,title));if(detail)body.append(el('p',null,detail));
        row.append(badge(status),body);return row;
    }
    function render(data){
        var root=document.getElementById('baza-helper-performance-results');root.replaceChildren();root.hidden=true;
        var page=[],files=[];
        Object.entries(data.metrics||{}).forEach(function(e){page.push(['INFO',e[0],String(e[1])]);});
        (data.checks||[]).forEach(function(c){page.push([c.status,c.title,[c.detail,c.guide].filter(Boolean).join(' ')]);});
        (data.assets||[]).forEach(function(a){files.push(a);});
        // A short count first: what needs attention, what is fine.
        var count={};page.concat(files.map(function(a){return [a.cache||'INFO'];})).forEach(function(r){count[r[0]]=(count[r[0]]||0)+1;});
        var bar=el('div','baza-helper-perf-summary');
        ['ERROR','WARNING','PASS','INFO'].forEach(function(k){if(!count[k])return;var chip=el('span','baza-helper-perf-chip');chip.dataset.status=k;chip.append(el('strong',null,String(count[k])),document.createTextNode(' '+(L[k]||k)));bar.append(chip);});
        if(data.mode||data.date)bar.append(el('span','baza-helper-perf-meta',[data.mode,data.date].filter(Boolean).join(', ')));
        if(bar.children.length)root.append(bar);
        if(page.length){var s=section(L.page||'');page.forEach(function(r){s.append(check(r[0],r[1],r[2]));});root.append(s);}
        if(files.length){
            var f=section(L.files||''),table=el('div','baza-helper-perf-files'),head=el('div','baza-helper-perf-file is-head');
            [[L.name,''],[L.file,'baza-helper-perf-path'],[L.cache,'']].forEach(function(h){head.append(el('span',h[1]||null,h[0]||''));});table.append(head);
            files.forEach(function(a){
                var r=el('div','baza-helper-perf-file'),name=el('span','baza-helper-perf-name'),file=el('span','baza-helper-perf-path',path(a.url||'')),cache=el('span','baza-helper-perf-cache');
                name.append(badge(a.cache||'INFO'));name.append(el('strong',null,a.handle||a.type||''));
                file.title=a.url||'';
                cache.textContent=Object.prototype.hasOwnProperty.call(a,'cache_age')?age(a.cache_age):(L.unknown||'');
                r.append(name,file,cache);table.append(r);
            });
            f.append(table);root.append(f);
        }
        root.hidden=!root.children.length;
    }
    $(function(){
        var probe=document.getElementById('baza-helper-performance-probe'),file=document.getElementById('baza-helper-performance-report'),status=document.getElementById('baza-helper-performance-status');if(!probe)return;
        function request(action,data){
            data.set('action',action);data.set('nonce',config.nonce||'');probe.disabled=file.disabled=true;status.textContent=config.performanceChecking||'Checking…';
            $.ajax({url:config.ajaxUrl,type:'POST',data:data,processData:false,contentType:false,timeout:60000}).done(function(response){
                if(!response||!response.success){status.textContent='';if(window.BazaHelperNotice)BazaHelperNotice(response&&response.data&&response.data.message||config.error,true);return;}
                render(response.data);status.textContent='';if(window.BazaHelperNotice)BazaHelperNotice(config.performanceComplete||'Check complete',false);
            }).fail(function(error){status.textContent='';if(window.BazaHelperNotice)BazaHelperNotice(error.responseJSON&&error.responseJSON.data&&error.responseJSON.data.message||config.error,true);}).always(function(){probe.disabled=file.disabled=false;file.value='';});
        }
        // The drop panel (as everywhere in the plugin): a click or Enter chooses the file, a dropped file is taken at once.
        var drop=document.getElementById('baza-helper-performance-drop');
        if(drop){
            drop.addEventListener('click',function(event){if(event.target!==file&&!file.disabled)file.click();});
            file.addEventListener('click',function(event){event.stopPropagation();});
            drop.addEventListener('keydown',function(event){if(event.key==='Enter'||event.key===' '){event.preventDefault();if(!file.disabled)file.click();}});
            ['dragenter','dragover'].forEach(function(name){drop.addEventListener(name,function(event){event.preventDefault();drop.classList.add('is-over');});});
            ['dragleave','drop'].forEach(function(name){drop.addEventListener(name,function(event){event.preventDefault();drop.classList.remove('is-over');});});
            drop.addEventListener('drop',function(event){
                var dropped=event.dataTransfer&&event.dataTransfer.files&&event.dataTransfer.files[0];
                if(!dropped||file.disabled)return;
                try{var transfer=new DataTransfer();transfer.items.add(dropped);file.files=transfer.files;file.dispatchEvent(new Event('change'));}catch(error){/* a browser without DataTransfer keeps the click way */}
            });
        }
        probe.addEventListener('click',function(){var data=new FormData(),url=document.getElementById('baza-helper-performance-url');if(!url.checkValidity()){url.reportValidity();return;}data.set('url',url.value);request('baza_helper_performance_probe',data);});
        file.addEventListener('change',function(){if(!file.files.length)return;var data=new FormData();data.set('report',file.files[0]);request('baza_helper_performance_import',data);});
    });
})(jQuery);
