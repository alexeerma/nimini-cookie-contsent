/**
 * Nimini Cookie Consent — front-end runtime.
 * No dependencies. Consent is stored in a first-party cookie; the banner's
 * visibility is decided client-side so it works behind full-page caching.
 */
( function () {
	'use strict';

	var cfg = window.nccConfig || {};
	var CATS = Array.isArray( cfg.categories ) ? cfg.categories : [ 'necessary' ];
	var COOKIE = cfg.cookieName || 'ncc_consent';

	var root, banner, modal, revisit;
	var lastFocus = null;

	/* ---------- cookie helpers ---------- */

	function setCookie( name, value, days ) {
		var expires = '';
		if ( days ) {
			var d = new Date();
			d.setTime( d.getTime() + days * 864e5 );
			expires = '; expires=' + d.toUTCString();
		}
		var secure = 'https:' === location.protocol ? '; Secure' : '';
		document.cookie =
			name + '=' + encodeURIComponent( value ) +
			expires + '; path=/; SameSite=Lax' + secure;
	}

	function getCookie( name ) {
		var match = document.cookie.match(
			new RegExp( '(?:^|; )' + name.replace( /([.$?*|{}()[\]\\/+^])/g, '\\$1' ) + '=([^;]*)' )
		);
		return match ? decodeURIComponent( match[ 1 ] ) : null;
	}

	/* ---------- consent state ---------- */

	function readConsent() {
		var raw = getCookie( COOKIE );
		if ( ! raw ) {
			return null;
		}
		var data;
		try {
			data = JSON.parse( raw );
		} catch ( e ) {
			return null;
		}
		if ( ! data || typeof data !== 'object' ) {
			return null;
		}
		// Re-prompt if the site's consent version changed.
		if ( parseInt( data.v, 10 ) !== parseInt( cfg.version, 10 ) ) {
			return null;
		}
		return data;
	}

	function uuid() {
		if ( window.crypto && crypto.randomUUID ) {
			return crypto.randomUUID();
		}
		return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace( /[xy]/g, function ( c ) {
			var r = ( Math.random() * 16 ) | 0;
			var v = c === 'x' ? r : ( r & 0x3 ) | 0x8;
			return v.toString( 16 );
		} );
	}

	function buildConsent( granted, action, existingId ) {
		var categories = { necessary: true };
		CATS.forEach( function ( cat ) {
			if ( cat === 'necessary' ) {
				return;
			}
			categories[ cat ] = !! granted[ cat ];
		} );
		return {
			v: parseInt( cfg.version, 10 ) || 1,
			id: existingId || uuid(),
			t: Date.now(),
			categories: categories,
			action: action
		};
	}

	function persist( consent ) {
		setCookie( COOKIE, JSON.stringify( consent ), parseInt( cfg.expiryDays, 10 ) || 180 );
	}

	/* ---------- applying consent ---------- */

	function grantedCategories( consent ) {
		var out = [ 'necessary' ];
		Object.keys( consent.categories || {} ).forEach( function ( key ) {
			if ( consent.categories[ key ] && out.indexOf( key ) === -1 ) {
				out.push( key );
			}
		} );
		return out;
	}

	function unblockScripts( granted ) {
		var nodes = document.querySelectorAll(
			'script[type="text/plain"][data-ncc-category]'
		);
		nodes.forEach( function ( node ) {
			if ( node.getAttribute( 'data-ncc-activated' ) === '1' ) {
				return;
			}
			var cat = node.getAttribute( 'data-ncc-category' );
			if ( granted.indexOf( cat ) === -1 ) {
				return;
			}
			var s = document.createElement( 'script' );
			for ( var i = 0; i < node.attributes.length; i++ ) {
				var attr = node.attributes[ i ];
				if ( attr.name === 'type' || attr.name === 'data-ncc-category' ) {
					continue;
				}
				s.setAttribute( attr.name, attr.value );
			}
			s.type = 'text/javascript';
			if ( ! node.src ) {
				s.textContent = node.textContent;
			}
			node.setAttribute( 'data-ncc-activated', '1' );
			node.parentNode.insertBefore( s, node.nextSibling );
		} );
	}

	function updateConsentMode( consent ) {
		if ( ! cfg.consentMode || typeof window.gtag !== 'function' ) {
			return;
		}
		var c = consent.categories || {};
		window.gtag( 'consent', 'update', {
			ad_storage: c.marketing ? 'granted' : 'denied',
			ad_user_data: c.marketing ? 'granted' : 'denied',
			ad_personalization: c.marketing ? 'granted' : 'denied',
			analytics_storage: c.analytics ? 'granted' : 'denied',
			functionality_storage: c.functional ? 'granted' : 'denied',
			personalization_storage: c.functional ? 'granted' : 'denied',
			security_storage: 'granted'
		} );
	}

	function emitEvent( consent ) {
		try {
			document.dispatchEvent(
				new CustomEvent( 'ncc:consent', { detail: consent } )
			);
		} catch ( e ) {}
	}

	function logConsent( consent ) {
		if ( ! cfg.log || ! cfg.restUrl ) {
			return;
		}
		var granted = grantedCategories( consent ).join( ',' );
		var payload = JSON.stringify( {
			consent_id: consent.id,
			action: consent.action,
			categories: granted,
			version: consent.v
		} );
		try {
			fetch( cfg.restUrl, {
				method: 'POST',
				headers: { 'Content-Type': 'application/json' },
				body: payload,
				keepalive: true,
				credentials: 'omit'
			} ).catch( function () {} );
		} catch ( e ) {}
	}

	/**
	 * GTM: a dataLayer event carrying the choice, usable as a trigger
	 * ("Custom Event" = ncc_consent_update) and as data layer variables.
	 */
	function pushDataLayerEvent( consent ) {
		var c = consent.categories || {};
		window.dataLayer = window.dataLayer || [];
		window.dataLayer.push( {
			event: 'ncc_consent_update',
			ncc_action: consent.action || '',
			ncc_consent: {
				necessary: true,
				functional: !! c.functional,
				analytics: !! c.analytics,
				marketing: !! c.marketing
			}
		} );
	}

	/**
	 * WP Consent API (https://wordpress.org/plugins/wp-consent-api/): plugins such
	 * as Site Kit and WooCommerce read consent from it. Our "functional" category
	 * maps to its "preferences"; its "functional" means strictly necessary.
	 */
	function syncWpConsentApi( consent ) {
		var c = consent.categories || {};
		var map = {
			functional: 'allow',
			preferences: c.functional ? 'allow' : 'deny',
			statistics: c.analytics ? 'allow' : 'deny',
			'statistics-anonymous': c.analytics ? 'allow' : 'deny',
			marketing: c.marketing ? 'allow' : 'deny'
		};
		function send() {
			if ( typeof window.wp_set_consent !== 'function' ) {
				return false;
			}
			Object.keys( map ).forEach( function ( key ) {
				window.wp_set_consent( key, map[ key ] );
			} );
			return true;
		}
		// The API script may load after ours; retry once the page has loaded.
		if ( ! send() && document.readyState !== 'complete' ) {
			window.addEventListener( 'load', send, { once: true } );
		}
	}

	/**
	 * Microsoft Clarity Consent API v2. Works for the Clarity tag this plugin
	 * prints and for one installed some other way. Clarity's snippet keeps an
	 * existing window.clarity queue, so calls made before it loads are kept.
	 */
	function syncClarity( consent ) {
		var c = consent ? consent.categories || {} : {};
		if ( typeof window.clarity !== 'function' ) {
			if ( ! cfg.clarity ) {
				return;
			}
			window.clarity = function () {
				( window.clarity.q = window.clarity.q || [] ).push( arguments );
			};
		}
		window.clarity( 'consentv2', {
			ad_Storage: c.marketing ? 'granted' : 'denied',
			analytics_Storage: c.analytics ? 'granted' : 'denied'
		} );
	}

	/**
	 * Known first-party cookies set by analytics / ads tags. Deleted when that
	 * category is refused or withdrawn, so withdrawal takes effect immediately.
	 */
	var TRACKING_COOKIES = {
		analytics: [ /^_ga$/, /^_ga_/, /^_gid$/, /^_gat/, /^_clck$/, /^_clsk$/ ],
		marketing: [ /^_gcl_/, /^_fbp$/, /^_fbc$/, /^_uetsid$/, /^_uetvid$/, /^_ttp$/ ]
	};

	function deleteCookie( name ) {
		var parts = location.hostname.split( '.' );
		var past = '=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/';
		document.cookie = name + past;
		// Tags usually set cookies on the parent domain (".example.ee"); try each level.
		for ( var i = 0; i < parts.length - 1; i++ ) {
			var domain = parts.slice( i ).join( '.' );
			document.cookie = name + past + '; domain=' + domain;
			document.cookie = name + past + '; domain=.' + domain;
		}
	}

	function cleanTrackingCookies( consent ) {
		if ( ! cfg.cleanCookies ) {
			return;
		}
		var c = consent.categories || {};
		var names = document.cookie ? document.cookie.split( '; ' ).map( function ( pair ) {
			return pair.split( '=' )[ 0 ];
		} ) : [];
		Object.keys( TRACKING_COOKIES ).forEach( function ( cat ) {
			if ( c[ cat ] ) {
				return;
			}
			names.forEach( function ( name ) {
				var hit = TRACKING_COOKIES[ cat ].some( function ( re ) {
					return re.test( name );
				} );
				if ( hit ) {
					deleteCookie( name );
				}
			} );
		} );
	}

	function applyConsent( consent ) {
		// Signals first, so tags released below already see the visitor's choice.
		updateConsentMode( consent );
		syncClarity( consent );
		syncWpConsentApi( consent );
		cleanTrackingCookies( consent );
		unblockScripts( grantedCategories( consent ) );
		pushDataLayerEvent( consent );
		emitEvent( consent );
	}

	/* ---------- UI ---------- */

	function showBanner() {
		if ( ! banner ) {
			return;
		}
		root.hidden = false;
		banner.hidden = false;
		if ( revisit ) {
			revisit.hidden = true;
		}
	}

	function hideBanner() {
		if ( banner ) {
			banner.hidden = true;
		}
		if ( revisit ) {
			revisit.hidden = false;
		}
	}

	function openModal( consent ) {
		if ( ! modal ) {
			return;
		}
		lastFocus = document.activeElement;
		root.hidden = false;
		modal.hidden = false;
		// Reflect current state into the toggles.
		var current = consent || readConsent();
		var cats = current ? current.categories : {};
		modal.querySelectorAll( 'input[data-ncc-category]' ).forEach( function ( input ) {
			var cat = input.getAttribute( 'data-ncc-category' );
			if ( cat === 'necessary' ) {
				input.checked = true;
				return;
			}
			input.checked = current ? !! cats[ cat ] : false;
		} );
		var firstFocusable = modal.querySelector(
			'button, input:not([disabled])'
		);
		if ( firstFocusable ) {
			firstFocusable.focus();
		}
		document.addEventListener( 'keydown', onModalKeydown );
	}

	function closeModal() {
		if ( ! modal ) {
			return;
		}
		modal.hidden = true;
		document.removeEventListener( 'keydown', onModalKeydown );
		if ( banner && ! readConsent() ) {
			banner.hidden = false;
		}
		if ( lastFocus && typeof lastFocus.focus === 'function' ) {
			lastFocus.focus();
		}
	}

	function onModalKeydown( e ) {
		if ( e.key === 'Escape' ) {
			closeModal();
			return;
		}
		if ( e.key !== 'Tab' ) {
			return;
		}
		var focusables = modal.querySelectorAll(
			'button, input:not([disabled]), a[href]'
		);
		if ( ! focusables.length ) {
			return;
		}
		var first = focusables[ 0 ];
		var last = focusables[ focusables.length - 1 ];
		if ( e.shiftKey && document.activeElement === first ) {
			e.preventDefault();
			last.focus();
		} else if ( ! e.shiftKey && document.activeElement === last ) {
			e.preventDefault();
			first.focus();
		}
	}

	/* ---------- actions ---------- */

	function finalize( consent ) {
		persist( consent );
		applyConsent( consent );
		logConsent( consent );
		hideBanner();
		if ( modal ) {
			modal.hidden = true;
		}
		document.removeEventListener( 'keydown', onModalKeydown );
	}

	function acceptAll() {
		var granted = {};
		CATS.forEach( function ( c ) {
			granted[ c ] = true;
		} );
		finalize( buildConsent( granted, 'accept_all', existingId() ) );
	}

	function rejectAll() {
		finalize( buildConsent( {}, 'reject_all', existingId() ) );
	}

	function savePreferences() {
		var granted = {};
		modal.querySelectorAll( 'input[data-ncc-category]' ).forEach( function ( input ) {
			granted[ input.getAttribute( 'data-ncc-category' ) ] = input.checked;
		} );
		finalize( buildConsent( granted, 'save', existingId() ) );
	}

	function existingId() {
		var c = readConsent();
		return c && c.id ? c.id : null;
	}

	function onClick( e ) {
		var el = e.target.closest( '[data-ncc-action]' );
		if ( ! el ) {
			return;
		}
		var action = el.getAttribute( 'data-ncc-action' );
		switch ( action ) {
			case 'accept':
				acceptAll();
				break;
			case 'reject':
				rejectAll();
				break;
			case 'preferences':
				openModal();
				break;
			case 'save':
				savePreferences();
				break;
			case 'close-modal':
				closeModal();
				break;
		}
	}

	/* ---------- init ---------- */

	function init() {
		root = document.getElementById( 'ncc-root' );
		if ( ! root ) {
			return;
		}
		banner = document.getElementById( 'ncc-banner' );
		modal = document.getElementById( 'ncc-modal' );
		revisit = document.getElementById( 'ncc-revisit' );

		root.addEventListener( 'click', onClick );

		var consent = readConsent();
		if ( consent ) {
			root.hidden = false;
			applyConsent( consent );
			hideBanner();
		} else {
			// No choice yet: tell an externally installed Clarity explicitly.
			syncClarity( null );
			showBanner();
		}
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
