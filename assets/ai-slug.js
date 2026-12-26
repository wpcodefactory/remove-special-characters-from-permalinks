/* Remove Special Characters From Permalinks: "Write with AI" next to the link field on the classic editor, Quick Edit
   and the category and tag screens. A suggestion only fills the field; the owner saves as usual. */
( function () {
	'use strict';

	var cfg = window.trscfpSlug;
	if ( ! cfg ) {
		return;
	}
	var w = cfg.words;
	var screen = cfg.screen || {};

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

	function make( tag, className, text ) {
		var node = document.createElement( tag );
		if ( className ) {
			node.className = className;
		}
		if ( text ) {
			node.textContent = text;
		}
		return node;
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

	/**
	 * Fills a box with the button, the hint and, after a click, the suggestions.
	 *
	 * @param {Element} box  Where it goes (carries .rsc-app.rsc-embed).
	 * @param {Object}  ctx  current(), title(), fields(), fill(slug), published.
	 */
	function build( box, ctx ) {
		box.classList.add( 'qe-sugs' );
		box.innerHTML = '';
		var top = make( 'div', 'sug-row' );
		var btn = make( 'button', 'btn btn-xs', w.write );
		btn.type = 'button';
		btn.title = w.cost;
		top.appendChild( btn );
		box.appendChild( top );
		var hint = make( 'span', 'hint' );
		var list = make( 'div', 'sug-row' );
		list.setAttribute( 'role', 'group' );
		list.setAttribute( 'aria-label', w.pick );
		var note = make( 'span', 'hint', '' );
		var msg = make( 'div', '' );
		msg.setAttribute( 'role', 'status' );
		box.appendChild( hint );
		box.appendChild( msg );
		box.appendChild( list );
		box.appendChild( note );
		box.setAttribute( 'aria-live', 'polite' );

		function refresh() {
			var needs = need( ctx.current(), ctx.title() );
			btn.className = 'btn btn-xs ' + ( needs ? 'btn-primary' : 'btn-secondary' );
			hint.textContent = hintFor( needs );
			hint.hidden = ! needs || list.childNodes.length > 0;
		}
		refresh();
		box.refresh = refresh;

		btn.addEventListener( 'click', function () {
			btn.disabled = true;
			btn.textContent = w.writing;
			msg.innerHTML = '';
			list.innerHTML = '';
			note.textContent = '';
			ask( Object.assign( { title: ctx.title() }, ctx.fields() ) ).then( function ( res ) {
				if ( res && res.success ) {
					res.data.options.forEach( function ( option ) {
						var sug = make( 'button', 'sug', option.slug );
						sug.type = 'button';
						sug.setAttribute( 'aria-pressed', 'false' );
						if ( option.why ) {
							sug.title = option.why;
							sug.setAttribute( 'aria-label', option.slug + ', ' + option.why );
						}
						sug.addEventListener( 'click', function () {
							ctx.fill( option.slug );
							list.querySelectorAll( '.sug' ).forEach( function ( other ) {
								other.classList.remove( 'on' );
								other.setAttribute( 'aria-pressed', 'false' );
							} );
							sug.classList.add( 'on' );
							sug.setAttribute( 'aria-pressed', 'true' );
							note.textContent = w.filled + ( ctx.published && cfg.keepOld ? ' ' + w.oldLink : '' );
						} );
						list.appendChild( sug );
					} );
				} else {
					var data = res && res.data ? res.data : { text: w.failed, kind: 'bad' };
					var banner = make( 'div', 'banner banner-' + ( data.kind || 'neutral' ) );
					banner.appendChild( make( 'span', '', data.text ) );
					if ( data.url ) {
						var link = make( 'a', 'btn btn-secondary btn-xs', data.label );
						link.href = data.url;
						banner.appendChild( link );
					}
					msg.appendChild( banner );
				}
			} ).catch( function () {
				var banner = make( 'div', 'banner banner-bad' );
				banner.appendChild( make( 'span', '', w.failed ) );
				msg.appendChild( banner );
			} ).then( function () {
				btn.disabled = false;
				btn.textContent = w.write;
				refresh();
			} );
		} );
	}

	function value( selector, root ) {
		var field = ( root || document ).querySelector( selector );
		return field ? field.value : '';
	}

	/* Classic editor: the box comes with the permalink HTML, which WordPress replaces when the title changes. */
	function classic() {
		var box = document.querySelector( '[data-rsc-classic]:not([data-rsc-ready])' );
		if ( ! box ) {
			return;
		}
		box.setAttribute( 'data-rsc-ready', '1' );
		build( box, {
			published: '1' === box.getAttribute( 'data-rsc-classic' ),
			current: function () {
				var shown = document.getElementById( 'editable-post-name-full' );
				return shown ? shown.textContent : value( '#post_name' );
			},
			title: function () {
				return value( '#title' );
			},
			fields: function () {
				return { kind: 'post', id: value( '#post_ID' ) };
			},
			fill: function ( slug ) {
				var field = document.getElementById( 'post_name' );
				var full = document.getElementById( 'editable-post-name-full' );
				var part = document.getElementById( 'editable-post-name' );
				if ( field ) {
					field.value = slug;
				}
				if ( full ) {
					full.textContent = slug;
				}
				if ( part ) {
					part.textContent = slug.length > 34 ? slug.slice( 0, 14 ) + '…' + slug.slice( -14 ) : slug;
				}
			}
		} );
	}

	/* A box under a link field: Quick Edit rows and the category and tag forms. */
	function under( input, ctx ) {
		if ( ! input || input.getAttribute( 'data-rsc-ready' ) ) {
			return;
		}
		input.setAttribute( 'data-rsc-ready', '1' );
		var box = make( 'div', 'rsc-app rsc-embed rsc-under' + ( input.closest( '.inline-edit-row' ) ? ' rsc-qe' : '' ) );
		var anchor = input.closest( 'label' ) || input;
		anchor.parentNode.insertBefore( box, anchor.nextSibling );
		ctx.current = function () {
			return input.value;
		};
		ctx.fill = function ( slug ) {
			input.value = slug;
			input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		};
		build( box, ctx );
		[ input, ctx.titleField ].forEach( function ( field ) {
			if ( field ) {
				field.addEventListener( 'input', function () {
					box.refresh();
				} );
			}
		} );
	}

	function quickEditPosts( id ) {
		var row = document.getElementById( 'edit-' + id );
		if ( ! row ) {
			return;
		}
		var status = value( 'select[name="_status"]', row );
		under( row.querySelector( 'input[name="post_name"]' ), {
			published: 'publish' === status,
			titleField: row.querySelector( 'input[name="post_title"]' ),
			title: function () {
				return value( 'input[name="post_title"]', row );
			},
			fields: function () {
				return { kind: 'post', id: id };
			}
		} );
	}

	function quickEditTerms( id ) {
		var row = document.getElementById( 'edit-' + id );
		if ( ! row ) {
			return;
		}
		under( row.querySelector( 'input[name="slug"]' ), {
			published: true,
			titleField: row.querySelector( 'input[name="name"]' ),
			title: function () {
				return value( 'input[name="name"]', row );
			},
			fields: function () {
				return { kind: 'term', id: id, taxonomy: screen.taxonomy };
			}
		} );
	}

	function termForms() {
		var add = document.getElementById( 'tag-slug' );
		if ( add ) {
			under( add, {
				published: false,
				titleField: document.getElementById( 'tag-name' ),
				title: function () {
					return value( '#tag-name' );
				},
				fields: function () {
					return { kind: 'term', id: 0, taxonomy: screen.taxonomy, parent: value( '#parent' ) || 0 };
				}
			} );
		}
		var edit = document.querySelector( '#edittag input#slug' );
		if ( edit ) {
			under( edit, {
				published: true,
				titleField: document.getElementById( 'name' ),
				title: function () {
					return value( '#name' );
				},
				fields: function () {
					return { kind: 'term', id: value( 'input[name="tag_ID"]' ), taxonomy: screen.taxonomy, parent: value( '#parent' ) || 0 };
				}
			} );
		}
	}

	/* Quick Edit builds its row when the link is clicked; wrap WordPress's own functions. */
	function wrapQuickEdit( name, each ) {
		var obj = window[ name ];
		if ( ! obj || ! obj.edit || obj.trscfpWrapped ) {
			return;
		}
		var original = obj.edit;
		obj.edit = function ( id ) {
			var result = original.apply( this, arguments );
			var num = 'object' === typeof id ? this.getId( id ) : id;
			each( num );
			return result;
		};
		obj.trscfpWrapped = true;
	}

	function start() {
		classic();
		termForms();
		wrapQuickEdit( 'inlineEditPost', quickEditPosts );
		wrapQuickEdit( 'inlineEditTax', quickEditTerms );
		var slugBox = document.getElementById( 'edit-slug-box' );
		if ( slugBox && window.MutationObserver ) {
			new MutationObserver( classic ).observe( slugBox, { childList: true } );
		}
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
