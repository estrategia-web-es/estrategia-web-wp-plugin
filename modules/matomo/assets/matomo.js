/*
 * Matomo tracking code.
 * Printed INLINE by PHP after replacing the __TOKENS__ with JSON (strtr), so
 * this is a template, not a script WordPress enqueues. It lives here and not in
 * a PHP heredoc because WordPress.org's Plugin Check does not allow heredocs.
 * Form submissions become a Matomo event (2.28.0): see «Form events» in
 * includes/class-matomo.php. The auditoria tool looks for the
 * «estrategia-web:form-sent» string in this script: do not rename it.
 */
var _paq = window._paq = window._paq || [];
__FIRST__
_paq.push(['trackPageView']);
_paq.push(['enableLinkTracking']);
document.addEventListener('estrategia-web:form-sent', function (e) {
	var form = (e.detail && e.detail.form) || '';
	_paq.push(['trackEvent', 'Formularios', 'Enviado', form || '(sin id)']);
});
(function () {
	var u = __URL__;
	_paq.push(['setTrackerUrl', u + 'matomo.php']);
	_paq.push(['setSiteId', __SITE_ID__]);
	var d = document, g = d.createElement('script'), s = d.getElementsByTagName('script')[0];
	g.async = true; g.src = u + 'matomo.js'; s.parentNode.insertBefore(g, s);
})();
