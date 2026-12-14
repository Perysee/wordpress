/*
 * The consent banner of Perysee. The choice is kept in a first-party cookie (perysee_consent, six months) and given
 * to the tracker on every page: lueur.push(['consent', true|false]) works before or after the tracker loads.
 *
 * For themes: window.peryseeConsent.open() shows the banner again, .get() returns 'granted', 'denied' or null, and
 * document receives a 'perysee:consent' event with { consent } after each choice. Any element with
 * data-perysee-consent-open reopens the banner.
 */
(function (root, factory) {
	if (typeof module === 'object' && module.exports) {
		module.exports = factory;
		return;
	}
	root.peryseeConsent = factory(root, root.document);
})(typeof window !== 'undefined' ? window : globalThis, function (win, doc) {
	'use strict';

	var COOKIE = 'perysee_consent';
	// Six months, after which the visitor is asked again.
	var MAX_AGE = 182 * 24 * 60 * 60;
	var returnFocus = null;

	function banner() {
		return doc.getElementById('perysee-consent');
	}

	function get() {
		var match = String(doc.cookie || '').match(/(?:^|;\s*)perysee_consent=(granted|denied)(?:;|$)/);
		return match ? match[1] : null;
	}

	function remember(value) {
		var secure = win.location && win.location.protocol === 'https:' ? '; Secure' : '';
		doc.cookie = COOKIE + '=' + value + '; Max-Age=' + MAX_AGE + '; Path=/; SameSite=Lax' + secure;
	}

	function tell(value) {
		win.lueur = win.lueur || [];
		win.lueur.push(['consent', value === 'granted']);
		if (typeof win.CustomEvent === 'function' && typeof doc.dispatchEvent === 'function') {
			doc.dispatchEvent(new win.CustomEvent('perysee:consent', { detail: { consent: value } }));
		}
	}

	// Opened by the visitor, the banner takes the focus and gives it back after the choice. Opened on its own when
	// the page loads, it leaves the focus where it is: the page stays usable from the keyboard.
	function open(moveFocus) {
		var element = banner();
		if (!element) {
			return;
		}
		element.hidden = false;
		if (moveFocus !== false && typeof element.focus === 'function') {
			returnFocus = doc.activeElement || null;
			element.focus();
		}
	}

	function close() {
		var element = banner();
		if (element) {
			element.hidden = true;
		}
		if (returnFocus && typeof returnFocus.focus === 'function' && returnFocus !== doc.body) {
			returnFocus.focus();
		}
		returnFocus = null;
	}

	function choose(value) {
		remember(value);
		tell(value);
		// Other plugins that follow the WP Consent API learn the same choice for statistics.
		if (typeof win.wp_set_consent === 'function') {
			win.wp_set_consent('statistics', value === 'granted' ? 'allow' : 'deny');
		}
		close();
	}

	function closest(target, selector) {
		return target && typeof target.closest === 'function' ? target.closest(selector) : null;
	}

	doc.addEventListener('click', function (event) {
		var choice = closest(event.target, '[data-perysee-consent]');
		if (choice) {
			var value = choice.getAttribute('data-perysee-consent');
			if (value === 'granted' || value === 'denied') {
				event.preventDefault();
				choose(value);
			}
			return;
		}
		if (closest(event.target, '[data-perysee-consent-open]')) {
			event.preventDefault();
			open();
		}
	});

	var stored = get();
	if (stored) {
		tell(stored);
	} else {
		open(false);
	}

	return { get: get, open: open, choose: choose };
});
