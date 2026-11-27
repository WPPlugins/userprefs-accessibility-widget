/* UserPrefs admin — live preview, color picker sync, copy, AJAX verify + automatic placement.
   Vanilla JS, no jQuery, no build step. */

(function () {
	'use strict';

	if (!window.UserPrefsAdmin) {
		// Settings page assets shouldn't run on other admin pages, but bail safe.
		return;
	}

	var cfg = window.UserPrefsAdmin;

	// Keep the data-* attribute order stable. It matches the PHP placement
	// class's output so the live preview is identical to the tag on the front end.
	// The three ALWAYS attributes are emitted even when empty; the
	// white-label ones only when they have a value (empty = the widget's own
	// wording), on every plan.
	var ATTR_ORDER = [
		'data-domain',
		'data-icon-color',
		'data-icon-position',
		'data-widget-title',
		'data-brand-text',
		'data-brand-url',
		'data-statement-text',
		'data-statement-url',
		'data-about-text',
		'data-about-url'
	];
	var ALWAYS = ['data-domain', 'data-icon-color', 'data-icon-position'];

	document.addEventListener('DOMContentLoaded', function () {
		bindLivePreview();
		bindColorPicker();
		bindCopyButton();
		bindVerifyButton();
		bindPlacementButton();
		bindConfirmForms();
	});

	// ── Confirm before a form with data-userprefs-confirm submits ──────

	function bindConfirmForms() {
		var forms = document.querySelectorAll('form[data-userprefs-confirm]');
		forms.forEach(function (form) {
			form.addEventListener('submit', function (e) {
				if (!window.confirm(form.getAttribute('data-userprefs-confirm'))) {
					e.preventDefault();
				}
			});
		});
	}

	// ── Live preview ────────────────────────────────────────────────────

	function bindLivePreview() {
		var preview = document.getElementById('userprefs-preview');
		if (!preview) return;

		// Every field with a data-attr="" maps directly to one data-* key.
		var fields = document.querySelectorAll('[data-attr]');
		fields.forEach(function (field) {
			field.addEventListener('input',  rebuildPreview);
			field.addEventListener('change', rebuildPreview);
		});

		function rebuildPreview() {
			var values = {
				'data-domain':         cfg.domain || ''
			};
			fields.forEach(function (field) {
				values[field.dataset.attr] = field.value || '';
			});

			var lines = ['<script'];
			lines.push('  src="' + cfg.loaderUrl + '"');
			ATTR_ORDER.forEach(function (name) {
				if (!Object.prototype.hasOwnProperty.call(values, name)) return;
				var v = String(values[name]).trim();
				if (ALWAYS.indexOf(name) === -1 && v === '') return;
				lines.push('  ' + name + '="' + escapeAttr(v) + '"');
			});
			lines.push('  defer>');
			lines.push('</script>');

			preview.value = lines.join('\n');
		}
	}

	function escapeAttr(s) {
		return String(s)
			.replace(/&/g, '&amp;')
			.replace(/"/g, '&quot;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;');
	}

	// ── Color picker ←→ hex text sync ──────────────────────────────────

	function bindColorPicker() {
		var picker = document.getElementById('userprefs-icon-color-picker');
		var hex    = document.getElementById('userprefs-icon-color');
		if (!picker || !hex) return;

		picker.addEventListener('input', function () {
			hex.value = picker.value.toUpperCase();
			hex.dispatchEvent(new Event('input', { bubbles: true }));
		});

		hex.addEventListener('input', function () {
			var v = (hex.value || '').trim();
			if (/^#([A-Fa-f0-9]{6})$/.test(v)) {
				picker.value = v;
			} else if (/^#([A-Fa-f0-9]{3})$/.test(v)) {
				// Expand 3-digit to 6-digit for the native picker.
				picker.value = '#' + v[1] + v[1] + v[2] + v[2] + v[3] + v[3];
			}
		});
	}

	// ── Copy button ─────────────────────────────────────────────────────

	function bindCopyButton() {
		var btn     = document.getElementById('userprefs-copy');
		var preview = document.getElementById('userprefs-preview');
		if (!btn || !preview) return;

		btn.addEventListener('click', function () {
			var text = preview.value;
			copyToClipboard(text)
				.then(function () { flashCopied(btn); })
				.catch(function () {
					// Fallback: select the textarea so the user can ctrl+C.
					preview.focus();
					preview.select();
					flashCopied(btn, true);
				});
		});

		function flashCopied(b, fallback) {
			var original = cfg.i18n.copy;
			b.textContent = fallback ? cfg.i18n.copyByHand : cfg.i18n.copied;
			b.classList.add('is-copied');
			setTimeout(function () {
				b.textContent = original;
				b.classList.remove('is-copied');
			}, 2000);
		}
	}

	function copyToClipboard(text) {
		if (navigator.clipboard && navigator.clipboard.writeText) {
			return navigator.clipboard.writeText(text);
		}
		// Fallback path for older browsers / non-secure contexts.
		return new Promise(function (resolve, reject) {
			try {
				var ta = document.createElement('textarea');
				ta.value = text;
				ta.setAttribute('readonly', 'readonly');
				ta.style.position = 'fixed';
				ta.style.opacity = '0';
				document.body.appendChild(ta);
				ta.select();
				var ok = document.execCommand('copy');
				document.body.removeChild(ta);
				ok ? resolve() : reject();
			} catch (e) { reject(e); }
		});
	}

	// ── Verify license ─────────────────────────────────────────────────

	function bindVerifyButton() {
		var btn = document.getElementById('userprefs-verify');
		var keyInput = document.getElementById('userprefs-license-key');
		var badge = document.getElementById('userprefs-plan-badge');
		var feedback = document.getElementById('userprefs-verify-feedback');
		if (!btn || !keyInput || !badge || !feedback) return;

		btn.addEventListener('click', function () {
			btn.disabled = true;
			var originalLabel = btn.textContent;
			btn.textContent = cfg.i18n.verifying;
			feedback.textContent = '';
			feedback.classList.remove('is-success', 'is-error');

			postForm(cfg.ajaxUrl, {
				action: 'userprefs_verify_license',
				nonce:  cfg.nonceVerify,
				key:    keyInput.value || ''
			})
			.then(function (json) {
				btn.disabled = false;
				btn.textContent = originalLabel;

				if (!json || !json.success) {
					feedback.textContent = (json && json.data && json.data.message) || cfg.i18n.verifyFailed;
					feedback.classList.add('is-error');
					return;
				}

				var data = json.data || {};
				if (data.badgeHtml) {
					badge.innerHTML = data.badgeHtml;
				}
				cfg.plan = data.plan || cfg.plan;
				feedback.textContent = data.message || '';
				feedback.classList.add(data.valid ? 'is-success' : 'is-error');
			})
			.catch(function () {
				btn.disabled = false;
				btn.textContent = originalLabel;
				feedback.textContent = cfg.i18n.networkError;
				feedback.classList.add('is-error');
			});
		});
	}

	// ── Automatic placement toggle ─────────────────────────────────────

	function bindPlacementButton() {
		var btn = document.getElementById('userprefs-placement');
		var feedback = document.getElementById('userprefs-placement-feedback');
		if (!btn || !feedback) return;

		btn.addEventListener('click', function () {
			var placed = btn.getAttribute('data-placed') === '1';
			btn.disabled = true;
			feedback.textContent = '';
			feedback.classList.remove('is-success', 'is-error');

			postForm(cfg.ajaxUrl, {
				action:    'userprefs_toggle_placement',
				nonce:     cfg.noncePlacement,
				placement: placed ? '0' : '1'
			})
			.then(function (json) {
				btn.disabled = false;

				if (!json || !json.success) {
					feedback.textContent = (json && json.data && json.data.message) || cfg.i18n.networkError;
					feedback.classList.add('is-error');
					return;
				}

				var nowPlaced = !!(json.data && json.data.placementOn);
				btn.setAttribute('data-placed', nowPlaced ? '1' : '0');
				btn.textContent = nowPlaced ? cfg.i18n.placementTurnOff : cfg.i18n.placementTurnOn;
				btn.classList.toggle('is-placed', nowPlaced);
				feedback.textContent = (json.data && json.data.message) || (nowPlaced ? cfg.i18n.placementIsOn : cfg.i18n.placementIsOff);
				feedback.classList.add('is-success');
			})
			.catch(function () {
				btn.disabled = false;
				feedback.textContent = cfg.i18n.networkError;
				feedback.classList.add('is-error');
			});
		});
	}

	// ── Generic form-encoded POST helper ───────────────────────────────

	function postForm(url, fields) {
		var body = Object.keys(fields)
			.map(function (k) { return encodeURIComponent(k) + '=' + encodeURIComponent(fields[k]); })
			.join('&');

		return fetch(url, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body
		}).then(function (res) { return res.json(); });
	}
})();
