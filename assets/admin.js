/* Remove Special Characters From Permalinks: admin screen. Everything works without this file; it patches nodes in place. */
( function () {
	'use strict';

	var app = document.getElementById( 'rsc' );
	if ( ! app || ! window.trscfpAdmin ) {
		return;
	}
	var cfg = window.trscfpAdmin;
	var lang = document.documentElement.lang || undefined;

	function num( n ) {
		return Number( n ).toLocaleString( lang );
	}

	function format( text, a, b ) {
		return String( text ).replace( '%1$s', num( a ) ).replace( '%2$s', num( b ) ).replace( '%s', num( a ) );
	}

	function plural( el, n, a, b ) {
		return format( 1 === n ? el.getAttribute( 'data-one' ) : el.getAttribute( 'data-many' ), a, b );
	}

	function post( action, data ) {
		var body = new FormData();
		body.append( 'action', action );
		body.append( 'nonce', cfg.nonce );
		Object.keys( data || {} ).forEach( function ( key ) {
			body.append( key, data[ key ] );
		} );
		return fetch( cfg.ajax, { method: 'POST', body: body, credentials: 'same-origin' } ).then( function ( res ) {
			return res.json();
		} );
	}

	function banner( box, msg ) {
		box.textContent = '';
		var div = document.createElement( 'div' );
		div.className = 'banner banner-' + ( msg.kind || 'bad' );
		var span = document.createElement( 'span' );
		span.textContent = msg.text || cfg.text.failed;
		div.appendChild( span );
		if ( msg.url && msg.label ) {
			var a = document.createElement( 'a' );
			a.className = 'btn btn-secondary btn-sm';
			a.href = msg.url;
			a.textContent = msg.label;
			div.appendChild( a );
		}
		box.appendChild( div );
		box.hidden = false;
	}

	/* Switches: On / Off label; a switch with data-href is a view filter. */
	app.addEventListener( 'change', function ( e ) {
		var input = e.target;
		if ( input.matches( '.toggle input' ) ) {
			var state = input.parentNode.querySelector( '.state' );
			if ( state ) {
				state.textContent = input.checked ? state.getAttribute( 'data-on' ) : state.getAttribute( 'data-off' );
			}
			if ( input.getAttribute( 'data-href' ) ) {
				window.location.href = input.getAttribute( 'data-href' );
			}
		}
		if ( input.matches( '.seg input' ) ) {
			input.closest( '.seg' ).querySelectorAll( 'label' ).forEach( function ( label ) {
				label.classList.toggle( 'on', label.contains( input ) );
			} );
		}
	} );

	/* Settings: say when there are unsaved changes. */
	var settings = document.getElementById( 'rsc-settings' );
	if ( settings ) {
		var saveState = document.getElementById( 'rsc-save-state' );
		var dirty = function () {
			saveState.textContent = cfg.text.unsaved;
		};
		settings.addEventListener( 'change', dirty );
		settings.addEventListener( 'input', dirty );
	}

	/* Try it: the PHP cleaner answers as you type. */
	var tryForm = app.querySelector( '[data-rsc-try]' );
	if ( tryForm ) {
		var tryInput = document.getElementById( 'rsc-try-title' );
		var trySlug = document.getElementById( 'rsc-try-slug' );
		var tryNote = document.getElementById( 'rsc-try-note' );
		var timer = null;
		var ask = function () {
			post( 'trscfp_try', { title: tryInput.value } ).then( function ( res ) {
				if ( res && res.success ) {
					trySlug.textContent = res.data.slug;
					trySlug.classList.toggle( 'is-kept', !! res.data.kept );
					tryNote.textContent = res.data.note;
				}
			} );
		};
		tryInput.addEventListener( 'input', function () {
			clearTimeout( timer );
			timer = setTimeout( ask, 250 );
		} );
		tryForm.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			var sample = e.submitter && e.submitter.getAttribute( 'data-try' );
			if ( sample ) {
				tryInput.value = sample;
			}
			ask();
		} );
	}

	/* Show more rows. */
	var more = document.getElementById( 'rsc-more' );
	if ( more ) {
		more.addEventListener( 'click', function () {
			app.querySelectorAll( '.rsc-extra' ).forEach( function ( row ) {
				row.hidden = false;
			} );
			document.getElementById( 'rsc-more-foot' ).hidden = true;
		} );
	}

	/* Fix existing links: the preview. */
	var fixForm = document.getElementById( 'rsc-fix-form' );
	if ( fixForm ) {
		var fixGo = document.getElementById( 'rsc-fix-go' );
		var aiGo = document.getElementById( 'rsc-ai-go' );
		var all = document.getElementById( 'rsc-all' );
		var rows = function () {
			return Array.prototype.slice.call( fixForm.querySelectorAll( 'tbody tr[data-key]' ) );
		};
		var picked = function ( row ) {
			var box = row.querySelector( '.rsc-pick' );
			return box && box.checked;
		};
		var aiRows = function () {
			return rows().filter( function ( row ) {
				var box = row.querySelector( '.rsc-ai' );
				return box && box.checked && picked( row );
			} );
		};
		var recount = function () {
			var fixable = rows().filter( function ( row ) {
				var slug = row.querySelector( '.rsc-slug' ).value.trim();
				return picked( row ) && '' !== slug && slug !== row.getAttribute( 'data-from' );
			} ).length;
			if ( fixGo ) {
				fixGo.textContent = plural( fixGo, fixable, fixable );
				fixGo.disabled = 0 === fixable;
			}
			if ( aiGo ) {
				var n = aiRows().length;
				var c = Math.ceil( n / cfg.batch );
				var nEl = document.getElementById( 'rsc-ai-n' );
				var cEl = document.getElementById( 'rsc-ai-c' );
				nEl.textContent = plural( nEl, n, n );
				cEl.textContent = plural( cEl, c, c );
				aiGo.disabled = 0 === n;
			}
		};
		if ( all ) {
			all.addEventListener( 'change', function () {
				rows().forEach( function ( row ) {
					row.querySelector( '.rsc-pick' ).checked = all.checked;
				} );
				recount();
			} );
		}
		fixForm.addEventListener( 'change', recount );
		fixForm.addEventListener( 'input', recount );

		/* AI writes links for the ticked rows, 25 per call. */
		if ( aiGo ) {
			var toast = document.getElementById( 'rsc-ai-toast' );
			var msgBox = document.getElementById( 'rsc-ai-msg' );
			var credits = document.getElementById( 'rsc-credits' );
			aiGo.addEventListener( 'click', function () {
				var queue = aiRows();
				var written = 0;
				var used = 0;
				msgBox.hidden = true;
				toast.hidden = true;
				aiGo.disabled = true;
				var next = function () {
					var batch = queue.splice( 0, cfg.batch );
					if ( ! batch.length ) {
						toast.textContent = cfg.text.aiDone;
						toast.hidden = false;
						credits.value = String( Number( credits.value ) + used );
						recount();
						return;
					}
					batch.forEach( function ( row ) {
						row.classList.add( 'is-busy' );
					} );
					post( 'trscfp_ai_links', {
						items: JSON.stringify( batch.map( function ( row ) {
							return { key: row.getAttribute( 'data-key' ), title: row.getAttribute( 'data-title' ), type: row.getAttribute( 'data-type' ) };
						} ) )
					} ).then( function ( res ) {
						batch.forEach( function ( row ) {
							row.classList.remove( 'is-busy' );
						} );
						if ( ! res || ! res.success ) {
							banner( msgBox, ( res && res.data ) || {} );
							recount();
							return;
						}
						used += res.data.credits || 0;
						batch.forEach( function ( row ) {
							var key = row.getAttribute( 'data-key' );
							var link = res.data.links && res.data.links[ key ];
							var box = row.querySelector( '.rsc-ai' );
							if ( link ) {
								row.querySelector( '.rsc-slug' ).value = link;
								row.querySelector( '.ai-tag' ).hidden = false;
								row.setAttribute( 'data-ai', '1' );
								written++;
							} else {
								var note = row.querySelector( '.rsc-ai-note' );
								note.textContent = cfg.text.aiNone;
								note.hidden = false;
								if ( '' === row.querySelector( '.rsc-slug' ).value.trim() ) {
									row.querySelector( '.rsc-pick' ).checked = false;
									row.classList.add( 'is-skip' );
								}
							}
							if ( box ) {
								box.checked = false;
							}
						} );
						next();
					} ).catch( function () {
						banner( msgBox, {} );
						recount();
					} );
				};
				next();
			} );
		}

		/* One field for every row, so large previews stay under the server's field limit. */
		fixForm.addEventListener( 'submit', function () {
			var items = rows().filter( picked ).map( function ( row ) {
				var key = row.getAttribute( 'data-key' ).split( ':' );
				return {
					kind: key[ 0 ],
					id: Number( key[ 1 ] ),
					sub: row.getAttribute( 'data-type' ),
					slug: row.querySelector( '.rsc-slug' ).value.trim(),
					ai: row.getAttribute( 'data-ai' ) ? 1 : 0
				};
			} );
			document.getElementById( 'rsc-payload' ).value = JSON.stringify( items );
			fixForm.querySelectorAll( 'tbody input' ).forEach( function ( input ) {
				input.disabled = true;
			} );
			if ( fixGo ) {
				fixGo.disabled = true;
			}
		} );
		recount();
	}

	/* Fix existing links: a run in progress. This page does the batches while it is open. */
	var run = document.getElementById( 'rsc-run' );
	if ( run ) {
		var title = document.getElementById( 'rsc-run-h' );
		var bar = run.querySelector( '.progress' );
		var just = document.getElementById( 'rsc-just' );
		var stopForm = document.getElementById( 'rsc-stop-form' );
		var stopBtn = document.getElementById( 'rsc-stop' );
		var tick = function () {
			post( 'trscfp_fix_step', {} ).then( function ( res ) {
				if ( ! res || ! res.success ) {
					setTimeout( tick, 3000 );
					return;
				}
				var s = res.data;
				if ( 'running' !== s.status && 'undoing' !== s.status ) {
					window.location.reload();
					return;
				}
				title.textContent = plural( run, s.total, s.done, s.total );
				bar.setAttribute( 'aria-valuenow', s.done );
				bar.querySelector( 'i' ).style.width = ( s.total ? Math.floor( s.done * 100 / s.total ) : 0 ) + '%';
				if ( just && s.rows ) {
					just.innerHTML = s.rows;
				}
				setTimeout( tick, 600 );
			} ).catch( function () {
				setTimeout( tick, 3000 );
			} );
		};
		stopForm.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			stopBtn.disabled = true;
			stopBtn.textContent = cfg.text.stop;
			post( 'trscfp_fix_stop', {} );
		} );
		tick();
	}

	/* Undo this run: asks once on the page, no dialog. */
	var undoRun = document.getElementById( 'rsc-undo-run' );
	if ( undoRun ) {
		undoRun.addEventListener( 'submit', function ( e ) {
			if ( undoRun.getAttribute( 'data-ok' ) ) {
				return;
			}
			e.preventDefault();
			undoRun.setAttribute( 'data-ok', '1' );
			undoRun.querySelector( '.row-meta' ).textContent = cfg.text.confirm;
			undoRun.querySelector( 'button' ).className = 'btn btn-primary btn-sm';
		} );
	}

	/* Recent changes: undo one change in place. */
	app.querySelectorAll( 'form.rsc-undo' ).forEach( function ( form ) {
		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			var btn = form.querySelector( 'button' );
			btn.disabled = true;
			post( 'trscfp_undo_link', { link: form.querySelector( '[name="link"]' ).value } ).then( function ( res ) {
				var cell = form.closest( 'tr' ).querySelector( '.rsc-status' );
				if ( res && res.success ) {
					cell.innerHTML = res.data.chip;
					form.remove();
				} else {
					var hint = document.createElement( 'div' );
					hint.className = 'note-bad';
					hint.textContent = ( res && res.data && res.data.text ) || cfg.text.failed;
					cell.appendChild( hint );
					btn.disabled = false;
				}
			} );
		} );
	} );

	/* Narrow screens: each cell gets its column name, so a row can stack as label and value. Without this file the
	   tables keep their sideways scroll. */
	function stackTables() {
		app.querySelectorAll( '.table-wrap > .table' ).forEach( function ( table ) {
			var names = [];
			table.querySelectorAll( 'thead th' ).forEach( function ( th ) {
				var span = parseInt( th.getAttribute( 'colspan' ), 10 ) || 1;
				for ( var i = 0; i < span; i++ ) {
					names.push( th.textContent.trim() );
				}
			} );
			table.querySelectorAll( 'tbody tr' ).forEach( function ( tr ) {
				var col = 0;
				Array.prototype.forEach.call( tr.children, function ( td ) {
					var span = parseInt( td.getAttribute( 'colspan' ), 10 ) || 1;
					if ( ! td.hasAttribute( 'data-label' ) ) {
						td.setAttribute( 'data-label', 1 === span && names[ col ] ? names[ col ] : '' );
					}
					col += span;
				} );
			} );
			table.querySelectorAll( 'thead th.c-check' ).forEach( function ( th ) {
				var box = th.querySelector( 'input' );
				th.setAttribute( 'data-label', box ? box.getAttribute( 'aria-label' ) || '' : '' );
			} );
			table.classList.add( 'is-stack' );
		} );
	}
	stackTables();

	/* Phones: the tabs row scrolls sideways; bring the open tab into view. */
	var tabs = app.querySelector( '.rsc-header__tabs' );
	var open = tabs && tabs.querySelector( '[aria-current="page"]' );
	if ( open && tabs.scrollWidth > tabs.clientWidth ) {
		tabs.scrollLeft = open.offsetLeft - ( tabs.clientWidth - open.offsetWidth ) / 2;
	}

	if ( window.MutationObserver ) {
		new MutationObserver( function ( list ) {
			for ( var i = 0; i < list.length; i++ ) {
				if ( list[ i ].addedNodes.length ) {
					stackTables();
					return;
				}
			}
		} ).observe( app, { childList: true, subtree: true } );
	}
}() );
