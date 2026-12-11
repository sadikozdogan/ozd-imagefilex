/**
 * Sequential library jobs with paged previews and per-image error reporting.
 *
 */
( function() {
	'use strict';
	const jobs = new WeakMap();
	const strings = function() {
		return window.ozdemagImageFileX.library;
	};
	const node = function( tag, text ) {
		const element = document.createElement( tag );
		if ( text !== undefined ) {
			element.textContent = text;
		}
		return element;
	};
	const button = function( text, handler ) {
		const element = node( 'button', text );
		element.type = 'button';
		element.className = 'button';
		element.addEventListener( 'click', handler );
		return element;
	};
	async function request( data ) {
		const config = window.ozdemagImageFileX;
		data.set( 'nonce', config.nonce );
		const controller = new AbortController();
		// eslint-disable-next-line @wordpress/no-unused-vars-before-return -- finally always clears this timer, including returns and exceptions.
		const timer = setTimeout( controller.abort.bind( controller ), 90000 );
		try {
			let response;
			try {
				response = await fetch( config.ajaxUrl, {
					method: 'POST',
					body: data,
					credentials: 'same-origin',
					signal: controller.signal,
				} );
			} catch {
				const error = new Error( strings().unconfirmed );
				error.pause = true;
				throw error;
			}
			let result;
			try {
				result = await response.json();
			} catch {
				const error = new Error( strings().unconfirmed );
				error.fatal = response.status === 401 || response.status === 403;
				error.pause = true;
				throw error;
			}
			if ( ! response.ok || ! result || ! result.success ) {
				const error = new Error(
					result && result.data && result.data.message
						? result.data.message
						: strings().unconfirmed,
				);
				error.fatal = response.status === 401 || response.status === 403;
				throw error;
			}
			return result.data;
		} finally {
			clearTimeout( timer );
		}
	}

	async function list( after, upper ) {
		const data = new FormData();
		data.set( 'action', 'ozdemag_imagefilex_library' );
		data.set( 'after', after );
		data.set( 'upper', upper );
		return request( data );
	}
	function source( form ) {
		const field = form.querySelector( '[name="scope"]:checked, [name="source_type"]:checked' );
		return field ? field.value : 'selected';
	}
	function ids( form ) {
		return Array.from(
			new Set(
				( new FormData( form ).get( 'attachment_ids' ) || '' )
					.split( ',' )
					.map( Number )
					.filter( function( id ) {
						return Number.isInteger( id ) && id > 0;
					} ),
			),
		);
	}
	function table( headers ) {
		const wrap = node( 'div' );
		wrap.className = 'ozdemag-table-wrap';
		const grid = node( 'table' );
		grid.className = 'widefat striped';
		const head = node( 'thead' );
		const row = node( 'tr' );
		headers.forEach( function( text ) {
			const cell = node( 'th', text );
			cell.scope = 'col';
			row.appendChild( cell );
		} );
		head.appendChild( row );
		grid.appendChild( head );
		const body = node( 'tbody' );
		grid.appendChild( body );
		wrap.appendChild( grid );
		return { wrap, body };
	}
	function bindPreview( form ) {
		const preview = form.querySelector( '.ozdemag-library-preview' );
		if ( ! preview ) {
			return;
		}
		preview.tabIndex = -1;
		let upper = 0;
		let previewTotal = 0;
		let history = [ 0 ];
		let index = 0;
		let generation = 0;
		async function show(returnFocus = false) {
			const version = ++generation;
			preview.replaceChildren( node( 'p', strings().loading ) );
			try {
				const data = await list( history[ index ], upper );
				if ( version !== generation || source( form ) !== 'all' ) {
					return;
				}
				upper = data.upper;
				if ( data.total !== null ) {
					previewTotal = data.total;
				}
				preview.replaceChildren( node( 'p', strings().preview.replace( '%d', previewTotal ) ) );
				const grid = table( [ 'ID', strings().file, strings().format ] );
				( data.items || [] ).forEach( function( item ) {
					const row = node( 'tr' );
					[ item.id, item.name, item.mime ].forEach( function( value ) {
						row.appendChild( node( 'td', value ) );
					} );
					grid.body.appendChild( row );
				} );
				preview.appendChild( grid.wrap );
				const previous = button( strings().previous, function() {
					--index;
					show(true);
				} );
				previous.disabled = index === 0;
				const next = button( strings().next, function() {
					history[ index + 1 ] = data.after;
					++index;
					show(true);
				} );
				next.disabled = data.done;
				preview.append( previous, document.createTextNode( ' ' ), next );
				if (returnFocus && (document.activeElement === document.body || document.activeElement === preview)) { preview.focus(); }
			} catch ( error ) {
				if ( version === generation ) {
					preview.replaceChildren( node( 'p', error.message ) );
					if (returnFocus && (document.activeElement === document.body || document.activeElement === preview)) { preview.focus(); }
				}
			}
		}
		form.querySelectorAll( '[name="scope"], [name="source_type"]' ).forEach( function( radio ) {
			radio.addEventListener( 'change', function() {
				++generation;
				preview.hidden = source( form ) !== 'all';
				const select = form.querySelector( '#ozdemag-regenerate-select' );
				if ( select ) {
					select.disabled = ! preview.hidden;
				}
				if ( ! preview.hidden ) {
					upper = 0;
					history = [ 0 ];
					index = 0;
					show();
				}
			} );
		} );
	}
	class Job {
		constructor( form, result, regenerate ) {
			this.form = form;
			this.root = result;
			this.regenerate = regenerate;
			this.all = source( form ) === 'all';
			this.base = Array.from( new FormData( form ).entries() );
			this.queue = this.all
				? []
				: ids( form ).map( function( id ) {
					return { id, name: 'ID ' + id };
				} );
			this.total = this.queue.length;
			this.upper = 0;
			this.after = 0;
			this.more = this.all;
			this.results = [];
			this.failures = [];
			this.archive = Array.from( window.crypto.getRandomValues( new Uint8Array( 24 ) ), ( value ) => value.toString( 16 ).padStart( 2, '0' ) ).join( '' );
			this.archived = 0;
			this.archiveTokens = [];
			this.archiveError = '';
			this.skipArchive = false;
			this.archiveUrl = '';
			this.wantDownload = ! regenerate && [ 'download', 'both' ].includes( new FormData( form ).get( 'output_action' ) );
			this.page = 0;
			this.stop = false;
			this.running = false;
			this.done = false;
			this.submit = form.querySelector( 'button[type="submit"]' );
			this.startLabel = this.submit.textContent;
			this.disabled = [];
			this.root.replaceChildren();
			this.root.removeAttribute( 'role' );
			this.root.setAttribute( 'aria-live', 'off' );
			this.status = node( 'p', strings().loading );
			this.status.setAttribute( 'role', 'status' );
			this.status.setAttribute( 'aria-live', 'polite' );
			this.counts = node( 'div' );
			this.counts.className = 'ozdemag-batch-counts';
			this.counts.setAttribute( 'aria-hidden', 'true' );
			this.successCount = node( 'strong' );
			this.failureCount = node( 'strong' );
			this.counts.append( this.successCount, this.failureCount );
			this.archiveBox = node( 'div' );
			this.archiveBox.setAttribute( 'role', 'status' );
			this.archiveLink = node( 'a', window.ozdemagImageFileX.downloadZip );
			this.archiveLink.className = 'button button-primary';
			this.archiveRetry = button( strings().prepareZip, () => this.prepareArchive() );
			this.archiveRetry.hidden = true;
			this.individual = button( strings().individual, () => {
				this.skipArchive = true;
				this.archiveRetry.hidden = true;
				this.individual.hidden = true;
				this.archiveBox.textContent = strings().zipSkipped;
				this.run();
			} );
			this.individual.hidden = true;
			this.back = button( strings().back, () => {
				jobs.delete( form );
				this.freeze( false );
				this.submit.textContent = this.startLabel;
				this.root.replaceChildren();
				this.submit.focus();
			} );
			this.back.hidden = true;
			this.progress = node( 'progress' );
			this.progress.max = 1;
			this.progress.value = 0;
			this.progress.setAttribute( 'aria-label', strings().progress );
			this.pause = button( strings().pause, () => {
				this.stop = true;
				this.pause.disabled = true;
				this.status.textContent = strings().stopping;
			} );
			this.reset = button( strings().newJob, () => {
				if ( ! this.running ) {
					jobs.delete( form );
					this.freeze( false );
					this.submit.textContent = this.startLabel;
					this.reset.disabled = true;
				}
			} );
			this.reset.disabled = true;
			const filterLabel = node( 'label', strings().errorsOnly + ' ' );
			this.filter = node( 'input' );
			this.filter.type = 'checkbox';
			this.filter.addEventListener( 'change', () => {
				this.page = 0;
				this.render();
			} );
			filterLabel.appendChild( this.filter );
			const grid = table( [ 'ID', strings().file, strings().result, strings().details ] );
			this.rows = grid.body;
			this.previous = button( strings().previous, () => {
				--this.page;
				this.render();
				if (this.previous.disabled) { this.pages.focus(); }
			} );
			this.next = button( strings().next, () => {
				++this.page;
				this.render();
				if (this.next.disabled) { this.pages.focus(); }
			} );
			this.pages = node( 'span' );
			this.pages.tabIndex = -1;
			this.pages.setAttribute( 'role', 'status' );
			this.root.append( node( 'p', strings().keepOpen ), this.counts, this.status, this.progress, node( 'p' ) );
			this.root.lastChild.append( this.pause, document.createTextNode( ' ' ), this.reset );
			this.root.append( this.archiveBox, this.archiveRetry, this.individual, this.back, filterLabel, grid.wrap, this.previous, this.pages, this.next );
		}
		record( item ) {
			this.results.push( item );
			if ( this.wantDownload && item.success && item.download_url ) {
				const token = new URL( item.download_url, window.location.href ).searchParams.get( 'token' );
				if ( token ) {
					this.archiveTokens.push( token );
				}
			}
			if ( ! item.success ) {
				this.failures.push( item );
			}
		}

		async prepareArchive() {
			if ( this.skipArchive || ! this.wantDownload || ! this.archiveTokens.length ) {
				return;
			}
			const submitDisabled = this.submit.disabled;
			const resetDisabled = this.reset.disabled;
			const individualDisabled = this.individual.disabled;
			this.individual.disabled = true;
			this.submit.disabled = true;
			this.reset.disabled = true;
			this.archiveRetry.disabled = true;
			this.back.disabled = true;
			this.archiveBox.textContent = strings().preparingZip;
			try {
				while ( this.archived < this.archiveTokens.length || ( this.done && ! this.archiveUrl ) ) {
					const tokens = this.archiveTokens.slice( this.archived, this.archived + 20 );
					const data = new FormData();
					data.set( 'action', 'ozdemag_imagefilex_archive' );
					data.set( 'archive', this.archive );
					data.set( 'offset', this.archived );
					data.set( 'finish', this.done && ! tokens.length ? '1' : '' );
					tokens.forEach( ( token ) => data.append( 'tokens[]', token ) );
					const result = await request( data );
					if ( result.count !== this.archived + tokens.length || ! result.archive ) {
						throw new Error( strings().zipFailed );
					}
					this.archive = result.archive;
					this.archived = result.count;
					this.archiveUrl = result.download_url || '';
					if ( ! tokens.length && ! this.archiveUrl ) {
						throw new Error( strings().zipFailed );
					}
				}
				this.archiveError = '';
				this.archiveBox.replaceChildren();
				this.archiveRetry.hidden = true;
				this.individual.hidden = true;
				if ( this.archiveUrl ) {
					this.archiveLink.href = this.archiveUrl;
					this.archiveBox.append( node( 'p', strings().zipReady ), this.archiveLink );
				}
			} catch {
				this.archiveError = strings().zipFailed;
				this.archiveBox.textContent = this.archiveError + ( this.done ? '' : ' ' + strings().archivePaused );
				this.stop = true;
				this.archiveRetry.hidden = false;
				this.individual.hidden = this.done;
			} finally {
				this.submit.disabled = submitDisabled;
				this.reset.disabled = resetDisabled;
				this.individual.disabled = individualDisabled;
				this.archiveRetry.disabled = false;
				this.back.disabled = false;
			}
		}

		freeze( busy ) {
			if ( busy ) {
				this.disabled = Array.from( this.form.querySelectorAll( 'input, select, button' ) ).map(
					function( field ) {
						return [ field, field.disabled ];
					},
				);
				this.disabled.forEach( function( entry ) {
					entry[ 0 ].disabled = true;
				} );
			} else {
				this.disabled.forEach( function( entry ) {
					entry[ 0 ].disabled = entry[ 1 ];
				} );
				this.submit.disabled = false;
			}
			this.form.setAttribute( 'aria-busy', busy ? 'true' : 'false' );
		}
		render() {
			const errors = this.failures.length;
			const total = this.total;
			this.successCount.textContent = strings().success + ': ' + ( this.results.length - errors );
			this.failureCount.textContent = strings().error + ': ' + errors;
			this.back.hidden = ! this.done;
			this.progress.max = Math.max( total, this.results.length, 1 );
			this.progress.value = this.done ? this.progress.max : this.results.length;
			let state = strings().paused;
			if ( this.done ) {
				if ( this.regenerate ) {
					state = errors ? strings().failedRegenerate : strings().completeRegenerate;
				} else if ( total === 1 ) {
					state = errors ? strings().failedSingle : strings().completeSingle;
				} else {
					state = errors ? strings().completeErrors : strings().complete;
				}
			} else if ( this.running ) {
				state = strings().working;
			}
			this.status.textContent =
				strings()
					.summary.replace( '%1$d', this.results.length )
					.replace( '%2$d', total )
					.replace( '%3$d', this.results.length - errors )
					.replace( '%4$d', errors )
					.replace( '%5$d', total ? Math.round( ( this.results.length / total ) * 100 ) : 0 )
					.replace( '%%', '%' ) +
				' ' +
				state;
			const visible = this.filter.checked ? this.failures : this.results;
			const pages = Math.max( 1, Math.ceil( visible.length / 20 ) );
			this.page = Math.max( 0, Math.min( this.page, pages - 1 ) );
			this.rows.replaceChildren();
			visible.slice( this.page * 20, ( this.page * 20 ) + 20 ).forEach( ( item ) => {
				const row = node( 'tr' );
				[ item.id, item.name, item.success ? strings().success : strings().error ].forEach(
					function( value ) {
						row.appendChild( node( 'td', value ) );
					},
				);
				const details = node( 'td', item.message || item.size_message || '' );
				if ( item.download_url && ( ! this.wantDownload || this.done || this.skipArchive ) ) {
					const link = node( 'a', ' ' + window.ozdemagImageFileX.downloadFile );
					link.href = item.download_url;
					details.appendChild( link );
				}
				if ( item.edit_url ) {
					const link = node( 'a', ' ' + window.ozdemagImageFileX.editMedia );
					link.href = item.edit_url;
					details.appendChild( link );
				}
				row.appendChild( details );
				this.rows.appendChild( row );
			} );
			this.previous.disabled = this.page === 0;
			this.next.disabled = this.page >= pages - 1;
			this.pages.textContent = ' ' + ( this.page + 1 ) + ' / ' + pages + ' ';
		}
		async run() {
			if ( this.running || this.done ) {
				return;
			}
			this.running = true;
			if ( this.archiveError && ! this.skipArchive ) {
				await this.prepareArchive();
				if ( this.archiveError ) {
					this.running = false;
					return;
				}
			}
			this.stop = false;
			this.reset.disabled = true;
			this.pause.disabled = false;
			if ( ! this.disabled.length ) {
				this.freeze( true );
			}
			this.submit.disabled = true;
			try {
				while ( ! this.stop ) {
					if ( ! this.queue.length && this.more ) {
						const page = await list( this.after, this.upper );
						if ( this.upper === 0 ) {
							this.total = page.total;
						}
						this.upper = page.upper;
						this.after = page.after;
						this.more = ! page.done;
						this.queue = page.items || [];
						if ( ! this.queue.length && this.more ) {
							throw new Error( strings().unconfirmed );
						}
					}
					if ( ! this.queue.length ) {
						this.done = true;
						break;
					}
					if ( this.stop ) {
						break;
					}
					const item = this.queue[ 0 ];
					try {
						const data = new FormData();
						this.base.forEach( function( entry ) {
							data.append( entry[ 0 ], entry[ 1 ] );
						} );
						data.delete( 'images[]' );
						data.set(
							'action',
							this.regenerate ? 'ozdemag_imagefilex_regenerate' : 'ozdemag_imagefilex_convert',
						);
						data.set( 'source_type', 'media' );
						data.set( 'attachment_ids', item.id );
						data.set( 'attachment_id', item.id );
						const output = await request( data );
						const result = this.regenerate ? output : ( output.items || [] )[ 0 ];
						if ( ! result ) {
							throw new Error( strings().unconfirmed );
						}
						this.record(
							Object.assign(
								{ id: item.id, name: item.name, download_url: output.download_url },
								result,
							),
						);
					} catch ( error ) {
						if ( error.fatal ) {
							throw error;
						}
						this.record( {
							id: item.id,
							name: item.name,
							success: false,
							message: error.message,
						} );
						if ( error.pause ) {
							this.stop = true;
						}
					}
					this.queue.shift();
					this.render();
					if ( ! this.archiveError && this.archiveTokens.length - this.archived >= 20 ) {
						await this.prepareArchive();
					}
				}
			} catch ( error ) {
				this.lastError = error.message;
			} finally {
				if ( this.done && ! this.archiveError ) {
					await this.prepareArchive();
				}
				this.running = false;
				this.pause.disabled = true;
				this.reset.disabled = false;
				this.submit.disabled = false;
				this.submit.textContent = this.done ? this.startLabel : strings().resume;
				this.form.setAttribute( 'aria-busy', 'false' );
				if ( this.done ) {
					this.archiveRetry.hidden = ! this.archiveError || this.skipArchive;
					this.freeze( false );
				}
				this.render();
				if ( this.lastError ) {
					this.status.textContent += ' ' + this.lastError;
					this.lastError = '';
				}
				this.root.focus();
			}
		}
	}
	function start( form, regenerate ) {
		let job = jobs.get( form );
		if ( job && ! job.done ) {
			job.run();
			return;
		}
		const result = document.getElementById(
			regenerate ? 'ozdemag-regenerate-result' : 'ozdemag-convert-result',
		);
		if ( source( form ) !== 'all' && ! ids( form ).length ) {
			result.textContent = strings().choose;
			result.focus();
			return;
		}
		if ( regenerate && ! form.querySelector( '[name="sizes[]"]:checked' ) ) {
			result.textContent = strings().sizes;
			result.focus();
			return;
		}
		job = new Job( form, result, regenerate );
		jobs.set( form, job );
		job.run();
	}
	window.ozdemagImageFileXLibrary = {
		convert( form ) {
			start( form, false );
		},
	};
	function init() {
		const convert = document.getElementById( 'ozdemag-imagefilex-convert-form' );
		if ( convert ) {
			bindPreview( convert );
		}
		const form = document.getElementById( 'ozdemag-imagefilex-regenerate-form' );
		if ( form ) {
			bindPreview( form );
			form.addEventListener( 'submit', function( event ) {
				event.preventDefault();
				start( form, true );
			} );
			const choose = document.getElementById( 'ozdemag-regenerate-select' );
			choose.addEventListener( 'click', function() {
				if ( ! window.wp || ! window.wp.media ) {
					return;
				}
				const frame = wp.media( {
					title: window.ozdemagImageFileX.choose,
					button: { text: window.ozdemagImageFileX.use },
					library: { type: 'image' },
					multiple: true,
				} );
				frame.on( 'select', function() {
					const selected = frame.state().get( 'selection' ).toJSON();
					document.getElementById( 'ozdemag-regenerate-ids' ).value = selected
						.map( function( item ) {
							return item.id;
						} )
						.join( ',' );
					document.getElementById( 'ozdemag-regenerate-selection' ).textContent =
					window.ozdemagImageFileX.selected.replace( '%d', selected.length );
				} );
				frame.open();
			} );
		}
	}
	window.ozdemagImageFileXLibrary.init = init;
	init();
}() );
