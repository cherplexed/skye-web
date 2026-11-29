/* The trip assistant. Talks to /skye/v1/bot/message; the answer arrives already made safe by the server. */
( function () {
	'use strict';
	var root = document.querySelector( '[data-skye-bot]' );
	if ( ! root ) {
		return;
	}
	var cfg = JSON.parse( root.getAttribute( 'data-skye-bot' ) );
	var T = cfg.strings;
	var KEY = 'skye_bot_' + cfg.lang;
	var state = { open: false, busy: false, error: '', messages: [] };
	var panel, list, input, launcher;

	function t( key ) {
		return T[ key ] || key;
	}
	function el( tag, attrs, kids ) {
		var n = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( k ) {
			var v = attrs[ k ];
			if ( k === 'class' ) {
				n.className = v;
			} else if ( k === 'text' ) {
				n.textContent = v;
			} else if ( k.slice( 0, 2 ) === 'on' ) {
				n.addEventListener( k.slice( 2 ), v );
			} else if ( v === true ) {
				n.setAttribute( k, '' );
			} else if ( v !== false && v !== null && v !== undefined ) {
				n.setAttribute( k, v );
			}
		} );
		( kids || [] ).forEach( function ( c ) {
			if ( c ) {
				n.appendChild( typeof c === 'string' ? document.createTextNode( c ) : c );
			}
		} );
		return n;
	}
	// How many people open it and how many questions they ask, as GA4 events. Never what they write.
	function track( name, params ) {
		try {
			if ( typeof window.gtag === 'function' ) {
				window.gtag( 'event', name, params || {} );
			} else {
				window.dataLayer = window.dataLayer || [];
				window.dataLayer.push( Object.assign( { event: name }, params || {} ) );
			}
		} catch ( e ) {
			void e;
		}
	}
	function save() {
		try {
			window.sessionStorage.setItem( KEY, JSON.stringify( state.messages.slice( -24 ) ) );
		} catch ( e ) {
			void e;
		}
	}
	function load() {
		try {
			var v = JSON.parse( window.sessionStorage.getItem( KEY ) || '[]' );
			return Array.isArray( v ) ? v.filter( function ( m ) { return m && typeof m.content === 'string' && ( m.role === 'user' || m.role === 'assistant' ); } ) : [];
		} catch ( e ) {
			return [];
		}
	}

	function bubble( m ) {
		var b = el( 'div', { class: 'skye-bot__msg skye-bot__msg--' + m.role } );
		if ( m.role === 'assistant' && typeof m.html === 'string' ) {
			b.innerHTML = m.html; // Built and escaped by the server (Render\BotReply), never from what the visitor typed.
		} else {
			b.textContent = m.content;
		}
		return b;
	}
	function paint() {
		var kids = [ bubble( { role: 'assistant', content: t( 'hello' ) } ) ];
		state.messages.forEach( function ( m ) { kids.push( bubble( m ) ); } );
		if ( ! state.messages.length ) {
			kids.push( el( 'div', { class: 'skye-bot__chips' }, [ 'chip_plan', 'chip_see', 'chip_tour' ].map( function ( k ) {
				return el( 'button', { type: 'button', class: 'skye-bot__chip', text: t( k ), onclick: function () { send( t( k ) ); } } );
			} ) ) );
		}
		if ( state.busy ) {
			kids.push( el( 'div', { class: 'skye-bot__msg skye-bot__msg--assistant skye-bot__msg--wait', role: 'status', text: t( 'thinking' ) } ) );
		}
		if ( state.error ) {
			kids.push( el( 'div', { class: 'skye-bot__msg skye-bot__msg--error', role: 'alert', text: state.error } ) );
		}
		list.replaceChildren.apply( list, kids );
		list.scrollTop = list.scrollHeight;
		input.disabled = state.busy;
		panel.querySelector( '.skye-bot__send' ).disabled = state.busy;
	}

	function send( text ) {
		text = ( text || '' ).trim();
		if ( ! text || state.busy ) {
			return;
		}
		state.messages.push( { role: 'user', content: text.slice( 0, 1200 ) } );
		state.busy = true;
		state.error = '';
		input.value = '';
		paint();
		save();
		track( 'skye_bot_message', { turn: state.messages.filter( function ( m ) { return m.role === 'user'; } ).length } );
		fetch( cfg.api + '/message', {
			method: 'POST',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify( { lang: cfg.lang, page: cfg.page, messages: state.messages.slice( -12 ).map( function ( m ) { return { role: m.role, content: m.content }; } ) } ),
		} ).then( function ( r ) {
			return r.json().then( function ( j ) {
				if ( ! r.ok || ! j.data ) {
					throw j.error || { reason: 'unavailable' };
				}
				return j.data;
			} );
		} ).then( function ( d ) {
			state.messages.push( { role: 'assistant', content: d.reply, html: d.html } );
			state.busy = false;
			paint();
			save();
			input.focus();
		} ).catch( function ( e ) {
			state.busy = false;
			state.error = t( e && T[ 'err_' + e.reason ] ? 'err_' + e.reason : 'err_unavailable' );
			// The question stays in the box so it can be sent again; it is not kept as asked.
			var last = state.messages.pop();
			input.value = last ? last.content : '';
			paint();
			save();
		} );
	}

	function toggle( open ) {
		state.open = open;
		root.classList.toggle( 'is-open', open );
		document.documentElement.classList.toggle( 'skye-bot-open', open );
		launcher.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		panel.hidden = ! open;
		if ( open ) {
			paint();
			input.focus();
			track( 'skye_bot_open' );
		} else {
			launcher.focus();
		}
	}

	function build() {
		launcher = el( 'button', { type: 'button', class: 'skye-bot__launcher', 'aria-expanded': 'false', 'aria-controls': 'skye-bot-panel', onclick: function () { toggle( ! state.open ); } }, [
			el( 'span', { class: 'skye-bot__icon', 'aria-hidden': 'true', text: '?' } ), el( 'span', { text: t( 'open' ) } ),
		] );
		list = el( 'div', { class: 'skye-bot__list', 'aria-live': 'polite' } );
		input = el( 'textarea', { class: 'skye-bot__input', rows: '2', maxlength: '1200', placeholder: t( 'placeholder' ), 'aria-label': t( 'placeholder' ), onkeydown: function ( e ) {
			if ( e.key === 'Enter' && ! e.shiftKey && ! e.isComposing ) {
				e.preventDefault();
				send( input.value );
			}
		} } );
		panel = el( 'section', { class: 'skye-bot__panel', id: 'skye-bot-panel', role: 'dialog', 'aria-label': t( 'title' ), hidden: true }, [
			el( 'header', { class: 'skye-bot__head' }, [
				el( 'strong', { text: t( 'title' ) } ),
				el( 'button', { type: 'button', class: 'skye-bot__restart', text: t( 'restart' ), onclick: function () { state.messages = []; state.error = ''; save(); paint(); input.focus(); } } ),
				el( 'button', { type: 'button', class: 'skye-bot__close', 'aria-label': t( 'close' ), text: '×', onclick: function () { toggle( false ); } } ),
			] ),
			list,
			el( 'form', { class: 'skye-bot__form', onsubmit: function ( e ) { e.preventDefault(); send( input.value ); } }, [ input, el( 'button', { type: 'submit', class: 'skye-btn skye-btn--primary skye-bot__send', text: t( 'send' ) } ) ] ),
			el( 'p', { class: 'skye-bot__notice', text: t( 'notice' ) } ),
		] );
		root.appendChild( panel );
		root.appendChild( launcher );
		root.hidden = false;
		document.addEventListener( 'keydown', function ( e ) { if ( e.key === 'Escape' && state.open ) { toggle( false ); } } );
	}

	state.messages = load();
	build();
}() );
