(function () {
    'use strict';
    var cfg = window.bazaHelperImageDelivery || {}; if (!cfg.ajaxUrl) return;
    // Elementor background slideshows: the server prints rules that hold every slide after the first back (`html.baza-helper-hold`), because
    // Elementor builds all slides at once and the browser would fetch them next to the first one - the picture the visitor waits for.
    // This runs before Elementor starts (deferred scripts run before DOMContentLoaded). The later slides are let go as soon as the
    // first slide's file has arrived (Resource Timing: a CSS-initiated image that is one of the candidates of the visible slide), or
    // 2.5 s after the load event, or after 8 s at the latest - so they always do get released, even if the first one never finishes.
    (function (root) {
        var released = false;
        function release() {
            if (released) return; released = true; root.classList.remove('baza-helper-hold');
            // While held, the slides' CSS transition was off, so a slide that changed meanwhile never fired `transitionend` and Swiper's
            // autoplay, which waits for it before scheduling the next change, would stay on that slide for good. Tell it the change is over.
            document.querySelectorAll('.elementor-background-slideshow .swiper-slide').forEach(function (slide) { slide.dispatchEvent(new Event('transitionend')); });
        }
        function idle() { if (window.requestIdleCallback) window.requestIdleCallback(release, { timeout: 1000 }); else setTimeout(release, 100); }
        function candidates(element) { return (getComputedStyle(element).backgroundImage.match(/url\("[^"]+"\)/g) || []).map(function (value) { return value.slice(5, -2); }); }
        function firstSlideArrived() {
            var shows = document.querySelectorAll('.elementor-background-slideshow');
            if (!shows.length) return false;
            var names = {};
            performance.getEntriesByType('resource').forEach(function (entry) { if (entry.initiatorType === 'css') names[entry.name] = true; });
            return Array.prototype.every.call(shows, function (show) {
                var slide = show.querySelector('.swiper-slide-active .elementor-background-slideshow__slide__image') || show.querySelector('.elementor-background-slideshow__slide__image');
                return !slide || candidates(slide).some(function (url) { return names[url]; });
            });
        }
        function check() { if (!released && firstSlideArrived()) idle(); }
        root.classList.add('baza-helper-hold');
        try { new PerformanceObserver(check).observe({ type: 'resource', buffered: true }); } catch (e) { /* the timers below still release */ }
        window.addEventListener('load', function () { check(); setTimeout(release, 2500); }, { once: true });
        if (document.readyState === 'complete') setTimeout(release, 2500);
        setTimeout(release, 8000);
    })(document.documentElement);
    var pending = new Set(), checked = new WeakSet(), cache = new Map(), timer = 0, busy = false, waiting = false;
    // The server converts JPEG, PNG, WebP and AVIF only: an SVG, a GIF or a data address is never looked up.
    function convertible(url) { return /\.(jpe?g|png|webp|avif)(?:[?#]|$)/i.test(url.split('#')[0].split('?')[0] + (/[?#]/.test(url) ? '?' : '')); }
    function absolute(url) { try { var resolved = new URL(url, document.baseURI); return /^https?:$/.test(resolved.protocol) ? resolved.href : ''; } catch (_) { return ''; } }
    function imageUrls(img) {
        var src = img.getAttribute('src'), urls = src ? [absolute(src)] : [];
        (img.getAttribute('srcset') || '').split(',').forEach(function (candidate) { var part = candidate.trim().split(/\s+/)[0]; if (part) urls.push(absolute(part)); }); return urls;
    }
    function needsBackground(node) {
        // Elementor's slideshow slides are handled by the server's style rules (see Rewriter::slideshow_css()): rewriting them here
        // would start the original download a second time.
        // A page saved before that style existed has no such rules: then the slides are converted here, as before.
        if (node.classList && node.classList.contains('elementor-background-slideshow__slide__image') && document.getElementById('baza-helper-slideshow-backgrounds')) return false;
        return node.hasAttribute('style') && Array.from(node.style).some(function (property) {
            if (property !== 'background' && property !== 'background-image' && !property.startsWith('--')) return false;
            var value = node.style.getPropertyValue(property);
            return /url\(/i.test(value) && !/image-set\(|--baza-helper-ready-/i.test(value);
        });
    }
    function scan(node, descend) {
        if (node.nodeType !== 1) return;
        if (cfg.images && node.matches('img:not([data-baza-helper-image])') && !node.closest('picture') && !node.closest('#wpadminbar')) pending.add(node);
        if (cfg.backgrounds && needsBackground(node)) pending.add(node);
        if(descend !== false) node.querySelectorAll('img:not([data-baza-helper-image]),[style*="url("]').forEach(function (element) { if (!checked.has(element) && !element.closest('picture') && !element.closest('#wpadminbar') && (element.tagName === 'IMG' ? cfg.images : cfg.backgrounds && needsBackground(element))) pending.add(element); });
        if (!timer && pending.size) timer = setTimeout(flush, 100);
    }
    function backgroundUrls(node) { var values = []; (node.style.cssText.match(/url\((?:"[^"]*"|'[^']*'|[^)]*)\)/g) || []).forEach(function (value) { values.push(absolute(value.slice(4,-1).trim().replace(/^['"]|['"]$/g,''))); }); return values; }
    function picture(img) {
        // WordPress's own top bar is never touched: a picture wrapper there moves its styles.
        if (img.closest('#wpadminbar')) return;
        var src = img.getAttribute('src'), srcset = img.getAttribute('srcset') || '', candidates = srcset ? srcset.split(',').map(function (part) { var bits = part.trim().split(/\s+/); return [absolute(bits[0]),bits[1] || '']; }) : [[absolute(src),'']];
        var wrapper = document.createElement('picture'); wrapper.className = 'baza-helper-picture';
        ['avif','webp'].forEach(function (format) {
            var complete = candidates.every(function (candidate) { return cache.get(candidate[0]) && cache.get(candidate[0])[format]; });
            var original = cache.get(absolute(src));
            if (!complete && (!original || !original[format])) return;
            var source = document.createElement('source'); source.type = 'image/' + format;
            source.srcset = complete ? candidates.map(function (candidate) { return cache.get(candidate[0])[format] + (candidate[1] ? ' ' + candidate[1] : ''); }).join(', ') : original[format];
            if (complete && img.sizes) source.sizes = img.sizes; wrapper.appendChild(source);
        });
        if (!wrapper.children.length || !img.isConnected) return;
        if (!img.hasAttribute('alt')) img.setAttribute('alt', ''); /* an image without alt says nothing; no text is made up */ img.dataset.bazaHelperImage = '1'; img.before(wrapper); wrapper.appendChild(img);
    }
    function background(node) {
        if (!CSS.supports('background-image','image-set(url("") type("image/avif"))')) return;
        Array.from(node.style).forEach(function (property) {
            if (property !== 'background' && property !== 'background-image' && !property.startsWith('--')) return;
            var original = node.style.getPropertyValue(property);
            if (/image-set\(|--baza-helper-ready-/i.test(original)) return;
            var value = original.replace(/url\((?:"([^"]*)"|'([^']*)'|([^)]*))\)/g,function (match,a,b,c) {
                var url = absolute(a || b || c), formats = cache.get(url); if (!formats) return match;
                var alternatives = []; ['avif','webp'].forEach(function (format) { if (formats[format]) alternatives.push('url("'+formats[format]+'") type("image/'+format+'")'); });
                if (!alternatives.length) return match; alternatives.push(match); return 'image-set('+alternatives.join(', ')+')';
            });
            if (value !== original) { if (!node.hasAttribute('data-baza-helper-bg')) node.dataset.bazaHelperBg = 'dynamic'; node.style.setProperty(property,value,node.style.getPropertyPriority(property)); }
        });
    }
    async function flush() {
        timer = 0;
        // Pictures added by scripts are looked up after the page has loaded, never in the middle of it: the request does not belong to the first paint.
        if (document.readyState !== 'complete') { if (!waiting) { waiting = true; window.addEventListener('load', function () { waiting = false; if (!timer && pending.size) timer = setTimeout(flush, 50); }, { once: true }); } return; }
        if (busy) { timer = setTimeout(flush,100); return; } busy = true;
        var nodes = Array.from(pending).slice(0,30);nodes.forEach(function (node) { pending.delete(node); });
        var urls = new Set();nodes.forEach(function (node) { (node.tagName==='IMG'?imageUrls(node):backgroundUrls(node)).forEach(function (url) { if(url&&!cache.has(url)&&convertible(url))urls.add(url); }); });
        try {
            if (urls.size) {
                var all = Array.from(urls);
                for(var offset=0;offset<all.length;offset+=50){
                    var batch=all.slice(offset,offset+50),body=new FormData();body.append('action','baza_helper_image_lookup');batch.forEach(function(url){body.append('urls[]',url);});
                    var response=await fetch(cfg.ajaxUrl,{method:'POST',body:body,credentials:'same-origin',priority:'low'});if(!response.ok)throw new Error('Lookup unavailable');var result=await response.json();
                    if(result.success)batch.forEach(function(url){cache.set(url,result.data.images[url] || null);if(!result.data.images[url])setTimeout(function(){cache.delete(url);},30000);});
                }
            }
            nodes.forEach(function (node) { if(!node.isConnected)return;if(node.tagName==='IMG'&&cfg.images)picture(node);else if(cfg.backgrounds)background(node);checked.add(node); });
        } catch (_) { /* Preserve original resources when lookup/encoding is unavailable. */ }
        finally { busy=false;if(pending.size)timer=setTimeout(flush,100); }
    }
    var observer = new MutationObserver(function (mutations) { mutations.forEach(function (mutation) {
        if(mutation.type==='attributes'){
            var node=mutation.target;
            // Rebuild only theme-owned sources when a slider changes its original image.
            if(node.tagName==='IMG' && node.hasAttribute('data-baza-helper-image') && ['src','srcset'].includes(mutation.attributeName)){
                var wrapper=node.parentElement;
                if(wrapper && wrapper.matches('picture.baza-helper-picture')){node.removeAttribute('data-baza-helper-image');wrapper.before(node);wrapper.remove();}
            }
            checked.delete(node);scan(node,false);
        }else mutation.addedNodes.forEach(function(node){scan(node,true);});
    }); });
    function start(){scan(document.body);observer.observe(document.body,{childList:true,subtree:true,attributes:true,attributeFilter:['src','srcset','style']});}
    if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',start,{once:true});else start();
})();
