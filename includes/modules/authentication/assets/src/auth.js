/*!
 * Hubu - Authentication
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

		// Configure toastr
		toastr.options = {
			autoDismiss: true,
			closeButton: true,
			newestOnTop: true,
			progressBar: true,
			positionClass: 'toast-top-right',
			onclick: null,
			rtl: isRtl,
			// Messages are text. A server message can carry a value the
			// visitor typed, and toastr inserts title and body as HTML
			// unless told otherwise (audit FA-14).
			escapeHtml: true,
		};

		const alert = $('.alert');
		const queryString = window.location.search;
		const urlParams = new URLSearchParams(queryString);
		const loginForm = $('#hubu-login-form');
		const registerForm = $('#hubu-register-form');
		const forgotForm = $('#hubu-forgot-form');
		const resetForm = $('#hubu-reset-form');

		/**
		 * Steps that mean "this worked, and something else happens next".
		 *
		 * They are `success: true`, so code that used `success` to mean
		 * "finished, redirect" would sail straight past them. Branch on
		 * `code`: it is the stable machine key, where `message` is translated
		 * and must never be branched on.
		 */
		const FLOW_STEPS = ['two_steps', 'select_method', 'account_not_found'];

		/**
		 * The fields to POST forward when a step hands off to another page.
		 *
		 * The two-steps page reads `token`, `type`, a comma-joined `auth_by`
		 * and one field per channel. That PAGE contract is unchanged; what
		 * changed is the JSON it is built from — a `destinations` list rather
		 * than a fixed email/phone pair.
		 *
		 * @param {Object} response The response envelope.
		 * @return {Object} Name/value pairs to submit.
		 */
		function carryForward(response) {
			/*
			 * Where the visitor was originally going, carried as a POSTED
			 * FIELD rather than left in the URL.
			 *
			 * The server validated it (`wp_validate_redirect()`) and echoed it
			 * back, so posting it forward keeps the flow's own answer
			 * authoritative for every remaining step. The next page is a fresh
			 * request whose URL need not repeat anything, and a step that
			 * cannot say where the visitor was going is a step that loses them.
			 */
			const carried =
				typeof response.redirect_to === 'string' &&
				response.redirect_to !== ''
					? { redirect_to: response.redirect_to }
					: {};

			if (response.code === 'account_not_found') {
				return Object.assign({}, response.identifier || {}, carried);
			}

			const destinations = response.destinations || [];
			const fields = {
				type: response.purpose || '',
				token: response.token || '',
				auth_by: destinations.map((d) => d.channel).join(','),
			};

			destinations.forEach((d) => {
				fields[d.channel] = d.destination;
			});

			return Object.assign(fields, carried);
		}

		/**
		 * Render an envelope's message in the alert box and a toast.
		 *
		 * @param {Object} response The response envelope.
		 */
		function showEnvelope(response) {
			if (!response || response.message === undefined) {
				return;
			}

			alert.text(response.message.title);

			const alertType =
				response.type === 'error' ? 'danger' : response.type;

			alert.addClass(`alert alert-${alertType}`).removeClass('d-none');

			toastr[response.type](
				response.message.body,
				response.message.title
			);
		}

		/**
		 * Add a destination to a URL without breaking it.
		 *
		 * `url + '?redirect_to=' + target` is wrong twice: it produces a
		 * SECOND `?` on a URL that already has a query string, and an
		 * unencoded target containing `&` or `#` silently loses everything
		 * after it. Both were live.
		 *
		 * @param {string} url    The URL to extend.
		 * @param {string} target Where the visitor is ultimately going.
		 * @return {string}
		 */
		function appendRedirect(url, target) {
			if (!url || !target) {
				return url;
			}

			const separator = url.indexOf('?') === -1 ? '?' : '&';

			return (
				url + separator + 'redirect_to=' + encodeURIComponent(target)
			);
		}

		/**
		 * Hand off to another page, carrying the step's fields.
		 *
		 * @param {Object} response The response envelope.
		 */
		function handOff(response) {
			const redirectForm = $(document.createElement('form'));

			/*
			 * The SERVER's echoed target, falling back to the one in this
			 * page's URL for the very first step, which is the only step that
			 * has not been through the server yet.
			 *
			 * The target also goes in as a posted field by `carryForward()`.
			 * It is put in the query string as well so that the next page
			 * renders with it available to its own links — "Back to login",
			 * "Create an account" — which are plain anchors and cannot read a
			 * POST body.
			 */
			const redirect =
				(typeof response.redirect_to === 'string' &&
					response.redirect_to) ||
				urlParams.get('redirect_to') ||
				'';

			$(redirectForm).attr(
				'action',
				appendRedirect(response.redirect_url, redirect)
			);
			$(redirectForm).attr('method', 'POST');
			$(redirectForm).css('display', 'none');

			$.each(carryForward(response), function (name, value) {
				$(redirectForm).append(
					$('<input>')
						.attr('type', 'hidden')
						.attr('name', name)
						.val(value)
				);
			});

			// The next page only re-displays handed-over values when the
			// request carries this nonce (Template::handed_off_values()).
			$(redirectForm).append(
				$('<input>')
					.attr('type', 'hidden')
					.attr('name', '_wpnonce')
					.val(hubu.api.nonce)
			);

			redirectForm.appendTo(document.body);
			$(redirectForm).submit();
		}

		/**
		 * Handle AJAX form submission
		 * @param {jQuery} form - The form element
		 * @param {string} restEndpoint - API endpoint for the form
		 */
		function handleFormSubmit(form, restEndpoint) {
			const formData = form.serialize();
			let apiResponse = null;

			$.ajax({
				url: hubu.api.root + 'hubu/v1/auth/' + restEndpoint,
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
					apiResponse = response;

					showEnvelope(response);

					if (!response.success) {
						// A `success: false` body arrives here only when a
						// site has pinned HTTP 200 through
						// `hubu/auth/http_status`; otherwise it lands in
						// `error()` below. Handled in both places so the
						// message reaches the user either way.
						return;
					}

					if (FLOW_STEPS.indexOf(response.code) !== -1) {
						// `two_steps` and `account_not_found` hand off to
						// another page. `select_method` is Pro's, and Pro's
						// own script owns the chooser UI, so nothing to do
						// here beyond having shown the message.
						if (response.code !== 'select_method') {
							handOff(response);
						}

						return;
					}

					/*
					 * The SERVER decides where a finished flow lands.
					 *
					 * This used to be `urlParams.get('redirect_to') ||
					 * response.redirect_url` — the raw query parameter in
					 * PREFERENCE to the server's answer, navigated to with no
					 * host check at all. `Redirect_Target` runs
					 * `wp_validate_redirect()` precisely so an off-host target
					 * is refused, and reading the parameter directly here threw
					 * that away: a login link whose `redirect_to` named another
					 * site authenticated the visitor and then handed them to it.
					 *
					 * `redirect_to` is now only ever the value the server
					 * validated and echoed back.
					 */
					const target =
						response.redirect_to ||
						response.redirect_url ||
						undefined;

					if (target !== undefined) {
						const waitTime =
							response.wait !== undefined &&
							!isNaN(parseInt(response.wait))
								? parseInt(response.wait)
								: 800;

						setTimeout(() => {
							location.replace(target);
						}, waitTime);
					}
				},
				error(xhr) {
					// The server sends real HTTP statuses now, so an ordinary
					// business failure — a wrong password, a taken email, a
					// throttle — arrives HERE rather than in `success`.
					//
					// This used to show a hard-coded "An internal error has
					// occurred" and throw the body away, which would have
					// turned every "Password is wrong!" into a support
					// ticket. The body is the same envelope, so it is
					// rendered the same way.
					const envelope = xhr && xhr.responseJSON;

					if (envelope && envelope.message !== undefined) {
						apiResponse = envelope;
						showEnvelope(envelope);

						return;
					}

					// No envelope: a genuine transport or server fault.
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
					if (
						apiResponse &&
						apiResponse.wait !== undefined &&
						!isNaN(parseInt(apiResponse.wait))
					) {
						setTimeout(() => {
							form.unblock();
						}, parseInt(apiResponse.wait));
					} else {
						form.unblock();
					}
				},
			});
		}

		/**
		 * Validate a form in the browser, then submit it over AJAX.
		 *
		 * Uses the browser's own constraint checks (required, type,
		 * minlength, maxlength, pattern) and its localized messages, shown
		 * inline under each field. Hidden and disabled fields are skipped, so
		 * a step that is not on screen cannot block the one that is. The
		 * server checks everything again.
		 *
		 * @param {jQuery} form         - The form element.
		 * @param {string} restEndpoint - API endpoint for the form.
		 */
		function initFormValidation(form, restEndpoint) {
			if (!form.length) {
				return;
			}

			// The browser's own bubbles would pre-empt the inline messages.
			form.attr('novalidate', 'novalidate').addClass('hubu-form');

			let attempted = false;

			/**
			 * Show or clear one field's message.
			 *
			 * @param {HTMLElement} el - An input, select or textarea.
			 * @return {boolean} Whether the field is valid.
			 */
			const check = function (el) {
				const input = $(el);
				const valid = el.checkValidity();
				// A message under an input group goes after the whole group.
				const anchor = input.parent('.input-group').length
					? input.parent()
					: input;
				const row = input.closest('.hubu-input, .form-check');
				let feedback = row.length
					? row.find('.invalid-feedback').first()
					: anchor.next('.invalid-feedback');

				if (!feedback.length && !valid) {
					feedback = $('<div class="invalid-feedback"></div>');
					anchor.after(feedback);
				}

				// d-block, because the feedback is not always the input's
				// sibling, which Bootstrap's own selector needs.
				input.toggleClass('is-invalid', !valid);
				feedback
					.text(valid ? '' : el.validationMessage)
					.toggleClass('d-block', !valid);

				return valid;
			};

			// Fields the visitor can see and change.
			const fields = () =>
				form
					.find('input, select, textarea')
					.not('[type="hidden"], [type="submit"], [type="button"]')
					.filter(':visible:enabled');

			form.on('submit', function (e) {
				e.preventDefault();
				attempted = true;

				const invalid = fields()
					.get()
					.filter((el) => !check(el));

				if (invalid.length) {
					invalid[0].focus();
					return;
				}

				handleFormSubmit(form, restEndpoint);
			});

			// Once the visitor has tried to submit, messages follow their edits.
			form.on('input change', 'input, select, textarea', function () {
				if (attempted && $(this).is(':visible:enabled')) {
					check(this);
				}
			});
		}

		/**
		 * Put this page's `redirect_to` into every auth form.
		 *
		 * THE ENTRY POINT for carrying a destination through the flow, and the
		 * piece that was missing.
		 *
		 * The parameter arrives on the auth PAGE's URL. Requests go to
		 * `/wp-json/hubu/v1/auth/...`, which carries no query string of its
		 * own — so the server never saw the destination on the first step,
		 * never validated it, and never echoed it, and every later step had
		 * nothing authoritative to carry forward.
		 *
		 * As a hidden INPUT rather than plumbing through each request:
		 * `form.serialize()` then carries it for every step, on every form,
		 * with nothing to remember at the call sites.
		 *
		 * The value is judged server-side by `Hubu\Core\Redirect_Target` on
		 * arrival, so seeding an unvalidated one here is safe — an off-host
		 * target is refused there, and nothing on this page navigates to it.
		 */
		function seedRedirectTarget() {
			const target = urlParams.get('redirect_to');

			if (!target) {
				return;
			}

			[loginForm, registerForm, forgotForm, resetForm].forEach((form) => {
				if (!form.length) {
					return;
				}

				// The page may already have rendered one — the two-steps page
				// emits it from the POST that got the visitor there — and two
				// inputs of one name would post the value twice.
				if (form.find('input[name="redirect_to"]').length) {
					return;
				}

				form.append(
					$('<input>', {
						type: 'hidden',
						name: 'redirect_to',
						value: target,
					})
				);
			});
		}

		seedRedirectTarget();

		// Initialize validation for each form
		if (loginForm.length) {
			initFormValidation(loginForm, 'login');
		}

		if (registerForm.length) {
			initFormValidation(registerForm, 'register');
		}

		if (forgotForm.length) {
			initFormValidation(forgotForm, 'forgot');
		}

		if (resetForm.length) {
			initFormValidation(resetForm, 'reset');
		}
	});
})(jQuery);
