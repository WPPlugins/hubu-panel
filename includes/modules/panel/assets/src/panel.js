/*!
 * Hubu - Panel
 *
 * @version 0.9.0
 * @author  Hubu
 */

/**
 * External Dependencies
 */
import jQuery from 'jquery';

/**
 * WordPress dependencies
 */
import { __ } from '@wordpress/i18n';

(function ($) {
	// Document Ready
	$(function () {
		const isRtl = $('html').attr('data-textdirection') === 'rtl';
		const alert = $('.alert');

		// Initialize toastr options. `escapeHtml`: a toast prints text, never
		// markup — its words come from the server, partly from admin-authored
		// field labels and extensions' filters (security audit FP-04).
		toastr.options = {
			autoDismiss: true,
			closeButton: true,
			newestOnTop: true,
			progressBar: true,
			positionClass: 'toast-top-right',
			onclick: null,
			rtl: isRtl,
			escapeHtml: true,
		};

		/**
		 * A server message as plain text.
		 *
		 * The server escapes what it sends (`esc_html__`), and the toast now
		 * escapes what it prints, so the entities are decoded first or an
		 * apostrophe would show as `&#039;`. A `<textarea>` parses what it is
		 * given as text, never as elements, so nothing in it can run.
		 *
		 * @param {*} text - Message text, possibly HTML-escaped.
		 * @return {string} The text as a reader should see it.
		 */
		function plain(text) {
			const box = document.createElement('textarea');
			box.innerHTML = text === undefined || text === null ? '' : text;
			return box.value;
		}

		// Initialize feather icons
		// if (feather) {
		//     feather.replace({
		//         width: 14,
		//         height: 14
		//     });
		// }

		// Get form elements
		const accountSettingsForm = $('#hubu-account-settings');
		const accountSecurityForm = $('#hubu-account-security');

		/**
		 * Render a canonical response envelope into the inline alert and a toast.
		 *
		 * The envelope is the same on success and failure — only the HTTP status
		 * differs — so both jQuery callbacks funnel through here.
		 *
		 * @param {Object} response - Canonical envelope, or anything falsy.
		 * @return {boolean} True when an envelope was rendered.
		 */
		function render(response) {
			if (!response || response.message === undefined) {
				return false;
			}

			alert.text(plain(response.message.title));
			const alertType =
				response.type === 'error' ? 'danger' : response.type;
			alert.addClass(`alert alert-${alertType}`).removeClass('d-none');

			const toast = toastr[response.type] || toastr.error;
			toast(plain(response.message.body), plain(response.message.title));

			return true;
		}

		/**
		 * Continue into the step a held change needs, when the server asks.
		 *
		 * A changed email or phone that must be proven first answers
		 * `verification_required` with the code page's URL and the fields it
		 * reads. The page renders from a POST (it carries the code's token and
		 * the masked destination), so the fields are posted rather than put in
		 * a query string. Both come from the server; nothing is built here.
		 *
		 * @param {Object} response - Canonical envelope.
		 * @return {boolean} True when the browser is leaving for that step.
		 */
		function continueToNextStep(response) {
			if (
				!response ||
				response.code !== 'verification_required' ||
				!response.redirect_url ||
				!response.fields
			) {
				return false;
			}

			const next = $('<form>', {
				method: 'POST',
				action: response.redirect_url,
			}).addClass('d-none');

			Object.keys(response.fields).forEach((name) => {
				next.append(
					$('<input>', {
						type: 'hidden',
						name,
						value: response.fields[name],
					})
				);
			});

			next.appendTo(document.body).trigger('submit');

			return true;
		}

		/**
		 * Handle AJAX form submission (without validation)
		 * @param {jQuery} form - The form element
		 * @param {string} restEndpoint - API endpoint for the form
		 */
		function handleFormSubmit(form, restEndpoint) {
			const formData = form.serialize();

			$.ajax({
				url: hubu.api.root + 'hubu/v1/panel/' + restEndpoint,
				type: 'POST',
				data: formData,
				beforeSend(xhr) {
					xhr.setRequestHeader('X-WP-Nonce', hubu.api.nonce);
					alert
						.removeClass(function (i, c) {
							return (c.match(/\balert-\S+\b/g) || []).join(' ');
						})
						.addClass('d-none');
					form.block({
						message:
							'<div class="spinner-border text-primary" role="status"></div>',
						css: {
							backgroundColor: 'transparent',
							border: '0',
						},
						overlayCSS: {
							backgroundColor: '#fff',
							opacity: 0.8,
						},
					});
				},
				success(response) {
					render(response);

					if (continueToNextStep(response)) {
						return;
					}

					if (response.success) {
						if (response.redirect_url !== undefined) {
							location.replace(response.redirect_url);
						}
					}
				},
				error(xhr) {
					/*
					 * A failed business outcome now arrives with its real HTTP
					 * status (400/403/409/429/...), so jQuery routes it here
					 * rather than to success(). The body is still the canonical
					 * envelope, so render it — falling back to the generic
					 * message only when there is no envelope to show (a network
					 * failure, or a 500 that never reached the application).
					 */
					if (render(xhr && xhr.responseJSON)) {
						return;
					}

					const errorTitle = __(
						'An internal error has occurred',
						'hubu-panel'
					);
					const errorBody = __(
						'Contact the website administrator',
						'hubu-panel'
					);
					toastr.error(errorBody, errorTitle, {
						closeButton: true,
						tapToDismiss: false,
						progressBar: true,
						rtl: isRtl,
					});
				},
				complete() {
					form.unblock();
				},
			});
		}

		/**
		 * Handle profile update form
		 */
		const updateProfile = function () {
			if (accountSettingsForm.length) {
				accountSettingsForm.on('submit', function (e) {
					e.preventDefault();
					handleFormSubmit(accountSettingsForm, 'update-profile');
				});
			}
		};

		/**
		 * Handle the password change form.
		 *
		 * Checked here only to spare the user a round trip: the password
		 * service applies every rule again on the server.
		 */
		const updatePassword = function () {
			if (!accountSecurityForm.length) {
				return;
			}

			const field = (name) =>
				accountSecurityForm.find(`[name="${name}"]`);

			// Per field, [passes, message] pairs; the first failing one shows.
			const rules = {
				current_password: [
					[
						(value) => value !== '',
						__('Current password is required', 'hubu-panel'),
					],
				],
				new_password: [
					[
						(value) => value !== '',
						__('New password is required', 'hubu-panel'),
					],
					[
						(value) => value.length >= 8,
						__(
							'Password must be at least 8 characters',
							'hubu-panel'
						),
					],
				],
				confirm_new_password: [
					[
						(value) => value !== '',
						__('Confirm password is required', 'hubu-panel'),
					],
					[
						(value) => value === field('new_password').val(),
						__('Passwords do not match', 'hubu-panel'),
					],
				],
			};

			let attempted = false;

			/**
			 * Mark every field against its rules.
			 *
			 * @return {jQuery[]} The inputs that failed, in form order.
			 */
			const validate = function () {
				const failed = [];

				$.each(rules, function (name, checks) {
					const input = field(name);
					const value = String(input.val() || '');
					const failure = checks.find(([passes]) => !passes(value));

					// The feedback sits outside the input group, so Bootstrap's
					// sibling selector cannot reveal it; d-block does.
					input.toggleClass('is-invalid', !!failure);
					input
						.closest('.hubu-input')
						.find('.invalid-feedback')
						.text(failure ? failure[1] : '')
						.toggleClass('d-block', !!failure);

					if (failure) {
						failed.push(input);
					}
				});

				return failed;
			};

			// The browser's own bubbles would pre-empt the messages above.
			accountSecurityForm.attr('novalidate', 'novalidate');

			accountSecurityForm.on('submit', function (e) {
				e.preventDefault();
				attempted = true;

				const failed = validate();
				if (failed.length) {
					failed[0].trigger('focus');
					return;
				}

				handleFormSubmit(accountSecurityForm, 'update-password');
			});

			// Once the user has tried to submit, errors clear as they are fixed.
			accountSecurityForm.on('input', 'input', function () {
				if (attempted) {
					validate();
				}
			});

			accountSecurityForm.on('reset', function () {
				attempted = false;
				accountSecurityForm
					.find('.is-invalid')
					.removeClass('is-invalid');
				accountSecurityForm
					.find('.invalid-feedback')
					.text('')
					.removeClass('d-block');
			});
		};

		/**
		 * Handle avatar upload and removal.
		 *
		 * The server is the authority on every limit; the checks here only save
		 * the user a pointless round trip. Limits are read from the uploader's
		 * data attributes, which the view renders from the same policy the
		 * server enforces, so the two can never drift.
		 */
		const handleAvatarUpload = function () {
			const uploader = $('#hubu-avatar-uploader');

			if (!uploader.length) {
				return;
			}

			const accountFileInput = uploader.find('.account-file-input');
			const removeButton = uploader.find('.account-image-reset');
			const uploadedAvatar = uploader.find('#uploadedAvatar');
			const maxBytes = parseInt(uploader.data('max-bytes'), 10) || 0;
			const allowedMimes = String(uploader.data('mimes') || '')
				.split(',')
				.filter(Boolean);

			// Refreshed after every committed change, so a failed upload always
			// reverts to what is actually stored rather than to page-load state.
			let committedSrc = uploadedAvatar.attr('src');
			let committedSrcset = uploadedAvatar.attr('srcset') || '';
			let committedIsUpload = !removeButton.prop('disabled');
			let busy = false;

			const revert = function () {
				uploadedAvatar.attr('src', committedSrc);
				if (committedSrcset) {
					uploadedAvatar.attr('srcset', committedSrcset);
				} else {
					uploadedAvatar.removeAttr('srcset');
				}
			};

			const commit = function (src) {
				committedSrc = src;
				// A replaced avatar has a new hash, so the old candidate list is
				// stale — drop it rather than serving a mix of two images.
				committedSrcset = '';
				uploadedAvatar.removeAttr('srcset');
			};

			const setBusy = function (state) {
				busy = state;
				uploader.toggleClass('hubu-avatar-busy', state);
				accountFileInput.prop('disabled', state);
				removeButton.prop('disabled', state || !committedIsUpload);
			};

			const notify = function (response) {
				if (response && response.message) {
					toastr[response.success ? 'success' : 'error'](
						plain(response.message.body),
						plain(response.message.title)
					);
					return;
				}

				toastr.error(
					__('Contact the website administrator', 'hubu-panel'),
					__('An internal error has occurred', 'hubu-panel')
				);
			};

			accountFileInput.on('change', function (e) {
				const file = e.target.files[0];

				if (!file || busy) {
					return;
				}

				if (
					allowedMimes.length &&
					allowedMimes.indexOf(file.type) === -1
				) {
					toastr.error(
						__(
							'Please choose an image in one of the allowed formats.',
							'hubu-panel'
						),
						__('Invalid Image', 'hubu-panel')
					);
					accountFileInput.val('');
					return;
				}

				if (maxBytes && file.size > maxBytes) {
					toastr.error(
						__(
							'The image you chose is larger than the allowed size.',
							'hubu-panel'
						),
						__('File Too Large', 'hubu-panel')
					);
					accountFileInput.val('');
					return;
				}

				// Optimistic preview while the upload is in flight.
				const reader = new FileReader();
				reader.onload = function (event) {
					uploadedAvatar
						.removeAttr('srcset')
						.attr('src', event.target.result);
				};
				reader.readAsDataURL(file);

				const formData = new FormData();
				formData.append('avatar', file);

				setBusy(true);

				$.ajax({
					url: hubu.api.root + 'hubu/v1/panel/update-avatar',
					type: 'POST',
					data: formData,
					processData: false,
					contentType: false,
					beforeSend(xhr) {
						xhr.setRequestHeader('X-WP-Nonce', hubu.api.nonce);
					},
				})
					.done(function (response) {
						notify(response);

						if (
							response &&
							response.success &&
							response.avatar_url
						) {
							commit(response.avatar_url);
							uploadedAvatar.attr('src', response.avatar_url);
							committedIsUpload = true;
						} else {
							revert();
						}
					})
					.fail(function (xhr) {
						notify(xhr && xhr.responseJSON);
						revert();
					})
					.always(function () {
						accountFileInput.val('');
						setBusy(false);
					});
			});

			removeButton.on('click', function () {
				if (busy || !committedIsUpload) {
					return;
				}

				setBusy(true);

				$.ajax({
					url: hubu.api.root + 'hubu/v1/panel/delete-avatar',
					type: 'POST',
					beforeSend(xhr) {
						xhr.setRequestHeader('X-WP-Nonce', hubu.api.nonce);
					},
				})
					.done(function (response) {
						notify(response);

						if (response && response.success) {
							committedIsUpload = false;
							// The fallback the server will now serve is not known
							// client-side, so reload to pick it up everywhere at once.
							window.location.reload();
						}
					})
					.fail(function (xhr) {
						notify(xhr && xhr.responseJSON);
					})
					.always(function () {
						setBusy(false);
					});
			});
		};

		// Initialize all functions
		updateProfile();
		updatePassword();
		handleAvatarUpload();
	});
})(jQuery);
