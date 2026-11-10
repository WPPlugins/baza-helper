/**
 * Baza Helper menu: opens and closes mega panels and the small-screen menu. Without this script the dropdowns still
 * open on hover and keyboard focus (CSS), and the small-screen menu stays hidden behind its button.
 */
(function () {
	'use strict';

	function closeAll(nav, except) {
		nav.querySelectorAll('.menu-item.is-open').forEach(function (item) {
			if (item === except || (except && item.contains(except))) {
				return;
			}
			item.classList.remove('is-open');
			var trigger = item.querySelector(':scope > .baza-helper-menu-trigger');
			if (trigger) {
				trigger.setAttribute('aria-expanded', 'false');
			}
		});
	}

	function setup(nav) {
		if (nav.dataset.bazaHelperReady) {
			return;
		}
		nav.dataset.bazaHelperReady = '1';
		var toggle = nav.querySelector(':scope > .baza-helper-menu-toggle');

		if (toggle) {
			toggle.addEventListener('click', function () {
				var open = !nav.classList.contains('is-open');
				nav.classList.toggle('is-open', open);
				toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
			});
		}

		nav.addEventListener('click', function (event) {
			var trigger = event.target.closest('.baza-helper-menu-trigger');
			if (!trigger || !nav.contains(trigger)) {
				return;
			}
			var item = trigger.parentElement;
			var open = !item.classList.contains('is-open');
			// Switching from one open panel to another must be instant: skip the fade-in.
			nav.classList.toggle('is-switching', open && !!nav.querySelector('.menu-item.is-open'));
			closeAll(nav, open ? item : null);
			item.classList.toggle('is-open', open);
			trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
		});

		nav.addEventListener('keydown', function (event) {
			var trigger = event.target.closest('.baza-helper-menu-trigger');
			if (event.key === 'Escape') {
				var openItem = event.target.closest('.menu-item.is-open');
				closeAll(nav, null);
				if (openItem) {
					var back = openItem.querySelector(':scope > .baza-helper-menu-trigger');
					if (back) {
						back.focus();
					}
				}
			} else if (event.key === 'ArrowDown' && trigger && trigger.getAttribute('aria-expanded') === 'true') {
				var first = trigger.parentElement.querySelector('.baza-helper-mega-panel a, .baza-helper-mega-panel button');
				if (first) {
					event.preventDefault();
					first.focus();
				}
			}
		});
	}

	document.addEventListener('click', function (event) {
		document.querySelectorAll('.baza-helper-menu').forEach(function (nav) {
			if (!nav.contains(event.target)) {
				closeAll(nav, null);
			}
		});
	});

	function boot() {
		document.querySelectorAll('.baza-helper-menu').forEach(setup);
	}
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot, { once: true });
	} else {
		boot();
	}
}());
