/**
 * Remember that a Hubu admin notice was dismissed, so it stays dismissed.
 *
 * WordPress hides a dismissible notice when its close button is clicked; this
 * tells the notification center too. Each notice carries its own id and nonce.
 *
 * @param {Function} $ jQuery.
 */
(function ($) {
	$(document).on(
		'click',
		'.wp-helpers-notice.is-dismissible .notice-dismiss',
		function () {
			const notice = $(this).closest('.wp-helpers-notice');

			$.post(window.ajaxurl, {
				action: 'wp_helpers_notice_dismissible',
				security: notice.data('security'),
				notificationId: notice.attr('id'),
			});
		}
	);
})(jQuery);
