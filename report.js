/* Paid Amount Check: reads orders in small steps and builds the report in the browser. */
( function () {
	'use strict';
	const cfg = window.paidAmountCheck;
	const $ = ( id ) => document.getElementById( id );
	const SHOWN = 500;
	let state = null;

	function el( tag, text, parent ) {
		const node = document.createElement( tag );
		if ( text !== undefined && text !== null ) {
			node.textContent = text;
		}
		if ( parent ) {
			parent.appendChild( node );
		}
		return node;
	}

	function money( hundredths, whole ) {
		return hundredths === null ? '' : ( hundredths / 100 ).toFixed( whole ? 0 : 2 );
	}

	function signed( row ) {
		const diff = row.charged - row.total;
		return ( diff > 0 ? '+' : '' ) + money( diff, row.whole );
	}

	function table( heads, rows, parent ) {
		const t = el( 'table', null, parent );
		t.className = 'widefat striped';
		const head = el( 'tr', null, el( 'thead', null, t ) );
		heads.forEach( ( h ) => {
			el( 'th', h, head ).scope = 'col';
		} );
		const body = el( 'tbody', null, t );
		rows.forEach( ( cells ) => {
			const tr = el( 'tr', null, body );
			cells.forEach( ( cell ) => {
				const td = el( 'td', cell && cell.url ? null : cell, tr );
				if ( cell && cell.url ) {
					el( 'a', cell.text, td ).href = cell.url;
				}
			} );
		} );
	}

	function orderTable( rows, parent ) {
		table(
			[ 'Order', 'Date', 'Status', 'Payment method', 'Currency', 'Order total', 'Recorded charge', 'Difference' ],
			rows.slice( 0, SHOWN ).map( ( r ) => [
				{ text: '#' + r.number, url: r.url },
				r.date, r.status, r.method, r.currency, money( r.total, r.whole ), money( r.charged, r.whole ), signed( r ),
			] ),
			parent
		);
		if ( rows.length > SHOWN ) {
			el( 'p', 'Showing the first ' + SHOWN + ' of ' + rows.length + '. The CSV has all of them.', parent );
		}
	}

	function currencyTotals( rows, parent ) {
		const sums = {};
		rows.forEach( ( r ) => {
			const s = ( sums[ r.currency ] = sums[ r.currency ] || { under: 0, underN: 0, over: 0, overN: 0, whole: true } );
			const diff = r.charged - r.total;
			s.whole = s.whole && r.whole;
			if ( diff < 0 ) {
				s.under -= diff;
				s.underN++;
			} else {
				s.over += diff;
				s.overN++;
			}
		} );
		table(
			[ 'Currency', 'Charged less than the order total', 'Charged more than the order total' ],
			Object.keys( sums ).sort().map( ( c ) => [
				c,
				money( sums[ c ].under, sums[ c ].whole ) + ' (orders: ' + sums[ c ].underN + ')',
				money( sums[ c ].over, sums[ c ].whole ) + ' (orders: ' + sums[ c ].overN + ')',
			] ),
			parent
		);
	}

	function render() {
		const out = $( 'pac-out' );
		out.textContent = '';
		const rows = Array.from( state.rows.values() );
		const by = ( result ) => rows.filter( ( r ) => r.result === result );
		const different = by( 'different' );
		const small = by( 'small' );
		const skipped = by( 'skipped' );
		const compared = rows.length - skipped.length;

		if ( ! state.complete ) {
			const warn = el( 'div', null, out );
			warn.className = 'notice notice-error inline';
			el( 'p', 'This report is incomplete. ' + state.problem, warn );
		}

		el( 'h2', 'Summary', out );
		table( [ 'Orders', 'Count' ], [
			[ 'Orders read', rows.length + ( state.complete || state.orders === null ? '' : ' of ' + state.orders ) ],
			[ 'Compared', compared ],
			[ '— same amount', by( 'match' ).length ],
			[ '— different amount', different.length ],
			[ '— different by one cent (or one unit in currencies without cents)', small.length ],
			[ 'Not compared (reasons below)', skipped.length ],
		], out );
		if ( ! different.length ) {
			el( 'p', compared
				? 'No difference larger than one cent (or one unit in currencies without cents) among the ' + compared + ' orders that could be compared. This says nothing about the ' + skipped.length + ' orders that could not.'
				: 'No order could be compared, so this report cannot tell you whether any amount was wrong.', out );
		}

		if ( different.length ) {
			el( 'h2', 'Different amount (' + different.length + ')', out );
			el( 'p', 'Open each payment in your Stripe or PayPal account before acting on it. Orders edited after payment, and orders partly paid another way, also appear here.', out );
			currencyTotals( different, out );
			el( 'br', null, out );
			orderTable( different, out );
		}
		if ( small.length ) {
			const box = el( 'details', null, out );
			el( 'summary', 'Different by one cent, or one unit in currencies without cents (' + small.length + ')', box );
			currencyTotals( small, box );
			el( 'br', null, box );
			orderTable( small, box );
		}
		const multiple = skipped.filter( ( r ) => r.reason === 'multiple' );
		if ( multiple.length ) {
			el( 'h2', 'Possible double charge (' + multiple.length + ')', out );
			el( 'p', 'The amount recorded by Stripe is exactly 2 to 5 times the order total. Either the plugin stored it more than once, or the customer was charged more than once. Open each payment in your Stripe account to see which.', out );
			table(
				[ 'Order', 'Date', 'Status', 'Currency', 'Order total' ],
				multiple.slice( 0, SHOWN ).map( ( r ) => [ { text: '#' + r.number, url: r.url }, r.date, r.status, r.currency, money( r.total, r.whole ) ] ),
				out
			);
			if ( multiple.length > SHOWN ) {
				el( 'p', 'Showing the first ' + SHOWN + ' of ' + multiple.length + '. The CSV has all of them.', out );
			}
		}
		if ( skipped.length ) {
			el( 'h2', 'Not compared (' + skipped.length + ')', out );
			el( 'p', 'These orders were not checked. They may or may not have a difference. The CSV lists each one.', out );
			const groups = {};
			skipped.forEach( ( r ) => {
				const key = r.reason + '\n' + ( r.method || '(none)' );
				groups[ key ] = ( groups[ key ] || 0 ) + 1;
			} );
			table(
				[ 'Reason', 'Payment method', 'Orders' ],
				Object.keys( groups ).sort().map( ( key ) => {
					const [ reason, method ] = key.split( '\n' );
					return [ cfg.reasons[ reason ] || reason, method, groups[ key ] ];
				} ),
				out
			);
		}
		$( 'pac-csv' ).disabled = ! rows.length;
	}

	function csvText( value ) {
		// Stop spreadsheets from running text as a formula.
		const text = String( value );
		return '"' + ( /^\s*[=+\-@＝＋－＠]|^[\t\r\n]/.test( text ) ? "'" + text : text ).replace( /"/g, '""' ) + '"';
	}

	function download() {
		const lines = [ 'order_id,order_number,date,status,payment_method,currency,order_total,recorded_charge,difference,result,reason' ];
		if ( ! state.complete ) {
			lines.push( csvText( 'INCOMPLETE REPORT: ' + state.problem ) );
		}
		state.rows.forEach( ( r ) => {
			if ( r.result === 'match' ) {
				return;
			}
			const has = r.charged !== null;
			lines.push( [
				r.id, csvText( r.number ), r.date, csvText( r.status ), csvText( r.method ), csvText( r.currency ), has ? money( r.total, r.whole ) : ( /^-?\d*\.?\d+$/.test( r.stored ) ? r.stored : csvText( r.stored ) ),
				has ? money( r.charged, r.whole ) : '', has ? money( r.charged - r.total, r.whole ) : '',
				r.result === 'small' ? 'one_unit' : r.result.replace( 'skipped', 'not_compared' ), csvText( r.reason ? cfg.reasons[ r.reason ] || r.reason : '' ),
			].join( ',' ) );
		} );
		const link = document.createElement( 'a' );
		link.href = URL.createObjectURL( new Blob( [ '\ufeff' + lines.join( '\r\n' ) + '\r\n' ], { type: 'text/csv' } ) );
		link.download = 'paid-amount-check-' + state.from + '-to-' + state.to + '.csv';
		link.click();
		setTimeout( () => URL.revokeObjectURL( link.href ), 10000 );
	}

	async function ask( fields ) {
		const body = new URLSearchParams( { action: cfg.action, nonce: cfg.nonce, ...fields } );
		const response = await fetch( cfg.url, { method: 'POST', credentials: 'same-origin', body } );
		let json = null;
		try {
			json = await response.json();
		} catch ( e ) {
			throw new Error( 'The server did not return a readable answer (HTTP ' + response.status + ').' );
		}
		if ( ! json || ! json.success ) {
			throw new Error( json && typeof json.data === 'string' ? json.data : 'The server refused the request (HTTP ' + response.status + ').' );
		}
		return json.data;
	}

	async function run( event ) {
		event.preventDefault();
		state = { from: $( 'pac-from' ).value, to: $( 'pac-to' ).value, rows: new Map(), orders: null, complete: false, problem: '' };
		$( 'pac-run' ).disabled = true;
		$( 'pac-csv' ).disabled = true;
		$( 'pac-out' ).textContent = '';
		$( 'pac-status' ).textContent = 'Reading orders…';
		try {
			// The list is fixed first, so an order that moves meanwhile is still asked for by its number.
			const ids = await ask( { from: state.from, to: state.to } );
			const size = Number( cfg.batch );
			state.orders = ids.length;
			for ( let i = 0; i < ids.length; i += size ) {
				( await ask( { ids: ids.slice( i, i + size ).join( ',' ) } ) ).forEach( ( r ) => state.rows.set( r.id, r ) );
				$( 'pac-status' ).textContent = 'Read ' + state.rows.size + ' of ' + state.orders + ' orders…';
			}
			state.complete = state.rows.size === state.orders;
			if ( ! state.complete ) {
				state.problem = 'The server left out some orders. Run it again.';
			}
		} catch ( e ) {
			state.problem = e.message;
		}
		$( 'pac-status' ).textContent = state.complete ? 'Done.' : 'Stopped before the end.';
		$( 'pac-run' ).disabled = false;
		render();
	}

	$( 'pac-form' ).addEventListener( 'submit', run );
	$( 'pac-csv' ).addEventListener( 'click', download );
}() );
