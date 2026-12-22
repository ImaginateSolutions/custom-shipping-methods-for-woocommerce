<?php
/**
 * Shipping simulator admin screen.
 *
 * @package csm
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$countries = WC()->countries->get_shipping_countries();
$states    = WC()->countries->get_states( $destination['country'] );
?>
<div class="wrap woocommerce">
	<h1><?php esc_html_e( 'Shipping Simulator', 'custom-shipping-methods-for-woocommerce' ); ?></h1>
	<p><?php esc_html_e( 'Test your saved shipping methods with a sample customer cart and destination. No order is created and your shipping settings are not saved or changed.', 'custom-shipping-methods-for-woocommerce' ); ?></p>
	<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=wc-settings&tab=shipping' ) ); ?>"><?php esc_html_e( 'Manage shipping zones and methods', 'custom-shipping-methods-for-woocommerce' ); ?></a></p>
	<form method="post">
		<?php wp_nonce_field( self::PAGE ); ?>
		<h2><?php esc_html_e( 'Cart', 'custom-shipping-methods-for-woocommerce' ); ?></h2>
		<p class="description" style="max-width:960px">
			<strong><?php esc_html_e( 'Unit price override (optional)', 'custom-shipping-methods-for-woocommerce' ); ?></strong><br>
			<?php esc_html_e( 'Leave this field blank to use the current product price. Enter a different price per item to test shipping rules based on different cart totals, such as minimum or maximum cart costs and free shipping thresholds.', 'custom-shipping-methods-for-woocommerce' ); ?>
		</p>
		<p class="description" style="max-width:960px">
			<?php esc_html_e( 'For example, if a product costs 1,000, enter 500 to simulate a discounted price or 1,500 to simulate a higher price. This only affects the simulation. The actual product price remains unchanged.', 'custom-shipping-methods-for-woocommerce' ); ?><br>
			<?php esc_html_e( 'Price overrides follow your store’s tax-entry setting. The simulation assumes no coupons have been applied.', 'custom-shipping-methods-for-woocommerce' ); ?>
		</p>
		<table class="widefat striped" id="alg-csm-simulator-items" style="max-width:960px">
			<thead><tr>
				<th scope="col" style="width:46%"><?php esc_html_e( 'Product or variation', 'custom-shipping-methods-for-woocommerce' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Quantity', 'custom-shipping-methods-for-woocommerce' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Unit price override', 'custom-shipping-methods-for-woocommerce' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Action', 'custom-shipping-methods-for-woocommerce' ); ?></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $rows as $index => $row ) {
				$this->render_product_row( $row, $index );
			} ?>
			</tbody>
		</table>
		<template id="alg-csm-product-template">
			<?php $this->render_product_row( array( 'product_id' => 0, 'quantity' => '1', 'price' => '' ), '__INDEX__' ); ?>
		</template>
		<p><button type="button" class="button" id="alg-csm-add-product"><?php esc_html_e( 'Add product', 'custom-shipping-methods-for-woocommerce' ); ?></button></p>
		<h2><?php esc_html_e( 'Destination', 'custom-shipping-methods-for-woocommerce' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="alg-csm-country"><?php esc_html_e( 'Country', 'custom-shipping-methods-for-woocommerce' ); ?></label></th>
				<td><select name="country" id="alg-csm-country" class="regular-text" required>
					<option value=""><?php esc_html_e( 'Select a country', 'custom-shipping-methods-for-woocommerce' ); ?></option>
					<?php foreach ( $countries as $code => $name ) : ?>
						<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $destination['country'], $code ); ?>><?php echo esc_html( $name ); ?></option>
					<?php endforeach; ?>
				</select></td>
			</tr>
			<tr>
				<th scope="row"><label for="alg-csm-state"><?php esc_html_e( 'State / province', 'custom-shipping-methods-for-woocommerce' ); ?></label></th>
				<td id="alg-csm-state-field">
					<?php if ( is_array( $states ) && ! empty( $states ) ) : ?>
						<select name="state" id="alg-csm-state" class="regular-text">
							<option value=""><?php esc_html_e( 'Select a state', 'custom-shipping-methods-for-woocommerce' ); ?></option>
							<?php foreach ( $states as $code => $name ) : ?>
								<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $destination['state'], $code ); ?>><?php echo esc_html( $name ); ?></option>
							<?php endforeach; ?>
						</select>
					<?php else : ?>
						<input name="state" id="alg-csm-state" class="regular-text" value="<?php echo esc_attr( $destination['state'] ); ?>">
					<?php endif; ?>
				</td>
			</tr>
			<?php foreach ( array(
				'postcode'  => __( 'Postcode / ZIP', 'custom-shipping-methods-for-woocommerce' ),
				'city'      => __( 'City', 'custom-shipping-methods-for-woocommerce' ),
				'address_1' => __( 'Street address', 'custom-shipping-methods-for-woocommerce' ),
			) as $key => $label ) : ?>
				<tr><th scope="row"><label for="alg-csm-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
					<td><input type="text" id="alg-csm-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $destination[ $key ] ); ?>" class="regular-text"></td></tr>
			<?php endforeach; ?>
		</table>
		<?php submit_button( __( 'Simulate shipping', 'custom-shipping-methods-for-woocommerce' ), 'primary', 'alg_csm_simulate' ); ?>
	</form>

	<?php if ( is_wp_error( $result ) ) : ?>
		<div class="notice notice-error inline"><p><?php echo esc_html( $result->get_error_message() ); ?></p></div>
	<?php elseif ( is_array( $result ) ) : ?>
		<h2><?php esc_html_e( 'Simulation results', 'custom-shipping-methods-for-woocommerce' ); ?></h2>
		<p><?php
			printf(
				/* translators: 1: cart quantity, 2: price subtotal, 3: cart weight. */
				esc_html__( 'Cart: %1$s item(s), subtotal %2$s (excluding tax), weight %3$s.', 'custom-shipping-methods-for-woocommerce' ),
				esc_html( $result['quantity'] ),
				wp_kses_post( wc_price( $result['subtotal'] ) ),
				esc_html( wc_format_weight( $result['weight'] ) )
			);
		?></p>
		<?php if ( empty( $result['packages'] ) ) : ?>
			<div class="notice notice-warning inline"><p><?php esc_html_e( 'WooCommerce did not calculate a shipping package for this cart. Check the destination, product shipping requirements and enabled shipping methods.', 'custom-shipping-methods-for-woocommerce' ); ?></p></div>
		<?php endif; ?>
		<?php foreach ( $result['packages'] as $package ) :
			if ( ! is_array( $package ) || ! isset( $package['destination'] ) ) {
				continue;
			}
			$zone = WC_Shipping_Zones::get_zone_matching_package( $package );
			$rates = isset( $package['rates'] ) && is_array( $package['rates'] ) ? $package['rates'] : array();
			$visible_instances = array();
			?>
			<h3><?php
				/* translators: %s: matched shipping zone. */
				printf( esc_html__( 'Shipping zone: %s', 'custom-shipping-methods-for-woocommerce' ), esc_html( $zone->get_zone_name() ) );
			?></h3>
			<table class="widefat striped" style="max-width:960px">
				<thead><tr>
					<th><?php esc_html_e( 'Method', 'custom-shipping-methods-for-woocommerce' ); ?></th>
					<th><?php esc_html_e( 'Visibility', 'custom-shipping-methods-for-woocommerce' ); ?></th>
					<th><?php esc_html_e( 'Shipping cost', 'custom-shipping-methods-for-woocommerce' ); ?></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $rates as $rate ) :
					if ( ! $rate instanceof WC_Shipping_Rate ) {
						continue;
					}
					$visible_instances[ $rate->get_instance_id() ] = true;
					?>
					<tr>
						<td><?php echo esc_html( $rate->get_label() ); ?></td>
						<td><strong style="color:#008a20"><?php esc_html_e( 'Visible', 'custom-shipping-methods-for-woocommerce' ); ?></strong></td>
						<td><?php echo wp_kses_post( wc_price( (float) $rate->get_cost() ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				<?php foreach ( $zone->get_shipping_methods( false ) as $method ) :
					if ( 'alg_wc_shipping' !== $method->id || isset( $visible_instances[ $method->get_instance_id() ] ) ) {
						continue;
					}
					?>
					<tr>
						<td><?php echo esc_html( $method->get_title() ); ?></td>
						<td><?php echo esc_html( $method->is_enabled() ? __( 'Hidden for this scenario', 'custom-shipping-methods-for-woocommerce' ) : __( 'Disabled', 'custom-shipping-methods-for-woocommerce' ) ); ?></td>
						<td>&mdash;</td>
					</tr>
				<?php endforeach; ?>
				<?php if ( empty( $rates ) ) : ?>
					<tr><td colspan="3"><?php esc_html_e( 'No shipping rates are available for this package.', 'custom-shipping-methods-for-woocommerce' ); ?></td></tr>
				<?php endif; ?>
				</tbody>
			</table>
		<?php endforeach; ?>
		<p class="description"><?php esc_html_e( 'Shipping costs exclude shipping tax. Results use the guest-cart scenario above; customer-specific discounts, coupons and checkout-specific extensions may change the actual checkout results.', 'custom-shipping-methods-for-woocommerce' ); ?></p>
	<?php endif; ?>
</div>
