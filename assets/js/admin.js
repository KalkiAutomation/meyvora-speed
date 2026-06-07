/**
 * Meyvora Speed — Admin JS v3.0
 */
(function ($) {
	'use strict';

	var bulkCompressTotal = 0;

	function showNotice(msg, type) {
		var $n = $('#ms-save-notice');
		$n.removeClass('ms-notice--success ms-notice--error')
		  .addClass('ms-notice--' + type)
		  .text(msg)
		  .fadeIn(200);
		clearTimeout($n.data('timer'));
		$n.data('timer', setTimeout(function () { $n.fadeOut(300); }, 4000));
	}

	$(document).on('click', '.ms-nav-item', function (e) {
		e.preventDefault();
		var group = $(this).data('group');
		$('.ms-nav-item').removeClass('is-active');
		$(this).addClass('is-active');
		$('.ms-opt-panel').removeClass('is-active');
		var $panel = $('.ms-opt-panel[data-panel="' + group + '"]').addClass('is-active');
		$panel.css('opacity', 0).animate({ opacity: 1 }, 150);
		sessionStorage.setItem('meyvoraSpeedGroup', group);
		$('#ms-opt-sidebar').removeClass('is-open');
		$('#ms-sidebar-overlay').removeClass('is-visible');
	});

	$(document).on('click', '#ms-sidebar-overlay', function () {
		$('#ms-opt-sidebar').removeClass('is-open');
		$(this).removeClass('is-visible');
	});

	$(document).on('click', '#ms-sidebar-toggle', function () {
		$('#ms-opt-sidebar').toggleClass('is-open');
		$('#ms-sidebar-overlay').toggleClass('is-visible');
	});

	var savedGroup = sessionStorage.getItem('meyvoraSpeedGroup');
	if (savedGroup && $('.ms-nav-item[data-group="' + savedGroup + '"]').length) {
		$('.ms-nav-item[data-group="' + savedGroup + '"]').trigger('click');
	}

	$(document).on('change', '.ms-module-main > .ms-module-toggle .ms-toggle-input', function () {
		$(this).closest('.ms-module').toggleClass('is-enabled', $(this).prop('checked'));
	});

	/**
	 * Read data-option from the DOM attribute. jQuery .data('option') is unreliable for
	 * data-option (cache/parsing differs from the attribute), which can break saves.
	 */
	function msOptionKey($el) {
		var k = $el.attr('data-option');
		return typeof k === 'string' && k.length ? k : null;
	}

	function collectOptions() {
		var data = {};
		$('.ms-toggle-input[data-option]').each(function () {
			var key = msOptionKey($(this));
			if (!key) {
				return;
			}
			data[key] = $(this).prop('checked') ? '1' : '0';
		});
		$('.ms-sub-textarea[data-option]').each(function () {
			var key = msOptionKey($(this));
			if (!key) {
				return;
			}
			data[key] = $(this).val();
		});
		$('.ms-sub-number[data-option]').each(function () {
			var key = msOptionKey($(this));
			if (!key) {
				return;
			}
			data[key] = $(this).val();
		});
		$('.ms-sub-text[data-option]').each(function () {
			var key = msOptionKey($(this));
			if (!key) {
				return;
			}
			data[key] = $(this).val();
		});
		$('.ms-sub-select[data-option]').each(function () {
			var key = msOptionKey($(this));
			if (!key) {
				return;
			}
			data[key] = $(this).val();
		});
		return data;
	}

	var msSaveBtnHtml = '';

	$(function () {
		var $sb = $('#ms-save-btn');
		if ($sb.length) {
			msSaveBtnHtml = $sb.html();
		}
	});

	$(document).on('click', '#ms-save-btn', function () {
		var $btn = $(this);
		var savingLabel = (typeof meyvoraSpeedAdmin !== 'undefined' && meyvoraSpeedAdmin.saving) ? meyvoraSpeedAdmin.saving : 'Saving…';
		$btn.prop('disabled', true).html('<span class="ms-spinner"></span> ' + savingLabel);

		$.ajax({
			url:    ajaxurl,
			method: 'POST',
			data:   {
				action:  'meyvora_speed_save_options',
				nonce:   $('#ms-nonce').val(),
				options: collectOptions()
			},
			success: function (res) {
				if (res.success) {
					showNotice(res.data.message || 'Settings saved!', 'success');
					refreshBadges();
					$('#ms-unsaved-indicator').fadeOut(150);
				} else {
					showNotice((res.data && res.data.message) ? res.data.message : 'Error saving settings.', 'error');
				}
			},
			error: function () {
				showNotice(
					(typeof meyvoraSpeedAdmin !== 'undefined' && meyvoraSpeedAdmin.saveError) ? meyvoraSpeedAdmin.saveError : 'Save failed. Please try again.',
					'error'
				);
			},
			complete: function () {
				$btn.prop('disabled', false);
				if (msSaveBtnHtml) {
					$btn.html(msSaveBtnHtml);
				} else {
					$btn.html(
						(typeof meyvoraSpeedAdmin !== 'undefined' && meyvoraSpeedAdmin.save) ? meyvoraSpeedAdmin.save : 'Save Changes'
					);
				}
			}
		});
	});

	function refreshBadges() {
		var counts = {};
		$('.ms-module').each(function () {
			var panel = $(this).closest('.ms-opt-panel').data('panel');
			if (!counts[panel]) counts[panel] = 0;
			if ($(this).hasClass('is-enabled')) counts[panel]++;
		});
		$('.ms-nav-item').each(function () {
			var g     = $(this).data('group');
			var n     = counts[g] || 0;
			var $b    = $(this).find('.ms-nav-badge');
			if (n > 0) {
				$b.length ? $b.text(n) : $(this).append('<span class="ms-nav-badge">' + n + '</span>');
			} else {
				$b.remove();
			}
		});
	}

	var msPendingConfirmForm = null;

	$(document).on('submit', '.meyvora-speed-tool-form--confirm', function (e) {
		var msg = $(this).attr('data-meyvora-confirm');
		if (!msg) {
			return;
		}
		e.preventDefault();
		msPendingConfirmForm = this;
		$('#ms-confirm-message').text(String(msg));
		$('#ms-confirm-modal').addClass('is-visible').attr('aria-hidden', 'false');
	});

	$(document).on('click', '#ms-confirm-ok', function () {
		var f = msPendingConfirmForm;
		msPendingConfirmForm = null;
		$('#ms-confirm-modal').removeClass('is-visible').attr('aria-hidden', 'true');
		if (f) {
			f.submit();
		}
	});

	$(document).on('click', '#ms-confirm-cancel', function () {
		msPendingConfirmForm = null;
		$('#ms-confirm-modal').removeClass('is-visible').attr('aria-hidden', 'true');
	});

	function loadCompressionStats() {
		var $box = $('#meyvora-compression-stats');
		if (!$box.length) {
			return;
		}
		var nonce = $('#meyvora-tools-ajax-nonce').val();
		if (!nonce) {
			return;
		}
		$.post(ajaxurl, {
			action: 'meyvora_compression_stats',
			nonce: nonce
		}).done(function (res) {
			if (res.success && res.data && res.data.html) {
				$box.html(res.data.html);
			}
		});
	}

	function runBulkCompress(offset, $btn) {
		var $prog = $('#meyvora-compress-progress');
		var nonce = $('#meyvora-tools-ajax-nonce').val();
		if (!nonce) {
			if ($btn) {
				$btn.prop('disabled', false);
			}
			return;
		}
		if (offset === 0) {
			bulkCompressTotal = 0;
			$('#meyvora-compress-progress-bar').css('width', '0%');
		}
		$prog.show().text(
			(typeof meyvoraSpeedAdmin !== 'undefined' && meyvoraSpeedAdmin.compressing)
				? meyvoraSpeedAdmin.compressing
				: 'Compressing…'
		);
		$.post(ajaxurl, {
			action: 'meyvora_bulk_compress',
			nonce: nonce,
			offset: offset
		}).done(function (res) {
			if (!res.success) {
				$prog.text((res.data && res.data.message) ? res.data.message : 'Error');
				if ($btn) {
					$btn.prop('disabled', false);
				}
				return;
			}
			var d = res.data;
			var rem = typeof d.remaining !== 'undefined' ? d.remaining : 0;
			var next = typeof d.offset_next !== 'undefined' ? d.offset_next : offset;
			if (offset === 0 && typeof d.remaining !== 'undefined' && typeof d.offset_next !== 'undefined') {
				bulkCompressTotal = d.remaining + d.offset_next;
			}
			var done = typeof d.offset_next !== 'undefined' ? d.offset_next : offset;
			var pct = bulkCompressTotal > 0 ? Math.round(done / bulkCompressTotal * 100) : (rem === 0 ? 100 : 0);
			$('#meyvora-compress-progress-bar').css('width', pct + '%');
			$prog.text(
				(typeof meyvoraSpeedAdmin !== 'undefined' && meyvoraSpeedAdmin.compressBatch)
					? meyvoraSpeedAdmin.compressBatch.replace('%d', rem)
					: ('Remaining: ' + rem)
			);
			if (rem > 0) {
				runBulkCompress(next, $btn);
			} else {
				$('#meyvora-compress-progress-bar').css('width', '100%');
				$prog.text(
					(typeof meyvoraSpeedAdmin !== 'undefined' && meyvoraSpeedAdmin.compressDone)
						? meyvoraSpeedAdmin.compressDone
						: 'Bulk compression finished.'
				);
				loadCompressionStats();
				if ($btn) {
					$btn.prop('disabled', false);
				}
			}
		}).fail(function () {
			$prog.text(
				(typeof meyvoraSpeedAdmin !== 'undefined' && meyvoraSpeedAdmin.compressError)
					? meyvoraSpeedAdmin.compressError
					: 'Request failed.'
			);
			if ($btn) {
				$btn.prop('disabled', false);
			}
		});
	}

	$(document).on('click', '#meyvora-refresh-compression-stats', function () {
		loadCompressionStats();
	});

	$(document).on('click', '#meyvora-bulk-compress-images', function () {
		var $btn = $(this);
		if ($btn.prop('disabled')) {
			return;
		}
		$btn.prop('disabled', true);
		runBulkCompress(0, $btn);
	});

	function loadServerCompressionTest() {
		var $card = $('#meyvora-compression-status');
		if (!$card.length) {
			return;
		}
		var nonce = $('#meyvora-tools-ajax-nonce').val();
		if (!nonce) {
			return;
		}
		$('#meyvora-sc-gzip').text('…');
		$('#meyvora-sc-brotli').text('…');
		$.post(ajaxurl, {
			action: 'meyvora_test_compression',
			nonce: nonce
		}).done(function (res) {
			if (!res.success || !res.data) {
				var err = (typeof meyvoraSpeedAdmin !== 'undefined' && meyvoraSpeedAdmin.compressError)
					? meyvoraSpeedAdmin.compressError
					: 'Test failed.';
				$('#meyvora-sc-gzip').text(err).attr('data-state', 'error');
				$('#meyvora-sc-brotli').text('—').attr('data-state', 'error');
				return;
			}
			var d = res.data;
			var yes = (typeof meyvoraSpeedAdmin !== 'undefined' && meyvoraSpeedAdmin.scActive)
				? meyvoraSpeedAdmin.scActive
				: 'Active';
			var no = (typeof meyvoraSpeedAdmin !== 'undefined' && meyvoraSpeedAdmin.scInactive)
				? meyvoraSpeedAdmin.scInactive
				: 'Not detected';
			$('#meyvora-sc-gzip').text(d.gzip ? yes : no).attr('data-state', d.gzip ? 'yes' : 'no');
			$('#meyvora-sc-brotli').text(d.brotli ? yes : no).attr('data-state', d.brotli ? 'yes' : 'no');
			if (d.software) {
				$('#meyvora-sc-server-static').text(d.software);
			}
		}).fail(function () {
			$('#meyvora-sc-gzip').text('—').attr('data-state', 'error');
			$('#meyvora-sc-brotli').text('—').attr('data-state', 'error');
		});
	}

	$(function () {
		loadServerCompressionTest();
	});

	$(document).on('click', '#meyvora-test-compression', function () {
		loadServerCompressionTest();
	});

	function getAdminNonce() {
		return $('#meyvora-admin-ajax-nonce').val() || '';
	}

	$(document).on('click', '#meyvora-safe-mode-enable', function () {
		var n = getAdminNonce();
		if (!n) {
			return;
		}
		$.post(ajaxurl, {
			action: 'meyvora_toggle_safe_mode',
			nonce: n,
			enable: '1'
		}).done(function (res) {
			if (res.success) {
				window.location.reload();
			}
		});
	});

	$(document).on('click', '#meyvora-safe-mode-disable', function () {
		var n = getAdminNonce();
		if (!n) {
			return;
		}
		$.post(ajaxurl, {
			action: 'meyvora_toggle_safe_mode',
			nonce: n,
			enable: '0'
		}).done(function (res) {
			if (res.success) {
				window.location.reload();
			}
		});
	});

	function refreshDashboardCacheStats() {
		var n = getAdminNonce();
		if (!n || !$('#meyvora-dashboard-cache-widget').length) {
			return;
		}
		$.post(ajaxurl, {
			action: 'meyvora_cache_stats',
			nonce: n
		}).done(function (res) {
			if (res.success && res.data) {
				$('#meyvora-dashboard-cache-count').text(res.data.count);
				$('#meyvora-dashboard-cache-size').text(res.data.size);
			}
		});
	}

	$(document).on('click', '#meyvora-dashboard-cache-clear', function () {
		var n = getAdminNonce();
		var $msg = $('#meyvora-dashboard-cache-msg');
		if (!n) {
			return;
		}
		$msg.text('');
		$.post(ajaxurl, {
			action: 'meyvora_clear_page_cache',
			nonce: n
		}).done(function (res) {
			if (res.success) {
				$msg.text(res.data.message || 'Cache cleared.');
				refreshDashboardCacheStats();
			} else {
				$msg.text((res.data && res.data.message) ? res.data.message : 'Error');
			}
		}).fail(function () {
			$msg.text('Request failed.');
		});
	});

	$(document).on('click', '#meyvora-dashboard-cache-preload', function () {
		var n = getAdminNonce();
		var $msg = $('#meyvora-dashboard-cache-msg');
		if (!n) {
			return;
		}
		$msg.text('');
		$.post(ajaxurl, {
			action: 'meyvora_start_preload',
			nonce: n
		}).done(function (res) {
			if (res.success) {
				$msg.text(
					(typeof meyvoraSpeedAdmin !== 'undefined' && meyvoraSpeedAdmin.preloadStarted)
						? meyvoraSpeedAdmin.preloadStarted
						: 'Preload started.'
				);
			} else {
				$msg.text((res.data && res.data.message) ? res.data.message : 'Error');
			}
		}).fail(function () {
			$msg.text('Request failed.');
		});
	});

	$(document).on('click', '#meyvora-dashboard-cache-install', function () {
		var n = getAdminNonce();
		var $msg = $('#meyvora-dashboard-cache-msg');
		if (!n) {
			return;
		}
		$msg.text('');
		$.post(ajaxurl, {
			action: 'meyvora_install_cache_dropin',
			nonce: n
		}).done(function (res) {
			if (res.success) {
				$msg.text('Cache drop-in installed. Reloading…');
				window.location.reload();
			} else {
				$msg.text((res.data && res.data.message) ? res.data.message : 'Error');
			}
		}).fail(function () {
			$msg.text('Request failed.');
		});
	});

	function getToolsNonce() {
		return $('#meyvora-tools-ajax-nonce').val() || '';
	}

	$(document).on('click', '#meyvora-export-settings', function () {
		var nonce = getToolsNonce();
		if (!nonce) {
			return;
		}
		var $btn = $(this);
		$btn.prop('disabled', true);
		$.post(ajaxurl, {
			action: 'meyvora_export_settings',
			nonce: nonce
		}).done(function (res) {
			if (!res.success || !res.data || !res.data.json) {
				window.alert((res.data && res.data.message) ? res.data.message : 'Export failed.');
				return;
			}
			var blob = new Blob([res.data.json], { type: 'application/json;charset=utf-8' });
			var url = URL.createObjectURL(blob);
			var a = document.createElement('a');
			a.href = url;
			a.download = res.data.filename || 'meyvora-speed-settings.json';
			document.body.appendChild(a);
			a.click();
			document.body.removeChild(a);
			URL.revokeObjectURL(url);
		}).fail(function () {
			window.alert('Export failed.');
		}).always(function () {
			$btn.prop('disabled', false);
		});
	});

	$(document).on('click', '#meyvora-import-settings-btn', function () {
		var nonce = getToolsNonce();
		if (!nonce) {
			return;
		}
		var fileInput = document.getElementById('meyvora-import-settings-file');
		var file = fileInput && fileInput.files && fileInput.files[0];
		var $msg = $('#meyvora-import-settings-msg');
		if (!file) {
			$msg.text((typeof meyvoraSpeedAdmin !== 'undefined' && meyvoraSpeedAdmin.importPickFile)
				? meyvoraSpeedAdmin.importPickFile
				: 'Please choose a JSON file.');
			return;
		}
		var reader = new FileReader();
		reader.onload = function (e) {
			var text = e.target && e.target.result ? String(e.target.result) : '';
			$msg.text('');
			$.post(ajaxurl, {
				action: 'meyvora_import_settings',
				nonce: nonce,
				json: text
			}).done(function (res) {
				if (res.success && res.data && res.data.message) {
					$msg.text(res.data.message);
					setTimeout(function () {
						window.location.reload();
					}, 1500);
				} else {
					$msg.text((res.data && res.data.message) ? res.data.message : 'Import failed.');
				}
			}).fail(function () {
				$msg.text('Import failed.');
			});
		};
		reader.readAsText(file);
	});

	function renderDbCleanupResultsTable(results) {
		var $wrap = $('#meyvora-db-cleanup-results-wrap');
		if (!$wrap.length || !results) {
			return;
		}
		var labels = {
			spam_comments: 'Spam comments removed',
			trashed_comments: 'Trashed comments removed',
			old_pending_comments: 'Old pending comments removed',
			orphaned_comment_meta: 'Orphaned comment meta rows',
			expired_transients: 'Expired transients removed',
			old_auto_drafts: 'Old auto-drafts removed',
			old_trash: 'Old trashed posts removed',
			orphaned_post_meta: 'Orphaned post meta rows',
			total_rows: 'Total rows affected'
		};
		var html = '';
		if (results.run_at) {
			html += '<p><strong>Last run:</strong> ' + String(results.run_at).replace(/</g, '&lt;') + '</p>';
		}
		html += '<div class="ms-cleanup-grid" id="meyvora-db-cleanup-results-table">';
		Object.keys(labels).forEach(function (k) {
			if (typeof results[k] !== 'undefined') {
				html += '<span class="ms-cleanup-key">' + labels[k] + '</span>';
				html += '<span class="ms-cleanup-val">' + String(results[k]) + '</span>';
			}
		});
		html += '</div>';
		$wrap.html(html);
	}

	$(document).on('click', '#meyvora-db-cleanup-run', function () {
		var nonce = getToolsNonce();
		if (!nonce) {
			return;
		}
		var $btn = $(this);
		$btn.prop('disabled', true);
		$.post(ajaxurl, {
			action: 'meyvora_run_db_cleanup',
			nonce: nonce
		}).done(function (res) {
			if (res.success && res.data && res.data.results) {
				renderDbCleanupResultsTable(res.data.results);
			} else {
				window.alert((res.data && res.data.message) ? res.data.message : 'Cleanup failed.');
			}
		}).fail(function () {
			window.alert('Request failed.');
		}).always(function () {
			$btn.prop('disabled', false);
		});
	});

	$(document).on('change', '#meyvora-db-cleanup-frequency', function () {
		var nonce = getToolsNonce();
		if (!nonce) {
			return;
		}
		var $sel = $(this);
		$.post(ajaxurl, {
			action: 'meyvora_save_db_cleanup_frequency',
			nonce: nonce,
			frequency: $sel.val()
		}).done(function (res) {
			if (!res.success) {
				window.alert((res.data && res.data.message) ? res.data.message : 'Could not save schedule.');
			}
		}).fail(function () {
			window.alert('Request failed.');
		});
	});

	(function () {
		var $w = $('#ms-psi-widget');
		if (!$w.length) {
			return;
		}

		var circ = 2 * Math.PI * 54;

		function psiMetricPillClass(mod) {
			if (mod === 'ms-psi-good') {
				return 'ms-status-ok';
			}
			if (mod === 'ms-psi-poor') {
				return 'ms-status-err';
			}
			return 'ms-status-warn';
		}

		function getNonce() {
			return $('#ms-psi-nonce').val() || '';
		}

		function getTestUrl() {
			var u = ($('#ms-psi-track-url').val() || '').trim();
			if (u) {
				return u;
			}
			return $w.attr('data-test-url') || '';
		}

		function setLoading(on) {
			$w.toggleClass('ms-psi-is-loading', on);
			$w.find('.ms-psi-refresh').prop('disabled', on);
			$w.find('.ms-psi-check').prop('disabled', on);
		}

		function applyPsiPayload(d, isEmpty) {
			var $score = $('#ms-psi-score-display');
			var $arc = $('.ms-psi-gauge-arc');
			var $main = $('#ms-psi-main');
			var $err = $('#ms-psi-error');
			var $fb = $('#ms-psi-fallback');

			$err.attr('hidden', true).text('').hide();
			$fb.attr('hidden', true).hide();

			if (!d || d.cache_miss || isEmpty) {
				$score.text('—').removeClass('ms-psi-good ms-psi-needs-improvement ms-psi-poor').removeAttr('style');
				$arc.css('stroke-dashoffset', circ).removeClass('ms-psi-good ms-psi-needs-improvement ms-psi-poor');
				$('.ms-psi-lcp, .ms-psi-tbt, .ms-psi-cls, .ms-psi-ttfb, .ms-psi-si').text('—');
				$('.ms-psi-metric-dot').removeClass('ms-psi-good ms-psi-needs-improvement ms-psi-poor');
				$('.ms-psi-metric').removeClass('ms-status-ok ms-status-warn ms-status-err');
				$main.addClass('ms-psi-main--empty');
				return;
			}

			var score = parseInt(d.score, 10);
			if (isNaN(score)) {
				score = 0;
			}
			var mod = d.modifier || 'ms-psi-good';
			var col = d.score_color || '#639922';

			$score.text(score).css('color', col).removeClass('ms-psi-good ms-psi-needs-improvement ms-psi-poor').addClass(mod);
			$arc.removeClass('ms-psi-good ms-psi-needs-improvement ms-psi-poor').addClass(mod)
				.css('stroke-dashoffset', circ * (1 - Math.min(100, Math.max(0, score)) / 100));
			$('.ms-psi-lcp').text(d.lcp || '—');
			$('.ms-psi-tbt').text(d.fid || '—');
			$('.ms-psi-cls').text(d.cls || '—');
			$('.ms-psi-ttfb').text(d.ttfb || '—');
			$('.ms-psi-si').text(d.speed_index || '—');
			$('.ms-psi-metric-dot').removeClass('ms-psi-good ms-psi-needs-improvement ms-psi-poor').addClass(mod);
			$('.ms-psi-metric').removeClass('ms-status-ok ms-status-warn ms-status-err').addClass(psiMetricPillClass(mod));
			$main.removeClass('ms-psi-main--empty');
			if (d.cache_label) {
				$('.ms-psi-cache-age').text(d.cache_label);
			}
			$('#ms-psi-cta').hide();
		}

		function runFetch(cacheOnly) {
			var nonce = getNonce();
			if (!nonce) {
				return;
			}
			setLoading(true);
			$.post(ajaxurl, {
				action: 'meyvora_fetch_pagespeed',
				nonce: nonce,
				url: getTestUrl(),
				strategy: $w.attr('data-strategy') || 'mobile',
				cache_only: cacheOnly ? '1' : ''
			}).done(function (res) {
				if (!res || res.success === false) {
					var msg = (res && res.data && res.data.message) ? res.data.message : 'Error';
					$('#ms-psi-error').removeAttr('hidden').text(msg).show();
					$('#ms-psi-fallback').removeAttr('hidden').show();
					return;
				}
				var d = res.data;
				if (d.cache_miss) {
					applyPsiPayload(null, true);
					$('#ms-psi-cta').show();
					return;
				}
				applyPsiPayload(d, false);
			}).fail(function () {
				$('#ms-psi-error').removeAttr('hidden').text(
					(typeof meyvoraSpeedAdmin !== 'undefined' && meyvoraSpeedAdmin.psiFetchError)
						? meyvoraSpeedAdmin.psiFetchError
						: 'Request failed.'
				).show();
				$('#ms-psi-fallback').removeAttr('hidden').show();
			}).always(function () {
				setLoading(false);
			});
		}

		$(document).on('click', '.ms-psi-tab', function () {
			var s = $(this).data('strategy');
			if (!s) {
				return;
			}
			$('.ms-psi-tab').removeClass('is-active').attr('aria-selected', 'false');
			$(this).addClass('is-active').attr('aria-selected', 'true');
			$w.attr('data-strategy', s);
			runFetch(true);
		});

		$(document).on('click', '#ms-psi-refresh, #ms-psi-check', function () {
			runFetch(false);
		});

		$(document).on('click', '#ms-psi-save-prefs', function () {
			var nonce = getNonce();
			if (!nonce) {
				return;
			}
			var $msg = $('#ms-psi-save-msg');
			$msg.text('');
			$.post(ajaxurl, {
				action: 'meyvora_save_pagespeed_settings',
				nonce: nonce,
				pagespeed_api_key: $('#ms-psi-api-key').val(),
				pagespeed_track_url: $('#ms-psi-track-url').val()
			}).done(function (res) {
				if (res.success) {
					var nu = ($('#ms-psi-track-url').val() || '').trim();
					if (nu) {
						$w.attr('data-test-url', nu);
					}
					$msg.text((typeof meyvoraSpeedAdmin !== 'undefined' && meyvoraSpeedAdmin.psiSaved) ? meyvoraSpeedAdmin.psiSaved : 'Saved.');
				} else {
					$msg.text((res.data && res.data.message) ? res.data.message : 'Error');
				}
			}).fail(function () {
				$msg.text((typeof meyvoraSpeedAdmin !== 'undefined' && meyvoraSpeedAdmin.psiSaveError) ? meyvoraSpeedAdmin.psiSaveError : 'Error');
			});
		});

		$(document).on('click', '#ms-psi-clear-cache', function () {
			var nonce = getNonce();
			if (!nonce) {
				return;
			}
			$.post(ajaxurl, {
				action: 'meyvora_clear_pagespeed_cache',
				nonce: nonce
			}).done(function (res) {
				if (res.success && res.data) {
					$('#ms-psi-save-msg').text(
						'Cleared ' + (res.data.deleted || 0) + ' entries.'
					);
				}
				applyPsiPayload(null, true);
				$('#ms-psi-cta').show();
			});
		});

		if ($w.attr('data-auto-fetch') === 'true') {
			runFetch(false);
		}
	})();

	$(document).on('click', '#meyvora-speed-copy-info', function () {
		var rows = [];
		$('#meyvora-speed-info-table tr').each(function () {
			var l = $(this).find('th').text().trim();
			var v = $(this).find('td').text().trim();
			if (l) rows.push(l + ': ' + v);
		});
		if (navigator.clipboard) {
			navigator.clipboard.writeText(rows.join('\n')).then(function () {
				$('#meyvora-speed-copy-info').text('Copied!');
				setTimeout(function () { $('#meyvora-speed-copy-info').text('Copy to Clipboard'); }, 2000);
			});
		}
	});

	$(document).on('input', '#ms-module-search', function () {
		var q = $(this).val().toLowerCase().trim();
		var $allPanels = $('.ms-opt-panel');
		var $allModules = $allPanels.find('.ms-module');

		if (!q) {
			// Restore: show all modules, show only the previously active panel.
			$allModules.show();
			$('.ms-search-empty').remove();
			// If the search is cleared, go back to the panel stored in sessionStorage
			// (or the first panel if nothing stored).
			var savedGroup = sessionStorage.getItem('meyvoraSpeedGroup');
			if (savedGroup && $('.ms-nav-item[data-group="' + savedGroup + '"]').length) {
				$('.ms-nav-item[data-group="' + savedGroup + '"]').trigger('click');
			} else {
				$('.ms-nav-item').first().trigger('click');
			}
			return;
		}

		// When searching, show ALL panels so matches in any group are visible.
		$allPanels.addClass('is-active');
		$('.ms-nav-item').removeClass('is-active');

		var visible = 0;
		$allModules.each(function () {
			var title = $(this).find('.ms-module-title').text().toLowerCase();
			var desc = $(this).find('.ms-module-desc').text().toLowerCase();
			var match = title.indexOf(q) !== -1 || desc.indexOf(q) !== -1;
			$(this).toggle(match);
			if (match) {
				visible++;
			}
		});

		$('.ms-search-empty').remove();
		if (!visible) {
			$('#ms-opt-panels').append(
				'<p class="ms-search-empty" style="padding:1.5rem;color:#64748b;text-align:center;font-size:.9rem;">'
				+ 'No modules match &ldquo;' + $('<div>').text(q).html() + '&rdquo;.'
				+ '</p>'
			);
		}
	});

	$(document).on('change', '.ms-toggle-input, .ms-sub-textarea, .ms-sub-number, .ms-sub-text, .ms-sub-select', function () {
		$('#ms-unsaved-indicator').fadeIn(150);
	});

})(jQuery);
