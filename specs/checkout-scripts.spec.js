/**
 * The Blocks checkout sends the plugin's scripts, data and styles only to users who can use Shop as
 * Customer (GitHub issue #5), and everyone can still place an order on it.
 *
 * The page has the empty wrapper div that checkouts saved before 8.0 store: for everyone else it is
 * an inner block with no front-end component. Runs with the PRO add-on active or not.
 */
const fs = require( 'fs' );
const path = require( 'path' );
const { test, expect } = require( '@playwright/test' );
const nc = require( process.env.NAKEDCAT_TESTS_LIB + '/js/helpers.js' );

const OLD_MARKUP =
	'<!-- wp:woocommerce/ptwoo-shop-as-client -->\n<div class="wp-block-woocommerce-ptwoo-shop-as-client"></div>\n<!-- /wp:woocommerce/ptwoo-shop-as-client -->\n\n';
const FIELDS_OPEN = '<div class="wp-block-woocommerce-checkout-fields-block">';

// Our front-end files, of either edition
const OUR_FILES = /\/plugins\/shop-as-client(-pro)?\/(build|css|js)\//;

// A role allowed by the filter, added after WooCommerce has registered its blocks (init, priority 10)
const MU_PLUGIN = path.join( process.env.WP_PATH, 'wp-content/mu-plugins/nakedcat-tests-sac-allow.php' );
const MU_CODE = `<?php
add_action( 'init', function () {
	add_filter( 'shop_as_client_allow_checkout', function ( $allow, $user_id ) {
		return $allow || user_can( $user_id ? $user_id : get_current_user_id(), 'nakedcat_tests_sac' );
	}, 10, 2 );
}, 99 );
`;

test.describe.configure( { timeout: 90_000 } );

const users = {};
const orders = [];
let productId, checkout, classic, undo = [];

test.beforeAll( () => {
	const content = nc.wcBlockPageContent( 'checkout' );
	expect( content ).toContain( FIELDS_OPEN );
	checkout = nc.ensurePage( 'nakedcat-tests-sac-checkout-scripts', content.replace( FIELDS_OPEN, FIELDS_OPEN + OLD_MARKUP ), { refresh: true } );
	classic = nc.ensurePage( 'nakedcat-tests-sac-checkout-scripts-classic', '[woocommerce_checkout]', { refresh: true } );
	undo = [
		nc.withShipping(),
		nc.setOption( 'woocommerce_enable_guest_checkout', 'yes' ),
		nc.setOption( 'shop_as_client_pro_shop_as_client_default', 'yes' ),
		nc.setOption( 'shop_as_client_pro_create_user_default', 'no' ),
	];
	const bacs = nc.wpEval( `echo wp_json_encode( get_option( 'woocommerce_bacs_settings', null ) );` );
	nc.wpEval( `$s = (array) get_option( 'woocommerce_bacs_settings', array() ); $s['enabled'] = 'yes'; update_option( 'woocommerce_bacs_settings', $s );` );
	undo.push( () =>
		'null' === bacs
			? nc.wp( [ 'option', 'delete', 'woocommerce_bacs_settings' ] )
			: nc.wpEval( `update_option( 'woocommerce_bacs_settings', json_decode( ${ JSON.stringify( bacs ) }, true ) );` )
	);
	productId = nc.createProduct( 20 );
	users.administrator = nc.createUser( 'administrator' );
	users.manager = nc.createUser( 'shop_manager' );
	users.allowed = nc.createUser( 'editor' );
	nc.wp( [ 'user', 'add-cap', String( users.allowed.id ), 'nakedcat_tests_sac' ] );
	users.customer = nc.createUser( 'customer' );
	fs.mkdirSync( path.dirname( MU_PLUGIN ), { recursive: true } );
	fs.writeFileSync( MU_PLUGIN, MU_CODE );
} );

test.afterAll( () => {
	fs.rmSync( MU_PLUGIN, { force: true } );
	orders.forEach( ( id ) => nc.wpEval( `$o = wc_get_order( ${ Number( id ) } ); if ( $o ) { $o->delete( true ); }` ) );
	Object.values( users ).forEach( ( user ) => {
		nc.emptyCart( user );
		nc.deleteUser( user );
	} );
	if ( productId ) {
		nc.deleteProduct( productId );
	}
	undo.reverse().forEach( ( put ) => put() );
} );

/**
 * Open the checkout with a product in the cart, place the order, and return what was sent and loaded.
 *
 * @param {import('@playwright/test').Page} page
 */
async function placeOrder( page ) {
	const files = [];
	const errors = [];
	page.on( 'request', ( request ) => OUR_FILES.test( request.url() ) && files.push( request.url().split( '/plugins/' )[ 1 ].split( '?' )[ 0 ] ) );
	page.on( 'pageerror', ( error ) => errors.push( error.message ) );

	await nc.addToCart( page, productId );
	await page.goto( checkout );
	await page.waitForFunction( () => window.wp?.data?.select( 'wc/store/cart' )?.hasFinishedResolution( 'getCartData' ) );
	const button = page.locator( '.wc-block-components-checkout-place-order-button' );
	await expect( button ).toBeVisible( { timeout: 30_000 } );
	// Let the checkout finish starting up: what is set before that can be lost.
	await page.waitForTimeout( 1500 );

	const toggle = await page.getByLabel( 'Shop as customer', { exact: true } ).count();
	const data = await page.evaluate( () => Object.keys( window.wcSettings || {} ).filter( ( key ) => /ptwoo/.test( key ) && /shop.as.client/.test( key ) ) );

	const email = `nakedcat-tests-buyer-${ Date.now() }@example.com`;
	// A staff checkout can still empty the fields while starting up: set them until they stay
	await expect( async () => {
		await page.evaluate( ( mail ) => {
			const address = {
				first_name: 'Cliente', last_name: 'Teste', address_1: 'Rua Augusta 1', city: 'Lisboa',
				state: '', postcode: '1100-148', country: 'PT', phone: '912345678',
			};
			const cart = window.wp.data.dispatch( 'wc/store/cart' );
			cart.setBillingAddress( { ...address, email: mail } );
			cart.setShippingAddress( address );
			window.wp.data.dispatch( 'wc/store/payment' ).__internalSetActivePaymentMethod( 'bacs', {} );
		}, email );
		await page.waitForTimeout( 1500 );
		expect( await page.evaluate( () => window.wp.data.select( 'wc/store/cart' ).getCustomerData().billingAddress.first_name ) ).toBe( 'Cliente' );
	} ).toPass( { timeout: 30_000 } );
	// WooCommerce can take a few seconds to return the shipping options for the address
	await expect.poll( () => page.evaluate( () => window.wp.data.select( 'wc/store/cart' ).getShippingRates().some( ( pack ) => pack.shipping_rates.some( ( rate ) => rate.selected ) ) ), { timeout: 30_000 } ).toBe( true );
	await expect( button ).toBeEnabled();

	const sent = page.waitForRequest( ( request ) => /\/wc\/store\/v1\/checkout/.test( request.url() ) && 'POST' === request.method() && !! request.postDataJSON()?.payment_method );
	await Promise.all( [ page.waitForURL( /order-received/, { timeout: 40_000 } ), button.click() ] );
	const request = await sent;
	const orderId = Number( ( page.url().match( /order-received\/(\d+)/ ) || [] )[ 1 ] );
	orders.push( orderId );

	return {
		files,
		errors,
		toggle,
		data,
		orderId,
		extensions: Object.keys( request.postDataJSON().extensions || {} ).filter( ( key ) => /shop-as-client/.test( key ) ),
		sacHeader: request.headers()[ 'x-sac-active' ] || '',
	};
}

/**
 * The order's Shop as Customer record.
 *
 * @param {number} orderId
 */
function record( orderId ) {
	return JSON.parse(
		nc.wpEval(
			`$o = wc_get_order( ${ Number( orderId ) } ); echo wp_json_encode( array( 'sac' => $o->get_meta( '_billing_shop_as_client' ), 'handler' => (int) $o->get_meta( '_billing_shop_as_client_handler_user_id' ), 'customer' => $o->get_customer_id(), 'status' => $o->get_status() ) );`
		)
	);
}

for ( const who of [ 'visitor', 'customer' ] ) {
	test( `a ${ who } gets none of the plugin's files and places an order`, async ( { page } ) => {
		if ( users[ who ] ) {
			await nc.login( page, users[ who ] );
		}
		const result = await placeOrder( page );

		expect( result.files ).toEqual( [] );
		expect( result.data ).toEqual( [] );
		expect( result.toggle ).toBe( 0 );
		expect( result.errors ).toEqual( [] );
		// Nothing of ours is sent with the order
		expect( result.extensions ).toEqual( [] );
		expect( result.sacHeader ).toBe( '' );
		expect( record( result.orderId ) ).toEqual( {
			sac: '',
			handler: 0,
			customer: users[ who ] ? users[ who ].id : 0,
			status: 'on-hold',
		} );
	} );
}

for ( const who of [ 'administrator', 'manager', 'allowed' ] ) {
	test( `${ who }: gets the Shop as customer step and places an order for a client`, async ( { page } ) => {
		await nc.login( page, users[ who ] );
		const result = await placeOrder( page );

		expect( result.files ).toContain( 'shop-as-client/build/ptwoo-shop-as-client-block-frontend.js' );
		expect( result.files ).toContain( 'shop-as-client/build/style-ptwoo-shop-as-client-block.css' );
		expect( result.data ).toContain( 'ptwoo_shop_as_client_data' );
		expect( result.toggle ).toBe( 1 );
		expect( result.errors ).toEqual( [] );
		expect( result.extensions ).toContain( 'ptwoo-shop-as-client' );
		expect( record( result.orderId ) ).toEqual( { sac: 'yes', handler: users[ who ].id, customer: 0, status: 'on-hold' } );
	} );
}

for ( const who of [ 'visitor', 'customer', 'administrator', 'allowed' ] ) {
	const staff = [ 'administrator', 'allowed' ].includes( who );
	test( `classic checkout, ${ who }: ${ staff ? 'gets' : 'gets none of' } the plugin's files`, async ( { page } ) => {
		if ( users[ who ] ) {
			await nc.login( page, users[ who ] );
		}
		const files = [];
		const errors = [];
		page.on( 'request', ( request ) => OUR_FILES.test( request.url() ) && files.push( request.url().split( '/plugins/' )[ 1 ].split( '?' )[ 0 ] ) );
		page.on( 'pageerror', ( error ) => errors.push( error.message ) );

		await nc.addToCart( page, productId );
		await page.goto( classic );
		await expect( page.locator( '#place_order' ) ).toBeVisible( { timeout: 30_000 } );
		await page.waitForLoadState( 'load' );

		expect( errors ).toEqual( [] );
		if ( staff ) {
			// The PRO add-on replaces the script with its own
			expect( files.join() ).toMatch( /shop-as-client(-pro)?\/js\/functions\.js/ );
			await expect( page.locator( '#billing_shop_as_client' ) ).toHaveCount( 1 );
		} else {
			expect( files ).toEqual( [] );
			await expect( page.locator( '#billing_shop_as_client' ) ).toHaveCount( 0 );
		}
	} );
}
