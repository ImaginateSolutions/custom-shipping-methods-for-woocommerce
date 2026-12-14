<?php
/**
 * Build an allowlisted usage snapshot from WooCommerce settings.
 *
 * @package csm
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Alg_CSM_Usage_Report {

	public static function snapshot( $installation_id, $edition, $version ) {
		global $wp_version;

		$features  = array();
		$providers = array();
		$methods   = self::enabled_methods();
		$is_pro    = 'pro' === $edition;

		foreach ( $methods as $instance_id ) {
			$settings = (array) get_option( 'woocommerce_alg_wc_shipping_' . $instance_id . '_settings', array() );
			foreach ( array( 'cost' => 'cart_value', 'qty' => 'quantity', 'weight' => 'weight', 'volume' => 'volume' ) as $limit => $feature ) {
				if ( self::has_limits( $settings, $limit ) ) {
					$features[ $feature ] = true;
				}
			}
			foreach ( array( 'incl_product', 'excl_product', 'incl_product_cat', 'excl_product_cat', 'incl_product_tag', 'excl_product_tag' ) as $key ) {
				if ( ! empty( $settings[ $key ] ) ) {
					$features['product_filters'] = true;
					break;
				}
			}
			foreach ( $settings as $key => $formula ) {
				if ( 'cost' === $key || 'no_class_cost' === $key || 0 === strpos( $key, 'class_cost_' ) || ( $is_pro && 'distance_calculation' === $key && self::has_limits( $settings, 'distance' ) ) ) {
					self::scan_formula( $formula, $is_pro, $features, $providers );
				}
			}
		}

		$count  = count( $methods );
		$names  = array_keys( $features );
		$active = array_keys( $providers );
		sort( $names );

		return array(
			'schema'              => 1,
			'installation_id'     => $installation_id,
			'edition'             => $edition,
			'plugin_version'      => $version,
			'wordpress_version'   => self::major_minor( $wp_version ),
			'woocommerce_version' => self::major_minor( WC_VERSION ),
			'php_version'         => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION,
			'details'             => array(
				'checkout'           => self::checkout_type(),
				'method_count'       => $count < 2 ? (string) $count : ( $count <= 5 ? '2-5' : '6+' ),
				'features'           => $names,
				'distance_provider'  => count( $active ) > 1 ? 'both' : ( $active[0] ?? 'none' ),
			),
		);
	}

	private static function enabled_methods() {
		if ( 'yes' !== get_option( 'alg_wc_custom_shipping_methods_plugin_enabled', 'yes' ) ) {
			return array();
		}

		$store      = WC_Data_Store::load( 'shipping-zone' );
		$zone_ids   = wp_list_pluck( (array) $store->get_zones(), 'zone_id' );
		$zone_ids[] = 0; // Locations outside other configured zones.
		$methods    = array();

		foreach ( $zone_ids as $zone_id ) {
			foreach ( (array) $store->get_methods( (int) $zone_id, true ) as $method ) {
				if ( 'alg_wc_shipping' === $method->method_id ) {
					$methods[] = (int) $method->instance_id;
				}
			}
		}
		return $methods;
	}

	private static function scan_formula( $formula, $pro, &$features, &$providers ) {
		if ( ! is_string( $formula ) || false === strpos( $formula, '[' ) ) {
			return;
		}

		$shortcodes = array( 'qty' => 'quantity', 'cost' => 'cart_value', 'weight' => 'weight', 'volume' => 'volume' );
		$tags       = array_merge( array_keys( $shortcodes ), $pro ? array( 'costs_table', 'distance', 'routes_distance' ) : array() );
		preg_match_all( '/' . get_shortcode_regex( $tags ) . '/', $formula, $matches, PREG_SET_ORDER );

		foreach ( $matches as $match ) {
			if ( '[' === $match[1] && ']' === $match[6] ) {
				continue;
			}
			$property = $match[2];
			if ( 'costs_table' === $property ) {
				$features['cost_table'] = true;
				$attributes = shortcode_parse_atts( $match[3] );
				$property   = $attributes['prop'] ?? '';
			}
			if ( isset( $shortcodes[ $property ] ) ) {
				$features[ $shortcodes[ $property ] ] = true;
			} elseif ( 'distance' === $property || 'routes_distance' === $property ) {
				$features['distance'] = true;
				$providers[ 'distance' === $property ? 'distance_matrix' : 'routes' ] = true;
			}
		}
	}

	private static function has_limits( $settings, $property ) {
		$min = $settings[ 'min_' . $property ] ?? '';
		$max = $settings[ 'max_' . $property ] ?? '';
		return ( is_numeric( $min ) && 0 != $min ) || ( is_numeric( $max ) && 0 != $max );
	}

	private static function checkout_type() {
		$page_id = wc_get_page_id( 'checkout' );
		$post    = $page_id > 0 ? get_post( $page_id ) : null;
		if ( ! $post ) {
			return 'unknown';
		}
		if ( function_exists( 'has_block' ) && has_block( 'woocommerce/checkout', $post ) ) {
			return 'blocks';
		}
		return has_shortcode( $post->post_content, 'woocommerce_checkout' ) ? 'classic' : 'unknown';
	}

	private static function major_minor( $version ) {
		return preg_match( '/^[0-9]+\.[0-9]+/', (string) $version, $matches ) ? $matches[0] : 'unknown';
	}
}
