/* SilverHawk Click Tracker — admin settings screen */
(function ($) {
	'use strict';

	$(function () {
		var $bar = $('#shctr-bar-preview');

		// Tabs.
		function showTab(tab) {
			$('.shctr-tabs .nav-tab').removeClass('nav-tab-active').filter('[data-tab="' + tab + '"]').addClass('nav-tab-active');
			$('.shctr-panel').removeClass('is-active').filter('[data-panel="' + tab + '"]').addClass('is-active');
		}
		$('.shctr-tabs .nav-tab').on('click', function (e) {
			e.preventDefault();
			var tab = $(this).data('tab');
			showTab(tab);
			if (window.history && history.replaceState) { history.replaceState(null, '', '#' + tab); }
		});
		var hash = (window.location.hash || '').replace('#', '');
		if (hash && $('.shctr-panel[data-panel="' + hash + '"]').length) { showTab(hash); }

		// Keep the current tab after saving.
		$('.shctr-form').on('submit', function () {
			var tab = $('.shctr-tabs .nav-tab-active').data('tab');
			var $ref = $(this).find('input[name="_wp_http_referer"]');
			if ($ref.length && tab) { $ref.val($ref.val().split('#')[0] + '#' + tab); }
		});

		// Ask before deleting data (Reports).
		$('.shctr-clear-form').on('submit', function () {
			return window.confirm($(this).data('confirm'));
		});

		// Live preview.
		function val(key) {
			var $f = $('[data-shctr="' + key + '"]');
			if (!$f.length) { return ''; }
			if ($f.is(':checkbox')) { return $f.is(':checked') ? 1 : 0; }
			return $f.val();
		}
		function px(key) { return (parseFloat(val(key)) || 0) + 'px'; }

		function update() {
			if (!$bar.length) { return; }
			var el = $bar.get(0);
			var font = $.trim(val('font_family')) || 'inherit';
			var vars = {
				'--shctr-z': 5,
				'--shctr-strip': Number(val('strip_transparent')) ? 'transparent' : val('strip_bg'),
				'--shctr-sp-t': px('strip_pad_top'),
				'--shctr-sp-b': px('strip_pad_bottom'),
				'--shctr-sp-s': px('strip_pad_side'),
				'--shctr-btn': val('btn_bg'),
				'--shctr-txt': val('btn_text'),
				'--shctr-r': px('btn_radius'),
				'--shctr-pv': px('btn_pad_v'),
				'--shctr-ph': px('btn_pad_h'),
				'--shctr-bw': px('btn_border_width'),
				'--shctr-bc': val('btn_border_color'),
				'--shctr-shadow': Number(val('btn_shadow')) ? '0 2px 8px rgba(0,0,0,.25)' : 'none',
				'--shctr-font': font,
				'--shctr-s1': px('line1_size'),
				'--shctr-w1': val('line1_weight'),
				'--shctr-s2': px('line2_size'),
				'--shctr-w2': val('line2_weight'),
				'--shctr-ls': px('letter_spacing'),
				'--shctr-gap': px('line_gap'),
				'--shctr-tt': val('text_transform') === 'uppercase' ? 'uppercase' : 'none'
			};
			$.each(vars, function (k, v) { el.style.setProperty(k, v); });
			$bar.find('.shctr-bar__l1').text(val('line1'));
			var l2 = val('line2');
			$bar.find('.shctr-bar__l2').text(l2).css('display', $.trim(l2) ? 'block' : 'none');
			$bar.toggleClass('shctr-bar--fade', val('tap_effect') === 'fade');
		}

		$(document).on('input change', '[data-shctr]', update);
		$bar.on('click', 'a', function (e) { e.preventDefault(); });

		$('.shctr-color').wpColorPicker({
			change: function (event, ui) {
				$(event.target).val(ui.color.toString());
				update();
			},
			clear: function () { setTimeout(update, 0); }
		});

		update();

		// Tracking rules repeater.
		var $rules = $('#shctr-rules tbody');
		function reindex() {
			$rules.find('tr').each(function (i) {
				$(this).find('input').each(function () {
					this.name = this.name.replace(/\[rules\]\[\d+\]/, '[rules][' + i + ']');
				});
			});
		}
		$('#shctr-add-rule').on('click', function () {
			var $row = $rules.find('tr').last().clone();
			$row.find('input').val('');
			$rules.append($row);
			reindex();
			$row.find('input').first().trigger('focus');
		});
		$rules.on('click', '.shctr-del-rule', function () {
			if ($rules.find('tr').length > 1) {
				$(this).closest('tr').remove();
			} else {
				$(this).closest('tr').find('input').val('');
			}
			reindex();
		});
	});
})(jQuery);
