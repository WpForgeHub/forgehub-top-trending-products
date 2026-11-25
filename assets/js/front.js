(function () {
	'use strict';

	document.addEventListener('click', function (e) {
		var link = e.target.closest ? e.target.closest('a[data-wpfh-ttp-pid]') : null;
		if (!link || typeof wpfhTtpData === 'undefined') {
			return;
		}
		var pid = link.getAttribute('data-wpfh-ttp-pid');
		if (!pid) {
			return;
		}

		var body = new URLSearchParams();
		body.append('action', 'wpfh_ttp_track_click');
		body.append('nonce', wpfhTtpData.nonce || '');
		body.append('product_id', pid);

		if (navigator.sendBeacon) {
			navigator.sendBeacon(wpfhTtpData.ajaxUrl, body);
		} else if (window.fetch) {
			fetch(wpfhTtpData.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				body: body,
				keepalive: true
			}).catch(function () {});
		}
	});
})();
