/* global wp */
(() => {
	'use strict';

	const { __, _n, sprintf } = wp.i18n;
	const pendingStarts = new Map();
	const cadences = {
		day: __('Day', 'rentalbench'),
		week: __('Week', 'rentalbench'),
		month: __('Month', 'rentalbench'),
		year: __('Year', 'rentalbench'),
	};
	const statuses = {
		requested: __('Requested', 'rentalbench'),
		approved: __('Approved', 'rentalbench'),
		reserved: __('Reserved', 'rentalbench'),
		checked_out: __('Checked out', 'rentalbench'),
		fulfilled: __('Fulfilled', 'rentalbench'),
		returned: __('Returned', 'rentalbench'),
		cancelled: __('Cancelled', 'rentalbench'),
		rejected: __('Rejected', 'rentalbench'),
		due_soon: __('Due soon', 'rentalbench'),
		overdue: __('Overdue', 'rentalbench'),
		partially_reserved: __('Partially reserved', 'rentalbench'),
		partially_checked_out: __('Partially checked out', 'rentalbench'),
		partially_returned: __('Partially returned', 'rentalbench'),
	};

	const paymentMethods = {
		pay_on_pickup: __('Pay on pickup', 'rentalbench'),
		deposit_payment: __('Pay deposit online', 'rentalbench'),
		full_payment: __('Pay in full online', 'rentalbench'),
	};
	const paymentStatuses = {
		pending: __('Payment pending', 'rentalbench'),
		paid: __('Payment confirmed', 'rentalbench'),
		failed: __('Payment failed', 'rentalbench'),
	};

	function readPaymentReturn() {
		const url = new URL(window.location.href);
		const order = url.searchParams.get('rentalbench_order') || '';
		const result = url.searchParams.get('rentalbench_payment');
		if (/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/.test(order) && ['return', 'cancelled'].includes(result)) {
			return { order, result };
		}
		return null;
	}

	function readGoogleReturn() {
		const url = new URL(window.location.href);
		const result = new URLSearchParams(url.hash.slice(1));
		const state = result.get('rentalbench_google_state');
		if (!state) return null;
		url.hash = '';
		window.history.replaceState(window.history.state, '', url.href);
		return { state, code: result.get('rentalbench_google_code'), error: result.get('rentalbench_google_error') };
	}

	function element(tag, attributes = {}, ...children) {
		const node = document.createElement(tag);
		for (const [name, value] of Object.entries(attributes)) {
			node.setAttribute(name, value);
		}
		node.append(...children);
		return node;
	}

	function control(label, input) {
		return element('label', {}, element('span', {}, label), input);
	}

	function input(name, type = 'text', attributes = {}) {
		return element('input', { name, type, ...attributes });
	}

	function select(name, entries) {
		return element('select', { name }, ...entries.map(([value, label]) => element('option', { value }, label)));
	}

	function imageUrls(record) {
		const sources = [record.image, ...(record.images || []).map((image) => image.url)];
		return [...new Set(sources.filter((path) => typeof path === 'string' &&
			/^\/rails\/active_storage\/(?:blobs|representations)\//.test(path)))].map((path) => 'https://app.rentalbench.com' + path);
	}

	function renderProductImages(gallery, urls, description) {
		gallery.replaceChildren();
		gallery.hidden = urls.length === 0;
		if (gallery.hidden) return;

		const photo = element('img', { class: 'rb-product-photo', loading: 'lazy', src: urls[0], alt: description });
		gallery.append(photo);
		if (urls.length < 2) return;

		const buttons = urls.map((url, index) => {
			/* translators: %1$d is the image number. %2$d is the total number of images. */
			const label = sprintf(__('View image %1$d of %2$d', 'rentalbench'), index + 1, urls.length);
			const thumbnail = element('img', { loading: 'lazy', src: url, alt: '' });
			const button = element('button', { type: 'button', 'aria-label': label, 'aria-pressed': index === 0 }, thumbnail);
			button.addEventListener('click', () => {
				photo.src = url;
				buttons.forEach((choice) => choice.setAttribute('aria-pressed', choice === button));
			});
			return button;
		});
		gallery.append(element('div', { class: 'rb-product-thumbnails' }, ...buttons));
	}

	function amount(value, currency) {
		const number = Number(value);
		if (!Number.isFinite(number)) return '';
		try {
			return new Intl.NumberFormat(undefined, { style: 'currency', currency }).format(number);
		} catch {
			return [number, currency].filter(Boolean).join(' ');
		}
	}

	function orderDate(value, timezone) {
		const date = new Date(value);
		if (Number.isNaN(date.valueOf())) return '';
		try {
			return new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short', timeZone: timezone }).format(date);
		} catch {
			return date.toLocaleString();
		}
	}

	class Storefront {
		constructor(root, paymentReturn, googleReturn) {
			this.root = root;
			this.endpoint = root.dataset.endpoint;
			this.notice = element('p', { class: 'rb-notice', role: 'status', 'aria-atomic': 'true' });
			this.body = element('div');
			this.csrf = '';
			this.catalog = null;
			this.cart = { items: [] };
			this.signedIn = false;
			this.busy = false;
			this.location = '';
			this.view = 'catalog';
			this.paymentReturn = paymentReturn;
			this.googleReturn = googleReturn;
			this.orderId = '';
			this.root.replaceChildren(this.notice, this.body);
		}

		async start() {
			this.notice.textContent = __('Loading the rental storefront…', 'rentalbench');
			try {
				if (!pendingStarts.has(this.endpoint)) {
					pendingStarts.set(this.endpoint, this.request('start').finally(() => pendingStarts.delete(this.endpoint)));
				}
				const session = await pendingStarts.get(this.endpoint);
				this.csrf = session.csrf;
				this.signedIn = session.signed_in;
				let google = null;
				let googleError = null;
				if (this.googleReturn && !this.signedIn) {
					const callback = this.googleReturn;
					this.googleReturn = null;
					try {
						google = await this.request('google_finish', callback);
						this.signedIn = google.signed_in;
					} catch (error) {
						googleError = error;
					}
				}
				await this.loadCatalog(google?.location || '', !this.paymentReturn);
				this.notice.textContent = '';
				if (googleError) {
					this.showAccount();
					this.report(googleError);
				}
				else if (google?.return_to_checkout) await this.checkout();
				else if (google?.return_order) this.showOrder(await this.request('order', { id: google.return_order }));
				else if (google) await this.showOrders();
				else if (this.paymentReturn) await this.showPaymentReturn();
				else this.showCatalog(false);
			} catch (error) {
				this.report(error);
				this.body.replaceChildren(this.button(__('Try again', 'rentalbench'), () => this.start()));
			}
		}

		async request(action, data = {}) {
			const response = await fetch(this.endpoint, {
				method: 'POST',
				mode: 'same-origin',
				credentials: 'same-origin',
				cache: 'no-store',
				headers: { 'Content-Type': 'application/json', 'X-RentalBench-CSRF': this.csrf },
				body: JSON.stringify({ action, location: this.location, ...data }),
			});
			const result = await response.json();
			if (!response.ok) {
				const error = new Error(result.message || __('RentalBench could not complete this request.', 'rentalbench'));
				error.code = result.code;
				error.action = action;
				throw error;
			}
			return result;
		}

		async loadCatalog(location = '', withCart = true) {
			const catalog = await this.request('catalog', { location });
			this.catalog = catalog;
			this.location = catalog.selected_location.id;
			this.cart = catalog.ordering_paused || !withCart ? { items: [] } : await this.request('cart');
		}

		report(error) {
			const message = error instanceof TypeError || error instanceof SyntaxError
				? __('RentalBench could not be reached. Try again shortly.', 'rentalbench')
				: error.message;
			this.notice.textContent = message;
		}

		async perform(operation) {
			if (this.busy) return;
			this.busy = true;
			this.root.setAttribute('aria-busy', 'true');
			this.notice.textContent = '';
			try {
				await operation();
			} catch (error) {
				if (error.code === 'rentalbench_sign_in_required') {
					this.signedIn = false;
					this.showAccount(['checkout', 'checkout_context'].includes(error.action));
				}
				this.report(error);
			} finally {
				this.root.removeAttribute('aria-busy');
				this.busy = false;
			}
		}

		button(label, action) {
			const button = element('button', { type: 'button' }, label);
			button.addEventListener('click', () => this.perform(action));
			return button;
		}

		form(label, fields, submit) {
			const action = element('button', { type: 'submit' }, label);
			const form = element('form', {}, ...fields, element('div', {}, action));
			form.addEventListener('submit', (event) => {
				event.preventDefault();
				const values = Object.fromEntries(new FormData(form));
				this.perform(async () => {
					action.disabled = true;
					try {
						await submit(values, form);
					} finally {
						action.disabled = false;
					}
				});
			});
			return form;
		}

		show(view, title, content, focus = true) {
			this.view = view;
			if (view !== 'order') this.orderId = '';
			const count = this.cart.items.reduce((sum, item) => sum + item.quantity, 0);
			const cartLabel = count
				/* translators: %d is the number of items in the cart. */
				? sprintf(_n('Cart (%d item)', 'Cart (%d items)', count, 'rentalbench'), count)
				: __('Cart', 'rentalbench');
			const nav = element('nav', { 'aria-label': __('Rentals', 'rentalbench') },
				this.button(__('Catalog', 'rentalbench'), () => this.showCatalog()),
				this.button(cartLabel, async () => {
					if (!this.catalog.ordering_paused) this.cart = await this.request('cart');
					this.showCart();
				}),
				this.button(this.signedIn ? __('Orders', 'rentalbench') : __('Sign in', 'rentalbench'),
					() => this.signedIn ? this.showOrders() : this.showAccount()),
			);
			if (this.signedIn) {
				nav.append(this.button(__('Account', 'rentalbench'), () => this.showProfile()));
				nav.append(this.button(__('Sign out', 'rentalbench'), async () => {
					await this.request('sign_out');
					this.signedIn = false;
					this.showCatalog();
					this.notice.textContent = __('Signed out.', 'rentalbench');
				}));
			}
			const heading = element('h2', { tabindex: '-1' }, title);
			this.body.replaceChildren(nav, heading, content);
			if (focus) heading.focus();
		}

		showCatalog(focus = true) {
			const catalog = this.catalog;
			const locations = select('location', catalog.locations.map(({ id, name }) => [id, name]));
			locations.value = this.location;
			const locationForm = this.form(__('Change location', 'rentalbench'), [
				control(__('Location', 'rentalbench'), locations),
			], async ({ location }) => {
				await this.loadCatalog(location);
				this.showCatalog();
			});
			const categories = select('category', [['', __('All categories', 'rentalbench')],
				...catalog.categories.map(({ id, name }) => [id, name])]);
			const types = select('inventory_kind', [['', __('All products', 'rentalbench')],
				['rental', __('Rentals', 'rentalbench')], ['consumable', __('Consumables', 'rentalbench')]]);
			const stock = select('availability', [['', __('Any availability', 'rentalbench')],
				['in_stock', __('In stock now', 'rentalbench')]]);
			const sorting = select('sort', [['featured', __('Featured first', 'rentalbench')],
				['name_asc', __('Name (A to Z)', 'rentalbench')], ['name_desc', __('Name (Z to A)', 'rentalbench')]]);
			const featured = new Map((catalog.featured_product_ids || []).map((id, index) => [id, index]));
			const featureRank = (product) => featured.get(product.id) ?? featured.size;
			const search = input('search', 'search');
			const grid = element('ul', { class: 'rb-products' });
			const empty = element('p', {}, __('No products match your search.', 'rentalbench'));
			const filter = () => {
				const query = search.value.trim().toLocaleLowerCase();
				const products = catalog.products.filter((product) =>
					(!categories.value || product.categories.some(({ id }) => id === categories.value)) &&
					(!types.value || product.inventory_kind === types.value) &&
					(!stock.value || (product.variants.length ? product.variants : [product]).some((item) => item.availability.available_count > 0)) &&
					(!query || product.name.toLocaleLowerCase().includes(query)));
				products.sort((first, second) => {
					const names = first.name.localeCompare(second.name);
					if (sorting.value === 'featured') return featureRank(first) - featureRank(second) || names;
					return sorting.value === 'name_desc' ? -names : names;
				});
				empty.hidden = products.length > 0;
				grid.replaceChildren(...products.map((product) => this.product(product, catalog.selected_location.currency)));
			};
			search.addEventListener('input', filter);
			[categories, types, stock, sorting].forEach((choice) => choice.addEventListener('change', filter));
			filter();

			const content = element('div');
			if (catalog.ordering_paused) {
				content.append(element('p', {}, __('This store is temporarily unable to accept orders.', 'rentalbench')));
			}
			if (catalog.locations.length > 1) content.append(locationForm);
			content.append(element('div', { class: 'rb-filters' },
				control(__('Search products', 'rentalbench'), search), control(__('Category', 'rentalbench'), categories),
				control(__('Product type', 'rentalbench'), types), control(__('Availability', 'rentalbench'), stock),
				control(__('Sort by', 'rentalbench'), sorting)),
			empty, grid);
			this.show('catalog', catalog.name || __('Rental catalog', 'rentalbench'), content, focus);
		}

		product(product, currency) {
			const consumable = product.inventory_kind === 'consumable';
			const gallery = element('div', { class: 'rb-product-gallery' });
			const card = element('li', { class: 'rb-product' }, element('h3', {}, product.name), gallery);
			if (product.description) card.append(element('p', {}, product.description));
			const stock = element('p', { 'aria-live': 'polite' });
			card.append(stock);
			const rules = Object.entries(product.prices).filter(([cadence]) => cadence in cadences);
			const terms = rules.map(([cadence, price]) => [cadence,
				/* translators: %1$s is a price. %2$s is a rental term such as Day. */
				sprintf(__('%1$s / %2$s', 'rentalbench'), amount(price, currency), cadences[cadence])]);
			if (consumable) card.append(element('p', {}, amount(product.sale_price, currency)));
			if (!consumable && Number(product.deposit) > 0) {
				/* translators: %s is the deposit amount. */
				card.append(element('p', {}, sprintf(__('Deposit %s', 'rentalbench'), amount(product.deposit, currency))));
			}
			const variants = product.variants;
			const choices = variants.length ? select('variant_choice', variants.map(({ id, label }) => [id, label])) : null;
			if (choices) {
				choices.value = (variants.find((variant) => variant.availability.available_count > 0) || variants[0]).id;
				card.append(control(__('Variant', 'rentalbench'), choices));
			}

			const quantity = input('quantity', 'number', { min: '1', value: '1', required: '' });
			const variantId = input('variant', 'hidden');
			let form = null;
			if (!this.catalog.ordering_paused && (consumable || terms.length)) {
				const fields = choices ? [variantId] : [];
				if (!consumable) fields.push(control(__('Rental rate', 'rentalbench'), select('cadence', terms)));
				fields.push(control(__('Quantity', 'rentalbench'), quantity));
				form = this.form(__('Add to cart', 'rentalbench'), fields, async (values) => {
					this.cart = await this.request('add', { ...values, product: product.id, quantity: Number(values.quantity) });
					this.showCart();
					/* translators: %s is the product name. */
					this.notice.textContent = sprintf(__('%s was added to your cart.', 'rentalbench'), product.name);
				});
				card.append(form);
			}

			const productImages = imageUrls(product);
			const update = () => {
				const variant = choices && variants.find(({ id }) => id === choices.value);
				const availability = (variant || product).availability.available_count;
				const variantImages = variant ? imageUrls(variant) : [];
				const photoLabel = variantImages.length ? [product.name, variant.label].join(' · ') : product.name;
				renderProductImages(gallery, variantImages.length ? variantImages : productImages, photoLabel);
				stock.textContent = availability > 0
					/* translators: %d is the number of available items. */
					? sprintf(__('%d currently available', 'rentalbench'), availability)
					: __('Currently unavailable', 'rentalbench');
				if (form) {
					form.hidden = availability <= 0;
					variantId.value = variant?.id || '';
					quantity.max = String(Math.min(Math.max(availability, 1), 999));
					quantity.value = String(Math.min(Number(quantity.value) || 1, Number(quantity.max)));
				}
			};
			choices?.addEventListener('change', update);
			update();
			return card;
		}

		showCart() {
			const bag = this.cart;
			const content = element('div');
			if (!bag.items.length) {
				content.append(element('p', {}, __('Your cart is empty.', 'rentalbench')));
			} else {
				const entries = bag.items.map((item) => {
					const entry = element('li', {},
						element('h3', {}, [item.product_name, item.variant_label].filter(Boolean).join(' · ')));
					entry.append(this.form(__('Update quantity', 'rentalbench'), [
						control(__('Quantity', 'rentalbench'), input('quantity', 'number', { min: '1', max: '999', required: '', value: item.quantity })),
					], async ({ quantity }) => {
						this.cart = await this.request('quantity', { id: item.id, quantity: Number(quantity) });
						this.showCart();
					}), this.button(__('Remove', 'rentalbench'), async () => {
						this.cart = await this.request('remove', { id: item.id });
						this.showCart();
					}));
					return entry;
				});
				content.append(element('ul', { class: 'rb-cart' }, ...entries));
				content.append(this.totals(bag));
				content.append(this.button(__('Continue to checkout', 'rentalbench'), () => this.checkout()));
			}
			this.show('cart', __('Cart', 'rentalbench'), content);
		}

		totals(cart, pretax = false) {
			const currency = cart.currency || cart.location.currency;
			return element('dl', { class: 'rb-totals' },
				element('dt', {}, __('Rental estimate', 'rentalbench')), element('dd', {}, amount(cart.rental_total, currency)),
				element('dt', {}, __('Purchases', 'rentalbench')), element('dd', {}, amount(cart.sales_total, currency)),
				element('dt', {}, __('Deposit', 'rentalbench')), element('dd', {}, amount(cart.deposit_total, currency)),
				element('dt', {}, pretax ? __('Estimated total before tax', 'rentalbench') : __('Estimated total', 'rentalbench')),
				element('dd', {}, amount(cart.total, currency)),
			);
		}

		showAccount(returnToCheckout = false, registration = false) {
			const fields = [];
			if (registration) fields.push(control(__('Name', 'rentalbench'), input('name', 'text', { required: '', autocomplete: 'name' })));
			fields.push(control(__('Email address', 'rentalbench'), input('email', 'email', { required: '', autocomplete: 'username' })),
				control(__('Password', 'rentalbench'), input('password', 'password', {
					required: '', maxlength: '256', autocomplete: registration ? 'new-password' : 'current-password',
				})));
			if (registration) {
				fields.push(control(__('Confirm password', 'rentalbench'), input('confirmation', 'password', {
					required: '', maxlength: '256', autocomplete: 'new-password',
				})));
			}
			const label = registration ? __('Create account', 'rentalbench') : __('Sign in', 'rentalbench');
			const content = element('div', {}, this.form(label, fields, async (values, form) => {
				const session = await this.request(registration ? 'register' : 'sign_in', values);
				this.signedIn = session.signed_in;
				form.reset();
				if (returnToCheckout) await this.checkout();
				else if (this.paymentReturn) await this.showPaymentReturn();
				else await this.showOrders();
			}), this.button(registration ? __('Sign in to an existing account', 'rentalbench') : __('Create an account', 'rentalbench'),
				() => this.showAccount(returnToCheckout, !registration)));
			if (!registration) {
				content.append(this.button(__('Forgot password?', 'rentalbench'), () => this.showPasswordReset(returnToCheckout)));
			}
			const google = element('div', { class: 'rb-google-options' });
			content.append(google);
			this.show('account', label, content);
			this.request('google_support').then(({ enabled }) => {
				if (enabled && google.isConnected) {
					const label = __('Sign in with Google', 'rentalbench');
					const signIn = this.button(label, async () => {
						const result = await this.request('google_start', {
							return_to_checkout: returnToCheckout,
							return_order: this.paymentReturn?.order || '',
						});
						const url = new URL(result.url);
						if (url.origin !== 'https://accounts.google.com' || url.pathname !== '/o/oauth2/v2/auth') {
							throw new Error(__('Google sign-in could not be started.', 'rentalbench'));
						}
						window.location.assign(url.href);
					});
					const assets = this.root.dataset.assets;
					signIn.classList.add('rb-google-button');
					signIn.replaceChildren(element('picture', {},
						element('source', { media: '(prefers-color-scheme: dark)', srcset: assets + '/google-sign-in-dark.png' }),
						element('img', { src: assets + '/google-sign-in-light.png', alt: label, width: '180', height: '40' }),
					));
					google.append(signIn);
				}
			}).catch(() => {});
		}

		showPasswordReset(returnToCheckout) {
			const content = element('div', {}, this.form(__('Send reset link', 'rentalbench'), [
				control(__('Email address', 'rentalbench'), input('email', 'email', { required: '', autocomplete: 'email' })),
			], async ({ email }, form) => {
				await this.request('reset_password', { email });
				form.reset();
				this.notice.textContent = __('If that address has a storefront account, RentalBench will send a password reset email.', 'rentalbench');
			}), this.button(__('Back to sign in', 'rentalbench'), () => this.showAccount(returnToCheckout)));
			this.show('account', __('Reset password', 'rentalbench'), content);
		}

		address(role, customer) {
			const isBilling = role === 'billing';
			const title = isBilling ? __('Billing address', 'rentalbench') : __('Delivery address', 'rentalbench');
			const saved = customer.addresses.filter((address) => address['use_for_' + role]);
			const selection = select(role + '_id', [
				...saved.map(({ id, line1, city }) => [id, [line1, city].filter(Boolean).join(', ')]),
				['', __('New address', 'rentalbench')],
			]);
			const attributes = this.addressFields(role, customer);

			const toggle = () => {
				attributes.hidden = Boolean(selection.value);
				attributes.disabled = attributes.hidden;
			};
			selection.addEventListener('change', toggle);
			toggle();
			return element('fieldset', {},
				element('legend', {}, title),
				control(__('Choose address', 'rentalbench'), selection),
				attributes,
			);
		}

		addressFields(role, customer, address = {}, billing = null) {
			const isBilling = role === 'billing';
			const fields = [
				['recipient_name', __('Recipient name', 'rentalbench'), 'name', false],
				['line1', __('Street address', 'rentalbench'), 'address-line1', true],
				['line2', __('Address line 2', 'rentalbench'), 'address-line2', false],
				['city', __('City', 'rentalbench'), 'address-level2', true],
				['region', __('State or region', 'rentalbench'), 'address-level1', false],
				['postal_code', __('Postal code', 'rentalbench'), 'postal-code', true],
				['country', __('Two-letter country code', 'rentalbench'), 'country', true],
				['phone', __('Phone', 'rentalbench'), 'tel', false],
			];
			const attributes = element('fieldset', {}, element('legend', {}, __('New address', 'rentalbench')),
				...fields.map(([name, label, autocomplete, required]) => {
					const options = { autocomplete: 'section-' + role + ' ' + autocomplete, maxlength: '255' };
					if (required) options.required = '';
					options.value = address[name] ?? (name === 'recipient_name' && isBilling ? customer.name || '' : '');
					if (name === 'country') Object.assign(options, { maxlength: '2', pattern: '[A-Za-z]{2}' });
					return control(label, input(role + '_' + name, name === 'phone' ? 'tel' : 'text', options));
				}),
			);
			if (isBilling) {
				const type = select('billing_billing_type', [['personal', __('Personal', 'rentalbench')], ['company', __('Company', 'rentalbench')]]);
				const taxId = select('billing_tax_id_type', [
					['', __('Choose type', 'rentalbench')],
					['eu_vat', __('EU VAT', 'rentalbench')],
					['us_ein', __('US EIN', 'rentalbench')],
					['gb_vat', __('UK VAT', 'rentalbench')],
					['ca_bn', __('Canada business number', 'rentalbench')],
					['au_abn', __('Australian business number', 'rentalbench')],
					['other', __('Other', 'rentalbench')],
				]);
				const name = input('billing_company_name', 'text', { maxlength: '255', autocomplete: 'organization', value: address.company_name || '' });
				type.value = address.billing_type || 'personal';
				taxId.value = address.tax_id_type || '';
				const identity = element('fieldset', {}, element('legend', {}, __('Company details', 'rentalbench')),
					control(__('Company name', 'rentalbench'), name),
					control(__('Tax identifier type', 'rentalbench'), taxId),
					control(__('Tax identifier', 'rentalbench'), input('billing_tax_id_value', 'text', { maxlength: '140', value: address.tax_id_value || '' })),
					control(__('Registration number', 'rentalbench'), input('billing_registration_number', 'text', { maxlength: '140', value: address.registration_number || '' })),
				);
				const recipient = attributes.querySelector('[name=billing_recipient_name]');
				const toggleIdentity = () => {
					const needsBilling = !billing || billing.checked;
					recipient.required = needsBilling && type.value === 'personal';
					name.required = needsBilling && type.value === 'company';
					identity.hidden = needsBilling && type.value !== 'company';
					identity.disabled = identity.hidden;
				};
				type.addEventListener('change', toggleIdentity);
				billing?.addEventListener('change', toggleIdentity);
				toggleIdentity();
				attributes.append(control(__('Billing type', 'rentalbench'), type), identity);
			}

			return attributes;
		}

		async showProfile() {
			const profile = await this.request('profile');
			const content = element('div', {},
				element('p', {}, profile.email_address),
				...(profile.email_change_available ? [element('p', {},
					this.button(__('Change sign-in email', 'rentalbench'), () => this.openEmailChange(profile.email_address)),
				)] : []),
				this.form(__('Save contact details', 'rentalbench'), [
					control(__('Name', 'rentalbench'), input('name', 'text', { required: '', maxlength: '255', autocomplete: 'name', value: profile.name })),
					control(__('Phone', 'rentalbench'), input('phone', 'tel', { maxlength: '255', autocomplete: 'tel', value: profile.phone || '' })),
				], async (values) => {
					await this.request('save_profile', values);
					await this.showProfile();
					this.notice.textContent = __('Contact details saved.', 'rentalbench');
				}),
				element('h3', {}, __('Saved addresses', 'rentalbench')),
			);
			if (profile.addresses.length) {
				content.append(element('ul', { class: 'rb-orders' }, ...profile.addresses.map((address) =>
					element('li', {}, element('p', {}, [address.company_name || address.recipient_name, address.line1, address.city, address.country].filter(Boolean).join(', ')),
						element('div', { class: 'rb-account-actions' },
							this.button(__('Edit address', 'rentalbench'), () => this.showSavedAddress(profile, address)),
							this.button(__('Remove address', 'rentalbench'), () => this.confirmAddressRemoval(address)),
						),
					)
				)));
			}
			content.append(element('div', { class: 'rb-account-actions' },
				this.button(__('Add address', 'rentalbench'), () => this.showSavedAddress(profile)),
				this.button(__('Change password', 'rentalbench'), () => this.showPasswordChange()),
			));
			this.show('profile', __('Your account', 'rentalbench'), content);
		}

		async openEmailChange(currentEmail) {
			const { pending } = await this.request('email_change');
			if (pending) {
				this.showEmailChangeConfirmation(pending);
			} else {
				this.showEmailChangeRequest(currentEmail);
			}
		}

		showEmailChangeRequest(currentEmail) {
			const content = element('div', {},
				/* translators: %s is the current account email address. */
				element('p', {}, sprintf(__('Your current sign-in email is %s.', 'rentalbench'), currentEmail)),
				this.form(__('Send code to current email', 'rentalbench'), [
					control(__('New email address', 'rentalbench'), input('email_address', 'email', { required: '', maxlength: '254', autocomplete: 'email' })),
				], async (values) => {
					const change = await this.request('request_email_change', values);
					this.showEmailChangeConfirmation(change);
				}),
				this.button(__('Cancel', 'rentalbench'), () => this.showProfile()),
			);
			this.show('profile', __('Change sign-in email', 'rentalbench'), content);
		}

		showEmailChangeConfirmation(change) {
			const current = change.inbox === 'current';
			const label = current ? __('Verify current email', 'rentalbench') : __('Confirm new email', 'rentalbench');
			const address = current ? change.current_email : change.new_email;
			const content = element('div', {},
				/* translators: %s is the email address receiving the verification code. */
				element('p', {}, sprintf(__('Check %s for an eight-digit code. It expires in 15 minutes.', 'rentalbench'), address)),
				...(current ? [element('p', {}, __('After you verify this address, RentalBench will send a separate code to the new address.', 'rentalbench'))] : []),
				this.form(label, [
					control(__('Email verification code', 'rentalbench'), input('code', 'text', {
						required: '', inputmode: 'numeric', maxlength: '8', pattern: '[0-9]{8}', autocomplete: 'one-time-code',
					})),
				], async (values) => {
					const next = await this.request('confirm_email_change', { ...values, id: change.id, inbox: change.inbox });
					if (next.inbox) {
						this.showEmailChangeConfirmation(next);
					} else {
						await this.showProfile();
						this.notice.textContent = __('Sign-in email changed. Other sessions were signed out.', 'rentalbench');
					}
				}),
				element('div', { class: 'rb-account-actions' },
					this.button(__('Start over', 'rentalbench'), async () => {
						await this.request('cancel_email_change');
						this.showEmailChangeRequest(change.current_email);
					}),
					this.button(__('Cancel change', 'rentalbench'), async () => {
						await this.request('cancel_email_change');
						await this.showProfile();
					}),
				),
			);
			this.show('profile', current ? __('Verify your current email', 'rentalbench') : __('Verify your new email', 'rentalbench'), content);
		}

		showSavedAddress(profile, address = {}) {
			const billing = input('use_for_billing', 'checkbox');
			const delivery = input('use_for_delivery', 'checkbox');
			const defaultBilling = input('default_for_billing', 'checkbox');
			const defaultDelivery = input('default_for_delivery', 'checkbox');
			billing.checked = address.use_for_billing ?? true;
			delivery.checked = address.use_for_delivery ?? false;
			defaultBilling.checked = address.default_for_billing ?? false;
			defaultDelivery.checked = address.default_for_delivery ?? false;
			const toggleDefaults = () => {
				defaultBilling.disabled = !billing.checked;
				defaultDelivery.disabled = !delivery.checked;
			};
			billing.addEventListener('change', toggleDefaults);
			delivery.addEventListener('change', toggleDefaults);
			toggleDefaults();
			const fields = [
				control(__('Use for billing', 'rentalbench'), billing),
				control(__('Use for delivery', 'rentalbench'), delivery),
				control(__('Default billing address', 'rentalbench'), defaultBilling),
				control(__('Default delivery address', 'rentalbench'), defaultDelivery),
				this.addressFields('billing', profile, address, billing),
			];
			const content = element('div', {}, this.form(__('Save address', 'rentalbench'), fields, async (values) => {
				const details = Object.fromEntries(Object.entries(values)
					.filter(([name]) => name.startsWith('billing_'))
					.map(([name, value]) => [name.slice('billing_'.length), value]));
				details.use_for_billing = billing.checked;
				details.use_for_delivery = delivery.checked;
				details.default_for_billing = billing.checked && defaultBilling.checked;
				details.default_for_delivery = delivery.checked && defaultDelivery.checked;
				await this.request('save_address', { id: address.id || '', address: details });
				await this.showProfile();
				this.notice.textContent = __('Address saved.', 'rentalbench');
			}), this.button(__('Cancel', 'rentalbench'), () => this.showProfile()));
			this.show('profile', address.id ? __('Edit address', 'rentalbench') : __('Add address', 'rentalbench'), content);
		}

		confirmAddressRemoval(address) {
			const content = element('div', {},
				element('p', {}, [address.line1, address.city].filter(Boolean).join(', ')),
				this.button(__('Remove saved address', 'rentalbench'), async () => {
					await this.request('remove_address', { id: address.id });
					await this.showProfile();
					this.notice.textContent = __('Address removed.', 'rentalbench');
				}),
				this.button(__('Cancel', 'rentalbench'), () => this.showProfile()),
			);
			this.show('profile', __('Remove address', 'rentalbench'), content);
		}

		showPasswordChange() {
			const content = element('div', {}, this.form(__('Save new password', 'rentalbench'), [
				control(__('Current password', 'rentalbench'), input('current_password', 'password', { required: '', maxlength: '256', autocomplete: 'current-password' })),
				control(__('New password', 'rentalbench'), input('password', 'password', { required: '', minlength: '8', maxlength: '256', autocomplete: 'new-password' })),
				control(__('Confirm new password', 'rentalbench'), input('password_confirmation', 'password', { required: '', maxlength: '256', autocomplete: 'new-password' })),
			], async (values, form) => {
				await this.request('change_password', values);
				form.reset();
				await this.showProfile();
				this.notice.textContent = __('Password changed.', 'rentalbench');
			}), this.button(__('Cancel', 'rentalbench'), () => this.showProfile()));
			this.show('profile', __('Change password', 'rentalbench'), content);
		}

		async checkout() {
			if (!this.signedIn) {
				this.showAccount(true);
				return;
			}
			const context = await this.request('checkout_context');
			const content = element('div');
			const methods = context.payment_methods
				.filter((method) => Object.hasOwn(paymentMethods, method))
				.map((method) => [method, paymentMethods[method]]);
			if (!methods.length) {
				content.append(element('p', {}, __('Checkout is temporarily unavailable. Contact the rental business to order.', 'rentalbench')));
				this.show('checkout', __('Checkout', 'rentalbench'), content);
				return;
			}
			const fulfillment = select('fulfillment', [['pickup', __('Pickup', 'rentalbench')], ['delivery', __('Delivery', 'rentalbench')]]);
			const customer = context.customer;
			const delivery = this.address('delivery', customer);
			const toggle = () => {
				delivery.hidden = fulfillment.value !== 'delivery';
				delivery.disabled = delivery.hidden;
			};
			fulfillment.addEventListener('change', toggle);
			toggle();

			/* translators: %s is the name of the rental location. */
			const timing = sprintf(__('Enter the rental times in the local time at %s.', 'rentalbench'), context.cart.location.name);
			const startsAt = input('starts_at', 'datetime-local', { required: '' });
			const endsAt = input('ends_at', 'datetime-local', { required: '' });
			const totals = element('div', {}, this.totals(context.cart));
			const dates = [control(__('Start', 'rentalbench'), startsAt), control(__('End', 'rentalbench'), endsAt)];
			if (this.catalog.cart_quote) {
				let scheduledEstimate;
				const samePeriod = (period, manual) => totals.isConnected && this.view === 'checkout' && (manual || !this.busy) &&
					period.starts_at === startsAt.value && period.ends_at === endsAt.value;
				const updateEstimate = async (manual = false) => {
					const period = { starts_at: startsAt.value, ends_at: endsAt.value };
					try {
						const quote = await this.request('quote', period);
						if (samePeriod(period, manual)) {
							totals.replaceChildren(this.totals(quote, true));
							this.notice.textContent = __('Availability checked and estimate updated.', 'rentalbench');
						}
					} catch (error) {
						if (samePeriod(period, manual)) this.report(error);
					}
				};
				const scheduleEstimate = () => {
					clearTimeout(scheduledEstimate);
					totals.replaceChildren(this.totals(context.cart));
					if (startsAt.validity.valid && endsAt.validity.valid && startsAt.value < endsAt.value) {
						scheduledEstimate = window.setTimeout(() => {
							if (totals.isConnected && !this.busy) void updateEstimate();
						}, 250);
					}
				};
				startsAt.addEventListener('change', scheduleEstimate);
				endsAt.addEventListener('change', scheduleEstimate);
				dates.push(this.button(__('Check availability and price', 'rentalbench'), () => {
					clearTimeout(scheduledEstimate);
					if (startsAt.reportValidity() && endsAt.reportValidity()) return updateEstimate(true);
				}));
			}
			const payment = select('payment_method', methods);
			if (methods.some(([method]) => method === this.catalog.payment_default)) {
				payment.value = this.catalog.payment_default;
			}
			const submitLabel = () => payment.value === 'pay_on_pickup'
				? __('Submit order', 'rentalbench')
				: __('Continue to online payment', 'rentalbench');
			const form = this.form(submitLabel(), [
				element('p', {}, timing),
				...dates,
				control(__('Fulfillment', 'rentalbench'), fulfillment),
				this.address('billing', customer),
				delivery,
				control(__('Payment method', 'rentalbench'), payment),
				totals,
			], async (values) => {
				const payload = {
					starts_at: values.starts_at,
					ends_at: values.ends_at,
					fulfillment: values.fulfillment,
					payment_method: values.payment_method,
				};
				for (const role of ['billing', 'delivery']) {
					payload[role + '_id'] = values[role + '_id'];
					payload[role + '_address'] = Object.fromEntries(Object.entries(values)
						.filter(([name]) => name.startsWith(role + '_') && name !== role + '_id')
						.map(([name, value]) => [name.slice(role.length + 1), value]));
				}
				const result = await this.request('checkout', payload);
				this.cart = { items: [] };
				this.showOrder(result.order);
				if (result.payment_url) {
					this.openHostedPayment(result.payment_url);
				} else {
					this.notice.textContent = result.payment_unavailable
						? __('Your order was saved. You can reopen checkout from the order details.', 'rentalbench')
						: __('Order submitted.', 'rentalbench');
				}
			});
			payment.addEventListener('change', () => {
				form.querySelector('button[type=submit]').textContent = submitLabel();
			});
			content.append(form);
			this.show('checkout', __('Checkout', 'rentalbench'), content);
		}

		openHostedPayment(value) {
			const url = new URL(value);
			if (url.origin !== 'https://checkout.stripe.com' || url.username || url.password) {
				throw new Error(__('The online checkout link was invalid. Try again from your order.', 'rentalbench'));
			}
			window.location.assign(url.href);
		}

		async showPaymentReturn() {
			if (!this.signedIn) {
				this.showAccount();
				this.notice.textContent = __('Sign in to view your order and payment status.', 'rentalbench');
				return;
			}
			const { order: id, result } = this.paymentReturn;
			let order;
			try {
				order = await this.request('order', { id });
			} catch (error) {
				if (error.code !== 'rentalbench_sign_in_required') throw error;
				this.signedIn = false;
				this.showAccount();
				this.report(error);
				return;
			}
			this.paymentReturn = null;
			const url = new URL(window.location.href);
			url.searchParams.delete('rentalbench_order');
			url.searchParams.delete('rentalbench_payment');
			window.history.replaceState(window.history.state, '', url.href);
			this.showOrder(order);
			if (order.payment_status === 'pending') {
				if (result === 'cancelled') {
					this.notice.textContent = __('You left checkout. You can continue paying from this order.', 'rentalbench');
				} else {
					this.notice.textContent = __('Waiting for payment confirmation…', 'rentalbench');
					this.checkPayment(id, 5);
				}
			}
		}

		checkPayment(id, attempts) {
			window.setTimeout(async () => {
				if (this.orderId !== id || this.busy) return;
				try {
					const order = await this.request('order', { id });
					if (this.orderId !== id || this.busy) return;
					if (order.payment_status !== 'pending') {
						this.showOrder(order, false);
						this.notice.textContent = paymentStatuses[order.payment_status] || '';
						return;
					}
					if (attempts > 1) {
						this.checkPayment(id, attempts - 1);
						return;
					}
				} catch (error) {
					if (this.orderId !== id) return;
					this.report(error);
					return;
				}
				this.notice.textContent = __('Payment is still pending. You can check the order again from Your orders.', 'rentalbench');
			}, 2000);
		}

		async showOrders() {
			const orders = await this.request('orders');
			const entries = orders.map((order) => element('li', {},
				this.button(this.orderLabel(order), async () => this.showOrder(await this.request('order', { id: order.id }))),
				element('p', {}, statuses[order.display_status] || statuses[order.status] || ''),
			));
			const content = entries.length ? element('ul', { class: 'rb-orders' }, ...entries) :
				element('p', {}, __('You have no storefront orders yet.', 'rentalbench'));
			this.show('orders', __('Your orders', 'rentalbench'), content);
		}

		orderLabel(order) {
			const timezone = order.location.time_zone_identifier || order.location.time_zone;
			return [order.location.name, orderDate(order.starts_at, timezone)].filter(Boolean).join(' · ');
		}

		showOrder(order, focus = true) {
			this.orderId = order.id;
			const currency = order.location.currency;
			const items = order.items.map((item) => element('li', {},
				[item.quantity, item.product_name, item.variant_label].filter(Boolean).join(' ')));
			const content = element('div', {},
				element('p', {}, this.orderLabel(order)),
				element('p', {}, statuses[order.display_status] || statuses[order.status] || ''),
				element('ul', {}, ...items),
				element('dl', { class: 'rb-totals' },
					element('dt', {}, __('Order charges', 'rentalbench')), element('dd', {}, amount(order.charge_total, currency)),
					element('dt', {}, __('Deposit', 'rentalbench')), element('dd', {}, amount(order.deposit_total, currency)),
				),
			);
			const paymentStatus = paymentStatuses[order.payment_status];
			if (paymentStatus) content.append(element('p', {}, element('strong', {}, paymentStatus)));
			if (order.can_resume_wordpress_payment) {
				content.append(this.button(__('Continue to payment', 'rentalbench'), async () => {
					const { payment_url: url } = await this.request('resume_payment', { id: order.id });
					this.openHostedPayment(url);
				}));
			}
			if (order.documents?.length) {
				const documents = order.documents.map((document) => {
					const row = element('li', {}, this.button(document.title, () => this.downloadDocument(order.id, document.id)));
					if (document.can_sign) {
						const signing = element('span', {});
						row.append(this.button(__('Review and sign', 'rentalbench'), async () => {
							const { url } = await this.request('signing_link', { id: order.id, document: document.id });
							const link = element('a', { href: url, target: '_blank', rel: 'noopener noreferrer' }, __('Open signing page in a new tab', 'rentalbench'));
							signing.replaceChildren(link);
							link.focus();
						}), signing);
					}
					if (document.signed) row.append(element('p', {}, __('Signed', 'rentalbench')));
					return row;
				});
				content.append(element('h3', {}, __('Rental documents', 'rentalbench')), element('ul', {}, ...documents));
			}
			this.show('order', __('Order details', 'rentalbench'), content, focus);
		}

		async downloadDocument(id, documentId) {
			const { pdf } = await this.request('document', { id, document: documentId });
			const bytes = Uint8Array.from(atob(pdf), (character) => character.charCodeAt(0));
			const url = URL.createObjectURL(new Blob([bytes], { type: 'application/pdf' }));
			const link = element('a', { href: url, download: 'rentalbench-document.pdf' });
			this.body.append(link);
			link.click();
			link.remove();
			setTimeout(() => URL.revokeObjectURL(url), 1000);
		}
	}

	const storefronts = document.querySelectorAll('.rentalbench-storefront[data-endpoint]');
	const paymentReturn = readPaymentReturn();
	const googleReturn = storefronts.length ? readGoogleReturn() : null;
	storefronts.forEach((root, index) => {
		new Storefront(root, index === 0 ? paymentReturn : null, index === 0 ? googleReturn : null).start();
	});
})();
