<?php
/**
 * Who gets the block checkout's frontend script, data and style (GitHub issue #5).
 *
 * @package ShopAsClient
 */

/**
 * Tests for ShopAsClient_Checkout_Blocks: only users who can use Shop as Customer get anything.
 */
class BlocksScriptsTest extends NakedCat_Tests_TestCase {

	const SCRIPT = 'ptwoo-shop-as-client-block-frontend';

	const STYLE = 'ptwoo-shop-as-client-block-frontend-style';

	/**
	 * The integration, on a page that has the checkout block.
	 *
	 * @return ShopAsClient_Checkout_Blocks
	 */
	private function integration() {
		$previous        = isset( $GLOBALS['post'] ) ? $GLOBALS['post'] : null;
		$GLOBALS['post'] = new WP_Post( (object) array( 'ID' => 0, 'filter' => 'raw', 'post_content' => '<!-- wp:woocommerce/checkout /-->' ) );
		$this->on_teardown(
			function () use ( $previous ) {
				$GLOBALS['post'] = $previous;
				wp_dequeue_style( self::STYLE );
			}
		);
		$integration = new ShopAsClient_Checkout_Blocks();
		$integration->register_block_frontend_styles();
		return $integration;
	}

	/**
	 * Assert the current user gets everything, or nothing at all.
	 *
	 * @param bool   $gets    Whether they should.
	 * @param string $message Who this is.
	 */
	private function assert_gets( $gets, $message ) {
		$integration = $this->integration();
		wp_dequeue_style( self::STYLE );
		$integration->enqueue_block_frontend_styles();

		$this->assertSame( $gets ? array( self::SCRIPT ) : array(), $integration->get_script_handles(), $message . ': script' );
		$this->assertSame( $gets, ! empty( $integration->get_script_data() ), $message . ': data' );
		$this->assertSame( $gets, wp_style_is( self::STYLE, 'enqueued' ), $message . ': style' );
	}

	/**
	 * Administrators and Shop Managers get it; customers and visitors do not.
	 */
	public function test_by_role() {
		foreach ( array(
			'administrator' => true,
			'shop_manager'  => true,
			'customer'      => false,
		) as $role => $gets ) {
			$this->as_user( $this->make_user( $role ) );
			$this->assert_gets( $gets, $role );
		}
		wp_set_current_user( 0 );
		$this->assert_gets( false, 'visitor' );
	}

	/**
	 * The filter is read when the page is rendered, so one added late still counts.
	 */
	public function test_shop_as_client_allow_checkout_is_respected() {
		$this->as_user( $this->make_user( 'editor' ) );
		$this->assert_gets( false, 'editor' );
		$this->add_test_filter( 'shop_as_client_allow_checkout', '__return_true' );
		$this->assert_gets( true, 'editor allowed by the filter' );
	}

	/**
	 * The classic checkout's script follows the same rule, and stays registered for whoever depends on it.
	 */
	public function test_classic_checkout_script() {
		$this->add_test_filter( 'woocommerce_is_checkout', '__return_true' );
		$this->on_teardown(
			function () {
				wp_dequeue_script( 'shop-as-client' );
			}
		);
		foreach ( array(
			'administrator' => true,
			'shop_manager'  => true,
			'customer'      => false,
			''              => false,
		) as $role => $gets ) {
			wp_set_current_user( 0 );
			if ( $role ) {
				$this->as_user( $this->make_user( $role ) );
			}
			wp_dequeue_script( 'shop-as-client' );
			shop_as_client_enqueue_classic_scripts();
			$this->assertSame( $gets, wp_script_is( 'shop-as-client', 'enqueued' ), $role ? $role : 'visitor' );
			$this->assertTrue( wp_script_is( 'shop-as-client', 'registered' ) );
		}
	}

	/**
	 * The block editor gets the data whoever is editing, as it did before.
	 */
	public function test_admin_screens_keep_the_data() {
		$previous = isset( $GLOBALS['current_screen'] ) ? $GLOBALS['current_screen'] : null;
		$this->on_teardown(
			function () use ( $previous ) {
				$GLOBALS['current_screen'] = $previous;
			}
		);
		$this->as_user( $this->make_user( 'editor' ) );
		require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
		require_once ABSPATH . 'wp-admin/includes/screen.php';
		set_current_screen( 'post' );
		$this->assertArrayHasKey( 'canCheckout', $this->integration()->get_script_data() );
		$this->assertFalse( $this->integration()->get_script_data()['canCheckout'] );
	}
}
