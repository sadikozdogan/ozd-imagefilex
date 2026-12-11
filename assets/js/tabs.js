/**
 * Accessible, manually activated tabs. Loaded tool nodes are retained so
 * switching tabs preserves form values, listeners, and sequential jobs.
 */
( function() {
	'use strict';
	const wrapper = document.querySelector( '.ozdemag-imagefilex-wrap' );
	const list = wrapper && wrapper.querySelector( '[role="tablist"]' );
	if ( ! list ) {
		return;
	}
	const tabs = Array.from( list.querySelectorAll( '[role="tab"]' ) );
	const status = wrapper.querySelector( '#ozdemag-tab-status' );
	const panels = new Map();
	const cached = new Map();
	const loaded = new Set();
	let current = tabs.find( ( tab ) => tab.getAttribute( 'aria-selected' ) === 'true' );
	let controller;
	let sequence = 0;
	tabs.forEach( ( tab ) => {
		panels.set( tab, document.getElementById( tab.getAttribute( 'aria-controls' ) ) );
	} );
	loaded.add( current );
	const reveal = ( tab ) => {
		if ( typeof tab.scrollIntoView === 'function' ) {
			tab.scrollIntoView( { block: 'nearest', inline: 'nearest' } );
		}
	};
	reveal( current );
	async function activate( tab, updateHistory = true ) {
		const requestId = ++sequence;
		if ( controller ) {
			controller.abort();
		}
		list.removeAttribute( 'aria-busy' );
		status.textContent = '';
		status.className = 'screen-reader-text';
		if ( tab === current ) {
			return;
		}
		const panel = panels.get( tab );
		let content;
		if ( ! loaded.has( tab ) ) {
			controller = new AbortController();
			const activeController = controller;
			const timer = setTimeout( () => activeController.abort(), 15000 );
			list.setAttribute( 'aria-busy', 'true' );
			status.textContent = window.ozdemagImageFileX.tabLoading;
			try {
				const response = await fetch( tab.href, { credentials: 'same-origin', signal: activeController.signal } );
				if ( ! response.ok || response.redirected ) {
					throw new Error( 'Tab unavailable' );
				}
				const parsed = new DOMParser().parseFromString( await response.text(), 'text/html' );
				const incoming = parsed.getElementById( panel.id );
				if ( ! incoming || incoming.hidden || ! incoming.hasChildNodes() ) {
					throw new Error( 'Tab panel missing' );
				}
				content = document.createDocumentFragment();
				Array.from( incoming.childNodes ).forEach( ( child ) => content.appendChild( document.importNode( child, true ) ) );
			} catch {
				if ( requestId === sequence ) {
					status.className = 'notice notice-error';
					status.textContent = window.ozdemagImageFileX.tabFailed;
					list.removeAttribute( 'aria-busy' );
				}
				return;
			} finally {
				clearTimeout( timer );
			}
		}
		if ( requestId !== sequence ) {
			return;
		}
		const oldPanel = panels.get( current );
		const restoreFocus = ! updateHistory && oldPanel.contains( oldPanel.ownerDocument.activeElement );
		const stored = document.createDocumentFragment();
		while ( oldPanel.firstChild ) {
			stored.appendChild( oldPanel.firstChild );
		}
		cached.set( current, stored );
		oldPanel.hidden = true;
		panel.replaceChildren( content || cached.get( tab ) );
		panel.hidden = false;
		tabs.forEach( ( item ) => {
			const selected = item === tab;
			item.setAttribute( 'aria-selected', selected ? 'true' : 'false' );
			item.tabIndex = selected ? 0 : -1;
			item.classList.toggle( 'nav-tab-active', selected );
			if ( selected ) {
				item.setAttribute( 'aria-current', 'page' );
			} else {
				item.removeAttribute( 'aria-current' );
			}
		} );
		current = tab;
		reveal( tab );
		if ( restoreFocus ) {
			tab.focus();
		}
		if ( ! loaded.has( tab ) ) {
			window.ozdemagImageFileXInit();
			window.ozdemagImageFileXLibrary.init();
			if ( window.ozdemagImageFileXPdfInit ) {
				window.ozdemagImageFileXPdfInit();
			}
			loaded.add( tab );
		}
		list.removeAttribute( 'aria-busy' );
		status.textContent = '';
		if ( updateHistory ) {
			window.history.pushState( null, '', tab.href );
		}
	}
	tabs.forEach( ( tab, index ) => {
		tab.addEventListener( 'click', ( event ) => {
			if ( event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button !== 0 ) {
				return;
			}
			event.preventDefault();
			activate( tab );
		} );
		tab.addEventListener( 'keydown', ( event ) => {
			let next = index;
			const direction = window.getComputedStyle( list ).direction === 'rtl' ? -1 : 1;
			if ( event.key === 'ArrowRight' ) {
				next = ( index + direction + tabs.length ) % tabs.length;
			} else if ( event.key === 'ArrowLeft' ) {
				next = ( index - direction + tabs.length ) % tabs.length;
			} else if ( event.key === 'Home' ) {
				next = 0;
			} else if ( event.key === 'End' ) {
				next = tabs.length - 1;
			} else if ( event.key === 'Enter' || event.key === ' ' ) {
				event.preventDefault();
				activate( tab );
				return;
			} else {
				return;
			}
			event.preventDefault();
			tabs.forEach( ( item ) => {
				item.tabIndex = -1;
			} );
			tabs[ next ].tabIndex = 0;
			tabs[ next ].focus();
		} );
	} );
	window.addEventListener( 'popstate', () => {
		const tab = tabs.find( ( item ) => item.href === window.location.href );
		if ( tab ) {
			activate( tab, false );
		}
	} );
}() );
