/**
 * Hubu
 *
 * @version 0.9.0
 * @author  Hubu
 */

/**
 * External Dependencies
 */
import $ from 'jquery';

class HubuDashboard {
	/**
	 * Class constructor
	 */
	constructor() {
		this.updateModules();
	}

	// Enable/Disable Modules
	updateModules() {
		$('.hubu-box.is-pro').on('click', function (e) {
			e.preventDefault();
			window.open(
				'//hubu.pro/pricing/?utm_source=Plugin&utm_medium=Unlock%20PRO%20Module%20Box&utm_campaign=WP'
			);
			return false;
		});
		$('.hubu-modules').on('change', function () {
			const button = $(this),
				box = button.closest('.hubu-box'),
				isChecked = button.is(':checked'),
				value = button.val();

			box.addClass('saving');
			$.ajax({
				url: hubu.api.root + 'hubu/v1/saveModule',
				method: 'POST',
				beforeSend(xhr) {
					xhr.setRequestHeader('X-WP-Nonce', hubu.api.nonce);
				},
				data: {
					module: value,
					state: isChecked ? 'on' : 'off',
				},
			}).done(function (response) {
				if (!response) {
					// eslint-disable-next-line no-alert -- Deliberate failure feedback; the request returned nothing and there is no notice area on this screen.
					window.alert('Something went wrong! Please try again.');
					return;
				}

				box.removeClass('saving');
				box.toggleClass('active', isChecked);

				// A module can add or remove submenu items: refresh Hubu's
				// submenu from a fresh copy of this page.
				$.ajax({
					url: window.location.pathname + window.location.search,
					method: 'GET',
				}).done(function (responseMenu) {
					if (responseMenu) {
						const incoming = $(responseMenu).find(
							'#toplevel_page_hubu'
						);
						const current = $('#toplevel_page_hubu > .wp-submenu');
						if (
							incoming.length &&
							incoming.find('> .wp-submenu > li').length !==
								current.children('li').length
						) {
							current.fadeOut(200, function () {
								current
									.html(
										incoming
											.find('> .wp-submenu')
											.hide()
											.children()
									)
									.fadeIn(400);
							});
						}
					}
				});
			});
		});
	}
}

$(function () {
	new HubuDashboard();
});
