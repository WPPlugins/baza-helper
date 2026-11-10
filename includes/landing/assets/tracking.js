/* Central consent-aware transport. Widgets publish normalized events, never provider calls. */
(function (window, document) {
    'use strict';
    if (window.ULPTracking && window.ULPTracking.__bazaHelper) return;
    const config=window.ulpTrackingConfig || {};
    if (!config.enabled) return;
    let consent={necessary:true,analytics:!config.consent_required,marketing:!config.consent_required};
    // Consent Mode: the Google tag (analytics and Ads) loads before consent, in the denied state; it uses no cookies and identifies nobody until the visitor agrees.
    const early=!!config.google_early;
    let attribution={}, firstTouch={}, previousFormStart=new WeakSet(), seenViews=new WeakSet();
    const loaded=new Set(), conversions=new Set(), scrollSeen=new Set();
    const allowedKeys=['id','context','source','transaction_id','value','currency','service_id','service_name','duration','addons_count','form_id','form_plugin','error_code','percent'];
    const clickIds=['gclid','gbraid','wbraid','fbclid'], utms=['utm_source','utm_medium','utm_campaign','utm_term','utm_content'];
    // Keys that ad platforms and Google's own tools add to a landing address: they hold ids and tokens (digits only is normal for them), never visitor data, so they do not make the page unsafe and are not stored as attribution.
    const toolKeys=['utm_id','dclid','gclsrc','gad_source','gad_campaignid','msclkid','yclid','ttclid','_gl','gtm_debug','gtm_auth','gtm_preview','gtm_cookies_win'];
    const safeString=value=>typeof value==='string' && value.length<=120 && !/@|^(?:\+?\d[\s().-]*){9,}$|https?:\/\//.test(value) ? value.replace(/[^\p{L}\p{N} _.-]/gu,'').trim() : '';
    const parameters=new URLSearchParams(location.search);
    const unsafePage=Array.from(parameters.entries()).some(([key,value])=>!utms.concat(clickIds,toolKeys,['lang','page_id','p']).includes(key) || (!toolKeys.includes(key) && value!=='' && safeString(value)===''));
    window.dataLayer=window.dataLayer || [];
    window.gtag=window.gtag || function(){window.dataLayer.push(arguments);};
    function googleConsent(state){return {analytics_storage:state.analytics?'granted':'denied',ad_storage:state.marketing?'granted':'denied',ad_user_data:state.marketing?'granted':'denied',ad_personalization:state.marketing?'granted':'denied'};}
    window.gtag('consent','default',early?{...googleConsent(consent),wait_for_update:500}:googleConsent(consent));
    function script(id,url,integrity){
        if (loaded.has(id) || Array.from(document.scripts).some(s=>s.src===url || (id==='google' && s.src.startsWith('https://www.googletagmanager.com/gtag/js')))) return;
        loaded.add(id); const node=document.createElement('script');node.async=true;node.src=url;node.dataset.bazaHelperLandingProvider=id;
        if (integrity){node.integrity=integrity;node.crossOrigin='anonymous';}
        // Provider scripts wait for the first touch of the visitor (or 4 s) so they do not compete with the first paint. Events are queued meanwhile.
        later(()=>idle(()=>document.head.appendChild(node)));
    }
    // Tags wait for the first touch (or 4 s), also when consent is already given or not needed, so the Google tag (about a second of work on a phone) is not part of the first load; with "Also wait when consent is given" off, such visitors are counted at once.
    const waiting=[];let released=!config.delay_load || !!config.debug || early || (consent.analytics && config.delay_granted===false);
    function release(){if(released)return;released=true;['pointerdown','keydown','scroll','touchstart'].forEach(name=>window.removeEventListener(name,release));waiting.splice(0).forEach(run=>run());}
    // The script element is added once the page has loaded and the browser has nothing better to do (up to 2 s), unless the owner switched this off.
    function idle(run){
        if(config.idle_load===false){run();return;}
        const go=()=>('requestIdleCallback' in window)?window.requestIdleCallback(run,{timeout:2000}):window.setTimeout(run,200);
        if(document.readyState==='complete')go();else window.addEventListener('load',go,{once:true});
    }
    function later(run){if(released){run();return;}waiting.push(run);}
    if(!released){
        ['pointerdown','keydown','scroll','touchstart'].forEach(name=>window.addEventListener(name,release,{passive:true,once:true}));
        setTimeout(release,4000);
    }
    function capture(){
        if (!consent.analytics || !config.attribution) return;
        const current={};utms.concat(clickIds).forEach(key=>{const value=safeString(parameters.get(key));if(value)current[key]=value;});
        try {
            const stored=JSON.parse(localStorage.getItem('baza-helper-landing-first-touch') || localStorage.getItem('ulp-first-touch') || 'null');
            if(stored && stored.expires>Date.now()) firstTouch=stored.data || {};
            if(!Object.keys(firstTouch).length && Object.keys(current).length){firstTouch=current;localStorage.setItem('baza-helper-landing-first-touch',JSON.stringify({data:current,expires:Date.now()+30*86400000}));}
            if(Object.keys(current).length)sessionStorage.setItem('baza-helper-landing-session-touch',JSON.stringify(current));
            attribution=JSON.parse(sessionStorage.getItem('baza-helper-landing-session-touch') || sessionStorage.getItem('ulp-session-touch') || '{}');
        } catch (_) { attribution=current; if(!Object.keys(firstTouch).length) firstTouch=current; }
    }
    function providers(){
        if(unsafePage)return;
        const gtmAllowed=config.gtm_enabled && config.gtm_id && consent[config.gtm_category || 'marketing'];
        if(gtmAllowed && !loaded.has('gtm')){loaded.add('gtm');window.dataLayer.push({'gtm.start':Date.now(),event:'gtm.js'});script('gtm-script','https://www.googletagmanager.com/gtm.js?id='+encodeURIComponent(config.gtm_id));}
        const direct=config.delivery!=='gtm' && !config.ga4_in_gtm;
        if(direct && (consent.analytics || early) && config.ga4_enabled && config.ga4_id && !loaded.has('ga4')){
            loaded.add('ga4');script('google','https://www.googletagmanager.com/gtag/js?id='+encodeURIComponent(config.ga4_id));
            window.gtag('js',new Date());const configured=window.dataLayer.some(entry=>entry && entry[0]==='config' && entry[1]===config.ga4_id);if(!configured)window.gtag('config',config.ga4_id,{send_page_view:true,page_location:location.origin+location.pathname,page_title:location.pathname,debug_mode:!!config.debug});
        }
        // The Google Ads tag loads with the marketing consent as soon as there is an ID (remarketing and the base tag need nothing more). With a conversion
        // label and events the tag sends no page view of its own and fires the conversions; without them it is the plain Google tag and counts the page.
        if(config.delivery!=='gtm' && (consent.marketing || early) && config.ads_id && !loaded.has('ads')){loaded.add('ads');const adsConversions=!!config.ads_label && (config.ads_events || []).length>0;script('google','https://www.googletagmanager.com/gtag/js?id='+encodeURIComponent(config.ads_id));if(!window.dataLayer.some(entry=>entry && entry[0]==='js'))window.gtag('js',new Date());window.gtag('config',config.ads_id,{send_page_view:!adsConversions,page_location:location.origin+location.pathname});}
        if(consent.marketing && config.meta_enabled && config.meta_id && !loaded.has('meta')){
            loaded.add('meta');if(!window.fbq){const fbq=function(){fbq.callMethod?fbq.callMethod.apply(fbq,arguments):fbq.queue.push(arguments);};fbq.queue=[];fbq.loaded=true;fbq.version='2.0';window.fbq=fbq;window._fbq=fbq;}
            window.fbq('consent','grant');window.fbq('set','autoConfig',false,config.meta_id);window.fbq('init',config.meta_id);script('meta-script','https://connect.facebook.net/en_US/fbevents.js');window.fbq('trackSingle',config.meta_id,'PageView');
        }
        if(consent.analytics && config.clarity_enabled && config.clarity_id && !loaded.has('clarity')){
            loaded.add('clarity');window.clarity=window.clarity || function(){(window.clarity.q=window.clarity.q || []).push(arguments);};
            // Session recording must not reveal field values or page text by default.
            document.documentElement.setAttribute('data-clarity-mask','true');
            window.clarity('consentv2',{ad_Storage:consent.marketing?'granted':'denied',analytics_Storage:'granted'});
            script('clarity-script','https://www.clarity.ms/tag/'+encodeURIComponent(config.clarity_id));
        }
    }
    function normalize(params){
        const output={};for(const key of allowedKeys){const value=params[key];
            if(['value','duration','addons_count','percent'].includes(key)){if(typeof value==='number' && Number.isFinite(value) && value>=0)output[key]=value;}
            else {const clean=safeString(String(value ?? ''));if(clean)output[key]=key==='currency'?clean.toUpperCase():clean;}
        }
        if(output.currency && !/^[A-Z]{3}$/.test(output.currency))delete output.currency;
        return output;
    }
    function destinations(event){return {GA4:!!((consent.analytics || early) && loaded.has('ga4')),GTM:!!(consent[config.gtm_category || 'marketing'] && loaded.has('gtm')),Meta:!!(consent.marketing && loaded.has('meta')),GoogleAds:!!((consent.marketing || early) && loaded.has('ads') && (config.ads_events || []).includes(event)),Clarity:!!(consent.analytics && loaded.has('clarity'))};}
    function deliver(name,params){
        if(unsafePage)return false;
        const target=destinations(name), payload={event:name,...params,ulp_consent:{analytics:consent.analytics,marketing:consent.marketing}};
        if(name.startsWith('booking_')){payload.booking={};['transaction_id','value','currency','service_id','service_name','duration','addons_count'].forEach(key=>{if(params[key]!==undefined)payload.booking[key]=params[key];delete payload[key];});}
        if(consent.analytics && config.attribution){payload.attribution={first_touch:{...firstTouch},session:{...attribution}};}
        if(target.GTM || consent.analytics)window.dataLayer.push(payload);
        const enhancedDuplicate=config.enhanced && ['form_start','form_submit','outbound_click','scroll_90'].includes(name);
        if(target.GA4 && !enhancedDuplicate)window.gtag('event',name,{...params,send_to:config.ga4_id,debug_mode:!!config.debug,page_location:location.origin+location.pathname});
        if(target.GoogleAds && config.ads_label)window.gtag('event','conversion',{send_to:config.ads_id+'/'+config.ads_label,...(['transaction_id','value','currency'].reduce((o,k)=>{if(params[k]!==undefined)o[k]=params[k];return o;},{}))});
        const meta=(config.meta_events || {})[name];if(target.Meta && meta)window.fbq('trackSingle',config.meta_id,meta,{...(params.value!==undefined?{value:params.value}:{}),...(params.currency?{currency:params.currency}:{})});
        if(target.Clarity)window.clarity('event',name);
        if(config.debug)document.dispatchEvent(new CustomEvent('ulp:debug',{detail:{event:name,source:params.source || '',timestamp:Date.now(),destinations:target,params}}));
        return true;
    }
    function emit(name,params={}){
        if(!/^[a-z][a-z0-9_]{0,39}$/.test(name))return false;
        const clean=normalize(params);
        // Never queue pre-consent events for replay: permission applies from this point onwards.
        if(!consent.analytics && !consent.marketing){if(config.debug)document.dispatchEvent(new CustomEvent('ulp:debug',{detail:{event:name,timestamp:Date.now(),destinations:destinations(name),blocked:true,params:clean}}));return false;}
        if(name==='booking_complete' && clean.transaction_id){const key=name+':'+clean.transaction_id;if(conversions.has(key))return false;conversions.add(key);}
        return deliver(name,clean);
    }
    function normalizeConsent(next){
        const normalized={...consent,necessary:true};
        if(!next || typeof next!=='object')return normalized;
        ['analytics','marketing'].forEach(category=>{if(typeof next[category]==='boolean')normalized[category]=next[category];});
        return normalized;
    }
    window.ULPTracking={__bazaHelper:true,emit,setConsent(next){
        const old={...consent};consent=normalizeConsent(next);
        // A grant that did not need a click (the banner's default) releases the waiting tags now, before they are asked for.
        if(next && next.immediate===true && consent.analytics)release();
        if(old.analytics===consent.analytics && old.marketing===consent.marketing)return {...consent};
        window.gtag('consent','update',googleConsent(consent));
        if(window.fbq)window.fbq('consent',consent.marketing?'grant':'revoke');
        if(window.clarity)window.clarity('consentv2',{ad_Storage:consent.marketing?'granted':'denied',analytics_Storage:consent.analytics?'granted':'denied'});
        if(old.analytics && !consent.analytics){attribution={};firstTouch={};try{localStorage.removeItem('baza-helper-landing-first-touch');localStorage.removeItem('ulp-first-touch');sessionStorage.removeItem('baza-helper-landing-session-touch');sessionStorage.removeItem('ulp-session-touch');}catch(_){}}
        capture();providers();document.dispatchEvent(new CustomEvent('ulp:consent',{detail:{...consent}}));return {...consent};
    },getConsent:()=>({...consent}),getAttribution:()=>consent.analytics?{first_touch:{...firstTouch},session:{...attribution}}:{},
    booking(status,params={}){const names={booking_started:'booking_start',booking_completed:'booking_complete',booking_failed:'booking_error'};return names[status]?emit(names[status],{...params,source:'booking_adapter'}):false;},
    form(status,id,errorCode=''){return ['form_view','form_start','form_submit','form_success','form_error'].includes(status)?emit(status,{form_id:id,error_code:errorCode,source:'form_adapter'}):false;}};
    document.addEventListener('ulp:consent-request',event=>window.ULPTracking.setConsent(event.detail));
    capture();providers();
    const fields=node=>({id:node.dataset.trackId || '',context:node.dataset.trackContext || '',source:'widget'});
    // Debugger: a click is not counted and does not leave the page. The window shows what analytics would have received, with a link to go on without tracking.
    function click(event,name,params,link){
        if(!config.debug)return emit(name,params);
        const target=link || event.target.closest('a[href]');
        if(target || event.target.closest('button[type=submit],input[type=submit]'))event.preventDefault();
        document.dispatchEvent(new CustomEvent('ulp:debug',{detail:{event:name,source:params.source || '',timestamp:Date.now(),destinations:destinations(name),preview:true,href:target?target.href:'',params:normalize(params)}}));
        return false;
    }
    document.addEventListener('click',event=>{
        const node=event.target.closest('[data-track-event]');
        if(node && !node.matches('details,video,.baza-helper-landing-pricing,.baza-helper-landing-booking-section'))click(event,node.dataset.trackEvent,fields(node));
        const link=event.target.closest('a[href]');if(!link || node)return;
        const id=link.dataset.trackId;if(!id)return;
        if(link.protocol==='tel:')click(event,'phone_click',{id,source:'link'},link);
        else if(link.protocol==='mailto:')click(event,'email_click',{id,source:'link'},link);
        else if(/^https?:$/.test(link.protocol) && link.origin!==location.origin)click(event,'outbound_click',{id,source:'link'},link);
    });
    document.addEventListener('toggle',event=>{const node=event.target;if(node.matches('details[data-track-event]') && node.open)emit(node.dataset.trackEvent,fields(node));},true);
    document.addEventListener('play',event=>{const node=event.target;if(node.matches('video[data-track-event]'))emit('video_start',fields(node));},true);
    document.addEventListener('ended',event=>{const node=event.target;if(node.matches('video[data-track-event]'))emit('video_complete',fields(node));},true);
    // With "Track forms automatically" any form counts, except the ones that are not a conversion (search, login, comments, cart).
    const skipForms='[role=search],.search-form,#loginform,#registerform,#commentform,.woocommerce-cart-form,.woocommerce-checkout';
    const formOf=node=>{const form=node && node.closest ? node.closest(config.forms?'form':'form[data-track-id]') : null;return form && (config.forms?!form.matches(skipForms):true)?form:null;};
    const formName=form=>form.dataset.trackId || form.id || form.getAttribute('name') || form.dataset.formid || form.dataset.id || '';
    document.addEventListener('input',event=>{const form=formOf(event.target);if(form && !previousFormStart.has(form)){previousFormStart.add(form);emit('form_start',{form_id:formName(form),source:'form'});}},true);
    document.addEventListener('submit',event=>{const form=formOf(event.target);if(form)emit('form_submit',{form_id:formName(form),source:'form'});},true);
    // Form plugins say themselves when a message went through: that is a lead. One answer per form is counted, whatever the plugin repeats.
    if(config.forms){
        const told=new Map();
        const answer=(plugin,status,id,code)=>{const key=plugin+':'+id+':'+status,now=Date.now();if(told.has(key) && now-told.get(key)<2500)return;told.set(key,now);const params={form_id:id,form_plugin:plugin,source:'form_adapter'};if(status==='success'){emit('form_success',params);emit('generate_lead',params);}else emit('form_error',{...params,error_code:code || 'failed'});};
        const idOf=(...nodes)=>{for(const node of nodes){if(node===undefined || node===null)continue;if(typeof node==='string' || typeof node==='number')return String(node);const form=node.jquery?node[0]:node;const found=form && form.closest ? (form.matches('form')?form:form.querySelector('form')) || form : null;if(found){const name=formName(found);if(name)return name;}}return '';};
        document.addEventListener('wpcf7mailsent',event=>answer('contact-form-7','success',String(event.detail && event.detail.contactFormId || idOf(event.target))));
        ['wpcf7invalid','wpcf7spam','wpcf7mailfailed'].forEach(name=>document.addEventListener(name,event=>answer('contact-form-7','error',String(event.detail && event.detail.contactFormId || idOf(event.target)),name.replace('wpcf7',''))));
        window.addEventListener('message',event=>{const data=event.data;if(data && data.type==='hsFormCallback' && data.eventName==='onFormSubmitted')answer('hubspot','success',String(data.id || ''));});
        document.addEventListener('mc4wp-subscribed',event=>answer('mailchimp-for-wp','success',String(event.detail && event.detail.id || '')));
        const jq=()=>window.jQuery;
        const bind=()=>{const $=jq();if(!$)return false;
            $(document).on('submit_success','.elementor-form',function(){answer('elementor','success',idOf(this));});
            $(document).on('error','.elementor-form',function(){answer('elementor','error',idOf(this),'validation');});
            $(document).on('wpformsAjaxSubmitSuccess',function(event){answer('wpforms','success',idOf(event.target));});
            $(document).on('gform_confirmation_loaded',function(event,id){answer('gravity-forms','success',String(id));});
            $(document).on('fluentform_submission_success',function(event,data){answer('fluent-forms','success',idOf(data && data.form,event.target));});
            $(document).on('fluentform_submission_failed',function(event,data){answer('fluent-forms','error',idOf(data && data.form,event.target),'failed');});
            $(document).on('forminator:form:submit:success',function(event,form){answer('forminator','success',idOf(form,event.target));});
            $(document).on('frmFormComplete',function(event,form){answer('formidable','success',idOf(form,event.target));});
            return true;};
        // jQuery loads in the footer on some sites: bound as soon as it is there.
        if(!bind()){let tries=0;const timer=setInterval(()=>{if(bind() || ++tries>40)clearInterval(timer);},250);}
    }
    if(window.IntersectionObserver){const observer=new IntersectionObserver(entries=>entries.forEach(entry=>{if(!entry.isIntersecting || seenViews.has(entry.target))return;seenViews.add(entry.target);const node=entry.target;emit(node.matches('form')?'form_view':node.dataset.trackEvent,node.matches('form')?{form_id:node.dataset.trackId,source:'form'}:fields(node));observer.unobserve(node);}),{threshold:.15});
        document.querySelectorAll('.baza-helper-landing-pricing[data-track-event],.baza-helper-landing-booking-section[data-track-event],form[data-track-id]').forEach(node=>observer.observe(node));
        window.addEventListener('pagehide',()=>observer.disconnect(),{once:true});
    }
    // One passive listener + one scheduled frame, no timers/continuous animation loop.
    if(config.scroll){let queued=false;const measure=()=>{queued=false;const span=document.documentElement.scrollHeight-innerHeight;if(span<=0)return;const percent=(scrollY+innerHeight)/document.documentElement.scrollHeight*100;[25,50,75,90].forEach(level=>{if(percent>=level && !scrollSeen.has(level)){scrollSeen.add(level);emit('scroll_'+level,{percent:level,source:'page'});}});};window.addEventListener('scroll',()=>{if(!queued){queued=true;requestAnimationFrame(measure);}},{passive:true});}
    if(config.debug){
        const css='.baza-helper-tracking-debug{--baza-helper-tracking-bg:#fff;--baza-helper-tracking-text:#111;--baza-helper-tracking-muted:#667085;--baza-helper-tracking-line:#e4e7ec;--baza-helper-tracking-soft:#f6f7f9;position:fixed;inset-block-end:16px;inset-inline-start:50%;transform:translateX(-50%);z-index:999999;inline-size:min(26rem,calc(100vw - 32px));display:flex;flex-direction:column;max-block-size:min(60vh,34rem);overflow:hidden;border:1px solid var(--baza-helper-tracking-line);border-radius:14px;color:var(--baza-helper-tracking-text);background:var(--baza-helper-tracking-bg);box-shadow:0 18px 40px -16px rgba(0,0,0,.45);font:13px/1.45 system-ui,-apple-system,"Segoe UI",sans-serif}'
            +'@media (prefers-color-scheme:dark){.baza-helper-tracking-debug{--baza-helper-tracking-bg:#16181d;--baza-helper-tracking-text:#f2f4f7;--baza-helper-tracking-muted:#98a2b3;--baza-helper-tracking-line:#2a2e37;--baza-helper-tracking-soft:#1f232b}}'
            +'.baza-helper-tracking-debug.is-collapsed .baza-helper-tracking-debug-list{display:none}'
            +'.baza-helper-tracking-debug-head{display:flex;align-items:center;gap:8px;padding:10px 12px;border-block-end:1px solid var(--baza-helper-tracking-line)}'
            +'.baza-helper-tracking-debug.is-collapsed .baza-helper-tracking-debug-head{border-block-end:0}'
            +'.baza-helper-tracking-debug-title{margin:0;font-size:13px;font-weight:700}'
            +'.baza-helper-tracking-debug-badge{padding:1px 8px;border-radius:999px;background:#ffe050;color:#111;font-size:11px;font-weight:600}'
            +'.baza-helper-tracking-debug-count{margin-inline-start:auto;color:var(--baza-helper-tracking-muted)}'
            +'.baza-helper-tracking-debug .baza-helper-tracking-debug-tool,.baza-helper-tracking-debug .baza-helper-tracking-debug-tool:focus,.baza-helper-tracking-debug .baza-helper-tracking-debug-tool:active{appearance:none;-webkit-appearance:none;min-height:0;margin:0;padding:2px 8px;border:1px solid var(--baza-helper-tracking-line)!important;border-radius:6px;color:inherit!important;background:transparent!important;box-shadow:none!important;text-shadow:none;text-transform:none;letter-spacing:normal;font:inherit;line-height:1.4;text-decoration:none;cursor:pointer;outline:none}'
            +'.baza-helper-tracking-debug .baza-helper-tracking-debug-tool:hover,.baza-helper-tracking-debug .baza-helper-tracking-debug-tool:focus-visible{background:var(--baza-helper-tracking-soft)!important;color:inherit!important}'
            +'.baza-helper-tracking-debug .baza-helper-tracking-debug-tool:focus-visible{border-color:#ffe050!important}'
            +'.baza-helper-tracking-debug-list{margin:0;padding:6px;overflow:auto;list-style:none}'
            +'.baza-helper-tracking-debug-empty{padding:12px;color:var(--baza-helper-tracking-muted)}'
            +'.baza-helper-tracking-debug-item{display:grid;gap:6px;padding:8px 10px;border-radius:10px}'
            +'.baza-helper-tracking-debug-item+.baza-helper-tracking-debug-item{margin-block-start:4px}'
            +'.baza-helper-tracking-debug-item:nth-child(odd){background:var(--baza-helper-tracking-soft)}'
            +'.baza-helper-tracking-debug-row{display:flex;flex-wrap:wrap;align-items:center;gap:6px}'
            +'.baza-helper-tracking-debug-name{font-weight:700;overflow-wrap:anywhere}'
            +'.baza-helper-tracking-debug-time{margin-inline-start:auto;color:var(--baza-helper-tracking-muted);font-size:11px}'
            +'.baza-helper-tracking-debug-chip{padding:0 7px;border-radius:999px;background:var(--baza-helper-tracking-line);color:var(--baza-helper-tracking-muted);font-size:11px}'
            +'.baza-helper-tracking-debug-chip.is-on{background:#d1fadf;color:#05603a}'
            +'.baza-helper-tracking-debug-chip.is-warn{background:#fef0c7;color:#93370d}'
            +'.baza-helper-tracking-debug-chip.is-off{background:#fee4e2;color:#b42318}'
            +'.baza-helper-tracking-debug-params{margin:0;padding:6px 8px;overflow:auto;border-radius:8px;background:var(--baza-helper-tracking-bg);color:var(--baza-helper-tracking-muted);font:11px/1.4 ui-monospace,Menlo,monospace;white-space:pre-wrap}'
            +'.baza-helper-tracking-debug-go{justify-self:start;padding:4px 10px;border-radius:8px;background:#ffe050;color:#111;font-weight:600;text-decoration:none}';
        const style=document.createElement('style');style.textContent=css;document.head.appendChild(style);
        const panel=document.createElement('section');panel.className='baza-helper-tracking-debug';panel.setAttribute('aria-label','Tracking debugger');
        const make=(tag,cls,text)=>{const node=document.createElement(tag);if(cls)node.className=cls;if(text!==undefined)node.textContent=text;return node;};
        const head=make('div','baza-helper-tracking-debug-head'),count=make('span','baza-helper-tracking-debug-count','0');
        const clear=make('button','baza-helper-tracking-debug-tool','Clear'),fold=make('button','baza-helper-tracking-debug-tool','Hide');
        clear.type=fold.type='button';
        head.append(make('h2','baza-helper-tracking-debug-title','Tracking debugger'),make('span','baza-helper-tracking-debug-badge','administrator'),count,clear,fold);
        const list=make('ul','baza-helper-tracking-debug-list'),empty=make('li','baza-helper-tracking-debug-empty','Nothing yet. Events appear here as they happen. Clicks on tracked links are shown, not sent.');
        list.appendChild(empty);panel.append(head,list);document.body.appendChild(panel);
        const total=()=>{const n=list.querySelectorAll('.baza-helper-tracking-debug-item').length;count.textContent=String(n);empty.hidden=n>0;};
        clear.addEventListener('click',()=>{list.querySelectorAll('.baza-helper-tracking-debug-item').forEach(node=>node.remove());total();});
        // Hidden stays hidden: the choice is kept in the browser, so the window does not come back open on every page.
        const foldKey='baza-helper-debug-hidden';
        const setFold=(folded)=>{panel.classList.toggle('is-collapsed',folded);fold.textContent=folded?'Show':'Hide';};
        try{if(localStorage.getItem(foldKey)==='1')setFold(true);}catch(_){}
        fold.addEventListener('click',()=>{const folded=!panel.classList.contains('is-collapsed');setFold(folded);try{if(folded)localStorage.setItem(foldKey,'1');else localStorage.removeItem(foldKey);}catch(_){}});
        document.addEventListener('ulp:debug',event=>{
            const d=event.detail,item=make('li','baza-helper-tracking-debug-item'),row=make('div','baza-helper-tracking-debug-row');
            row.appendChild(make('span','baza-helper-tracking-debug-name',d.event));
            if(d.preview)row.appendChild(make('span','baza-helper-tracking-debug-chip is-warn','click - not sent'));
            else if(d.blocked)row.appendChild(make('span','baza-helper-tracking-debug-chip is-off','blocked: no consent'));
            else row.appendChild(make('span','baza-helper-tracking-debug-chip is-on','sent'));
            row.appendChild(make('span','baza-helper-tracking-debug-time',new Date(d.timestamp).toLocaleTimeString()));
            item.appendChild(row);
            const where=make('div','baza-helper-tracking-debug-row');
            Object.keys(d.destinations || {}).forEach(name=>where.appendChild(make('span','baza-helper-tracking-debug-chip'+(d.destinations[name]?' is-on':''),name)));
            item.appendChild(where);
            if(d.params && Object.keys(d.params).length)item.appendChild(make('pre','baza-helper-tracking-debug-params',JSON.stringify(d.params,null,2)));
            if(d.preview && d.href){const go=make('a','baza-helper-tracking-debug-go','Continue without tracking');go.href=d.href;item.appendChild(go);}
            list.insertBefore(item,list.firstChild);
            while(list.querySelectorAll('.baza-helper-tracking-debug-item').length>50)list.querySelector('.baza-helper-tracking-debug-item:last-of-type').remove();
            total();
        });
    }
    document.dispatchEvent(new CustomEvent('ulp:ready',{detail:window.ULPTracking}));
})(window,document);
