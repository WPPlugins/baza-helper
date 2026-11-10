(function(window,document){
    'use strict';
    var pending=new Set(document.querySelectorAll('link[data-baza-helper-style-media]')),scheduled=false,queue=[];
    function idle(fn){if(window.requestIdleCallback)window.requestIdleCallback(fn,{timeout:1500});else window.setTimeout(fn,50);}
    function settled(){
        if(pending.size||scheduled)return;scheduled=true;
        // One layout pass after the last stylesheet, when the browser is idle: not one per stylesheet and not in the middle of a task.
        idle(function(){window.requestAnimationFrame(function(){window.dispatchEvent(new Event('resize'));document.dispatchEvent(new CustomEvent('baza:styles-ready'));if(window.ScrollTrigger&&typeof window.ScrollTrigger.refresh==='function')window.ScrollTrigger.refresh(true);});});
    }
    // A loaded stylesheet is switched on in its own turn, so the style recalculation of a big sheet is not one long task with the others.
    function drain(){var link=queue.shift();if(!link)return;link.media=link.dataset.bazaHelperStyleMedia||'all';link.removeAttribute('data-baza-helper-style-media');pending.delete(link);settled();if(queue.length)window.setTimeout(drain,0);}
    pending.forEach(function(link){
        var timeout,done=false;
        function ready(){if(done)return;done=true;window.clearTimeout(timeout);link.removeEventListener('load',ready);link.removeEventListener('error',ready);queue.push(link);if(queue.length===1)window.setTimeout(drain,0);}
        link.addEventListener('load',ready);link.addEventListener('error',ready);timeout=window.setTimeout(ready,4000);if(link.sheet)ready();
    });
    if((window.bazaHelperPerformance||{}).nativePaste){
        document.addEventListener('paste',function(event){var target=event.target;if(target&&target.matches('input:not([readonly]):not([disabled]),textarea:not([readonly]):not([disabled])'))event.stopPropagation();},true);
    }
})(window,document);
