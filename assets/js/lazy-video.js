(function (window, document) {
    'use strict';
    // Autoplay videos arrive with their address in data-baza-helper-src (see Performance::videos()). They start once the page has loaded, when they
    // are on the screen, and not on a slow connection or with Data Saver; pressing the play button of the page starts one at once.
    // A poster delivered as AVIF steps back to its WebP address in a browser that cannot draw AVIF.
    Array.prototype.forEach.call(document.querySelectorAll('video[data-baza-helper-poster-fallback]'), function (video) {
        var probe = new Image();
        probe.onerror = function () { video.poster = video.getAttribute('data-baza-helper-poster-fallback'); };
        probe.src = video.poster;
    });
    var videos = Array.prototype.slice.call(document.querySelectorAll('video[data-baza-helper-video]'));
    if (!videos.length) return;
    var link = navigator.connection || {};
    var slow = !!link.saveData || /(^|-)2g$/.test(link.effectiveType || '');
    // On a phone the video waits for the visitor (the play button of the page, or a tap on the video), unless the site chose otherwise.
    var phone = !!window.matchMedia && window.matchMedia('(max-width: 767px)').matches && (window.bazaHelperLazyVideo || {}).phonePoster !== false;
    function start(video) {
        if (video.getAttribute('data-baza-helper-started')) return;
        video.setAttribute('data-baza-helper-started', '1');
        var changed = false;
        if (video.getAttribute('data-baza-helper-src')) { video.src = video.getAttribute('data-baza-helper-src'); changed = true; }
        Array.prototype.forEach.call(video.querySelectorAll('source[data-baza-helper-src]'), function (source) { source.src = source.getAttribute('data-baza-helper-src'); changed = true; });
        if (!changed) return;
        video.preload = 'auto';
        video.load();
        if (video.hasAttribute('autoplay')) { var played = video.play(); if (played && played.catch) played.catch(function () {}); }
    }
    function idle(task) {
        if (window.requestIdleCallback) window.requestIdleCallback(task, { timeout: 2000 }); else window.setTimeout(task, 300);
    }
    function arm() {
        if (slow || phone) return;
        if (!('IntersectionObserver' in window)) { videos.forEach(start); return; }
        var observer = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) { if (entry.isIntersecting) { observer.unobserve(entry.target); start(entry.target); } });
        }, { rootMargin: '200px' });
        videos.forEach(function (video) { observer.observe(video); });
    }
    document.addEventListener('click', function (event) {
        var button = event.target.closest ? event.target.closest('[data-video-id]') : null;
        var video = button ? document.getElementById(button.getAttribute('data-video-id')) : null;
        if (video && video.hasAttribute('data-baza-helper-video')) start(video);
    }, true);
    videos.forEach(function (video) { video.addEventListener('click', function () { start(video); }); });
    if (document.readyState === 'complete') idle(arm); else window.addEventListener('load', function () { idle(arm); });
})(window, document);
