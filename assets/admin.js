(function () {
	'use strict';

	if (typeof wpfhSsData === 'undefined') {
		return;
	}

	function postAjax(action, extraParams) {
		var body = new URLSearchParams();
		body.append('action', action);
		body.append('nonce', wpfhSsData.nonce);
		if (extraParams) {
			Object.keys(extraParams).forEach(function (k) {
				body.append(k, extraParams[k]);
			});
		}
		return fetch(wpfhSsData.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString()
		}).then(function (r) {
			return r.json();
		});
	}

	function updateStatsDom(stats) {
		if (!stats) {
			return;
		}
		var autoloadEl = document.getElementById('wpfh-ss-stat-autoload');
		if (autoloadEl) {
			autoloadEl.textContent = Number(stats.autoload_kb || 0).toFixed(1) + ' KB';
		}
		var totalEl = document.getElementById('wpfh-ss-stat-total');
		if (totalEl) {
			totalEl.textContent = String(stats.total_cleanable || 0);
		}
		var revEl = document.getElementById('wpfh-ss-stat-revisions');
		if (revEl) {
			revEl.textContent = String(stats.revisions || 0);
		}
		var transEl = document.getElementById('wpfh-ss-stat-expired_transients');
		if (transEl) {
			transEl.textContent = String(stats.expired_transients || 0);
		}

		['revisions', 'auto_drafts', 'trashed_posts', 'spam_comments', 'expired_transients', 'orphaned_postmeta'].forEach(function (k) {
			var pill = document.getElementById('wpfh-ss-count-' + k);
			if (pill && typeof stats[k] !== 'undefined') {
				pill.textContent = String(stats[k]);
			}
		});
	}

	document.addEventListener('DOMContentLoaded', function () {
		var refreshBtn = document.getElementById('wpfh-ss-refresh-btn');
		var sweepBtn = document.getElementById('wpfh-ss-run-sweep-btn');
		var statusEl = document.getElementById('wpfh-ss-sweep-status');

		if (refreshBtn) {
			refreshBtn.addEventListener('click', function () {
				refreshBtn.disabled = true;
				if (statusEl) {
					statusEl.textContent = wpfhSsData.i18n.refreshing;
				}
				postAjax('wpfh_ss_refresh_stats')
					.then(function (res) {
						if (res && res.success && res.data && res.data.stats) {
							updateStatsDom(res.data.stats);
							if (statusEl) {
								statusEl.textContent = 'Stats refreshed.';
							}
						}
					})
					.catch(function () {
						if (statusEl) {
							statusEl.textContent = wpfhSsData.i18n.error;
						}
					})
					.finally(function () {
						refreshBtn.disabled = false;
					});
			});
		}

		if (sweepBtn) {
			sweepBtn.addEventListener('click', function () {
				var checked = Array.prototype.slice
					.call(document.querySelectorAll('.wpfh-ss-sweep-cb:checked'))
					.map(function (cb) { return cb.value; });
				if (!checked.length) {
					if (statusEl) {
						statusEl.textContent = wpfhSsData.i18n.selectOne;
					}
					return;
				}
				sweepBtn.disabled = true;
				if (statusEl) {
					statusEl.textContent = wpfhSsData.i18n.sweeping;
				}
				postAjax('wpfh_ss_run_sweep', { tasks: checked.join(',') })
					.then(function (res) {
						if (res && res.success && res.data) {
							updateStatsDom(res.data.stats);
							if (statusEl) {
								statusEl.textContent = res.data.message || 'Sweep complete.';
							}
						} else if (statusEl) {
							statusEl.textContent = (res && res.data && res.data.message) ? res.data.message : wpfhSsData.i18n.error;
						}
					})
					.catch(function () {
						if (statusEl) {
							statusEl.textContent = wpfhSsData.i18n.error;
						}
					})
					.finally(function () {
						sweepBtn.disabled = false;
					});
			});
		}

		var purgeFontsBtn = document.getElementById('wpfh-ss-purge-fonts-btn');
		var fontsStatusEl = document.getElementById('wpfh-ss-fonts-status');
		if (purgeFontsBtn) {
			purgeFontsBtn.addEventListener('click', function () {
				purgeFontsBtn.disabled = true;
				if (fontsStatusEl) {
					fontsStatusEl.textContent = wpfhSsData.i18n.purging;
				}
				postAjax('wpfh_ss_purge_fonts')
					.then(function (res) {
						if (fontsStatusEl) {
							fontsStatusEl.textContent = (res && res.data && res.data.message) ? res.data.message : wpfhSsData.i18n.error;
						}
					})
					.finally(function () {
						purgeFontsBtn.disabled = false;
					});
			});
		}

		document.querySelectorAll('.wpfh-ss-toggle-autoload-btn').forEach(function (btn) {
			btn.addEventListener('click', function () {
				var opt = btn.getAttribute('data-option');
				var nextState = btn.getAttribute('data-next') || 'no';
				btn.disabled = true;
				postAjax('wpfh_ss_toggle_autoload', { option_name: opt, autoload: nextState })
					.then(function (res) {
						if (res && res.success && res.data) {
							updateStatsDom(res.data.stats);
							var row = btn.closest('tr');
							if (row) {
								var cell = row.querySelector('.wpfh-ss-autoload-state');
								if (cell) {
									cell.textContent = res.data.autoload;
								}
							}
							var isNowNo = res.data.autoload === 'no';
							btn.setAttribute('data-next', isNowNo ? 'yes' : 'no');
							btn.textContent = isNowNo ? 'Enable Autoload' : 'Disable Autoload';
						}
					})
					.finally(function () {
						btn.disabled = false;
					});
			});
		});

		var cronStatusEl = document.getElementById('wpfh-ss-cron-status');
		document.querySelectorAll('.wpfh-ss-cron-btn').forEach(function (btn) {
			btn.addEventListener('click', function () {
				var op = btn.getAttribute('data-op');
				var hook = btn.getAttribute('data-hook');
				var sig = btn.getAttribute('data-sig');
				var ts = btn.getAttribute('data-ts');
				btn.disabled = true;
				postAjax('wpfh_ss_cron_action', { cron_op: op, hook: hook, sig: sig, timestamp: ts })
					.then(function (res) {
						if (cronStatusEl && res && res.data && res.data.message) {
							cronStatusEl.textContent = res.data.message;
						}
						if (res && res.success && op === 'delete') {
							var row = btn.closest('tr');
							if (row) {
								row.remove();
							}
						}
					})
					.finally(function () {
						btn.disabled = false;
					});
			});
		});
	});
})();
