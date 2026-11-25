(function () {
	'use strict';

	var strings = window.wpfhTtpAdmin || {
		copiedText: 'Copied!',
		copyText: 'Copy Shortcode',
		upLabel: 'Move up',
		downLabel: 'Move down',
		removeText: 'Remove'
	};

	// Copy shortcode button.
	var copyBtn = document.getElementById('wpfh-ttp-copy-shortcode');
	var codeEl = document.getElementById('wpfh-ttp-shortcode-code');
	if (copyBtn && codeEl) {
		copyBtn.addEventListener('click', function () {
			var text = codeEl.textContent || '[forgehub_trending_products]';
			if (navigator.clipboard && navigator.clipboard.writeText) {
				navigator.clipboard.writeText(text).then(function () {
					copyBtn.textContent = strings.copiedText;
					setTimeout(function () {
						copyBtn.textContent = strings.copyText;
					}, 1600);
				}).catch(function () {});
			}
		});
	}

	// Toggle custom color pickers row.
	var schemeSelect = document.getElementById('wpfh_ttp_color_scheme');
	var customRow = document.querySelector('.wpfh-ttp-custom-colors-row');
	if (schemeSelect && customRow) {
		schemeSelect.addEventListener('change', function () {
			customRow.style.display = schemeSelect.value === 'custom' ? '' : 'none';
		});
	}

	// Pinned products manager.
	var pinSelect = document.getElementById('wpfh-ttp-pin-select');
	var addPinBtn = document.getElementById('wpfh-ttp-add-pin');
	var pinList = document.getElementById('wpfh-ttp-pinned-list');

	function createPinItem(id, label) {
		var li = document.createElement('li');
		li.setAttribute('data-id', String(id));

		var spanLabel = document.createElement('span');
		spanLabel.className = 'wpfh-ttp-pin-label';
		spanLabel.textContent = label;

		var actions = document.createElement('span');
		actions.className = 'wpfh-ttp-pin-actions';

		var upBtn = document.createElement('button');
		upBtn.type = 'button';
		upBtn.className = 'button-link wpfh-ttp-move-up';
		upBtn.setAttribute('aria-label', strings.upLabel);
		upBtn.innerHTML = '&uarr;';

		var downBtn = document.createElement('button');
		downBtn.type = 'button';
		downBtn.className = 'button-link wpfh-ttp-move-down';
		downBtn.setAttribute('aria-label', strings.downLabel);
		downBtn.innerHTML = '&darr;';

		var removeBtn = document.createElement('button');
		removeBtn.type = 'button';
		removeBtn.className = 'button-link wpfh-ttp-remove-pin';
		removeBtn.textContent = strings.removeText;

		var hidden = document.createElement('input');
		hidden.type = 'hidden';
		hidden.name = 'wpfh_ttp[pinned_product_ids][]';
		hidden.value = String(id);

		actions.appendChild(upBtn);
		actions.appendChild(downBtn);
		actions.appendChild(removeBtn);

		li.appendChild(spanLabel);
		li.appendChild(actions);
		li.appendChild(hidden);
		return li;
	}

	if (addPinBtn && pinSelect && pinList) {
		addPinBtn.addEventListener('click', function () {
			var id = pinSelect.value;
			if (!id) {
				return;
			}
			if (pinList.querySelector('li[data-id="' + id + '"]')) {
				return;
			}
			var label = pinSelect.options[pinSelect.selectedIndex].text;
			pinList.appendChild(createPinItem(id, label));
			pinSelect.value = '';
		});

		pinList.addEventListener('click', function (event) {
			var li = event.target.closest('li');
			if (!li) {
				return;
			}
			if (event.target.classList.contains('wpfh-ttp-remove-pin')) {
				li.remove();
			} else if (event.target.classList.contains('wpfh-ttp-move-up') && li.previousElementSibling) {
				pinList.insertBefore(li, li.previousElementSibling);
			} else if (event.target.classList.contains('wpfh-ttp-move-down') && li.nextElementSibling) {
				pinList.insertBefore(li.nextElementSibling, li);
			}
		});
	}
})();
