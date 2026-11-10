(function () {
    'use strict';
    const cfg=window.bazaHelperLandingAdmin || {}, form=document.getElementById('baza-helper-landing-manager-form') || document.getElementById('baza-helper-page-seo-panel');if(!form)return;
    const element=(tag,text,props={})=>{const e=document.createElement(tag);if(text)e.textContent=text;Object.assign(e,props);return e;};
    const schemas=cfg.schema || [], scripts=cfg.customScripts || [];
    const fieldSets={WebSite:['name','url'],WebPage:['name','url','description'],Organization:['name','legalName','description','url','logo','image','telephone','email','sameAs'],LocalBusiness:['name','legalName','description','url','logo','image','telephone','email','streetAddress','addressLocality','addressRegion','postalCode','addressCountry','latitude','longitude','openingHours','priceRange','currenciesAccepted','paymentAccepted','sameAs'],ProfessionalService:['name','legalName','description','url','logo','image','telephone','email','streetAddress','addressLocality','addressRegion','postalCode','addressCountry','latitude','longitude','openingHours','priceRange','currenciesAccepted','paymentAccepted','sameAs'],Service:['name','description','url','provider'],Product:['name','description','image','url'],Offer:['price','priceCurrency','url','availability','itemOffered'],Person:['name','description','url','image','sameAs'],ImageObject:['contentUrl','width','height'],VideoObject:['name','description','thumbnailUrl','uploadDate','contentUrl','embedUrl'],FAQPage:[],BreadcrumbList:[]};
    function field(label,name,value,type='text'){
        const row=element('div','',{className:'baza-helper-landing-admin-field baza-helper-field'+(type==='checkbox'?' baza-helper-switch-field':'')});const id='baza-helper-landing-field-'+(++field.counter);row.append(element('label',label,{htmlFor:id}));
        const input=type==='textarea'?element('textarea','',{rows:3}):element('input','',{type});input.id=id;input.name=name;if(type!=='checkbox')input.className='baza-helper-field-input';
        if(type==='checkbox'){input.value='1';input.checked=!!value;}else input.value=value ?? '';
        row.append(input);return {row,input};
    }field.counter=0;
    function renderSchemas(){
        const mount=document.getElementById('baza-helper-landing-schema-builder');if(!mount)return;mount.replaceChildren();
        const labels=cfg.i18n || {};
        schemas.forEach((node,index)=>{
            const wrap=element('fieldset','',{className:'baza-helper-landing-schema-node baza-helper-ui-card'});
            wrap.append(element('legend',(labels.schemaNode || 'Schema node')+' '+(index+1)));
            const prefix='baza_helper_landing_settings[seo][schema]['+index+']';
            const header=element('div','',{className:'baza-helper-landing-schema-node-header'});
            const typeField=field(labels.schemaType || 'Schema type',prefix+'[type]',node.type);
            const type=element('select');type.id=typeField.input.id;type.name=prefix+'[type]';type.className='baza-helper-field-input';
            (cfg.types || []).forEach(name=>type.append(element('option',name,{value:name,selected:node.type===name})));
            typeField.input.replaceWith(type);header.append(typeField.row);
            const remove=element('button','',{type:'button',className:'bbc-button baza-helper-icon-button'});
            remove.setAttribute('aria-label',(labels.removeNode || 'Remove schema node')+' '+(index+1));remove.title=labels.removeNode || 'Remove schema node';
            const glyph=cfg.icons?.close || window.BazaHelperIcons?.close;
            if(glyph)remove.innerHTML=glyph;else remove.textContent=labels.removeNode || 'Remove node';
            remove.addEventListener('click',()=>{schemas.splice(index,1);renderSchemas();const next=mount.querySelectorAll('.baza-helper-landing-schema-node-header button')[Math.min(index,schemas.length-1)];(next || document.getElementById('baza-helper-landing-add-schema')).focus();});header.append(remove);wrap.append(header);
            const controls=element('div','',{className:'baza-helper-ui-card-fields baza-helper-landing-schema-node-controls'});
            const enabled=field(labels.enableNode || 'Enable this node',prefix+'[enabled]',node.enabled,'checkbox');enabled.input.addEventListener('change',()=>node.enabled=enabled.input.checked);controls.append(enabled.row);
            const key=field(labels.stableKey || 'Stable node key (#ID)',prefix+'[key]',node.key || '');key.input.addEventListener('input',()=>node.key=key.input.value);controls.append(key.row);wrap.append(controls);
            const grid=element('div','',{className:'baza-helper-landing-schema-fields'}), note=element('p','',{className:'description baza-helper-landing-schema-note'});wrap.append(grid,note);
            function renderFields(){
                grid.replaceChildren();
                (fieldSets[node.type] || []).forEach(name=>{
                    const label=cfg.fieldLabels?.[name] || name.replace(/([A-Z])/g,' $1').replace(/^./,letter=>letter.toUpperCase());
                    const item=field(label,prefix+'['+name+']',node[name],['description','openingHours','sameAs'].includes(name)?'textarea':'text');item.input.addEventListener('input',()=>node[name]=item.input.value);grid.append(item.row);
                });
                note.textContent=node.type==='FAQPage'?(labels.faqNote || 'Questions and answers come only from visible FAQ widgets.'):node.type==='BreadcrumbList'?(labels.breadcrumbNote || 'Breadcrumb schema requires actual visible breadcrumbs.'):'';note.hidden=!note.textContent;
            }
            // Keep the select and its focus alive; only rebuild fields whose type actually changes.
            type.addEventListener('change',()=>{node.type=type.value;renderFields();});renderFields();mount.append(wrap);
        });
    }
    document.getElementById('baza-helper-landing-add-schema')?.addEventListener('click',()=>{if(schemas.length>=40)return;schemas.push({type:'WebSite',enabled:false,key:''});renderSchemas();});renderSchemas();
    function renderScripts(){
        const mount=document.getElementById('baza-helper-landing-custom-scripts');if(!mount)return;mount.replaceChildren();
        const t=cfg.i18n || {};
        if(!scripts.length){mount.append(element('p',t.scriptsNone || 'No external scripts added.',{className:'description baza-helper-landing-scripts-empty'}));return;}
        scripts.forEach((script,index)=>{
            const wrap=element('fieldset','',{className:'baza-helper-landing-script-row'}), prefix='baza_helper_landing_settings[analytics][custom_scripts]['+index+']';
            const head=element('div','',{className:'baza-helper-landing-script-head'});head.append(element('strong',(t.scriptNo || 'Script')+' '+(index+1)));
            const remove=element('button',t.removeScript || 'Remove script',{type:'button',className:'button-link baza-helper-landing-script-remove'});remove.addEventListener('click',()=>{scripts.splice(index,1);renderScripts();});head.append(remove);wrap.append(head);
            const grid=element('div','',{className:'baza-helper-landing-script-fields'});
            const url=field(t.scriptUrl || 'Script address (HTTPS)',prefix+'[url]',script.url || '','url');url.input.placeholder='https://';url.input.addEventListener('input',()=>script.url=url.input.value);url.row.classList.add('is-wide');url.row.append(element('p',t.scriptUrlHelp || 'The full https:// address of the script file.',{className:'description'}));grid.append(url.row);
            const integrity=field(t.scriptIntegrity || 'Integrity hash (optional)',prefix+'[integrity]',script.integrity || '');integrity.input.placeholder='sha384-...';integrity.input.addEventListener('input',()=>script.integrity=integrity.input.value);integrity.row.classList.add('is-wide');integrity.row.append(element('p',t.scriptIntegrityHelp || 'A Subresource Integrity value (sha256, sha384 or sha512). The browser refuses the script if the file ever changes.',{className:'description'}));grid.append(integrity.row);
            const row=element('div','',{className:'baza-helper-landing-admin-field baza-helper-field'}), id='baza-helper-landing-script-category-'+index;row.append(element('label',t.scriptCategory || 'Runs after consent for',{htmlFor:id}));
            const category=element('select',{},{});category.id=id;category.name=prefix+'[category]';category.className='baza-helper-field-input';
            [['analytics',t.catAnalytics || 'Analytics'],['marketing',t.catMarketing || 'Marketing']].forEach(pair=>category.append(element('option',pair[1],{value:pair[0],selected:script.category===pair[0]})));category.addEventListener('change',()=>script.category=category.value);row.append(category);grid.append(row);
            wrap.append(grid);mount.append(wrap);
        });
    }
    document.getElementById('baza-helper-landing-add-script')?.addEventListener('click',()=>{if(scripts.length>=10)return;scripts.push({url:'',category:'analytics',integrity:''});renderScripts();});renderScripts();
    function preview(){
        if(!document.getElementById('baza-helper-landing-title'))return;
        const expand=value=>value.replaceAll('{{site_name}}',cfg.siteName || '').replaceAll('{{year}}',cfg.year || '');
        const own=expand(document.getElementById('baza-helper-landing-title').value), title=own||(window.bazaHelperLandingPostTitle?window.bazaHelperLandingPostTitle():''), description=expand(document.getElementById('baza-helper-landing-description').value);
        const canvas=document.createElement('canvas'),context=canvas.getContext('2d');context.font=getComputedStyle(document.getElementById('baza-helper-landing-serp-title')).font;
        const titleWidth=Math.round(context.measureText(title).width);
        // A limit that is passed is shown in red; a length that is merely short, in amber; a good one, in green.
        const titleLevel=title.length>60||titleWidth>600?'bad':(title.length<30?'warn':'good');
        const descriptionLevel=description.length>160?'bad':(description.length<70?'warn':'good');
        const titleNote=document.getElementById('baza-helper-landing-title-guidance'), descriptionNote=document.getElementById('baza-helper-landing-description-guidance');
        titleNote.textContent=title.length+' characters, approximately '+titleWidth+'px'+(titleLevel==='bad'?': too long, aim for up to 60 characters':(titleLevel==='warn'&&title.length?': a little short, aim for 30 to 60':' (desktop guidance, not a ranking limit)'));
        descriptionNote.textContent=description.length+' characters'+(descriptionLevel==='bad'?': too long, aim for up to 160':(descriptionLevel==='warn'&&description.length?': a little short, aim for 70 to 160':' (guidance only)'));
        titleNote.dataset.level=title.length?titleLevel:'';descriptionNote.dataset.level=description.length?descriptionLevel:'';
        document.getElementById('baza-helper-landing-title').classList.toggle('is-over',titleLevel==='bad');document.getElementById('baza-helper-landing-description').classList.toggle('is-over',descriptionLevel==='bad');
        document.getElementById('baza-helper-landing-serp-title').textContent=title;document.getElementById('baza-helper-landing-serp-description').textContent=description;document.getElementById('baza-helper-landing-serp-url').textContent=document.getElementById('baza-helper-landing-canonical').value || cfg.pageUrl;
    }
    window.bazaHelperLandingSeoPreview=preview;['title','description','canonical'].forEach(key=>document.getElementById('baza-helper-landing-'+key)?.addEventListener('input',preview));preview();
    document.querySelectorAll('.baza-helper-landing-media').forEach(button=>button.addEventListener('click',()=>{if(!window.wp?.media)return;const frame=window.wp.media({multiple:false,library:{type:'image'}});frame.on('select',()=>document.getElementById(button.dataset.input).value=frame.state().get('selection').first().id);frame.open();}));
    const tabs=Array.from(document.querySelectorAll('.baza-helper-landing-admin .nav-tab'));
    function activate(hash){if(!tabs.some(tab=>tab.hash===hash))hash=tabs[0].hash;tabs.forEach(tab=>{const active=tab.hash===hash;tab.classList.toggle('nav-tab-active',active);tab.setAttribute('aria-current',active?'page':'false');document.querySelector(tab.hash).hidden=!active;});}
    tabs.forEach(tab=>tab.addEventListener('click',event=>{event.preventDefault();activate(tab.hash);}));activate(location.hash);
    function deliveryWarning(){const warning=document.getElementById('baza-helper-landing-delivery-warning');if(warning)warning.hidden=!(document.getElementById('baza-helper-landing-ga4_enabled')?.checked && document.getElementById('baza-helper-landing-gtm_enabled')?.checked);}
    ['baza-helper-landing-ga4_enabled','baza-helper-landing-gtm_enabled'].forEach(id=>document.getElementById(id)?.addEventListener('change',deliveryWarning));deliveryWarning();
    async function audit(){
        let auditFrame;const result=document.getElementById('baza-helper-landing-audit-results'), button=document.getElementById('baza-helper-landing-run-audit');result.replaceChildren();button.disabled=true;
        function issue(status,what,why,fix){const row=element('div','',{className:'baza-helper-landing-audit-row'});row.dataset.status=status;row.append(element('strong',status+': '+what),element('p',why),element('p',fix));result.append(row);}
        try {
            const response=await fetch(cfg.pageUrl,{credentials:'omit',cache:'no-store'});if(!response.ok)throw new Error('HTTP '+response.status);
            const html=await response.text();let doc=new DOMParser().parseFromString(html,'text/html');
            const sourceDoc=doc;
            const renderDoc=doc.cloneNode(true);renderDoc.querySelectorAll('script,noscript,iframe,object,embed').forEach(node=>node.remove());
            const base=renderDoc.createElement('base');base.href=response.url;renderDoc.head.prepend(base);
            auditFrame=document.createElement('iframe');auditFrame.setAttribute('sandbox','allow-same-origin');auditFrame.setAttribute('aria-hidden','true');auditFrame.tabIndex=-1;
            auditFrame.style.cssText='position:absolute;left:-100000px;width:1280px;height:900px;border:0;pointer-events:none';
            const ready=new Promise(resolve=>{auditFrame.addEventListener('load',resolve,{once:true});setTimeout(resolve,10000);});
            auditFrame.srcdoc='<!doctype html>'+renderDoc.documentElement.outerHTML;document.body.appendChild(auditFrame);await ready;
            if(auditFrame.contentDocument?.body)doc=auditFrame.contentDocument;
            const visible=node=>{const css=auditFrame.contentWindow.getComputedStyle(node);return node.getClientRects().length>0 && css.display!=='none' && css.visibility!=='hidden' && css.opacity!=='0' && !node.closest('[hidden],[aria-hidden="true"]');};
            const title=doc.querySelector('title')?.textContent || '',description=doc.querySelector('meta[name="description"]')?.content || '', canonicals=doc.querySelectorAll('link[rel="canonical"]');
            issue(title?'PASS':'ERROR','Document title',title?'A title is present.':'Search results need a document title.','Configure the SEO title or the CMS page title.');
            issue(description?'PASS':'WARNING','Meta description',description?'A description is present.':'No description meta tag was detected.','Enter a description in the active SEO owner.');
            issue(canonicals.length===1?'PASS':'ERROR','Canonical: '+canonicals.length,'One canonical should identify the preferred URL.','Keep one SEO owner and one canonical.');
            const robots=Array.from(doc.querySelectorAll('meta[name="robots"]')).map(e=>e.content).join(',')+','+(response.headers.get('x-robots-tag') || '');issue(/noindex/i.test(robots)?'WARNING':'PASS','Indexability',/noindex/i.test(robots)?'The page currently requests noindex.':'No HTML noindex directive was found.','Check the Indexing settings and WordPress search visibility; The response X-Robots-Tag header is included where available.');
            const headings=Array.from(doc.querySelectorAll('h1,h2,h3,h4,h5,h6')).filter(visible);
            const h1=headings.filter(e=>e.tagName==='H1').length;issue(h1===1?'PASS':'WARNING','H1 count: '+h1,'Visible server-rendered headings are measured at 1280px; page scripts are disabled.','Use one visible primary heading; choose semantic tags independently of visual size.');
            let prior=0,jumps=0;headings.forEach(e=>{const level=Number(e.tagName[1]);if(prior && level>prior+1)jumps++;prior=level;});issue(jumps?'WARNING':'PASS','Heading hierarchy','Skipped heading levels: '+jumps,'Use sequential heading levels for related sections.');
            const images=Array.from(doc.images), missingAlt=images.filter(e=>!e.hasAttribute('alt')).length,dimensions=images.filter(e=>!e.getAttribute('width') || !e.getAttribute('height')).length;
            issue(missingAlt?'ERROR':'PASS','Images missing alt attributes: '+missingAlt,'Decorative images still require an empty alt attribute.','Supply manual alt text or enable decorative mode.');issue(dimensions?'WARNING':'PASS','Images without width/height: '+dimensions,'Missing intrinsic dimensions may cause layout shifts; CSS aspect-ratio is not measured here.','Use media-library images or provide dimensions/aspect-ratio.');
            const links=Array.from(doc.querySelectorAll('a[href]')),empty=links.filter(e=>!e.textContent.trim()&&!e.getAttribute('aria-label')&&!e.querySelector('img[alt]:not([alt=""])')).length;
            issue(empty?'ERROR':'PASS','Empty links: '+empty,'Every link needs an accessible name.','Add link text, descriptive image alt or aria-label.');
            let broken=0,generic=0,internal=0,external=0;links.forEach(link=>{const raw=link.getAttribute('href');if(raw==='#'||/^javascript:/i.test(raw))generic++;try{const url=new URL(raw,cfg.pageUrl),base=new URL(cfg.pageUrl);if(url.origin===base.origin){internal++;if(url.pathname===base.pathname && url.hash && !doc.getElementById(decodeURIComponent(url.hash.slice(1))))broken++;}else if(/^https?:$/.test(url.protocol))external++;}catch(_){generic++;}});
            issue(broken?'ERROR':'PASS','Broken same-page anchors: '+broken,'Links must point to existing unique IDs.','Set the destination section ID and fix its anchor link.');issue(generic?'WARNING':'PASS','Placeholder/invalid links: '+generic,'Empty anchors do not provide useful navigation.','Supply a URL or actual section anchor.');issue('INFO','Links: '+internal+' internal, '+external+' external','Counts only; destination availability is not tested.','Review link destinations when publishing.');
            const ids=Array.from(doc.querySelectorAll('[id]')).map(e=>e.id),duplicates=ids.length-new Set(ids).size;issue(duplicates?'ERROR':'PASS','Duplicate IDs: '+duplicates,'Duplicate IDs break anchors and accessible relationships.','Give each section a unique stable ID.');
            const og=doc.querySelector('meta[property="og:image"]');issue(og?'PASS':'WARNING','Open Graph image',og?'An OG image is present.':'No sharing image found.','Choose an OG image in Social.');
            const social=['og:title','og:description','og:url','og:type'].every(name=>doc.querySelector('meta[property="'+name+'"]'));issue(social?'PASS':'WARNING','Social metadata','Core OG fields are checked.','Fill SEO title/description or explicit Social overrides.');
            let schemaErrors=0,nodes=0,schemaIds=new Set();sourceDoc.querySelectorAll('script[type="application/ld+json"]').forEach(script=>{try{const data=JSON.parse(script.textContent),graph=Array.isArray(data)?data:(data['@graph'] || [data]);graph.forEach(node=>{nodes++;if(!node['@type'])schemaErrors++;if(node['@id']){if(schemaIds.has(node['@id']))schemaErrors++;schemaIds.add(node['@id']);}});}catch(_){schemaErrors++;}});issue(schemaErrors?'ERROR':nodes?'PASS':'INFO','Structured data: '+nodes+' nodes','JSON syntax, node types and duplicate @IDs only; this is not Google rich-result eligibility validation.','Resolve invalid nodes and use the provider validation tools.');
            issue(new URL(response.url).protocol==='https:'?'PASS':'WARNING','HTTPS','Rendered page response protocol: '+new URL(response.url).protocol,'Configure HTTPS at the hosting/web-server level.');
            const count=doc.querySelectorAll('*').length;issue(count>1500?'WARNING':'INFO','Rendered DOM: '+count+' elements','The server HTML element count is measurable; dynamic additions are excluded.','Keep nested grids and repeated content lean; measure the final DOM in browser tools.');
            issue('INFO','HTTP and rendering limits','This lightweight audit measures desktop CSS visibility without page scripts; JS-generated content, HTTP robots headers and external link availability are not checked.','Complete browser QA and search-provider validation before publishing.');
        }catch(error){issue('ERROR','Audit could not load page',error.message,'Check the configured public URL, server response and same-origin access.');}finally{auditFrame?.remove();button.disabled=false;}
    }
    document.getElementById('baza-helper-landing-run-audit')?.addEventListener('click',audit);
})();
