<?php
/**
 * Plugin Name:          Shop as Customer for WooCommerce - Manual, Phone & Email Orders
 * Plugin URI:           https://nakedcatplugins.com/product/shop-as-client-for-woocommerce-pro-add-on/
 * Description:          Create manual, phone, POS, or email orders in WooCommerce. Shop admins and staff can place customer orders directly from the frontend checkout.
 * Version:              10.0
 * Author:               Naked Cat Plugins (by Webdados)
 * Author URI:           https://nakedcatplugins.com/
 * Text Domain:          shop-as-client
 * Domain Path:          /languages
 * Requires at least:    6.9
 * Tested up to:         7.2
 * Requires PHP:         7.4
 * WC requires at least: 10.6
 * WC tested up to:      11.4
 * Requires Plugins:     woocommerce
 * License:              GPLv3
 **/

/* WooCommerce CRUD ready */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

if ( ! defined( 'SHOPASCLIENT_REQUIRED_WC' ) ) {
	define( 'SHOPASCLIENT_REQUIRED_WC', '10.6' );
}
define( 'SHOPASCLIENT_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SHOPASCLIENT_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'SHOPASCLIENT_PRO_OUT_LINK', 'https://nakedcatplugins.com/product/shop-as-client-for-woocommerce-pro-add-on/?utm_source=' . rawurlencode( esc_url( home_url( '/' ) ) ) . '&utm_medium=link&utm_campaign=shop_as_client_plugin' );

// If Pro is also active, we need at least this version of it
define( 'SHOPASCLIENT_FREE_REQUIRED_PRO', '8.0' );

/**
 * Check if WooCommerce is active
 * plugins_loaded is too soon for code in functions.php to run - This needs to be addressed, but it probably won't work because on the initialization of blocks
 */
add_action(
	'plugins_loaded',
	function () {
		if ( class_exists( 'WooCommerce' ) && defined( 'WC_VERSION' ) && version_compare( WC_VERSION, SHOPASCLIENT_REQUIRED_WC, '>=' ) ) {

			/**
			 * Version
			 */
			if ( ! function_exists( 'get_plugin_data' ) ) {
				include ABSPATH . '/wp-admin/includes/plugin.php';
			}
			$temp_plugin_data = get_plugin_data( __FILE__, false, false );
			define( 'SHOPASCLIENT_VERSION', $temp_plugin_data['Version'] );

			/**
			 * Languages and scripts
			 * Do not change this function name as is needed for the PRO add-on to work properly
			 */
			function shop_as_client_init() {
				// Load scripts
				add_action( 'wp_enqueue_scripts', 'shop_as_client_enqueue_classic_scripts' );
			}
			add_action( 'init', 'shop_as_client_init' ); // Used to be plugins_loaded, but init makes more sense

			/**
			 * Whether the current page is a checkout, classic or block.
			 * WooCommerce's is_checkout() misses a page with the checkout block that is not the shop's checkout page.
			 *
			 * @return bool
			 */
			function shop_as_client_is_checkout() {
				if ( ! function_exists( 'is_checkout' ) ) {
					return false;
				}
				if ( is_checkout() ) {
					return true;
				}
				return is_singular() && has_block( 'woocommerce/checkout', get_queried_object_id() );
			}

			/**
			 * Enqueue scripts - Classic checkout only - Blocks checkout in includes/class-shop-as-client-checkout-blocks.php
			 */
			function shop_as_client_enqueue_classic_scripts() {
				if (
					shop_as_client_is_checkout()
					&&
					( ! has_block( 'woocommerce/checkout' ) ) // Not on the Blocks checkout
				) {
					wp_register_script( 'shop-as-client', plugins_url( 'js/functions.js', __FILE__ ), array( 'jquery' ), '1.3.0', true );
					wp_localize_script(
						'shop-as-client',
						'shop_as_client',
						array(
							'txt_pro' => sprintf(
								'<p><a href="%s" target="_blank">%s</a></p>',
								esc_url( SHOPASCLIENT_PRO_OUT_LINK ),
								__( 'Do you want to load the customer details automatically?<br/>Get the PRO add-on!', 'shop-as-client' )
							),
						)
					);
					// The script only drives our fields, which only these users get
					if ( shop_as_client_can_checkout() ) {
						wp_enqueue_script( 'shop-as-client' );
					}
				}
			}

			/**
			 * Fake settings link
			 *
			 * @param array $links The current links.
			 */
			function shop_as_client_add_settings_link( $links ) {
				$action_links = array(
					sprintf(
						'<a href="admin.php?page=wc-settings&amp;tab=account&amp;section=shop_as_client">%s</a>',
						__( 'Settings', 'shop-as-client' )
					),
				);
				return array_merge( $links, $action_links );
			}
			add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'shop_as_client_add_settings_link' );

			/**
			 * Command Palette: the settings are a section inside WooCommerce's own, not a menu
			 * item, so WordPress makes no command out of them by itself.
			 *
			 * Attached to core's own script, so no file of ours is loaded.
			 */
			function shop_as_client_command_palette() {
				if ( ! current_user_can( 'manage_woocommerce' ) || ! wp_script_is( 'wp-commands', 'registered' ) ) {
					return;
				}
				$command = array(
					'name'        => 'shop-as-client/settings',
					'label'       => __( 'Shop as Customer: Settings', 'shop-as-client' ),
					'searchLabel' => __( 'Shop as Customer settings, Shop as Client, manual orders, phone orders, orders placed by staff', 'shop-as-client' ),
					'url'         => admin_url( 'admin.php?page=wc-settings&tab=account&section=shop_as_client' ),
				);
				wp_add_inline_script(
					'wp-commands',
					'if ( window.wp && wp.data && wp.commands && wp.commands.store ) { ( function ( c ) { ' .
					'wp.data.dispatch( wp.commands.store ).registerCommand( { name: c.name, label: c.label, searchLabel: c.searchLabel, category: "view", ' .
					'callback: function ( a ) { if ( a && a.close ) { a.close(); } window.location.href = c.url; } } ); ' .
					'} )( ' . wp_json_encode( $command, JSON_HEX_TAG ) . ' ); }'
				);
			}
			add_action( 'admin_enqueue_scripts', 'shop_as_client_command_palette' );

			/**
			 * Register the section under Accounts & Privacy
			 */
			add_filter(
				'woocommerce_get_sections_account',
				function ( $sections ) {
					$sections['shop_as_client'] = __( 'Shop as Customer', 'shop-as-client' );
					return $sections;
				}
			);

			/**
			 * Settings - Free plugin only (hidden when PRO is active)
			 */
			function shop_as_client_get_settings() {
				// A screen-reader-only note (WCAG 3.2.5: opening a new tab
				// without warning is an unannounced context change).
				$description = sprintf(
					/* translators: %1$s: link open, %2$s: link close */
					__( 'Available on the %1$sPRO Add-on%2$s', 'shop-as-client' ),
					'<a href="' . esc_url( SHOPASCLIENT_PRO_OUT_LINK ) . '" target="_blank">',
					'<span class="screen-reader-text">' . esc_html__( ' (opens in a new tab)', 'shop-as-client' ) . '</span></a>'
				);
				return array(
					array(
						'title' => __( 'Shop as Customer', 'shop-as-client' ) . sprintf(
							' (Free %s)',
							SHOPASCLIENT_VERSION
						),
						'type'  => 'title',
						'id'    => 'shop_as_client_options',
					),
					// Disabled fields here (shop as customer default, create user field default, search on orders, update customer, clear checkout fields, Handler, cart price change)
					array(
						'title'             => __( 'Shop as customer field default', 'shop-as-client' ),
						'id'                => 'shop_as_client_pro_shop_as_client_default',
						'type'              => 'select',
						'options'           => array(
							'yes' => __( 'Yes', 'shop-as-client' ),
							'no'  => __( 'No', 'shop-as-client' ),
						),
						'default'           => 'yes',
						'desc'              => $description,
						'custom_attributes' => array(
							'disabled' => 'disabled',
						),
					),
					array(
						'title'             => __( 'Create user field default', 'shop-as-client' ),
						'id'                => 'shop_as_client_pro_create_user_default',
						'type'              => 'select',
						'options'           => array(
							'yes' => __( 'Yes', 'shop-as-client' ),
							'no'  => __( 'No', 'shop-as-client' ),
						),
						'default'           => 'yes',
						'desc'              => $description,
						'custom_attributes' => array(
							'disabled' => 'disabled',
						),
					),
					array(
						'title'             => __( 'Search on orders', 'shop-as-client' ),
						'desc'              => __( 'By default, the search is only performed on registered users by their registration and billing email, but if you enable this option it will also be done on orders (if not found as user), so you can get data from guest customers.', 'shop-as-client' ) . '<br/>' . $description,
						'id'                => 'shop_as_client_pro_search_orders',
						'type'              => 'select',
						'options'           => array(
							'yes' => __( 'Yes', 'shop-as-client' ),
							'no'  => __( 'No', 'shop-as-client' ),
						),
						'default'           => 'yes',
						'custom_attributes' => array(
							'disabled' => 'disabled',
						),
					),
					array(
						'title'             => __( 'Update customer', 'shop-as-client' ),
						'desc'              => __( 'Update the customer details on his profile', 'shop-as-client' ) . '<br/>' . $description,
						'id'                => 'shop_as_client_pro_update_customer',
						'type'              => 'select',
						'options'           => array(
							'yes' => __( 'Yes', 'shop-as-client' ),
							'no'  => __( 'No', 'shop-as-client' ),
						),
						'default'           => 'yes',
						'custom_attributes' => array(
							'disabled' => 'disabled',
						),
					),
					array(
						'title'             => __( 'Clear checkout fields', 'shop-as-client' ),
						'desc'              => (
							__( 'Default all checkout fields to blank for Administrators and Shop Managers', 'shop-as-client' )
							.
							'<br/>'
							.
							__( 'Only on the classic checkout', 'shop-as-client' ) . '<br/>' . $description
						),
						'id'                => 'shop_as_client_pro_empty_checkout',
						'type'              => 'select',
						'options'           => array(
							'yes' => __( 'Yes', 'shop-as-client' ),
							'no'  => __( 'No', 'shop-as-client' ),
						),
						'default'           => 'yes',
						'custom_attributes' => array(
							'disabled' => 'disabled',
						),
					),
					array(
						'title'             => __( 'Handler on orders list', 'shop-as-client' ),
						'desc'              => __( 'Add a column with the order handler and allow filtering by handler on the admin orders list', 'shop-as-client' ) . '<br/>' . $description,
						'id'                => 'shop_as_client_pro_handler_order_list',
						'type'              => 'select',
						'options'           => array(
							'yes' => __( 'Yes', 'shop-as-client' ),
							'no'  => __( 'No', 'shop-as-client' ),
						),
						'default'           => 'yes',
						'custom_attributes' => array(
							'disabled' => 'disabled',
						),
					),
					array(
						'title'             => __( 'Allow changing cart price', 'shop-as-client' ),
						'desc'              => (
							__( 'Allow Administrators and Shop Managers to edit product prices in the cart while shopping as customer', 'shop-as-client' )
							. ' (' . __( 'Experimental', 'shop-as-client' ) . ')'
							. '<br/>' . $description
						),
						'id'                => 'shop_as_client_pro_cart_price_change',
						'type'              => 'select',
						'options'           => array(
							'yes' => __( 'Yes', 'shop-as-client' ),
							'no'  => __( 'No', 'shop-as-client' ),
						),
						'default'           => 'no',
						'custom_attributes' => array(
							'disabled' => 'disabled',
						),
					),
					array(
						'type' => 'sectionend',
						'id'   => 'shop_as_client_options',
					),
				);
			}
			add_filter(
				'woocommerce_get_settings_account',
				function ( $settings, $current_section ) {
					if ( 'shop_as_client' === $current_section && ! defined( 'SHOPASCLIENT_PRO_PLUGIN_FILE' ) ) {
						return shop_as_client_get_settings();
					}
					return $settings;
				},
				10,
				2
			);

			/**
			 * Can checkout with shop as customer? - Should be used for both classic and blocks checkout
			 *
			 * @param integer $user_id The user ID to check or null to check the current logged-in user.
			 */
			function shop_as_client_can_checkout( $user_id = null ) {
				if ( is_null( $user_id ) ) {
					// The shop_as_client_allow_checkout filter can be used to allow other user roles to use this functionality - Use carefully and wisely
					return current_user_can( 'manage_options' ) || current_user_can( 'manage_woocommerce' ) || apply_filters( 'shop_as_client_allow_checkout', false, null );
				} elseif ( intval( $user_id ) > 0 ) {
					return user_can( intval( $user_id ), 'manage_options' ) || user_can( intval( $user_id ), 'manage_woocommerce' ) || apply_filters( 'shop_as_client_allow_checkout', false, $user_id );
				}
				return false;
			}

			/* Blocks */
			add_action(
				'woocommerce_blocks_loaded',
				function () {
					require_once __DIR__ . '/includes/class-shop-as-client-checkout-blocks.php';

					add_action(
						'woocommerce_blocks_checkout_block_registration',
						function ( $integration_registry ) {
							$integration_registry->register( new \ShopAsClient_Checkout_Blocks() );
						}
					);
				}
			);

			/* Blocks - Extend Store endpoint */
			add_action(
				'woocommerce_blocks_loaded',
				function () {
					require_once __DIR__ . '/includes/class-shop-as-client-extend-store-endpoint.php';

					( new ShopAsClient_Extend_Store_Endpoint() )->initialize();
				}
			);

			/**
			 * Bail out if the PRO add-on is active and the version is too old.
			 * The checkout is still not going to work properly, but the Pro Add-On will be able to update itself.
			 */
			if ( function_exists( '\Webdados\ShopAsClientPro\init' ) ) {
				// SHOPASCLIENT_PRO_PLUGIN_FILE is only defined at plugins_loaded priority 9.
				// Read the version directly from the file header instead.
				$pro_path = WP_PLUGIN_DIR . '/shop-as-client-pro/shop-as-client-pro.php';
				if ( file_exists( $pro_path ) ) {
					if ( ! function_exists( 'get_plugin_data' ) ) {
						include ABSPATH . '/wp-admin/includes/plugin.php';
					}
					$pro_data    = get_plugin_data( $pro_path, false, false );
					$pro_version = $pro_data['Version'] ?? '';
					if ( $pro_version && version_compare( $pro_version, SHOPASCLIENT_FREE_REQUIRED_PRO, '<' ) ) {
						add_action(
							'admin_notices',
							function () use ( $pro_version ) {
								?>
								<div class="notice notice-error">
									<p>
										<?php
										echo wp_kses_post(
											sprintf(
												/* translators: %1$s: plugin name, %2$s: required version, %3$s: current version */
												__( '%1$s requires at least version %2$s of the PRO add-on. You have version %3$s. Please update or disable the PRO add-on.', 'shop-as-client' ),
												'<strong>Shop as Customer</strong>',
												SHOPASCLIENT_FREE_REQUIRED_PRO,
												$pro_version
											)
										);
										?>
									</p>
								</div>
								<?php
							}
						);
						// Get out of here, can't run with an old PRO version.
						return;
					}
				}
			}

			/**
			 * Our field - Classic checkout only - Blocks checkout in includes/class-shop-as-client-checkout-blocks.php
			 *
			 * @param array $fields The fields.
			 */
			function shop_as_client_init_woocommerce_checkout_fields( $fields ) {
				if ( shop_as_client_can_checkout() ) {
					$priority = apply_filters( 'shop_as_client_field_priority', 990 );
					// Shop as customer?
					$fields['billing']['billing_shop_as_client'] = array(
						'label'       => __( 'Shop as customer', 'shop-as-client' ),
						'required'    => true,
						'class'       => apply_filters( 'shop_as_client_field_class', array( 'form-row-wide' ) ),
						'input_class' => apply_filters( 'shop_as_client_field_input_class', array() ),
						'label_class' => apply_filters( 'shop_as_client_field_label_class', array() ),
						'clear'       => true,
						'priority'    => $priority,
						'type'        => 'select',
						'options'     => array(
							'yes' => __( 'Yes', 'shop-as-client' ),
							'no'  => __( 'No', 'shop-as-client' ),
						),
						'default'     => apply_filters( 'shop_as_client_default_shop_as_client', 'yes' ),
					);
					$priority++;
					// Create user if it doesn't exist?
					$fields['billing']['billing_shop_as_client_create_user'] = array(
						'label'       => __( 'Create user (if not found by email)?', 'shop-as-client' ),
						'required'    => true,
						'class'       => apply_filters( 'shop_as_client_create_user_field_class', array( 'form-row-wide' ) ),
						'input_class' => apply_filters( 'shop_as_client_create_user_field_input_class', array() ),
						'label_class' => apply_filters( 'shop_as_client_create_user_field_label_class', array() ),
						'clear'       => true,
						'priority'    => $priority,
						'type'        => 'select',
						'options'     => array(
							'yes' => __( 'Yes', 'shop-as-client' ),
							'no'  => __( 'No (leave as guest)', 'shop-as-client' ),
						),
						'default'     => apply_filters( 'shop_as_client_default_create_user', 'no' ),
					);
				}
				return $fields;
			}
			add_filter( 'woocommerce_checkout_fields', 'shop_as_client_init_woocommerce_checkout_fields', PHP_INT_MAX );

			/**
			 * Force our field defaults - Shop as Customer
			 */
			function shop_as_client_default_checkout_billing_shop_as_client() {
				return apply_filters( 'shop_as_client_default_shop_as_client', 'yes' );
			}
			add_filter( 'default_checkout_billing_shop_as_client', 'shop_as_client_default_checkout_billing_shop_as_client', 10, 0 );

			/**
			 * Force our field defaults - Create user
			 */
			function shop_as_client_default_checkout_billing_shop_as_client_create_user() {
				return apply_filters( 'shop_as_client_default_create_user', 'no' );
			}
			add_filter( 'default_checkout_billing_shop_as_client_create_user', 'shop_as_client_default_checkout_billing_shop_as_client_create_user', 10, 0 );

			/**
			 * Get order "shop as customer"
			 *
			 * @param WC_Order $order The order.
			 */
			function shop_as_client_get_order_status( $order ) {
				return 'yes' === $order->get_meta( '_billing_shop_as_client' );
			}

			/**
			 * Return yes to woocommerce_registration_generate_password
			 *
			 * @param string $value If the password should be generated.
			 */
			function shop_as_client_woocommerce_registration_generate_password( $value ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
				return 'yes';
			}

			/**
			 * Users with a WooCommerce billing email - Used by both the classic and blocks checkout
			 *
			 * The user meta value is not indexed, so the database reads the billing email of every
			 * customer. Measured (issue #29 on the PRO add-on repository): about 20 ms with 20,000
			 * customers and 0.3 to 0.8 seconds with 100,000, once per order and only when no account
			 * has the email as its own. Simpler queries are not faster, and orders are not a safe
			 * source, as an older order can belong to the staff member who placed it.
			 *
			 * @param string $user_email The billing email.
			 * @return int[] User IDs, sorted by login.
			 */
			function shop_as_client_get_user_ids_by_billing_email( $user_email ) {
				return array_map(
					'absint',
					get_users(
						array(
							'fields'       => 'ID',
							'meta_key'     => 'billing_email', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
							'meta_value'   => $user_email, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
							'meta_compare' => '=',
						)
					)
				);
			}

			/**
			 * Set order user - Inspiration: https://gist.github.com/twoelevenjay/80294a635969a54e4693
			 * Classic checkout only - Blocks alternative missing - https://github.com/woocommerce/woocommerce/issues/44530
			 *
			 * @param integer $user_id The original order user ID.
			 * @throws Exception Error message.
			 */
			function shop_as_client_woocommerce_checkout_customer_id( $user_id ) {
				// WooCommerce took care of nonces
				// phpcs:disable WordPress.Security.NonceVerification.Missing
				if ( shop_as_client_can_checkout() ) {
					$billing_shop_as_client = isset( $_POST['billing_shop_as_client'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['billing_shop_as_client'] ) ) ) : '';
					if ( 'yes' === $billing_shop_as_client ) {
						$user_id = 0;
						// Check if an exisiting user already uses this email address.
						$user_email = isset( $_POST['billing_email'] ) ? sanitize_email( wp_unslash( $_POST['billing_email'] ) ) : '';
						if ( empty( $user_email ) ) {
							$user_email = apply_filters( 'shop_as_client_user_email_if_empty', $user_email, $_POST );
						}
						// Get user by profile email
						$user = get_user_by( 'email', $user_email );
						if ( $user ) {
							// User found
							$user_id = $user->ID;
							// Should we update the user details? - This is by WooCommerce on WC_Checkout process_customer - Working on Blocks too
						} elseif (
							( ! empty( $user_email ) )
							&&
							( $user_ids = shop_as_client_get_user_ids_by_billing_email( $user_email ) ) // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.Found, Squiz.PHP.DisallowMultipleAssignments.FoundInControlStructure
						) {
							// User found - If more than one has this billing email, a customer before the staff member placing the order
							$other_ids = array_diff( $user_ids, array( get_current_user_id() ) );
							$user_id   = $other_ids ? reset( $other_ids ) : reset( $user_ids );
						} else {
							// Create user or guest?
							$billing_shop_as_client_create_user = isset( $_POST['billing_shop_as_client_create_user'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['billing_shop_as_client_create_user'] ) ) ) : '';
							if ( 'yes' === $billing_shop_as_client_create_user ) {
								$billing_first_name = isset( $_POST['billing_first_name'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['billing_first_name'] ) ) ) : '';
								$billing_last_name  = isset( $_POST['billing_last_name'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['billing_last_name'] ) ) ) : '';
								$temp_user_id       = shop_as_client_create_customer( $user_email, $billing_first_name, $billing_last_name );
								if ( ! is_wp_error( $temp_user_id ) ) {
									$user_id = $temp_user_id;
								} else {
									$message = sprintf(
										/* translators: %s: error message */
										__( 'Shop as Customer failed to create user: %s', 'shop-as-client' ),
										$temp_user_id->get_error_message()
									);
									throw new Exception( esc_html( $message ) );
								}
							}
						}
					}
				}
				return $user_id;
				// phpcs:enable WordPress.Security.NonceVerification.Missing
			}
			add_filter( 'woocommerce_checkout_customer_id', 'shop_as_client_woocommerce_checkout_customer_id' );

			/**
			 * Create the user/customer - Should be used for both classic and blocks checkout
			 *
			 * @param string $user_email      The user email.
			 * @param string $user_first_name The user first name.
			 * @param string $user_last_name  The user last name.
			 */
			function shop_as_client_create_customer( $user_email, $user_first_name, $user_last_name ) {
				// Username
				if ( 'yes' === get_option( 'woocommerce_registration_generate_username' ) ) {
					$username = '';
				} else {
					$username = $user_email;
				}
				// Force password generation by WooCommerce (and sending via email), even if the option is not set
				if ( apply_filters( 'shop_as_client_email_password', true ) ) {
					add_filter( 'option_woocommerce_registration_generate_password', 'shop_as_client_woocommerce_registration_generate_password' );
					$password = '';
				} else {
					$password = wp_generate_password();
				}
				$user_id = wc_create_new_customer( $user_email, $username, $password );
				if ( apply_filters( 'shop_as_client_email_password', true ) ) {
					remove_filter( 'option_woocommerce_registration_generate_password', 'shop_as_client_woocommerce_registration_generate_password' );
				}
				if ( ! is_wp_error( $user_id ) ) {
					wp_update_user(
						array(
							'ID'           => $user_id,
							'first_name'   => $user_first_name,
							'last_name'    => $user_last_name,
							'display_name' => trim( $user_first_name . ' ' . $user_last_name ),
							// phpcs:ignore Squiz.PHP.CommentedOutCode.Found
							// 'role' => 'customer',
						)
					);
				} else {
					$message = 'Shop as Customer failed to create user: ' . $user_id->get_error_message();
					// We should notify the admin user somehow - WooCommerce already does that
				}
				return $user_id;
			}

			/**
			 * Prevent logged in user to be updated
			 * Not running on the blocks checkout but it seems not to be necessary as only the target user is being updated and not the logged-in one
			 */
			function shop_as_client_woocommerce_checkout_process() {
				if ( shop_as_client_can_checkout() ) {
					// WooCommerce took care of nonces
					// phpcs:ignore WordPress.Security.NonceVerification.Missing
					$billing_shop_as_client = isset( $_POST['billing_shop_as_client'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['billing_shop_as_client'] ) ) ) : '';
					if ( 'yes' === $billing_shop_as_client ) {
						if ( ! apply_filters( 'shop_as_client_update_customer_data', false ) ) {
							add_filter( 'woocommerce_checkout_update_customer_data', '__return_false' );
						}
					}
				}
			}
			add_action( 'woocommerce_checkout_process', 'shop_as_client_woocommerce_checkout_process' );

			/**
			 * Save logged in user id as order handler - Classic checkout only - Blocks alternative missing
			 *
			 * @param integer $order_id The order ID.
			 * @param array   $data     The checkout data.
			 */
			function shop_as_client_woocommerce_checkout_update_order_meta( $order_id, $data ) {
				// The "correct" way to check for our fields
				$billing_shop_as_client = isset( $data['billing_shop_as_client'] ) ? trim( $data['billing_shop_as_client'] ) : '';
				if ( empty( $billing_shop_as_client ) ) {
					// Because when using Funnelkit our fields are not present on the $data array
					// WooCommerce took care of nonces
					// phpcs:ignore WordPress.Security.NonceVerification.Missing
					$billing_shop_as_client = isset( $_POST['billing_shop_as_client'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['billing_shop_as_client'] ) ) ) : '';
				}
				if ( shop_as_client_can_checkout() && 'yes' === $billing_shop_as_client ) {
					$order = wc_get_order( $order_id );
					$order->update_meta_data( '_billing_shop_as_client_handler_user_id', get_current_user_id() );
					$order->update_meta_data( '_billing_shop_as_client_checkout', 'classic' );
					$order->save();
					shop_as_client_restore_session_customer();
				}
			}
			add_action( 'woocommerce_checkout_update_order_meta', 'shop_as_client_woocommerce_checkout_update_order_meta', 10, 2 );

			/**
			 * Put the staff member's own saved details back into their session after a Shop as Customer order.
			 *
			 * WooCommerce copies the posted (client) address into the logged-in user's session customer, and
			 * keeps using it while the user's profile is unchanged, which it is, because Shop as Customer stops
			 * the staff member's own details from being updated. Without this, the next checkout opens with
			 * the previous client's email and addresses.
			 * The existing WC()->customer object is changed, not replaced: WooCommerce saves that same object
			 * again on shutdown.
			 */
			function shop_as_client_restore_session_customer() {
				if ( ! is_user_logged_in() || ! function_exists( 'WC' ) || ! WC()->customer instanceof WC_Customer ) {
					return;
				}
				$keys = class_exists( 'ShopAsClient_Extend_Store_Endpoint' ) ? ShopAsClient_Extend_Store_Endpoint::$default_checkout_keys : array();
				if ( empty( $keys ) ) {
					return;
				}
				try {
					$own = new WC_Customer( get_current_user_id() ); // From the user's saved details, not the session.
				} catch ( Exception $e ) {
					return;
				}
				$props = array();
				foreach ( $keys as $key ) {
					if ( is_callable( array( $own, "get_$key" ) ) ) {
						$props[ $key ] = $own->{"get_$key"}( 'edit' );
					}
				}
				WC()->customer->set_props( $props );
				WC()->customer->save();
				if ( WC()->session ) {
					WC()->session->set( 'shop_as_client_client_details', null );
				}
			}

			/**
			 * Note in the staff member's session that it now holds a client's details.
			 * Set on every checkout update made while shopping as a customer, cleared by shop_as_client_restore_session_customer().
			 */
			function shop_as_client_mark_session_customer() {
				if ( is_user_logged_in() && function_exists( 'WC' ) && WC()->session && shop_as_client_can_checkout() ) {
					WC()->session->set( 'shop_as_client_client_details', 'yes' );
				}
			}

			/**
			 * Classic checkout: an order review update made while shopping as a customer puts the client's details in the session.
			 *
			 * @param string $post_data The checkout form data, URL-encoded.
			 */
			function shop_as_client_woocommerce_checkout_update_order_review( $post_data ) {
				$data = array();
				wp_parse_str( (string) $post_data, $data );
				if ( isset( $data['billing_shop_as_client'] ) && 'yes' === $data['billing_shop_as_client'] ) {
					shop_as_client_mark_session_customer();
				}
			}
			add_action( 'woocommerce_checkout_update_order_review', 'shop_as_client_woocommerce_checkout_update_order_review' );

			/**
			 * A checkout left without placing the order: the next time the checkout is opened, the staff member starts again from their own details.
			 */
			function shop_as_client_restore_session_customer_on_checkout() {
				if ( ! function_exists( 'WC' ) || ! WC()->session || is_wc_endpoint_url() || ! shop_as_client_is_checkout() ) {
					return;
				}
				if ( 'yes' === WC()->session->get( 'shop_as_client_client_details' ) ) {
					shop_as_client_restore_session_customer();
				}
			}
			add_action( 'template_redirect', 'shop_as_client_restore_session_customer_on_checkout' );

			/**
			 * Information on the order edit screen
			 *
			 * @param WC_Order $order The order.
			 */
			/**
			 * Render the Shop as Customer metabox content.
			 *
			 * @param WP_Post|WC_Order $post_or_order Post object (posts mode) or order object (HPOS mode).
			 */
			function shop_as_client_order_metabox( $post_or_order ) {
				$order = $post_or_order instanceof \WP_Post ? wc_get_order( $post_or_order->ID ) : $post_or_order;
				if ( ! $order ) {
					return;
				}
				$shop_as_client = shop_as_client_get_order_status( $order );
				?>
				<p>
					<strong><?php esc_html_e( 'Shop as customer', 'shop-as-client' ); ?>:</strong>
					<br>
					<?php $shop_as_client ? esc_html_e( 'Yes', 'shop-as-client' ) : esc_html_e( 'No', 'shop-as-client' ); ?>
				</p>
				<?php
				// Nothing else to show for an order the customer placed themselves
				if ( ! $shop_as_client ) {
					return;
				}
				$user_id = $order->get_meta( '_billing_shop_as_client_handler_user_id' );
				if ( $user_id ) {
					?>
					<p>
						<strong><?php esc_html_e( 'Order handled by', 'shop-as-client' ); ?>:</strong>
						<br>
						<?php
						$user = get_user_by( 'ID', $user_id );
						if ( $user ) {
							echo wp_kses_post(
								sprintf(
									// A screen-reader-only "(opens in a new tab)" note is
									// required (WCAG 3.2.5) since target="_blank" changes
									// context without warning otherwise.
									'<a href="%s" target="_blank">%s<span class="screen-reader-text">%s</span></a>',
									esc_url( add_query_arg( 'user_id', $user_id, admin_url( 'user-edit.php' ) ) ),
									sprintf(
										'%s (%s)',
										$user->display_name,
										$user->nickname
									),
									/* translators: hidden text appended to a link that opens in a new browser tab */
									esc_html__( ' (opens in a new tab)', 'shop-as-client' )
								)
							);
						} else {
							echo esc_html(
								sprintf(
									/* translators: %d: user id */
									__( 'User %d', 'shop-as-client' ),
									$user_id
								)
							);
						}
						do_action( 'shop_as_client_after_order_handler', $order, $user_id );
						?>
					</p>
					<?php
				}
				if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
					$checkout = $order->get_meta( '_billing_shop_as_client_checkout' );
					?>
					<p>
						<strong><?php esc_html_e( 'Checkout', 'shop-as-client' ); ?>:</strong>
						<br>
						<?php echo esc_html( $checkout ); ?>
					</p>
					<?php
				}
				do_action( 'shop_as_client_after_order_details', $order );
			}
			add_action(
				'add_meta_boxes',
				function () {
					foreach ( array( 'shop_order', 'woocommerce_page_wc-orders' ) as $screen ) {
						add_meta_box(
							'shop-as-client',
							__( 'Shop as Customer', 'shop-as-client' ),
							'shop_as_client_order_metabox',
							$screen,
							'side',
							'default'
						);
					}
				}
			);

			/**
			 * Thank you page warning - https://github.com/woocommerce/woocommerce/pull/38983/
			 *
			 * @param string|null $tag                   The shortcode tag, used to detect the checkout shortcode. Ignored when $is_checkout_shortcode is set.
			 * @param bool|null   $is_checkout_shortcode Pass true when the caller already knows this is the checkout (e.g. the woocommerce/classic-shortcode block).
			 */
			function shop_as_client_is_our_checkout_order_received( $tag = null, $is_checkout_shortcode = null ) {
				if ( is_null( $is_checkout_shortcode ) ) {
					$is_checkout_shortcode = ( $tag === apply_filters( 'woocommerce_checkout_shortcode_tag', 'woocommerce_checkout' ) );
				}
				if ( $is_checkout_shortcode && is_order_received_page() && shop_as_client_can_checkout() ) {
					global $wp;
					if ( isset( $wp->query_vars['order-received'] ) && intval( $wp->query_vars['order-received'] ) > 0 ) {
						$order = wc_get_order( $wp->query_vars['order-received'] );
						if ( $order ) {
							$key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
							if ( hash_equals( $order->get_order_key(), $key ) ) {
								$order_customer_id = $order->get_customer_id();
								if ( $order_customer_id && get_current_user_id() !== $order_customer_id ) {
									// We're pretty sure there's no access right now, so we need also to make sure it's a shop as customer order and the handler is logged in
									if ( $order->get_meta( '_billing_shop_as_client' ) === 'yes' && intval( $order->get_meta( '_billing_shop_as_client_handler_user_id' ) ) === intval( get_current_user_id() ) ) {
										// We dealt with the order
										return $order;
									}
								}
							}
						}
					}
				}
				return false;
			}
			add_filter( 'do_shortcode_tag', 'shop_as_client_checkout_order_received', 10, 2 );
			add_filter( 'render_block_woocommerce/classic-shortcode', 'shop_as_client_checkout_order_received_block', 10, 2 );

			/**
			 * Markup for the "Order received" notice shown to the order handler
			 * when WooCommerce 7.8.1+ hides the order details from non-owners.
			 */
			function shop_as_client_checkout_order_received_notice_html() {
				ob_start();
				?>
				<div class="woocommerce-error">
					<a href="<?php echo esc_url( SHOPASCLIENT_PRO_OUT_LINK ); ?>" class="button wc-forward" target="_blank">
						<?php esc_html_e( 'Get the PRO add-on to fix this', 'shop-as-client' ); ?>
					</a>
					<?php echo wp_kses_post( __( '<strong>Shop as customer</strong><br/>Since WooCommerce 7.8.1 only the order owner/customer is able to see the "Order received" details.', 'shop-as-client' ) ); ?>
				</div>
				<?php
				return ob_get_clean();
			}

			/**
			 * Filters the [woocommerce_checkout] shortcode output, on the
			 * "Order received" page, to prepend the notice from
			 * shop_as_client_checkout_order_received_notice_html() when the
			 * current user is the order's handler but not its owner.
			 *
			 * @param string $output Shortcode output.
			 * @param string $tag    Shortcode tag.
			 * @return string Filtered shortcode output.
			 */
			function shop_as_client_checkout_order_received( $output, $tag ) {
				$order = shop_as_client_is_our_checkout_order_received( $tag );
				if ( $order ) {
					$output = shop_as_client_checkout_order_received_notice_html() . $output;
				}
				return $output;
			}

			/**
			 * Same notice as shop_as_client_checkout_order_received(), but for
			 * Checkout pages built with the woocommerce/classic-shortcode block,
			 * which renders WC_Shortcode_Checkout::output() directly and never
			 * fires do_shortcode_tag.
			 *
			 * @param string $block_content Rendered block HTML.
			 * @param array  $block         Parsed block, including attrs.
			 */
			function shop_as_client_checkout_order_received_block( $block_content, $block ) {
				if ( isset( $block['attrs']['shortcode'] ) && 'checkout' === $block['attrs']['shortcode'] ) {
					$order = shop_as_client_is_our_checkout_order_received( null, true );
					if ( $order ) {
						$block_content = shop_as_client_checkout_order_received_notice_html() . $block_content;
					}
				}
				return $block_content;
			}

			/* Simple Order Approval nag */
			add_action(
				'admin_init',
				function () {
					if (
						// Not for PRO add-on users
						( ! class_exists( 'Shop_As_Client_Pro' ) )
						&&
						// Not for users that already have the nag loaded for any reason
						( ! defined( 'PTWOO_SIMPLE_ORDER_APPROVAL_NAG' ) )
						&&
						// Not for users that already have the advertised plugin
						( ! class_exists( '\PTWooPlugins\SWOA\SWOA' ) )
						&&
						// Check if dismissed by this user in the last 365 days
						( intval( get_user_meta( get_current_user_id(), 'ptwoo_simple_order_approval_nag_dismiss_until', true ) ) < time() )
						&&
						// Check if 90-day dismissal is active - Legacy support
						empty( get_transient( 'ptwoo_simple_order_approval_nag' ) )
						// Removed by filter
						&&
						apply_filters( 'shop_as_client_ptwoo_simple_order_approval_nag', true )
					) {
						define( 'PTWOO_SIMPLE_ORDER_APPROVAL_NAG', true );
						require_once 'simple_order_approval_nag/simple_order_approval_nag.php';
					}
				}
			);
		} else {
			/**
			 * WooCommerce missing or older than required: nothing above runs, so say why
			 */
			add_action(
				'admin_notices',
				function () {
					if ( ! current_user_can( 'activate_plugins' ) ) {
						return;
					}
					echo wp_kses_post(
						sprintf(
							'<div class="notice notice-error"><p>%s</p></div>',
							sprintf(
								/* translators: %s: WooCommerce version */
								__( '<strong>Shop as Customer for WooCommerce</strong> requires <strong>WooCommerce %s</strong> or above.', 'shop-as-client' ),
								SHOPASCLIENT_REQUIRED_WC
							)
						)
					);
				}
			);
		}
	},
	6
);

/* HPOS & Blocks Checkout Compatible */
add_action(
	'before_woocommerce_init',
	function () {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
	}
);

/**
 * On activation, set a transient so we can redirect to the settings page.
 * Only when this plugin alone is activated in wp-admin: never with WP-CLI, the REST API or a bulk activation.
 */
function shop_as_client_activation() {
	if (
		( defined( 'WP_CLI' ) && WP_CLI )
		|| ! is_admin()
		|| isset( $_REQUEST['checked'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	) {
		return;
	}
	set_transient( 'shop_as_client_activation_redirect_' . get_current_user_id(), true, 30 );
}
register_activation_hook( __FILE__, 'shop_as_client_activation' );

/**
 * Redirect to the settings page after single (non-bulk) activation.
 */
function shop_as_client_activation_redirect() {
	// WP-CLI also fires admin_init, for its plugin commands, and the redirect would end the command. Do not redirect during AJAX requests either.
	if ( wp_doing_ajax() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
		return;
	}
	$transient_key = 'shop_as_client_activation_redirect_' . get_current_user_id();
	if ( get_transient( $transient_key ) ) {
		delete_transient( $transient_key );
		// Do not redirect on bulk activation.
		if ( ! isset( $_GET['activate-multi'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			wp_safe_redirect( admin_url( 'admin.php?page=wc-settings&tab=account&section=shop_as_client' ) );
			exit;
		}
	}
}
add_action( 'admin_init', 'shop_as_client_activation_redirect' );

/* If you're reading this you must know what you're doing ;-) Greetings from sunny Portugal! */
