/**
 * The "rate us" notice on the Hubu dashboard (Hubu\Admin\Ask_Review).
 *
 * "Maybe later" only closes the notice, which snoozes it. "Yes" and "I already
 * did" also record that the site owner reviewed, so it never comes back.
 */
/* global hubuReviewNotice */
(function ($) {
	$(function () {
		const notice = $('#hubu_review_plugin_notice');

		notice.on('click', '.hubu-dismiss-review-notice', function (e) {
			const link = $(this);

			// "Yes" opens the review form in a new tab; the rest stay here.
			if (!link.hasClass('hubu-review-action')) {
				e.preventDefault();
			}

			if (!link.hasClass('hubu-maybe-later-action')) {
				$.post(hubuReviewNotice.ajaxUrl, {
					action: 'hubu_already_reviewed',
					security: hubuReviewNotice.nonce,
				});
			}

			notice.find('.notice-dismiss').trigger('click');
		});
	});
})(jQuery);
