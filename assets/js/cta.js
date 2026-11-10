/* Baza Helper call to action: opens and closes the list of contacts. A pointer opens it on hover (if set) or click; a touch screen has no hover, so a tap either calls at once or opens the list. */
(function () {
    'use strict';
    var root = document.getElementById('baza-helper-cta');
    if (!root) return;
    var main = root.querySelector('.baza-helper-cta-main');
    var canHover = window.matchMedia && window.matchMedia('(hover: hover) and (pointer: fine)').matches;
    var timer = 0;

    function open() { return root.classList.contains('is-open'); }
    function set(on) {
        root.classList.toggle('is-open', on);
        main.setAttribute('aria-expanded', on ? 'true' : 'false');
    }

    main.addEventListener('click', function (event) {
        // On a touch screen the "call" setting lets the phone app open at once.
        if (!canHover && root.getAttribute('data-click') === 'call' && /^tel:/i.test(main.getAttribute('href') || '')) return;
        event.preventDefault();
        set(!open());
    });

    if (canHover && root.getAttribute('data-hover') === '1') {
        root.addEventListener('mouseenter', function () { clearTimeout(timer); set(true); });
        root.addEventListener('mouseleave', function () { timer = setTimeout(function () { set(false); }, 250); });
    }
    document.addEventListener('click', function (event) { if (open() && !root.contains(event.target)) set(false); });
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && open()) { set(false); main.focus(); }
    });

    // A delay before the button shows: the stylesheet hides it until this class is gone.
    // The delay is written on the element itself: read it from there. getComputedStyle() makes the browser work out every style of the page at once
    // (a forced reflow, 49 ms on a phone in PageSpeed); it is only the way out when the value is not inline.
    var wait = parseFloat(root.style.getPropertyValue('--baza-helper-cta-delay') || getComputedStyle(root).getPropertyValue('--baza-helper-cta-delay')) || 0;
    if (root.classList.contains('is-waiting')) setTimeout(function () { root.classList.remove('is-waiting'); }, wait * 1000);
})();
