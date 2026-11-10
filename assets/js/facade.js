/**
 * The click-to-play cover of an embedded YouTube video (Speed tools): the player is not loaded with the page, only a picture; the click puts
 * the player in its place and starts it. Plain JavaScript, no dependencies.
 */
(function (document) {
    'use strict';
    document.addEventListener('click', function (event) {
        var box = event.target.closest ? event.target.closest('[data-baza-helper-facade]') : null;
        if (!box) return;
        var src = box.getAttribute('data-baza-helper-facade');
        if (!src) return;
        event.preventDefault();
        var frame = document.createElement('iframe');
        frame.src = src;
        frame.title = box.getAttribute('data-baza-helper-title') || '';
        frame.allow = 'autoplay; encrypted-media; picture-in-picture; fullscreen';
        frame.setAttribute('allowfullscreen', '');
        frame.style.cssText = 'position:absolute;inset:0;width:100%;height:100%;border:0';
        box.removeAttribute('data-baza-helper-facade');
        box.textContent = '';
        box.appendChild(frame);
        frame.focus();
    });
})(document);
