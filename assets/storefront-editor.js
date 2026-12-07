/* global wp */
(() => {
	'use strict';

	const { createElement: create } = wp.element;
	const { __ } = wp.i18n;

	wp.blocks.registerBlockType('rentalbench/storefront', {
		edit() {
			const blockProps = wp.blockEditor.useBlockProps();
			return create('div', blockProps,
				create(wp.components.Placeholder, {
					icon: 'store',
					label: __('RentalBench storefront', 'rentalbench'),
					instructions: __('Customers can browse and order from the storefront you connect in Settings → RentalBench.', 'rentalbench'),
				}),
			);
		},
		save() {
			return null;
		},
	});
})();
