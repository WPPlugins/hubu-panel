(function ($) {
	'use strict';

	/**
	 * Selectors matched when looking for phone inputs to upgrade.
	 */
	const PHONE_SELECTOR =
		'#phone-number, input[type="tel"].phone-number-mask, input[data-hubu-phone]';

	/**
	 * localStorage key holding the visitor country resolved in the browser.
	 */
	const GEO_CACHE_KEY = 'hubu_phone_country';

	/**
	 * Baseline configuration.
	 *
	 * Used verbatim when the page did not localize any settings — a phone
	 * field rendered outside the auth and panel pages still gets the documented
	 * default behaviour: detect the country from the visitor IP.
	 */
	const DEFAULT_SETTINGS = {
		options: {
			initialCountry: 'auto',
			separateDialCode: true,
			nationalMode: true,
			allowDropdown: true,
			countrySearch: true,
			showFlags: true,
			formatOnDisplay: false,
			formatAsYouType: true,
			strictMode: false,
			autoPlaceholder: 'polite',
			onlyCountries: [],
			excludeCountries: [],
			countryOrder: null,
		},
		geo: {
			// Off unless the server payload turns it on: the browser lookup
			// sends the visitor's IP address to a third party (ipapi.co).
			enabled: false,
			resolved: '',
			fallback: 'us',
			endpoint: 'https://ipapi.co/json',
			field: 'country_code',
			cacheTtl: 604800,
		},
	};

	/**
	 * Hubu Phone Handler
	 * Provides functionality for international phone input
	 */
	const HubuPhoneHandler = {
		/**
		 * Initialize the phone handler
		 */
		init() {
			// Check if intlTelInput is available
			if (typeof intlTelInput === 'undefined') {
				console.warn(
					'Hubu Phone Handler: Waiting for intlTelInput to load...'
				);
				// Try again in 500ms, with a maximum of 10 attempts (5 seconds total)
				let attempts = 0;
				const maxAttempts = 10;
				const checkInterval = setInterval(() => {
					attempts++;
					if (typeof intlTelInput !== 'undefined') {
						clearInterval(checkInterval);
						this.initPhoneFields();
						console.log(
							'Hubu Phone Handler: intlTelInput loaded successfully.'
						);
					} else if (attempts >= maxAttempts) {
						clearInterval(checkInterval);
						console.error(
							'Hubu Phone Handler: Failed to load intlTelInput after multiple attempts.'
						);
					} else {
						console.warn(
							`Hubu Phone Handler: Waiting for intlTelInput to load... (Attempt ${attempts}/${maxAttempts})`
						);
					}
				}, 500);
				return;
			}

			this.initPhoneFields();
		},

		/**
		 * Initialize all phone fields
		 */
		initPhoneFields() {
			const phoneInputs = document.querySelectorAll(PHONE_SELECTOR);
			if (phoneInputs.length === 0) {
				return;
			}

			phoneInputs.forEach((input) => {
				// A field can match more than one selector — only upgrade once.
				if (input.iti) {
					return;
				}

				const iti = this.initializePhoneInput(input);
				if (iti) {
					// Add event listeners
					input.addEventListener(
						'input',
						this.handlePhoneInput.bind(this)
					);
					input.addEventListener(
						'keyup',
						this.handlePhoneInput.bind(this)
					);
					input.addEventListener('change', () =>
						this.updatePhoneFields(input, iti)
					);
					input.addEventListener('countrychange', () =>
						this.updatePhoneFields(input, iti)
					);

					// Initialize hidden fields with current value on page load
					// This ensures hidden fields are populated even before user edits
					if (input.value) {
						// Use setTimeout to ensure intlTelInput is fully initialized
						setTimeout(() => {
							this.updatePhoneFields(input, iti);
						}, 100);
					}
				}
			});
		},

		/**
		 * Handle phone input events for Persian/Arabic numeral conversion and validation
		 * @param {Event} event - Input event
		 */
		handlePhoneInput(event) {
			const input = event.target;
			const value = input.value;
			const convertedValue = this.convertPersianToEnglishNumbers(value);
			if (value !== convertedValue) {
				input.value = convertedValue;
			}

			// Find the intlTelInput instance for this input
			if (input.id === 'phone-number') {
				// Get the intlTelInput instance directly from the input element
				const iti = input.iti;
				if (iti) {
					// Validate the number immediately during typing
					const isValid = iti.isValidNumber();

					// Update validation classes immediately
					input.classList.toggle('is-valid', isValid);
					input.classList.toggle('is-invalid', !isValid);

					// Get the full international number
					const number = iti.getNumber();
					const convertedNumber =
						this.convertPersianToEnglishNumbers(number);

					// Find or create the hidden fields container
					let hiddenFieldsContainer =
						this.getHiddenFieldsContainer(input);
					if (!hiddenFieldsContainer) {
						hiddenFieldsContainer =
							this.createHiddenPhoneFields(input);
						if (!hiddenFieldsContainer) {
							return;
						} // Exit if creation failed
					}

					// Update main phone input in the container next to the input
					const mainPhoneInput = hiddenFieldsContainer.querySelector(
						'input[name="phone"]'
					);
					if (mainPhoneInput) {
						mainPhoneInput.value = convertedNumber;
					}

					// Get form and update fields directly in the form
					const form = input.closest('form');
					if (form) {
						// Update full phone field in the form
						const fullPhoneInput = form.querySelector(
							'input[name="phone[full]"]'
						);
						if (fullPhoneInput) {
							fullPhoneInput.value = convertedNumber;
						}

						// Update country code and main number fields in the form
						const countryData = iti.getSelectedCountry();
						if (countryData && countryData.dialCode) {
							// Update country code field
							const countryInput = form.querySelector(
								'input[name="phone[country]"]'
							);
							if (countryInput) {
								countryInput.value = countryData.dialCode;
							}

							// Update main number field (without country code)
							const mainInput = form.querySelector(
								'input[name="phone[main]"]'
							);
							if (mainInput) {
								const nationalNumber = convertedNumber
									.replace(`+${countryData.dialCode}`, '')
									.trim();
								mainInput.value = nationalNumber;
							}
						}

						// Update any other phone input if it exists elsewhere in the form (for backward compatibility)
						const formMainPhoneInput = form.querySelector(
							'input[name="phone"]:not(.hubu-hidden-phone-fields input)'
						);
						if (
							formMainPhoneInput &&
							formMainPhoneInput !== input
						) {
							formMainPhoneInput.value = convertedNumber;
						}
					}
				}
			}
		},

		/**
		 * Get the hidden fields container for a phone input
		 * @param {HTMLElement} input - Phone input element
		 * @return {HTMLElement|null} - Hidden fields container or null
		 */
		getHiddenFieldsContainer(input) {
			if (!input) {
				return null;
			}

			// First check if we have stored the container reference directly on the input
			if (input.hiddenFieldsContainer) {
				return input.hiddenFieldsContainer;
			}

			// If not found, look for it in the parent
			const container = input.parentNode.querySelector(
				'.hubu-hidden-phone-fields'
			);
			if (container) {
				// Store for future reference
				input.hiddenFieldsContainer = container;
				return container;
			}

			return null;
		},

		/**
		 * Initialize phone input with intlTelInput
		 * @param {HTMLElement} input - Phone input element
		 * @return {Object|null} - intlTelInput instance or null
		 */
		initializePhoneInput(input) {
			if (!input) {
				return null;
			}

			try {
				// Create hidden fields if they don't exist
				this.createHiddenPhoneFields(input);

				const settings = this.getSettings(input);
				const iti = intlTelInput(
					input,
					this.toItiOptions(settings.options, settings.geo)
				);

				// Store the instance directly on the input element for easy access
				input.iti = iti;

				if (this.hasOwnName(input)) {
					// The visible input shows the national format, which is not
					// a number on its own. Only the three parts may post now
					// (see phoneFieldName); without the widget it keeps its
					// name and posts what was typed.
					input.removeAttribute('name');

					const form = input.closest('form');
					if (form) {
						form.addEventListener('submit', () =>
							this.updatePhoneFields(input, iti)
						);
					}
				}

				return iti;
			} catch (error) {
				console.error(
					'Hubu Phone Handler: Failed to initialize intlTelInput',
					error
				);
				return null;
			}
		},

		/**
		 * Whether a field names its own request key with
		 * `data-hubu-phone-name`, instead of the shared `phone`.
		 *
		 * @param {HTMLElement} input - Phone input element
		 * @return {boolean} - True for a named field
		 */
		hasOwnName(input) {
			return input.hasAttribute('data-hubu-phone-name');
		},

		/**
		 * The request name a phone part posts under.
		 *
		 * `phone` and `phone[full]`… by default. A field with
		 * `data-hubu-phone-name="x"` posts `x[full]`, `x[main]` and
		 * `x[country]` and nothing else: no bare `x` mirror, because PHP
		 * cannot parse `x` and `x[full]` into one value (the later key
		 * replaces the earlier). The wp-admin user screens use this so the
		 * number posts inside their own `hubu_profile[…]` namespace.
		 *
		 * @param {HTMLElement} input - Phone input element
		 * @param {string}      part  - `full`, `main`, `country`, or '' for the bare name
		 * @return {string} - The name
		 */
		phoneFieldName(input, part) {
			const base = input.getAttribute('data-hubu-phone-name') || 'phone';

			return part ? `${base}[${part}]` : base;
		},

		/**
		 * Translate the settings payload into intl-tel-input 29 options.
		 *
		 * The payload keeps the names the settings screen stores (`nationalMode`,
		 * `allowDropdown`, `autoPlaceholder`, `initialCountry: 'auto'`). Version
		 * 26 onwards renamed or replaced each of them, and ignores a name it
		 * does not know, so they are mapped here, in one place.
		 *
		 * @param {Object} options - Payload options
		 * @param {Object} geo     - Geolocation settings
		 * @return {Object} - intl-tel-input options
		 */
		toItiOptions(options, geo) {
			// An empty list meant "no restriction" before; now it means none.
			const list = (value) =>
				Array.isArray(value) && value.length ? value : null;

			const iti = {
				separateDialCode: !!options.separateDialCode,
				countrySearch: !!options.countrySearch,
				showFlags: !!options.showFlags,
				formatAsYouType: !!options.formatAsYouType,
				strictMode: !!options.strictMode,
				countrySelectorMode:
					false === options.allowDropdown ? 'OFF' : 'AUTO',
				numberDisplayFormat: options.nationalMode
					? 'NATIONAL'
					: 'INTERNATIONAL',
				placeholderNumberPolicy: String(
					options.autoPlaceholder || 'polite'
				).toUpperCase(),
				onlyCountries: list(options.onlyCountries),
				excludeCountries: list(options.excludeCountries),
				countryOrder: list(options.countryOrder),
			};

			if ('auto' !== options.initialCountry) {
				iti.initialCountry = options.initialCountry || '';
			} else if (geo.enabled) {
				iti.initialCountryLookup = () =>
					new Promise((resolve) => this.lookupCountry(geo, resolve));
			} else {
				// Nothing is going to resolve "auto", so start somewhere real.
				iti.initialCountry = geo.fallback;
			}

			return iti;
		},

		/**
		 * Resolve the configuration for a phone input.
		 *
		 * Precedence: per field `data-hubu-phone` JSON > settings localized by
		 * PHP for the current page > built in defaults.
		 *
		 * @param {HTMLElement} input - Phone input element
		 * @return {Object} - Settings with `options` and `geo` keys
		 */
		getSettings(input) {
			const localized = window.hubuPhoneSettings || {};
			let inline = {};

			const raw = input ? input.getAttribute('data-hubu-phone') : null;
			if (raw) {
				try {
					inline = JSON.parse(raw) || {};
				} catch (error) {
					console.warn(
						'Hubu Phone Handler: Ignoring malformed data-hubu-phone attribute.',
						error
					);
				}
			}

			return {
				options: Object.assign(
					{},
					DEFAULT_SETTINGS.options,
					localized.options,
					inline.options
				),
				geo: Object.assign(
					{},
					DEFAULT_SETTINGS.geo,
					localized.geo,
					inline.geo
				),
			};
		},

		/**
		 * Resolve the visitor country in the browser, caching the result.
		 *
		 * The lookup runs at most once per cache window per visitor instead of
		 * on every page view.
		 *
		 * @param {Object} geo - Geolocation settings
		 * @param {Function} callback - Receives the country code
		 */
		lookupCountry(geo, callback) {
			const cached = this.readCachedCountry(geo.cacheTtl);
			if (cached) {
				callback(cached);
				return;
			}

			fetch(geo.endpoint, { credentials: 'omit' })
				.then((res) =>
					res.ok ? res.json() : Promise.reject(new Error(res.status))
				)
				.then((data) => {
					const code =
						data && data[geo.field]
							? String(data[geo.field]).toLowerCase()
							: '';
					if (code) {
						this.writeCachedCountry(code);
					}
					callback(code || geo.fallback);
				})
				.catch(() => callback(geo.fallback));
		},

		/**
		 * Read the cached country, if it has not expired.
		 *
		 * @param {number} ttl - Cache lifetime in seconds
		 * @return {string} - Country code, or an empty string
		 */
		readCachedCountry(ttl) {
			try {
				const stored = window.localStorage.getItem(GEO_CACHE_KEY);
				if (!stored) {
					return '';
				}

				const entry = JSON.parse(stored);
				if (!entry || !entry.country || !entry.time) {
					return '';
				}

				if ((Date.now() - entry.time) / 1000 > ttl) {
					window.localStorage.removeItem(GEO_CACHE_KEY);
					return '';
				}

				return entry.country;
			} catch (error) {
				// Storage can be unavailable (private mode, disabled cookies).
				return '';
			}
		},

		/**
		 * Cache the resolved country.
		 *
		 * @param {string} country - Country code
		 */
		writeCachedCountry(country) {
			try {
				window.localStorage.setItem(
					GEO_CACHE_KEY,
					JSON.stringify({
						country,
						time: Date.now(),
					})
				);
			} catch (error) {
				// Nothing to do — the lookup simply repeats next time.
			}
		},

		/**
		 * Update phone fields with current values
		 * @param {HTMLElement} input - Phone input element
		 * @param {Object} iti - intlTelInput instance
		 */
		updatePhoneFields(input, iti) {
			if (!input || !iti) {
				return;
			}

			try {
				const named = this.hasOwnName(input);

				// Get the full international number. A named field falls back
				// to what the input shows when the library cannot read it, so
				// a stored value it does not understand is submitted (and
				// refused by the server, visibly) rather than silently cleared.
				const number =
					iti.getNumber() || (named ? input.value.trim() : '');
				const isValid = iti.isValidNumber();

				// Update validation classes
				if (isValid) {
					input.classList.remove('is-invalid');
					input.classList.add('is-valid');
				} else {
					input.classList.remove('is-valid');
					input.classList.add('is-invalid');
				}

				// Convert number to normal digits (from Persian/Arabic)
				const convertedNumber =
					this.convertPersianToEnglishNumbers(number);

				// Find or create the hidden fields container
				let hiddenFieldsContainer =
					this.getHiddenFieldsContainer(input);
				if (!hiddenFieldsContainer) {
					hiddenFieldsContainer = this.createHiddenPhoneFields(input);
					if (!hiddenFieldsContainer) {
						return;
					} // Exit if creation failed
				}

				const field = (part) =>
					`input[name="${this.phoneFieldName(input, part)}"]`;

				// Update main phone input in the container next to the input
				const mainPhoneInput = hiddenFieldsContainer.querySelector(
					field('')
				);
				if (mainPhoneInput) {
					mainPhoneInput.value = convertedNumber;
				}

				// Get form and update fields directly in the form
				const form = input.closest('form');
				if (form) {
					// Update full phone field in the form
					const fullPhoneInput = form.querySelector(field('full'));
					if (fullPhoneInput) {
						fullPhoneInput.value = convertedNumber;
					}

					// Update country code and main number fields in the form
					const countryData = iti.getSelectedCountry();
					if (countryData && countryData.dialCode) {
						// Update country code field
						const countryInput = form.querySelector(
							field('country')
						);
						// A named field empties every part with the number, so
						// an emptied input reads as "clear it" on the server
						// rather than as a dial code with nothing beside it.
						if (countryInput) {
							countryInput.value =
								named && !convertedNumber
									? ''
									: countryData.dialCode;
						}

						// Update main number field (without country code)
						const mainInput = form.querySelector(field('main'));
						if (mainInput && (convertedNumber || named)) {
							const nationalNumber = convertedNumber
								.replace(`+${countryData.dialCode}`, '')
								.trim();
							mainInput.value = nationalNumber;
						}
					}

					// Update any other phone input if it exists elsewhere in the form (for backward compatibility)
					const formMainPhoneInput = named
						? null
						: form.querySelector(
								'input[name="phone"]:not(.hubu-hidden-phone-fields input)'
							);
					if (formMainPhoneInput && formMainPhoneInput !== input) {
						formMainPhoneInput.value = convertedNumber;
					}
				}
			} catch (error) {
				console.error(
					'Hubu Phone Handler: Error updating phone fields',
					error
				);
			}
		},

		/**
		 * Create hidden phone fields if they don't exist
		 * @param {HTMLElement} input - Phone input element
		 */
		createHiddenPhoneFields(input) {
			if (!input) {
				return;
			}

			const form = input.closest('form');
			if (!form) {
				return;
			}

			// Check if the original input has required attribute
			const isRequired = input.hasAttribute('required');

			// Create a container div for hidden fields
			// We'll keep one container next to the input for the main phone field
			// and add the other fields directly to the form
			let hiddenFieldsContainer = input.parentNode.querySelector(
				'.hubu-hidden-phone-fields'
			);
			if (!hiddenFieldsContainer) {
				hiddenFieldsContainer = document.createElement('div');
				hiddenFieldsContainer.classList.add('hubu-hidden-phone-fields');
				hiddenFieldsContainer.style.display = 'none'; // Make sure it's not visible

				// Insert the container right after the input
				if (input.nextElementSibling) {
					input.parentNode.insertBefore(
						hiddenFieldsContainer,
						input.nextElementSibling
					);
				} else {
					input.parentNode.appendChild(hiddenFieldsContainer);
				}
			}

			// Store the container reference directly on the input element for easy access
			input.hiddenFieldsContainer = hiddenFieldsContainer;

			// Always remove existing fields to avoid duplicates
			hiddenFieldsContainer.innerHTML = '';

			// Create main phone input in the container next to the input field.
			// A named field has no bare mirror (see phoneFieldName).
			if (!this.hasOwnName(input)) {
				const mainPhoneInput = document.createElement('input');
				mainPhoneInput.type = 'hidden';
				mainPhoneInput.name = 'phone';
				if (isRequired) {
					mainPhoneInput.required = true;
				}
				hiddenFieldsContainer.appendChild(mainPhoneInput);
			}

			// Create the full, country and main fields directly in the form,
			// unless the form already has them.
			['full', 'country', 'main'].forEach((part) => {
				const name = this.phoneFieldName(input, part);
				if (
					!form.querySelector(
						`input[name="${name}"]:not(.hubu-hidden-phone-fields input)`
					)
				) {
					const hidden = document.createElement('input');
					hidden.type = 'hidden';
					hidden.name = name;
					form.appendChild(hidden);
				}
			});

			return hiddenFieldsContainer;
		},

		/**
		 * Convert Persian/Arabic numerals to English
		 * @param {string} str - Input string
		 * @return {string} - Converted string
		 */
		convertPersianToEnglishNumbers(str) {
			if (!str) {
				return str;
			}

			// Persian/Arabic numerals to English mapping
			const persianNumbers = [
				'۰',
				'۱',
				'۲',
				'۳',
				'۴',
				'۵',
				'۶',
				'۷',
				'۸',
				'۹',
			];
			const arabicNumbers = [
				'٠',
				'١',
				'٢',
				'٣',
				'٤',
				'٥',
				'٦',
				'٧',
				'٨',
				'٩',
			];

			let result = str.toString();

			// Replace Persian numbers
			for (let i = 0; i < 10; i++) {
				const persianRegex = new RegExp(persianNumbers[i], 'g');
				result = result.replace(persianRegex, i);
			}

			// Replace Arabic numbers
			for (let i = 0; i < 10; i++) {
				const arabicRegex = new RegExp(arabicNumbers[i], 'g');
				result = result.replace(arabicRegex, i);
			}

			return result;
		},
	};

	// Initialize when DOM is ready
	$(document).ready(function () {
		HubuPhoneHandler.init();
	});

	// Export for webpack
	window.HubuPhoneHandler = HubuPhoneHandler;
})(jQuery);
