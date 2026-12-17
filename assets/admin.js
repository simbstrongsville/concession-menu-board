/* Concession Menu Board: wp-admin helpers (media picker, colors, screen type toggle). */
jQuery(function ($) {
	'use strict';

	$('.cmb-color').wpColorPicker();

	$('.cmb-media-field').each(function () {
		var $f = $(this);
		var multiple = $f.data('multiple') === 1 || $f.data('multiple') === '1';
		var library = $f.data('library');
		var $ids = $f.find('.cmb-media-ids');
		var $preview = $f.find('.cmb-media-preview');
		var frame;

		function thumb(att) {
			if (att.type === 'video') {
				return $('<span/>').css({ width: 80, height: 80, display: 'flex', alignItems: 'center', justifyContent: 'center', background: '#222', color: '#fff', fontSize: 11, textAlign: 'center', overflow: 'hidden' }).text('▶ ' + att.title);
			}
			var src = att.sizes && att.sizes.thumbnail ? att.sizes.thumbnail.url : att.url;
			return multiple
				? $('<img/>').attr({ src: src, width: 80, height: 80, alt: '' }).css('object-fit', 'cover')
				: $('<img/>').attr({ src: att.url, alt: '' }).css({ maxHeight: 80, background: '#333', padding: 6 });
		}

		$f.on('click', '.cmb-media-pick', function (e) {
			e.preventDefault();
			if (!frame) {
				var opts = { multiple: multiple ? 'add' : false };
				if (library) opts.library = { type: library };
				frame = wp.media(opts);
				frame.on('open', function () {
					var sel = frame.state().get('selection');
					sel.reset();
					String($ids.val()).split(',').forEach(function (id) {
						id = parseInt(id, 10);
						if (id) {
							var a = wp.media.attachment(id);
							a.fetch();
							sel.add(a);
						}
					});
				});
				frame.on('select', function () {
					var atts = frame.state().get('selection').toJSON();
					$ids.val(atts.map(function (a) { return a.id; }).join(','));
					$preview.empty();
					atts.forEach(function (a) { $preview.append(thumb(a)); });
				});
			}
			frame.open();
		});

		$f.on('click', '.cmb-media-clear', function (e) {
			e.preventDefault();
			$ids.val(multiple ? '' : '0');
			$preview.empty();
		});
	});

	function toggleType() {
		var type = $('input[name="cmb_screen_type"]:checked').val();
		if (!type) return;
		$('.cmb-for-menu').toggle(type === 'menu');
		$('.cmb-for-media').toggle(type === 'media');
	}
	$(document).on('change', 'input[name="cmb_screen_type"]', toggleType);
	toggleType();
});
