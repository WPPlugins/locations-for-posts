/**
 * Locations for Posts: adds a "Link to term archive" setting to the core Post Terms block.
 *
 * Plain script (no build step) using WordPress globals.
 */
( function ( wp ) {
	'use strict';

	var addFilter = wp.hooks.addFilter;
	var createHigherOrderComponent = wp.compose.createHigherOrderComponent;
	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var PanelBody = wp.components.PanelBody;
	var ToggleControl = wp.components.ToggleControl;
	var __ = wp.i18n.__;

	var BLOCK_NAME = 'core/post-terms';
	var ATTRIBUTE = 'lfpIsLink';

	/**
	 * Register the attribute. Defaults to true so existing blocks keep their links;
	 * the attribute is only saved in post content when switched off.
	 */
	addFilter(
		'blocks.registerBlockType',
		'locations-for-posts/post-terms-link/attribute',
		function ( settings, name ) {
			if ( name !== BLOCK_NAME ) {
				return settings;
			}
			settings.attributes = Object.assign( {}, settings.attributes, {
				lfpIsLink: { type: 'boolean', default: true },
				lfpLinkTarget: { type: 'string', default: '_self' },
			} );
			return settings;
		}
	);

	/**
	 * Add the toggle to the block's sidebar.
	 */
	var withLinkControl = createHigherOrderComponent( function ( BlockEdit ) {
		return function ( props ) {
			if ( props.name !== BLOCK_NAME ) {
				return el( BlockEdit, props );
			}

			var isLink = props.attributes[ ATTRIBUTE ] !== false;
			var linkTarget = props.attributes.lfpLinkTarget;

			return el(
				Fragment,
				null,
				el( BlockEdit, props ),
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Links', 'locations-for-posts' ) },
						el( ToggleControl, {
							__nextHasNoMarginBottom: true,
							label: __( 'Link to term archive', 'locations-for-posts' ),
							checked: isLink,
							onChange: function ( value ) {
								var attrs = {};
								attrs[ ATTRIBUTE ] = value;
								props.setAttributes( attrs );
							},
						} ),
						// Only shown when terms are linked, as in the Post Author Name block.
						isLink &&
							el( ToggleControl, {
								__nextHasNoMarginBottom: true,
								label: __( 'Open in new tab', 'locations-for-posts' ),
								checked: linkTarget === '_blank',
								onChange: function ( value ) {
									props.setAttributes( {
										lfpLinkTarget: value ? '_blank' : '_self',
									} );
								},
							} )
					)
				)
			);
		};
	}, 'lfpWithLinkControl' );

	addFilter(
		'editor.BlockEdit',
		'locations-for-posts/post-terms-link/control',
		withLinkControl
	);

	/**
	 * Add a class in the editor so unlinked terms are previewed as plain text.
	 */
	var withUnlinkedClass = createHigherOrderComponent( function ( BlockListBlock ) {
		return function ( props ) {
			if ( props.name !== BLOCK_NAME || props.attributes[ ATTRIBUTE ] !== false ) {
				return el( BlockListBlock, props );
			}
			var className = ( props.className ? props.className + ' ' : '' ) + 'lfp-terms-unlinked';
			return el( BlockListBlock, Object.assign( {}, props, { className: className } ) );
		};
	}, 'lfpWithUnlinkedClass' );

	addFilter(
		'editor.BlockListBlock',
		'locations-for-posts/post-terms-link/class',
		withUnlinkedClass
	);
} )( window.wp );
