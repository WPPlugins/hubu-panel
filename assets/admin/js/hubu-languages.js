/**
 * Hubu — the editing-language switcher (unified plan 2026-11-07, U2).
 *
 * One entry point for everything about languages:
 * - the switcher in the Hubu header (languages, progress, "Manage languages…");
 * - the manage dialog (add, order, publish for members, remove);
 * - in a language other than the main one, the settings form decorated in
 *   place: a varying field shows the main language's value until it is
 *   changed, a shared field is locked. The original controls are hidden,
 *   never changed, so the main language's values stay exactly as stored.
 *
 * Plain script, no build step, no dependencies. Every value from the server is
 * written with textContent / value, never as HTML.
 */
(function () {
	'use strict';

	const data = window.hubuLanguages;
	const mount = document.querySelector('[data-hubu-lang]');

	if (
		!data ||
		!mount ||
		!data.state ||
		!Array.isArray(data.state.languages)
	) {
		return;
	}

	const S = data.strings || {};
	const state = data.state;

	// ------------------------------------------------------------------
	// Helpers.
	// ------------------------------------------------------------------

	function format(template) {
		const args = Array.prototype.slice.call(arguments, 1);
		let i = 0;
		return String(template || '')
			.replace(/%(\d)\$s/g, function (m, n) {
				return args[Number(n) - 1];
			})
			.replace(/%s/g, function () {
				return args[i++];
			});
	}

	function el(tag, className, text) {
		const node = document.createElement(tag);
		if (className) {
			node.className = className;
		}
		if (undefined !== text && null !== text) {
			node.textContent = String(text);
		}
		return node;
	}

	function button(className, text, onClick) {
		const b = el('button', className, text);
		b.type = 'button';
		if (onClick) {
			b.addEventListener('click', onClick);
		}
		return b;
	}

	function request(method, path, body) {
		return window
			.fetch(data.rest + path, {
				method,
				credentials: 'same-origin',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': data.nonce,
				},
				body: body ? JSON.stringify(body) : undefined,
			})
			.then(function (response) {
				return response.json().then(function (json) {
					if (!response.ok || !json || false === json.success) {
						throw new Error(
							(json && json.code) || 'request_failed'
						);
					}
					return json;
				});
			});
	}

	function byCode(code) {
		return (
			state.languages.filter(function (l) {
				return l.code === code;
			})[0] || null
		);
	}

	const main =
		state.languages.filter(function (l) {
			return l.is_default;
		})[0] || state.languages[0];
	const editing = byCode(state.editing) || main;
	const translating = editing.code !== main.code;

	function percent(language) {
		const p = language.progress || { done: 0, total: 0 };
		return p.total ? Math.round((p.done / p.total) * 100) : 100;
	}

	let dirty = false;

	// ------------------------------------------------------------------
	// Switcher.
	// ------------------------------------------------------------------

	const toggle = mount.querySelector('.hubu-lang__button');
	const menu = el('div', 'hubu-lang__menu');
	menu.setAttribute('role', 'menu');
	menu.hidden = true;
	mount.appendChild(menu);

	if (translating) {
		mount.classList.add('is-translating');
	}

	function closeMenu() {
		menu.hidden = true;
		toggle.setAttribute('aria-expanded', 'false');
	}

	function renderMenu() {
		menu.textContent = '';

		state.languages.forEach(function (language) {
			const item = button('hubu-lang__item', null, function () {
				closeMenu();
				if (language.code === editing.code) {
					return;
				}
				// eslint-disable-next-line no-alert -- The browser's own leave-without-saving question.
				if (dirty && !window.confirm(S.unsaved)) {
					return;
				}
				dirty = false;
				request('POST', 'editing', { language: language.code })
					.then(function () {
						window.location.reload();
					})
					.catch(function () {
						flash(S.saveFailed, true);
					});
			});
			item.setAttribute('role', 'menuitemradio');
			item.setAttribute(
				'aria-checked',
				language.code === editing.code ? 'true' : 'false'
			);

			const name = el('span', 'hubu-lang__name', language.native_name);
			name.setAttribute('dir', language.dir);
			item.appendChild(name);

			if (language.is_default) {
				item.appendChild(
					el('span', 'hubu-lang__chip is-success', S.main)
				);
			} else {
				if (!language.public) {
					item.appendChild(
						el('span', 'hubu-lang__chip is-warning', S.draft)
					);
				}
				const pct = percent(language);
				item.appendChild(el('span', 'hubu-lang__pct', pct + '%'));
				const bar = el('span', 'hubu-lang__bar');
				const fill = el('span');
				fill.style.width = pct + '%';
				bar.appendChild(fill);
				item.appendChild(bar);
			}

			menu.appendChild(item);
		});

		menu.appendChild(el('hr', 'hubu-lang__sep'));
		const manage = button(
			'hubu-lang__item is-manage',
			S.manage,
			function () {
				closeMenu();
				openDialog();
			}
		);
		manage.setAttribute('role', 'menuitem');
		menu.appendChild(manage);
	}

	toggle.addEventListener('click', function () {
		const open = menu.hidden;
		if (open) {
			renderMenu();
		}
		menu.hidden = !open;
		toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
		if (open) {
			const first =
				menu.querySelector('[aria-checked="true"]') ||
				menu.querySelector('button');
			if (first) {
				first.focus();
			}
		}
	});

	document.addEventListener('click', function (event) {
		if (!mount.contains(event.target)) {
			closeMenu();
		}
	});

	mount.addEventListener('keydown', function (event) {
		if ('Escape' === event.key && !menu.hidden) {
			closeMenu();
			toggle.focus();
		}
		if (
			('ArrowDown' === event.key || 'ArrowUp' === event.key) &&
			!menu.hidden
		) {
			const items = Array.prototype.slice.call(
				menu.querySelectorAll('button')
			);
			const index = items.indexOf(menu.ownerDocument.activeElement);
			const next =
				items[
					(index +
						('ArrowDown' === event.key ? 1 : -1) +
						items.length) %
						items.length
				];
			if (next) {
				next.focus();
				event.preventDefault();
			}
		}
	});

	// ------------------------------------------------------------------
	// Manage dialog.
	// ------------------------------------------------------------------

	let dialog = null;

	function openDialog() {
		if (dialog) {
			dialog.remove();
		}

		// Working copy: every added language, in order.
		const rows = state.languages
			.filter(function (l) {
				return !l.is_default;
			})
			.map(function (l) {
				return {
					locale: l.locale,
					native_name: l.native_name,
					dir: l.dir,
					public: !!l.public,
				};
			});

		const backdrop = el('div', 'hubu-lang-dialog');
		const box = el('div', 'hubu-lang-dialog__box');
		box.setAttribute('role', 'dialog');
		box.setAttribute('aria-modal', 'true');
		box.setAttribute('aria-labelledby', 'hubu-lang-dialog-title');
		backdrop.appendChild(box);

		const head = el('div', 'hubu-lang-dialog__head');
		const title = el('h2', 'hubu-lang-dialog__title', S.dialogTitle);
		title.id = 'hubu-lang-dialog-title';
		head.appendChild(title);
		const close = button('hubu-lang-dialog__close', '✕', function () {
			backdrop.remove();
			dialog = null;
			toggle.focus();
		});
		close.setAttribute('aria-label', S.close);
		head.appendChild(close);
		box.appendChild(head);

		const body = el('div', 'hubu-lang-dialog__body');
		box.appendChild(body);

		const list = el('div', 'hubu-lang-dialog__list');
		body.appendChild(list);

		function directionLabel(dir) {
			return 'rtl' === dir ? S.rtl : S.ltr;
		}

		function renderRows() {
			list.textContent = '';

			const first = el('div', 'hubu-lang-row is-main');
			const firstName = el(
				'span',
				'hubu-lang-row__name',
				main.native_name
			);
			firstName.appendChild(
				el(
					'span',
					'hubu-lang-row__meta',
					' · ' + directionLabel(main.dir)
				)
			);
			first.appendChild(firstName);
			first.appendChild(el('span', 'hubu-lang__chip is-success', S.main));
			list.appendChild(first);

			rows.forEach(function (row, index) {
				const line = el('div', 'hubu-lang-row');

				const order = el('span', 'hubu-lang-row__order');
				const up = button('hubu-lang-row__move', '↑', function () {
					rows.splice(index - 1, 0, rows.splice(index, 1)[0]);
					renderRows();
				});
				up.setAttribute('aria-label', S.moveUp);
				up.disabled = 0 === index;
				const down = button('hubu-lang-row__move', '↓', function () {
					rows.splice(index + 1, 0, rows.splice(index, 1)[0]);
					renderRows();
				});
				down.setAttribute('aria-label', S.moveDown);
				down.disabled = index === rows.length - 1;
				order.appendChild(up);
				order.appendChild(down);
				line.appendChild(order);

				const name = el('span', 'hubu-lang-row__name', row.native_name);
				name.appendChild(
					el(
						'span',
						'hubu-lang-row__meta',
						' · ' + directionLabel(row.dir)
					)
				);
				line.appendChild(name);

				line.appendChild(
					switchControl(S.forMembers, row.public, function (on) {
						row.public = on;
					})
				);

				line.appendChild(
					button('hubu-lang-link is-danger', S.remove, function () {
						rows.splice(index, 1);
						renderRows();
					})
				);

				list.appendChild(line);
			});
		}

		renderRows();

		// Add a language.
		const adder = el('div', 'hubu-lang-dialog__add');
		const select = el('select', 'hubu-lang-input');
		select.setAttribute('aria-label', S.addPlaceholder);
		const placeholder = el('option', null, S.addPlaceholder);
		placeholder.value = '';
		select.appendChild(placeholder);
		adder.appendChild(select);
		const add = button(
			'hubu-lang-btn hubu-lang-btn--label',
			S.add,
			function () {
				const option = select.options[select.selectedIndex];
				if (!option || !option.value) {
					return;
				}
				rows.push({
					locale: option.value,
					native_name:
						option.getAttribute('data-native') || option.value,
					dir: option.getAttribute('data-dir') || 'ltr',
					public: false,
				});
				option.remove();
				select.value = '';
				renderRows();
			}
		);
		adder.appendChild(add);
		body.appendChild(adder);

		// Languages a multilingual plugin has and Hubu does not.
		if (state.suggestions && state.suggestions.length) {
			const note = el('div', 'hubu-lang-alert is-info');
			note.appendChild(
				el(
					'span',
					null,
					format(
						S.suggest,
						state.plugin.toUpperCase(),
						state.suggestions
							.map(function (l) {
								return l.native_name;
							})
							.join('، ')
					)
				)
			);
			note.appendChild(
				button('hubu-lang-link', S.addThem, function () {
					state.suggestions.forEach(function (l) {
						const taken = rows.some(function (r) {
							return r.locale === l.locale;
						});
						if (!taken && l.locale !== main.locale) {
							rows.push({
								locale: l.locale,
								native_name: l.native_name,
								dir: l.dir,
								public: false,
							});
						}
					});
					note.remove();
					renderRows();
				})
			);
			body.appendChild(note);
		}

		body.appendChild(el('p', 'hubu-lang-dialog__help', S.draftHelp));

		const foot = el('div', 'hubu-lang-dialog__foot');
		foot.appendChild(
			button(
				'hubu-lang-btn hubu-lang-btn--outline',
				S.cancel,
				function () {
					close.click();
				}
			)
		);
		const saveButton = button(
			'hubu-lang-btn hubu-lang-btn--primary',
			S.saveLanguages,
			function () {
				saveButton.disabled = true;
				saveButton.textContent = S.saving;
				request('POST', 'languages', {
					languages: rows.map(function (r) {
						return { locale: r.locale, public: r.public };
					}),
				})
					.then(function () {
						window.location.reload();
					})
					.catch(function () {
						saveButton.disabled = false;
						saveButton.textContent = S.saveLanguages;
						flash(S.saveFailed, true);
					});
			}
		);
		foot.appendChild(saveButton);
		box.appendChild(foot);

		backdrop.addEventListener('click', function (event) {
			if (event.target === backdrop) {
				close.click();
			}
		});
		backdrop.addEventListener('keydown', function (event) {
			if ('Escape' === event.key) {
				close.click();
			}
		});

		document.body.appendChild(backdrop);
		dialog = backdrop;
		close.focus();

		// The list of every WordPress locale, fetched when the dialog opens.
		request('GET', 'languages')
			.then(function (json) {
				(json.available || []).forEach(function (l) {
					const taken = rows.some(function (r) {
						return r.locale === l.locale;
					});
					if (taken) {
						return;
					}
					const option = el(
						'option',
						null,
						l.native_name +
							(l.native_name !== l.name ? ' — ' + l.name : '')
					);
					option.value = l.locale;
					option.setAttribute('data-native', l.native_name);
					option.setAttribute('data-dir', l.dir || 'ltr');
					select.appendChild(option);
				});
			})
			.catch(function () {});
	}

	function switchControl(label, on, onChange) {
		const wrap = el('label', 'hubu-lang-switch');
		const input = el('input');
		input.type = 'checkbox';
		input.checked = !!on;
		input.addEventListener('change', function () {
			onChange(input.checked);
		});
		wrap.appendChild(input);
		wrap.appendChild(el('span', 'hubu-lang-switch__track'));
		wrap.appendChild(el('span', 'hubu-lang-switch__label', label));
		return wrap;
	}

	// ------------------------------------------------------------------
	// The settings form in another language.
	// ------------------------------------------------------------------

	const form = document.getElementById('upf-form');

	if (!translating || !form) {
		return;
	}

	document.documentElement.classList.add('hubu-translating');

	const fields = [];
	let onlyTodo = false;
	let banner = null;

	function cssEscape(value) {
		return window.CSS && window.CSS.escape
			? window.CSS.escape(value)
			: value.replace(/["\\]/g, '\\$&');
	}

	function wrapperByName(name, scope) {
		const input = (scope || form).querySelector(
			'[name="' +
				cssEscape(name) +
				'"], [name^="' +
				cssEscape(name) +
				'["]'
		);
		return input ? input.closest('.upf-field') : null;
	}

	// The field's line on the form. A row of a list is found by its identity
	// input; a record of a resource list by its id (in its own open form); an
	// "append" field gets a new line of its own after its host field.
	function wrapperOf(field, scope) {
		const dom = field.dom;

		if (!dom) {
			return wrapperByName(field.name, scope);
		}

		if (dom.record_list) {
			const item =
				scope && scope.closest ? scope.closest('.upf-rm-item') : null;
			if (
				!item ||
				String(item.getAttribute('data-id')) !== String(dom.record)
			) {
				return null;
			}
			return wrapperByName(
				'upf_rm_form_' + dom.record_list + '[' + dom.field + ']',
				scope
			);
		}

		const suffix = '[' + (dom.key_field || '_key') + ']';
		const keys = (scope || form).querySelectorAll(
			'[name^="' +
				cssEscape(dom.list) +
				'["][name$="' +
				cssEscape(suffix) +
				'"]'
		);
		const keyInput = Array.prototype.filter.call(keys, function (input) {
			return input.value === dom.key;
		})[0];
		if (!keyInput) {
			return null;
		}

		const host = wrapperByName(
			keyInput.name.slice(0, -suffix.length) + '[' + dom.field + ']',
			scope
		);
		if (!host || 'append' !== dom.mode) {
			return host;
		}

		const line = el('div', 'upf-field hubu-lang-added');
		const title = el('div', 'upf-title');
		title.appendChild(el('h4', null, field.label));
		line.appendChild(title);
		line.appendChild(el('div', 'upf-fieldset'));
		host.parentNode.insertBefore(line, host.nextSibling);

		return line;
	}

	function metaRow(field) {
		const meta = field.meta;
		meta.textContent = '';

		if (null === field.value) {
			meta.appendChild(
				el('span', 'hubu-lang__chip is-muted', S.fromDefault)
			);
			if ('text' === field.kind && field.default) {
				meta.appendChild(
					button('hubu-lang-link', S.copy, function () {
						setValue(field, String(field.default));
						field.control.focus();
					})
				);
			}
		} else {
			meta.appendChild(
				el(
					'span',
					'hubu-lang__chip is-primary',
					format(S.differentIn, editing.native_name)
				)
			);
			if (field.stale) {
				meta.appendChild(
					el('span', 'hubu-lang__chip is-warning', S.stale)
				);
			}
			meta.appendChild(
				button('hubu-lang-link', '↺ ' + S.reset, function () {
					setValue(field, null);
				})
			);
			if ('text' === field.kind && '' !== String(field.default)) {
				const original = el(
					'span',
					'hubu-lang-main',
					format(
						S.mainIs,
						String(field.default)
							.replace(/<[^>]*>/g, ' ')
							.slice(0, 160)
					)
				);
				original.setAttribute('dir', main.dir);
				meta.appendChild(original);
			}
		}

		field.row.classList.toggle('is-different', null !== field.value);
		applyFilter();
	}

	function setValue(field, value) {
		field.value = value;
		dirty = true;
		fillControl(field);
		metaRow(field);
	}

	function fillControl(field) {
		const c = field.control;
		const shown = null === field.value ? field.default : field.value;

		if ('switch' === field.controlType) {
			c.checked = !!shown && 'false' !== shown && '0' !== shown;
		} else if ('text' === field.kind) {
			c.value = null === field.value ? '' : String(field.value);
		} else {
			c.value =
				null === shown || undefined === shown ? '' : String(shown);
		}
	}

	function buildControl(field) {
		let control;
		let node = null;

		if ('switch' === field.control) {
			control = el('input');
			control.type = 'checkbox';
			field.controlType = 'switch';
			node = el('label', 'hubu-lang-switch');
			node.appendChild(control);
			node.appendChild(el('span', 'hubu-lang-switch__track'));
		} else if ('select' === field.control) {
			control = el('select', 'hubu-lang-input');
			(field.options || []).forEach(function (o) {
				const option = el('option', null, o.label);
				option.value = o.value;
				control.appendChild(option);
			});
		} else if ('text' === field.kind && 'text' !== field.type) {
			control = el(
				'textarea',
				'hubu-lang-input' + ('html' === field.type ? ' is-code' : '')
			);
			control.rows = 'html' === field.type ? 8 : 3;
		} else {
			control = el('input', 'hubu-lang-input');
			control.type = 'url' === field.control ? 'url' : 'text';
		}

		if ('text' === field.kind) {
			control.setAttribute(
				'dir',
				'html' === field.type ? 'ltr' : editing.dir
			);
			control.setAttribute('lang', editing.tag);
			control.placeholder = String(field.default || '').slice(0, 300);
		}
		control.setAttribute('aria-label', field.label);

		const sync = function () {
			let value;
			if ('switch' === field.controlType) {
				value = control.checked;
			} else {
				value = control.value;
			}
			const wasInherit = null === field.value;
			field.value =
				'text' === field.kind && '' === String(value).trim()
					? null
					: value;
			dirty = true;
			if (wasInherit !== (null === field.value)) {
				metaRow(field);
			}
		};
		control.addEventListener('input', sync);
		control.addEventListener('change', sync);

		field.node = node || control;

		return control;
	}

	function fieldsetOf(wrapper) {
		return (
			wrapper.querySelector(':scope > .upf-fieldset') ||
			wrapper.querySelector('.upf-fieldset')
		);
	}

	function decorateVarying(field, wrapper) {
		const fieldset = fieldsetOf(wrapper);
		if (!fieldset) {
			return;
		}

		// The original controls stay in the form, untouched, only hidden.
		Array.prototype.forEach.call(fieldset.children, function (child) {
			child.classList.add('hubu-lang-hidden');
		});
		const box = el('div', 'hubu-lang-field');
		// Keep UPF's own change tracking out of it: these controls are not its fields.
		['input', 'change', 'keyup'].forEach(function (type) {
			box.addEventListener(type, function (event) {
				event.stopPropagation();
			});
		});

		field.control = buildControl(field);
		field.meta = el('div', 'hubu-lang-meta');
		field.row = wrapper;
		box.appendChild(field.node);
		box.appendChild(field.meta);
		fieldset.appendChild(box);

		wrapper.classList.add('hubu-lang-varies');
		fillControl(field);
		metaRow(field);
		fields.push(field);
	}

	function decorateShared(wrapper) {
		const fieldset = fieldsetOf(wrapper);
		if (
			!fieldset ||
			wrapper.classList.contains('hubu-lang-varies') ||
			wrapper.classList.contains('hubu-lang-shared')
		) {
			return;
		}
		// A group holding a varying field: its other fields are handled one
		// by one. A field inside a locked group is already locked.
		if (
			wrapper.querySelector('.hubu-lang-varies') ||
			(wrapper.parentElement &&
				wrapper.parentElement.closest('.hubu-lang-shared'))
		) {
			return;
		}
		if (!fieldset.querySelector('input, select, textarea, button')) {
			return;
		}

		wrapper.classList.add('hubu-lang-shared');
		Array.prototype.forEach.call(fieldset.children, function (child) {
			child.setAttribute('inert', '');
			child.classList.add('hubu-lang-locked');
		});

		const meta = el('div', 'hubu-lang-meta');
		const chip = el('span', 'hubu-lang__chip is-muted');
		chip.appendChild(lockIcon());
		chip.appendChild(document.createTextNode(S.shared));
		meta.appendChild(chip);
		meta.appendChild(
			button(
				'hubu-lang-link',
				format(S.editIn, main.native_name),
				function () {
					request('POST', 'editing', { language: main.code }).then(
						function () {
							window.location.reload();
						}
					);
				}
			)
		);
		fieldset.appendChild(meta);
	}

	function lockIcon() {
		const svg = document.createElementNS(
			'http://www.w3.org/2000/svg',
			'svg'
		);
		svg.setAttribute('viewBox', '0 0 24 24');
		svg.setAttribute('aria-hidden', 'true');
		svg.setAttribute('class', 'hubu-lang__lock');
		svg.innerHTML =
			'<rect x="5" y="11" width="14" height="10" rx="2"></rect><path d="M8 11V7a4 4 0 0 1 8 0v4"></path>';
		return svg;
	}

	function renderBanner() {
		banner = el('div', 'hubu-lang-banner');
		banner.setAttribute('role', 'status');
		const text = el(
			'p',
			'hubu-lang-banner__text',
			format(S.banner, editing.native_name, main.native_name)
		);
		banner.appendChild(text);

		const progress = el('span', 'hubu-lang-banner__progress');
		banner.appendChild(progress);
		banner.progress = progress;

		banner.appendChild(
			switchControl(S.onlyTodo, false, function (on) {
				onlyTodo = on;
				applyFilter();
			})
		);

		// Top of the content column, so it sits right above the fields.
		const target = form.querySelector('.upf-content') || form;
		target.insertBefore(banner, target.firstChild);
		updateProgress();
	}

	function updateProgress() {
		if (!banner) {
			return;
		}
		const texts = fields.filter(function (f) {
			return 'text' === f.kind;
		});
		const done = texts.filter(function (f) {
			return null !== f.value;
		}).length;
		banner.progress.textContent = format(S.progress, done, texts.length);
	}

	function applyFilter() {
		updateProgress();
		fields.forEach(function (f) {
			f.row.classList.toggle(
				'hubu-lang-done',
				onlyTodo && null !== f.value && !f.stale
			);
		});
		form.querySelectorAll('.hubu-lang-shared').forEach(function (row) {
			row.classList.toggle('hubu-lang-done', onlyTodo);
		});
	}

	// Save: the screen's own save buttons save this language instead.
	function relabelSaveButtons() {
		form.querySelectorAll('.upf-save, .upf-rm-item-save-btn').forEach(
			function (b) {
				const label = format(S.saveIn, editing.native_name);
				if ('INPUT' === b.tagName) {
					b.value = label;
					b.setAttribute('data-save', S.saving);
					b.classList.remove('upf-save-ajax');
				} else {
					const span = b.querySelector('span') || b;
					span.textContent = label;
				}
			}
		);
	}

	// Decorate one part of the form (the whole settings form, or one open
	// record of a resource list) from a screen's field list.
	function decorateScope(scope, list) {
		list.forEach(function (field) {
			const wrapper = wrapperOf(field, scope);
			if (
				wrapper &&
				'varies' === field.class &&
				!wrapper.classList.contains('hubu-lang-varies')
			) {
				decorateVarying(Object.assign({}, field), wrapper);
			}
		});
		// Everything else is shared by all languages.
		scope.querySelectorAll('.upf-field').forEach(decorateShared);
	}

	function saveLanguage(trigger, scope, screen) {
		const values = {};
		fields.forEach(function (f) {
			if (!scope || scope.contains(f.row)) {
				values[f.id] = f.value;
			}
		});

		const buttons = scope
			? [trigger]
			: Array.prototype.slice.call(form.querySelectorAll('.upf-save'));
		buttons.forEach(function (b) {
			b.disabled = true;
			if ('INPUT' === b.tagName) {
				b.value = S.saving;
			}
		});

		request('POST', 'screen', {
			screen: screen || data.screen,
			language: editing.code,
			values,
		})
			.then(function (json) {
				dirty = false;
				const fresh = {};
				(json.fields || []).forEach(function (f) {
					fresh[f.id] = f;
				});
				fields.forEach(function (f) {
					if (fresh[f.id]) {
						f.value = fresh[f.id].value;
						f.stale = fresh[f.id].stale;
						fillControl(f);
						metaRow(f);
					}
				});
				flash(S.saved, false);
			})
			.catch(function () {
				flash(S.saveFailed, true);
			})
			.then(function () {
				buttons.forEach(function (b) {
					b.disabled = false;
				});
				relabelSaveButtons();
				if (trigger) {
					trigger.focus();
				}
			});
	}

	function flash(message, isError) {
		const note = el(
			'div',
			'hubu-lang-toast' + (isError ? ' is-error' : ''),
			message
		);
		note.setAttribute('role', isError ? 'alert' : 'status');
		document.body.appendChild(note);
		window.setTimeout(function () {
			note.remove();
		}, 3500);
	}

	form.addEventListener(
		'click',
		function (event) {
			const target = event.target.closest('.upf-save');
			if (target) {
				event.preventDefault();
				event.stopImmediatePropagation();
				saveLanguage(target);
				return;
			}

			// A record of a resource list: save this language's values of it.
			const recordSave = event.target.closest('.upf-rm-item-save-btn');
			if (recordSave) {
				event.preventDefault();
				event.stopImmediatePropagation();
				const item = recordSave.closest('.upf-rm-item');
				const body =
					item && item.querySelector('.upf-rm-item-form-body');
				saveLanguage(
					recordSave,
					body || item,
					body ? body.getAttribute('data-hubu-screen') : null
				);
			}
		},
		true
	);
	form.addEventListener(
		'submit',
		function (event) {
			event.preventDefault();
			event.stopImmediatePropagation();
		},
		true
	);
	window.addEventListener('beforeunload', function (event) {
		if (dirty) {
			event.preventDefault();
			event.returnValue = '';
		}
	});

	function screenFields(screen) {
		return request(
			'GET',
			'screen?screen=' +
				encodeURIComponent(screen) +
				'&language=' +
				encodeURIComponent(editing.code)
		).then(function (json) {
			return json.fields || [];
		});
	}

	// Resource lists (announcements, …): each record's form is loaded when it
	// is opened, so each is decorated then, from its list's own screen.
	form.querySelectorAll('.upf-rm-container').forEach(function (container) {
		const screen = container.getAttribute('data-field-id');
		if (!screen) {
			return;
		}
		let list = null;
		const decorateOpen = function () {
			container
				.querySelectorAll('.upf-rm-item .upf-rm-item-form-body')
				.forEach(function (body) {
					if (
						body.getAttribute('data-hubu-screen') ||
						!body.querySelector('.upf-field')
					) {
						return;
					}
					body.setAttribute('data-hubu-screen', screen);
					decorateScope(body, list);
					relabelSaveButtons();
				});
		};
		screenFields(screen)
			.then(function (result) {
				list = result;
				decorateOpen();
				new window.MutationObserver(decorateOpen).observe(container, {
					childList: true,
					subtree: true,
				});
			})
			.catch(function () {});
	});

	screenFields(data.screen)
		.then(function (list) {
			// The settings form; resource-list records are handled above.
			list.forEach(function (field) {
				const wrapper = wrapperOf(field);
				if (
					wrapper &&
					!wrapper.closest('.upf-rm-container') &&
					'varies' === field.class
				) {
					decorateVarying(field, wrapper);
				}
			});
			form.querySelectorAll('.upf-field').forEach(function (wrapper) {
				// A resource list is decorated record by record, when opened.
				if (
					!wrapper.closest('.upf-rm-container') &&
					!wrapper.querySelector('.upf-rm-container')
				) {
					decorateShared(wrapper);
				}
			});
			// Lists keep their order in every language.
			if (window.jQuery && window.jQuery.fn.sortable) {
				window
					.jQuery(form)
					.find('.ui-sortable')
					.each(function () {
						try {
							window.jQuery(this).sortable('disable');
						} catch (e) {}
					});
			}
			relabelSaveButtons();
			renderBanner();
		})
		.catch(function () {
			flash(S.loadFailed, true);
		});
})();
