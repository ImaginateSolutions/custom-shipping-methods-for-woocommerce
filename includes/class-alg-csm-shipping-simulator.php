<?php
/**
 * Custom Shipping Methods for WooCommerce - Shipping Simulator.
 *
 * @package csm
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Alg_CSM_Shipping_Simulator {

	const PAGE = 'alg-csm-shipping-simulator';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_page' ), 60 );
	}

	public function register_page() {
		$hook = add_submenu_page(
			'woocommerce',
			__( 'Shipping Simulator', 'custom-shipping-methods-for-woocommerce' ),
			__( 'Shipping Simulator', 'custom-shipping-methods-for-woocommerce' ),
			'manage_woocommerce',
			self::PAGE,
			array( $this, 'render_page' )
		);

		if ( $hook ) {
			add_action( 'admin_enqueue_scripts', function ( $screen ) use ( $hook ) {
				if ( $screen === $hook ) {
					$this->enqueue_assets();
				}
			} );
		}
	}

	public function enqueue_assets() {
		wp_enqueue_style( 'woocommerce_admin_styles' );
		wp_enqueue_script(
			self::PAGE,
			alg_wc_custom_shipping_methods()->plugin_url() . '/includes/js/alg-csm-shipping-simulator.js',
			array( 'jquery', 'wc-enhanced-select' ),
			alg_wc_custom_shipping_methods()->version,
			true
		);
		wp_localize_script( self::PAGE, 'algCsmSimulator', array(
			'states'      => WC()->countries->get_states(),
			'chooseState' => __( 'Select a state', 'custom-shipping-methods-for-woocommerce' ),
		) );
	}

	/**
	 * Build and calculate a temporary guest cart without using the admin's saved cart or session.
	 *
	 * @param array $destination Test destination.
	 * @param array $rows Test product IDs, quantities and optional prices.
	 * @return array|WP_Error
	 */
	public function simulate( $destination, $rows ) {
		if ( ! wc_shipping_enabled() ) {
			return new WP_Error( 'shipping_disabled', __( 'Shipping is disabled in WooCommerce.', 'custom-shipping-methods-for-woocommerce' ) );
		}
		if ( ! array_key_exists( $destination['country'], WC()->countries->get_shipping_countries() ) ) {
			return new WP_Error( 'invalid_country', __( 'Select a valid shipping country.', 'custom-shipping-methods-for-woocommerce' ) );
		}
		$states = WC()->countries->get_states( $destination['country'] );
		if ( $states && ! isset( $states[ $destination['state'] ] ) ) {
			return new WP_Error( 'invalid_state', __( 'Select a valid state or province for the destination.', 'custom-shipping-methods-for-woocommerce' ) );
		}

		$contents = array();
		foreach ( $rows as $index => $row ) {
			if ( ! $row['product_id'] ) {
				continue;
			}
			$product = wc_get_product( $row['product_id'] );
			if ( ! $product || ! $product->is_purchasable() || $product->is_type( array( 'variable', 'grouped', 'external' ) ) || 'publish' !== $product->get_status() ) {
				return new WP_Error( 'invalid_product', __( 'Select a published, purchasable product or an individual variation.', 'custom-shipping-methods-for-woocommerce' ) );
			}
			$quantity = filter_var( $row['quantity'], FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
			if ( false === $quantity ) {
				return new WP_Error( 'invalid_quantity', __( 'Each selected product must have a positive whole-number quantity.', 'custom-shipping-methods-for-woocommerce' ) );
			}
			if ( '' !== $row['price'] ) {
				$price = str_replace( wc_get_price_decimal_separator(), '.', $row['price'] );
				if ( ! preg_match( '/^(?:\d+(?:\.\d*)?|\.\d+)$/D', $price ) || ! is_finite( (float) $price ) ) {
					return new WP_Error( 'invalid_price', __( 'Enter a valid non-negative unit price or leave it blank.', 'custom-shipping-methods-for-woocommerce' ) );
				}
				$product = clone $product;
				$product->set_price( wc_format_decimal( $price ) );
			}

			$key = 'simulation_' . $index;
			$contents[ $key ] = array(
				'key'          => $key,
				'product_id'   => $product->is_type( 'variation' ) ? $product->get_parent_id() : $product->get_id(),
				'variation_id' => $product->is_type( 'variation' ) ? $product->get_id() : 0,
				'variation'    => $product->is_type( 'variation' ) ? $product->get_variation_attributes() : array(),
				'quantity'     => $quantity,
				'data'         => $product,
			);
		}
		if ( empty( $contents ) ) {
			return new WP_Error( 'empty_cart', __( 'Add at least one product to simulate shipping.', 'custom-shipping-methods-for-woocommerce' ) );
		}

		$woocommerce      = WC();
		$original_session  = $woocommerce->session;
		$original_customer = $woocommerce->customer;
		$original_cart     = $woocommerce->cart;
		$guest_packages    = static function ( $packages ) {
			foreach ( $packages as &$package ) {
				$package['user']['ID'] = 0;
			}
			unset( $package );
			return $packages;
		};

		add_filter( 'woocommerce_cart_shipping_packages', $guest_packages, -100 );
		try {
			// WooCommerce loads these helpers on the storefront, but the simulator runs in wp-admin.
			// Load only the dependencies used by wc_load_cart(), without initializing a real customer session.
			require_once WC_ABSPATH . 'includes/wc-cart-functions.php';
			require_once WC_ABSPATH . 'includes/wc-notice-functions.php';

			// WC_Session's base implementation stores values only in memory.
			$woocommerce->session = new class extends WC_Session {};
			$woocommerce->customer = new WC_Customer( 0, false );
			$customer = $woocommerce->customer;
			$customer->set_billing_location( $destination['country'], $destination['state'], $destination['postcode'], $destination['city'] );
			$customer->set_shipping_location( $destination['country'], $destination['state'], $destination['postcode'], $destination['city'] );
			$customer->set_billing_address_1( $destination['address_1'] );
			$customer->set_shipping_address_1( $destination['address_1'] );
			$customer->set_calculated_shipping( true );

			// Avoid persistent cart, cookie and session hooks, including loading the admin's cart.
			$disable_cart_session = static function () {
				return false;
			};
			add_filter( 'woocommerce_cart_session_initialize', $disable_cart_session, PHP_INT_MAX );
			try {
				$woocommerce->cart = new class extends WC_Cart {
					public function get_cart() {
						return array_filter( $this->get_cart_contents() );
					}
				};
			} finally {
				remove_filter( 'woocommerce_cart_session_initialize', $disable_cart_session, PHP_INT_MAX );
			}
			$woocommerce->cart->set_cart_contents( $contents );
			$woocommerce->shipping()->reset_shipping();
			$woocommerce->cart->calculate_totals();
			$packages = $woocommerce->shipping()->get_packages();

			// Include the matching zone when WooCommerce skips calculation for physical items.
			if ( empty( $packages ) ) {
				$packages = array_filter( $woocommerce->cart->get_shipping_packages(), function ( $package ) {
					return ! empty( $package['contents'] );
				} );
			}

			return array(
				'packages' => is_array( $packages ) ? $packages : array(),
				'subtotal' => $woocommerce->cart->get_subtotal(),
				'quantity' => $woocommerce->cart->get_cart_contents_count(),
				'weight'   => $woocommerce->cart->get_cart_contents_weight(),
			);
		} catch ( Throwable $error ) {
			wc_get_logger()->error( $error->getMessage(), array( 'source' => self::PAGE ) );
			return new WP_Error( 'calculation_failed', __( 'WooCommerce could not calculate shipping for this scenario. See the Shipping Simulator log under WooCommerce > Status > Logs for details.', 'custom-shipping-methods-for-woocommerce' ) );
		} finally {
			remove_filter( 'woocommerce_cart_shipping_packages', $guest_packages, -100 );
			$woocommerce->shipping()->reset_shipping();
			$woocommerce->session  = $original_session;
			$woocommerce->customer = $original_customer;
			$woocommerce->cart     = $original_cart;
		}
	}

	/**
	 * Read a scalar scenario value without allowing array-shaped input.
	 */
	private function input( $data, $key, $default = '' ) {
		return isset( $data[ $key ] ) && is_scalar( $data[ $key ] ) ? sanitize_text_field( $data[ $key ] ) : $default;
	}

	public function render_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage WooCommerce.', 'custom-shipping-methods-for-woocommerce' ) );
		}
		$base = wc_get_base_location();
		$destination = array(
			'country'   => $base['country'],
			'state'     => $base['state'],
			'postcode'  => '',
			'city'      => '',
			'address_1' => '',
		);
		$rows = array( array( 'product_id' => 0, 'quantity' => '1', 'price' => '' ) );
		$result = null;

		if ( isset( $_POST['alg_csm_simulate'] ) ) {
			check_admin_referer( self::PAGE );
			$post = wp_unslash( $_POST );
			foreach ( $destination as $key => $value ) {
				$destination[ $key ] = $this->input( $post, $key );
			}
			$rows = array();
			if ( isset( $post['items'] ) && is_array( $post['items'] ) ) {
				foreach ( $post['items'] as $item ) {
					if ( is_array( $item ) ) {
						$rows[] = array(
							'product_id' => absint( $this->input( $item, 'product_id' ) ),
							'quantity'   => $this->input( $item, 'quantity' ),
							'price'      => $this->input( $item, 'price' ),
						);
					}
				}
			}
			$result = $this->simulate( $destination, $rows );
		}

		require __DIR__ . '/views/shipping-simulator.php';
	}

	/**
	 * Print a product row for the form and its add-product template.
	 */
	private function render_product_row( $row, $index ) {
		$product = $row['product_id'] ? wc_get_product( $row['product_id'] ) : false;
		?>
		<tr>
			<td><select class="wc-product-search" name="items[<?php echo esc_attr( $index ); ?>][product_id]" style="width:100%" aria-label="<?php esc_attr_e( 'Product', 'custom-shipping-methods-for-woocommerce' ); ?>" data-placeholder="<?php esc_attr_e( 'Search for a product or variation', 'custom-shipping-methods-for-woocommerce' ); ?>" data-allow_clear="true">
				<option value=""></option>
				<?php if ( $product ) : ?>
					<option value="<?php echo esc_attr( $product->get_id() ); ?>" selected><?php echo esc_html( $product->get_formatted_name() ); ?></option>
				<?php endif; ?>
			</select></td>
			<td><input type="number" name="items[<?php echo esc_attr( $index ); ?>][quantity]" min="1" step="1" value="<?php echo esc_attr( $row['quantity'] ); ?>" aria-label="<?php esc_attr_e( 'Quantity', 'custom-shipping-methods-for-woocommerce' ); ?>" class="small-text"></td>
			<td><input type="text" name="items[<?php echo esc_attr( $index ); ?>][price]" value="<?php echo esc_attr( $row['price'] ); ?>" aria-label="<?php esc_attr_e( 'Unit price override', 'custom-shipping-methods-for-woocommerce' ); ?>" placeholder="<?php esc_attr_e( 'Product price', 'custom-shipping-methods-for-woocommerce' ); ?>" class="regular-text"></td>
			<td><button type="button" class="button-link-delete alg-csm-remove-product"><?php esc_html_e( 'Remove', 'custom-shipping-methods-for-woocommerce' ); ?></button></td>
		</tr>
		<?php
	}
}
