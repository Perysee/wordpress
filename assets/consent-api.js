/*
 * Perysee with the WP Consent API: the consent tool of the site (Complianz, CookieYes… through the WP Consent API)
 * decides, and the statistics category gives the choice to the tracker, at load and at each change.
 */
(function (root, factory) {
	if (typeof module === 'object' && module.exports) {
		module.exports = factory;
		return;
	}
	factory(root, root.document);
})(typeof window !== 'undefined' ? window : globalThis, function (win, doc) {
	'use strict';

	var CATEGORY = 'statistics';

	function tell(granted) {
		win.lueur = win.lueur || [];
		win.lueur.push(['consent', granted]);
	}

	// The consent type (optin, optout…) is set by the consent tool in the page, or by the site through the API's
	// filter. Without one, the WP Consent API answers yes to every category: Perysee then keeps waiting, and only an
	// explicit change below lets the tracker count.
	function consentType() {
		return typeof win.wp_consent_type !== 'undefined' ? win.wp_consent_type : win.wp_fallback_consent_type;
	}

	if (typeof win.wp_has_consent === 'function' && typeof consentType() === 'string' && consentType() !== '') {
		tell(Boolean(win.wp_has_consent(CATEGORY)));
	}

	doc.addEventListener('wp_listen_for_consent_change', function (event) {
		var changed = event && event.detail ? event.detail : {};
		if (Object.prototype.hasOwnProperty.call(changed, CATEGORY)) {
			tell(changed[CATEGORY] === 'allow');
		}
	});
});
