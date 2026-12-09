/**
 *  Page auth two steps
 *
 * One box per digit of the verification code, mirrored into the hidden `otp`
 * field the form posts.
 *
 * Everything runs off `input` and `paste`, never `keyup`. A keyup handler moves
 * focus after the key is released, so a visitor who starts the next digit
 * before releasing the last one (or types the same digit twice quickly) has it
 * land in a full box and vanish; and it never sees a value that arrives without
 * a key press at all, which is how a pasted code or a phone's one-time-code
 * autofill delivers it.
 */

'use strict';

document.addEventListener('DOMContentLoaded', function () {
	const twoStepsForm = document.querySelector('#hubu-two-steps-form');
	if (!twoStepsForm) {
		return;
	}

	const boxes = Array.from(twoStepsForm.querySelectorAll('.numeral-mask'));
	const otpField = twoStepsForm.querySelector('[name="otp"]');
	if (!boxes.length || !otpField) {
		return;
	}

	// The last code sent in automatically. A wrong code is not sent again until
	// the visitor changes it, or empties a box and completes it once more.
	let lastAttempt = '';

	/**
	 * Show (or clear) the red state on every box.
	 *
	 * @param {boolean} invalid Whether the last code was refused.
	 */
	const markInvalid = function (invalid) {
		boxes.forEach((box) => box.classList.toggle('is-invalid', invalid));
	};

	/**
	 * Mirror the boxes into the hidden field: the whole code, or nothing.
	 *
	 * Any edit clears the red state; an incomplete code also re-arms the
	 * automatic attempt, so completing it again tries again.
	 */
	const sync = function () {
		const code = boxes.map((box) => box.value).join('');
		const complete = code.length === boxes.length;

		otpField.value = complete ? code : '';
		markInvalid(false);

		if (!complete) {
			lastAttempt = '';
		}
	};

	/**
	 * Submit the form once the last digit is in, through the same submit event
	 * the button fires so the page's own handler (validation, request, error
	 * message) runs unchanged. Never twice for the same code.
	 */
	const submitWhenComplete = function () {
		const code = otpField.value;

		if (code === '' || code === lastAttempt) {
			return;
		}

		lastAttempt = code;

		if (typeof twoStepsForm.requestSubmit === 'function') {
			twoStepsForm.requestSubmit();
			return;
		}

		twoStepsForm.dispatchEvent(
			new Event('submit', { bubbles: true, cancelable: true })
		);
	};

	// The page reports a refused code in its alert box: turn the boxes red too.
	const alertBox = (
		twoStepsForm.closest('.card-body') || document
	).querySelector('.alert');
	if (alertBox && typeof MutationObserver === 'function') {
		new MutationObserver(function () {
			if (
				alertBox.classList.contains('alert-danger') &&
				!alertBox.classList.contains('d-none')
			) {
				markInvalid(otpField.value !== '');
			}
		}).observe(alertBox, { attributes: true, attributeFilter: ['class'] });
	}

	/**
	 * Write digits into the boxes from `from` onwards, then park the cursor on
	 * the first box still empty (or the last box once the code is complete).
	 *
	 * @param {number} from   Index of the first box to fill.
	 * @param {string} digits Digits only.
	 */
	const fill = function (from, digits) {
		let index = from;

		for (const digit of digits) {
			if (index >= boxes.length) {
				break;
			}
			boxes[index].value = digit;
			index++;
		}

		boxes[Math.min(index, boxes.length - 1)].focus();
		sync();
		submitWhenComplete();
	};

	boxes.forEach(function (box, index) {
		// A box is replaced, not appended to, so a second digit never lands
		// beside the first.
		box.addEventListener('focus', function () {
			box.select();
		});

		box.addEventListener('input', function () {
			const digits = box.value.replace(/\D/g, '');

			// Several digits at once means an autofill or an IME insert.
			box.value = '';
			if (digits === '') {
				sync();
				return;
			}

			fill(index, digits);
		});

		box.addEventListener('paste', function (event) {
			const clipboard = event.clipboardData || window.clipboardData;
			const digits = clipboard
				? clipboard.getData('text').replace(/\D/g, '')
				: '';

			if (digits === '') {
				return;
			}

			event.preventDefault();
			// A whole code always starts at the first box, wherever the
			// cursor was.
			fill(digits.length >= boxes.length ? 0 : index, digits);
		});

		box.addEventListener('keydown', function (event) {
			if (event.key === 'Backspace' && box.value === '' && index > 0) {
				event.preventDefault();
				boxes[index - 1].value = '';
				boxes[index - 1].focus();
				sync();
			} else if (event.key === 'ArrowLeft' && index > 0) {
				event.preventDefault();
				boxes[index - 1].focus();
			} else if (event.key === 'ArrowRight' && index < boxes.length - 1) {
				event.preventDefault();
				boxes[index + 1].focus();
			}
		});
	});
});
