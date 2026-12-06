/* LLMs Ledger: guided setup steps, live preview and copy buttons. */
( function () {
	'use strict';

	var cfg = window.llmsLedger || {};

	// Copy buttons on file previews.
	document.querySelectorAll( '.llmsl-copy' ).forEach( function ( button ) {
		button.addEventListener( 'click', function () {
			var pre = button.closest( '.llmsl-file' ).querySelector( '.llmsl-preview' );
			if ( navigator.clipboard && pre ) {
				navigator.clipboard.writeText( pre.textContent ).then( function () {
					var label = button.textContent;
					button.textContent = cfg.copied || 'Copied';
					setTimeout( function () { button.textContent = label; }, 1500 );
				} );
			}
		} );
	} );

	var form = document.querySelector( '.llmsl-wizard' );
	if ( ! form ) {
		return;
	}
	form.classList.add( 'is-js' );

	var steps = form.querySelectorAll( '.llmsl-step' );
	var dots = form.querySelectorAll( '.llmsl-progress li' );
	var current = 1;

	function show( n ) {
		current = n;
		steps.forEach( function ( step ) {
			step.classList.toggle( 'is-current', Number( step.dataset.step ) === n );
		} );
		dots.forEach( function ( dot ) {
			var i = Number( dot.dataset.for );
			dot.classList.toggle( 'is-current', i === n );
			dot.classList.toggle( 'is-done', i < n );
		} );
		if ( 5 === n ) {
			preview();
		}
		var focusable = form.querySelector( '.llmsl-step.is-current input:not([type=hidden]), .llmsl-step.is-current h2' );
		window.scrollTo( { top: 0, behavior: 'smooth' } );
		if ( focusable && 'H2' !== focusable.tagName && 'radio' !== focusable.type ) {
			focusable.focus();
		}
	}

	function valid() {
		if ( 2 !== current ) {
			return true;
		}
		var summary = form.querySelector( '#llmsl-summary' );
		var error = form.querySelector( '.llmsl-step[data-step="2"] .llmsl-error' );
		if ( summary.value.trim().length < 10 ) {
			error.textContent = cfg.needText || '';
			error.hidden = false;
			summary.focus();
			return false;
		}
		error.hidden = true;
		return true;
	}

	function preview() {
		var pre = form.querySelector( '.llmsl-step[data-step="5"] .llmsl-preview' );
		var list = form.querySelector( '.llmsl-step[data-step="5"] .llmsl-checks' );
		pre.textContent = cfg.building || '';
		list.innerHTML = '';
		var data = new FormData( form );
		data.set( 'action', 'llms_ledger_preview' );
		fetch( cfg.ajaxUrl, { method: 'POST', body: data, credentials: 'same-origin' } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( res ) {
				if ( ! res || ! res.success ) {
					throw new Error( 'preview' );
				}
				pre.textContent = res.data.text;
				res.data.checks.forEach( function ( check ) {
					var li = document.createElement( 'li' );
					li.className = check.ok ? 'is-ok' : 'is-bad';
					li.textContent = check.label;
					list.appendChild( li );
				} );
			} )
			.catch( function () {
				pre.textContent = cfg.failed || '';
			} );
	}

	form.addEventListener( 'click', function ( e ) {
		var button = e.target.closest( '[data-go]' );
		if ( ! button ) {
			return;
		}
		var go = button.dataset.go;
		if ( 'choose' === go ) {
			var choice = form.querySelector( 'input[name="experience"]:checked' );
			if ( choice && 'technical' === choice.value ) {
				form.submit();
				return;
			}
			show( 2 );
		} else if ( 'next' === go ) {
			if ( valid() ) {
				show( Math.min( 5, current + 1 ) );
			}
		} else if ( 'back' === go ) {
			show( Math.max( 1, current - 1 ) );
		}
	} );

	// Enter in the summary box moves on instead of publishing early.
	form.addEventListener( 'keydown', function ( e ) {
		if ( 'Enter' === e.key && 'INPUT' === e.target.tagName && 'text' === e.target.type ) {
			e.preventDefault();
			if ( valid() ) {
				show( Math.min( 5, current + 1 ) );
			}
		}
	} );

	show( 1 );
}() );
