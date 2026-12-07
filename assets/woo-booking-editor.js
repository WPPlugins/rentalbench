/* global wp */
(() => {
	'use strict';
	const { createElement: create } = wp.element;
	const { __ } = wp.i18n;

	wp.blocks.registerBlockType('rentalbench/woo-booking', {
		edit() {
			const blockProps = wp.blockEditor.useBlockProps();
			return create('div', blockProps, create(wp.components.Placeholder, {
				icon: 'calendar-alt',
				label: __('RentalBench booking', 'rentalbench'),
				instructions: __('Place this block in the Single Product template. It appears on product pages mapped to RentalBench.', 'rentalbench'),
			}));
		},
		save() {
			return null;
		},
	});
})();
