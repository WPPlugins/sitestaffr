/**
 * Forms on a page (#466): the SiteStaffr Form block in the editor.
 * Picks a form, then shows the real form drawn by the server (the same renderer as the page).
 * No build step: plain wp.element, apiVersion 2.
 */
(function (wp, data) {
	'use strict';

	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var Placeholder = wp.components.Placeholder;
	var SelectControl = wp.components.SelectControl;
	var PanelBody = wp.components.PanelBody;
	var ExternalLink = wp.components.ExternalLink;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var ServerSideRender = wp.serverSideRender;

	var forms = (data && data.forms) || [];
	var manageUrl = (data && data.manageUrl) || '';

	function options() {
		return [{ value: '', label: __('Choose a form', 'sitestaffr') }].concat(forms);
	}

	function picker(props) {
		return el(SelectControl, {
			label: __('Form', 'sitestaffr'),
			value: props.attributes.formKey,
			options: options(),
			onChange: function (value) { props.setAttributes({ formKey: value }); },
			__nextHasNoMarginBottom: true
		});
	}

	function edit(props) {
		var blockProps = useBlockProps();
		var key = props.attributes.formKey;

		if (!key) {
			return el('div', blockProps,
				el(Placeholder, {
					icon: 'feedback',
					label: __('SiteStaffr Form', 'sitestaffr'),
					instructions: forms.length
						? __('Pick one of your Guided Forms. Answers arrive as leads, like a chat.', 'sitestaffr')
						: __('You have no forms with questions yet.', 'sitestaffr')
				},
					forms.length ? picker(props) : el(ExternalLink, { href: manageUrl }, __('Build a form', 'sitestaffr'))
				)
			);
		}

		return el('div', blockProps,
			el(InspectorControls, null,
				el(PanelBody, { title: __('Form', 'sitestaffr') },
					picker(props),
					el(ExternalLink, { href: manageUrl }, __('Edit questions and look', 'sitestaffr'))
				)
			),
			el(ServerSideRender, { block: 'sitestaffr/form', attributes: { formKey: key } })
		);
	}

	wp.blocks.registerBlockType('sitestaffr/form', {
		apiVersion: 2,
		title: __('SiteStaffr Form', 'sitestaffr'),
		description: __('One of your Guided Forms, right on the page.', 'sitestaffr'),
		category: 'widgets',
		icon: 'feedback',
		keywords: [__('form', 'sitestaffr'), __('lead', 'sitestaffr'), __('contact', 'sitestaffr')],
		supports: { html: false },
		attributes: { formKey: { type: 'string', default: '' } },
		edit: edit,
		save: function () { return null; }
	});
})(window.wp || wp, (typeof window !== 'undefined' && window.sitestaffrFormBlock) || null);
