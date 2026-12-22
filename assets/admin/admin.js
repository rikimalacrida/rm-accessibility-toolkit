/* RM Accessibility Toolkit admin: color pickers. */
(function ($) {
	'use strict';
	$(function () {
		if ($.fn.wpColorPicker) {
			$('.rm-a11y-color:not([disabled])').wpColorPicker();
		}
	});
})(jQuery);
