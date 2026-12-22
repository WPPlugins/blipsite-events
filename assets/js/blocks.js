/* global wp, blipevBlocks */
( function ( blocks, element, components, blockEditor, ServerSideRender, i18n ) {
	'use strict';

	var el = element.createElement;
	var __ = i18n.__;
	var data = window.blipevBlocks || { tags: [], layouts: [], connected: false, settingsUrl: '' };
	var InspectorControls = blockEditor.InspectorControls;
	var useBlockProps = blockEditor.useBlockProps;
	var PanelBody = components.PanelBody;
	var TextControl = components.TextControl;
	var SelectControl = components.SelectControl;
	var ToggleControl = components.ToggleControl;
	var RangeControl = components.RangeControl;
	var FormTokenField = components.FormTokenField;
	var Notice = components.Notice;

	function label( t ) {
		return t.name + ( t.group ? ' (' + t.group + ')' : '' );
	}

	// Same parsing as the server: ids, comma lists, Church Center links or embed code.
	function parseIds( value ) {
		value = String( value || '' );
		var ids = [];
		var re = /(?:category|categories|tag|tags|tag_ids(?:%5B%5D|\[\])?)=([0-9,%2C]+)/gi;
		var m;
		var found = false;
		while ( ( m = re.exec( value ) ) ) {
			found = true;
			ids = ids.concat( m[ 1 ].split( /,|%2C/i ) );
		}
		if ( ! found ) {
			if ( /https?:\/\//i.test( value ) ) {
				var mm = value.match( /\/(\d+)(?:[\/?#"']|$)/ );
				if ( mm ) {
					ids.push( mm[ 1 ] );
				}
			} else {
				ids = value.split( /[\s,]+/ );
			}
		}
		return ids.filter( function ( id ) {
			return /^\d+$/.test( id );
		} );
	}

	function namesFor( ids ) {
		return ids.map( function ( id ) {
			var t = data.tags.find( function ( x ) {
				return x.id === id;
			} );
			return t ? t.name : id + ' (' + __( 'not found yet, run a sync', 'blipsite-events' ) + ')';
		} );
	}

	function tagTokenField( props, attr, title, help ) {
		var ids = parseIds( props.attributes[ attr ] );
		return el( 'div', { style: { marginBottom: '16px' } },
			el( FormTokenField, {
				label: title,
				value: ids.map( function ( id ) {
					var t = data.tags.find( function ( x ) {
						return x.id === id;
					} );
					return t ? label( t ) : id;
				} ),
				suggestions: data.tags.map( label ),
				__experimentalExpandOnFocus: true,
				onChange: function ( tokens ) {
					var out = tokens.map( function ( tok ) {
						var t = data.tags.find( function ( x ) {
							return label( x ) === tok || x.name === tok || x.id === tok;
						} );
						return t ? t.id : ( /^\d+$/.test( tok ) ? tok : null );
					} ).filter( Boolean );
					var next = {};
					next[ attr ] = out.join( ',' );
					props.setAttributes( next );
				},
			} ),
			help ? el( 'p', { className: 'components-base-control__help' }, help ) : null
		);
	}

	function connectNotice() {
		if ( data.connected ) {
			return null;
		}
		return el( Notice, { status: 'warning', isDismissible: false },
			__( 'Connect Planning Center in the plugin settings to see events.', 'blipsite-events' ), ' ',
			el( 'a', { href: data.settingsUrl }, __( 'Open settings', 'blipsite-events' ) )
		);
	}

	blocks.registerBlockType( 'blipev/events', {
		edit: function ( props ) {
			var a = props.attributes;
			var categories = data.tags.filter( function ( t ) {
				return t.category;
			} );
			var catIds = parseIds( a.category );
			var layoutOptions = [ { value: '', label: __( 'Site default', 'blipsite-events' ) } ].concat( data.layouts );

			return el( 'div', useBlockProps(),
				el( InspectorControls, null,
					el( PanelBody, { title: __( 'Which events', 'blipsite-events' ), initialOpen: true },
						el( TextControl, {
							label: __( 'Church Center category id', 'blipsite-events' ),
							value: a.category,
							help: catIds.length ?
								__( 'Found:', 'blipsite-events' ) + ' ' + namesFor( catIds ).join( ', ' ) :
								__( 'Paste an id, a Church Center calendar link or the old embed code. Leave empty for all events.', 'blipsite-events' ),
							onChange: function ( v ) {
								var ids = parseIds( v );
								props.setAttributes( { category: ids.length && v.length > 40 ? ids.join( ',' ) : v } );
							},
						} ),
						categories.length ? el( SelectControl, {
							label: __( 'Or pick a category', 'blipsite-events' ),
							value: catIds.length === 1 ? catIds[ 0 ] : '',
							options: [ { value: '', label: __( 'All events', 'blipsite-events' ) } ].concat( categories.map( function ( t ) {
								return { value: t.id, label: t.name + ' (' + t.id + ')' };
							} ) ),
							onChange: function ( v ) {
								props.setAttributes( { category: v } );
							},
						} ) : null,
						tagTokenField( props, 'tags', __( 'Also include tags', 'blipsite-events' ), __( 'Events with any of these tags are added.', 'blipsite-events' ) ),
						tagTokenField( props, 'hideTags', __( 'Hide events tagged', 'blipsite-events' ), __( 'For example volunteer shifts.', 'blipsite-events' ) ),
						el( ToggleControl, {
							label: __( 'Featured events only', 'blipsite-events' ),
							checked: a.featuredOnly,
							onChange: function ( v ) {
								props.setAttributes( { featuredOnly: v } );
							},
						} )
					),
					el( PanelBody, { title: __( 'Display', 'blipsite-events' ), initialOpen: true },
						el( SelectControl, {
							label: __( 'Layout', 'blipsite-events' ),
							value: a.layout,
							options: layoutOptions,
							onChange: function ( v ) {
								props.setAttributes( { layout: v } );
							},
						} ),
						el( RangeControl, {
							label: __( 'How many', 'blipsite-events' ),
							value: a.count,
							min: 1,
							max: 50,
							onChange: function ( v ) {
								props.setAttributes( { count: v } );
							},
						} ),
						el( TextControl, {
							label: __( 'Heading', 'blipsite-events' ),
							value: a.heading,
							help: __( 'Type "auto" to use the category name.', 'blipsite-events' ),
							onChange: function ( v ) {
								props.setAttributes( { heading: v } );
							},
						} ),
						el( ToggleControl, {
							label: __( 'Show each repeating event once', 'blipsite-events' ),
							checked: a.groupRecurring,
							onChange: function ( v ) {
								props.setAttributes( { groupRecurring: v } );
							},
						} ),
						el( ToggleControl, {
							label: __( 'Show images (cards)', 'blipsite-events' ),
							checked: a.showImages,
							onChange: function ( v ) {
								props.setAttributes( { showImages: v } );
							},
						} ),
						el( ToggleControl, {
							label: __( 'Show filter buttons', 'blipsite-events' ),
							checked: a.showFilters,
							onChange: function ( v ) {
								props.setAttributes( { showFilters: v } );
							},
						} ),
						el( ToggleControl, {
							label: __( 'Link to the events page', 'blipsite-events' ),
							checked: a.showMoreLink,
							onChange: function ( v ) {
								props.setAttributes( { showMoreLink: v } );
							},
						} ),
						el( ToggleControl, {
							label: __( 'Show calendar subscribe link', 'blipsite-events' ),
							checked: a.showIcal,
							onChange: function ( v ) {
								props.setAttributes( { showIcal: v } );
							},
						} )
					)
				),
				connectNotice(),
				el( ServerSideRender, { block: 'blipev/events', attributes: a } )
			);
		},
		save: function () {
			return null;
		},
	} );

	blocks.registerBlockType( 'blipev/next-service', {
		edit: function ( props ) {
			return el( 'div', useBlockProps(),
				el( InspectorControls, null,
					el( PanelBody, { title: __( 'Next service', 'blipsite-events' ) },
						el( TextControl, {
							label: __( 'Label', 'blipsite-events' ),
							value: props.attributes.heading,
							onChange: function ( v ) {
								props.setAttributes( { heading: v } );
							},
						} ),
						el( SelectControl, {
							label: __( 'Look', 'blipsite-events' ),
							value: props.attributes.style,
							options: [
								{ value: 'card', label: __( 'Card', 'blipsite-events' ) },
								{ value: 'banner', label: __( 'Banner in your main color', 'blipsite-events' ) },
								{ value: 'plain', label: __( 'Plain, no box', 'blipsite-events' ) },
							],
							onChange: function ( v ) {
								props.setAttributes( { style: v } );
							},
						} ),
						el( ToggleControl, {
							label: __( 'Show "Starts in..."', 'blipsite-events' ),
							checked: props.attributes.showCountdown,
							onChange: function ( v ) {
								props.setAttributes( { showCountdown: v } );
							},
						} ),
						el( ToggleControl, {
							label: __( 'Show the address', 'blipsite-events' ),
							checked: props.attributes.showAddress,
							onChange: function ( v ) {
								props.setAttributes( { showAddress: v } );
							},
						} ),
						el( 'p', null,
							__( 'Service times, address and watch link are set in the plugin settings.', 'blipsite-events' ), ' ',
							el( 'a', { href: data.settingsUrl + '&tab=display' }, __( 'Open settings', 'blipsite-events' ) )
						)
					)
				),
				el( ServerSideRender, { block: 'blipev/next-service', attributes: props.attributes } )
			);
		},
		save: function () {
			return null;
		},
	} );
}( wp.blocks, wp.element, wp.components, wp.blockEditor, wp.serverSideRender, wp.i18n ) );
