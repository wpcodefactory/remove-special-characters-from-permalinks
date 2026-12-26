/* Remove Special Characters From Permalinks: the Link panel in the block editor, with "Write with AI".
   A suggestion only fills the link; nothing is saved until the owner saves the post. */
( function ( wp, cfg ) {
	'use strict';

	if ( ! wp || ! cfg || ! wp.plugins || ! wp.element || ! wp.data ) {
		return;
	}
	var Panel = ( wp.editor && wp.editor.PluginDocumentSettingPanel ) || ( wp.editPost && wp.editPost.PluginDocumentSettingPanel );
	if ( ! Panel ) {
		return;
	}
	var el = wp.element.createElement;
	var useState = wp.element.useState;
	var useSelect = wp.data.useSelect;
	var useDispatch = wp.data.useDispatch;
	var w = cfg.words;

	function decode( value ) {
		try {
			return decodeURIComponent( value || '' );
		} catch ( e ) {
			return value || '';
		}
	}

	/* What the hint says: "nonlatin" when the title has no Latin letters and its link shows it, "special" when only the
	   link has other letters or symbols (an old link with emoji), "long" over 60 characters, else "". */
	function need( slug, title ) {
		var shown = decode( slug );
		var latin = /[a-z\u00c0-\u024f]/i.test( title || '' );
		if ( '' === shown ) {
			return ! latin && /[^\x00-\x7f]/.test( title || '' ) ? 'nonlatin' : '';
		}
		if ( /[^\x00-\x7f]/.test( shown ) ) {
			return latin || ! title ? 'special' : 'nonlatin';
		}
		return shown.length > 60 ? 'long' : '';
	}

	function hintFor( needs ) {
		return { nonlatin: w.hint, special: w.hintLink, long: w.hintLong }[ needs ] || '';
	}

	function ask( fields ) {
		var body = new FormData();
		body.append( 'action', 'trscfp_ai_slug' );
		body.append( 'nonce', cfg.nonce );
		Object.keys( fields ).forEach( function ( key ) {
			body.append( key, fields[ key ] );
		} );
		return fetch( cfg.ajax, { method: 'POST', body: body, credentials: 'same-origin' } ).then( function ( res ) {
			return res.json();
		} );
	}

	function Pill( props ) {
		var pill = props.pill;
		if ( ! pill || 'none' === pill.kind ) {
			return null;
		}
		if ( 'buy' === pill.kind ) {
			return el( 'a', { className: 'btn btn-secondary btn-xs', href: pill.url }, pill.label );
		}
		if ( pill.url ) {
			return el( 'a', { className: 'pill pill-sm' + ( 'off' === pill.kind ? ' is-off' : '' ), href: pill.url }, pill.label );
		}
		return el( 'span', { className: 'pill pill-sm' + ( 'off' === pill.kind ? ' is-off' : '' ) }, pill.label );
	}

	function LinkPanel() {
		var post = useSelect( function ( select ) {
			var editor = select( 'core/editor' );
			var current = editor.getCurrentPost() || {};
			return {
				parts: editor.getPermalinkParts ? editor.getPermalinkParts() : null,
				title: editor.getEditedPostAttribute( 'title' ) || '',
				id: editor.getCurrentPostId(),
				published: 'publish' === current.status
			};
		}, [] );
		var editPost = useDispatch( 'core/editor' ).editPost;
		var state = useState( { busy: false, options: null, message: null, picked: '' } );
		var view = state[ 0 ];
		var setView = state[ 1 ];
		var pillState = useState( cfg.pill );
		var pill = pillState[ 0 ];

		var slug = post.parts ? post.parts.postName || '' : '';
		var needs = post.parts ? need( slug, post.title ) : '';

		/* Open the panel once on this browser the first time a link needs AI; after that the owner's choice stays. */
		wp.element.useEffect( function () {
			var store = wp.data.select( 'core/editor' ).isEditorPanelOpened ? 'core/editor' : 'core/edit-post';
			var name = 'trscfp-link/trscfp-link';
			try {
				if ( needs && ! window.localStorage.getItem( 'trscfpLinkOpened' ) ) {
					window.localStorage.setItem( 'trscfpLinkOpened', '1' );
					if ( ! wp.data.select( store ).isEditorPanelOpened( name ) ) {
						wp.data.dispatch( store ).toggleEditorPanelOpened( name );
					}
				}
			} catch ( e ) {}
		}, [ needs ] );

		if ( ! post.parts ) {
			return null;
		}
		var prefix = String( post.parts.prefix || '' ).replace( /^https?:\/\//, '' );

		function write() {
			setView( { busy: true, options: null, message: null, picked: '' } );
			ask( { kind: 'post', id: post.id, title: post.title } ).then( function ( res ) {
				if ( res && res.success ) {
					pillState[ 1 ]( res.data.pill );
					setView( { busy: false, options: res.data.options, message: null, picked: '' } );
				} else {
					setView( { busy: false, options: null, message: res && res.data ? res.data : { text: w.failed, kind: 'bad' }, picked: '' } );
				}
			} ).catch( function () {
				setView( { busy: false, options: null, message: { text: w.failed, kind: 'bad' }, picked: '' } );
			} );
		}

		function pick( option ) {
			editPost( { slug: option.slug } );
			setView( { busy: false, options: view.options, message: null, picked: option.slug } );
		}

		var kids = [
			el( 'div', { className: 'lp-row', key: 'row' }, el( 'span', { className: 'lp-label' }, w.willBe ), el( Pill, { pill: pill } ) ),
			el( 'div', { className: 'lp-link', key: 'link' }, prefix, el( 'b', null, decode( slug ) ), post.parts.suffix || '' )
		];
		if ( needs && ! view.options ) {
			kids.push( el( 'div', { className: 'ai-hint', key: 'hint' }, hintFor( needs ) ) );
		}
		kids.push( el( 'div', { key: 'btn' }, el( 'button', {
			type: 'button',
			className: 'btn btn-sm ' + ( needs ? 'btn-primary' : 'btn-secondary' ),
			disabled: view.busy,
			onClick: write
		}, view.busy ? w.writing : w.writeCost ) ) );
		if ( view.message ) {
			kids.push( el( 'div', { className: 'banner banner-' + ( view.message.kind || 'neutral' ), key: 'msg', role: 'status' },
				el( 'span', null, view.message.text ),
				view.message.url ? el( 'a', { className: 'btn btn-secondary btn-xs', href: view.message.url }, view.message.label ) : null
			) );
		}
		if ( view.options ) {
			kids.push( el( 'div', { className: 'sugs', role: 'group', 'aria-label': w.pick, key: 'sugs' },
				el( 'span', { className: 'lp-label' }, w.pick ),
				view.options.map( function ( option ) {
					return el( 'button', {
						type: 'button',
						key: option.slug,
						className: 'sug' + ( view.picked === option.slug ? ' on' : '' ),
						'aria-pressed': view.picked === option.slug,
						onClick: function () {
							pick( option );
						}
					}, '/' + option.slug + '/', option.why ? el( 'span', { className: 'why' }, option.why ) : null );
				} )
			) );
			if ( view.picked ) {
				kids.push( el( 'p', { className: 'small muted', key: 'filled', role: 'status' }, w.filled ) );
			}
		}
		if ( post.published && cfg.keepOld && ( view.options || needs ) ) {
			kids.push( el( 'p', { className: 'small muted', key: 'old' }, w.oldLink ) );
		}
		return el( Panel, { name: 'trscfp-link', title: w.panel, className: 'trscfp-link-panel' },
			el( 'div', { className: 'rsc-app rsc-embed link-panel', 'aria-live': 'polite' }, kids )
		);
	}

	wp.plugins.registerPlugin( 'trscfp-link', { render: LinkPanel, icon: null } );
}( window.wp, window.trscfpSlug ) );
