/* global wp */
(() => {
	'use strict';
	const { __, sprintf } = wp.i18n;

	for (const form of document.querySelectorAll('.rentalbench-woo-booking')) {
		const status = form.querySelector('[data-rentalbench-status]');
		const location = form.querySelector('[data-rentalbench-location]');
		const book = form.querySelector('[value="book"]');
		const estimate = form.querySelector('[value="estimate"]');
		const variant = form.elements.variation_id;
		let requestKey = '';
		let revision = 0;
		let quoted = false;

		form.addEventListener('input', () => {
			revision += 1;
			quoted = false;
			book.disabled = true;
			requestKey = '';
			status.textContent = '';
			const option = variant.selectedOptions?.[0];
			if (option) {
				location.textContent = [option.dataset.location, option.dataset.timeZone].filter(Boolean).join(' · ');
			}
		});

		form.addEventListener('submit', async (event) => {
			event.preventDefault();
			const action = event.submitter?.value === 'book' && quoted ? 'book' : 'estimate';
			const submittedRevision = revision;
			const values = {
				action,
				product_id: Number(form.dataset.product),
				variation_id: Number(variant.value),
				quantity: Number(form.elements.quantity.value),
				starts_at: form.elements.starts_at.value,
				ends_at: form.elements.ends_at.value,
			};
			if (action === 'book') {
				requestKey ||= window.crypto.randomUUID();
				values.request_key = requestKey;
			}
			estimate.disabled = true;
			book.disabled = true;
			status.textContent = action === 'book' ? __('Opening checkout…', 'rentalbench') : __('Checking availability…', 'rentalbench');

			try {
				const response = await fetch(form.dataset.endpoint, {
					method: 'POST',
					headers: { 'Content-Type': 'application/json' },
					credentials: 'same-origin',
					body: JSON.stringify(values),
				});
				const data = await response.json();
				if (submittedRevision !== revision) {
					return;
				}
				if (!response.ok) {
					quoted = action === 'book' && response.status >= 500;
					status.textContent = data.message || __('Please try again.', 'rentalbench');
				} else if (action === 'book' && data.checkout_url) {
					window.location.assign(data.checkout_url);
				} else if (action === 'estimate') {
					const total = new Intl.NumberFormat(undefined, { style: 'currency', currency: data.currency }).format(Number(data.total));
					/* translators: %s: rental estimate including any deposit. */
					status.textContent = sprintf(__('Available. Estimated total before tax: %s.', 'rentalbench'), total);
					quoted = true;
				}
			} catch {
				if (submittedRevision === revision) {
					status.textContent = __('RentalBench is temporarily unavailable. Try again shortly.', 'rentalbench');
				}
			} finally {
				estimate.disabled = false;
				book.disabled = !quoted;
			}
		});
	}
})();
