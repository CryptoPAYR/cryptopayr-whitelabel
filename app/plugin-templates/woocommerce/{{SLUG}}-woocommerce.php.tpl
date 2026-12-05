<?php
/**
 * Plugin Name:       {{BRAND}} for WooCommerce
 * Plugin URI:        {{BASE}}
 * Description:       Accept Bitcoin, Ethereum, USDT and many more cryptocurrencies with {{BRAND}}. Hosted checkout, signed webhooks, classic and block checkout, HPOS compatible.
 * Version:           {{VERSION}}
 * Author:            {{BRAND}}
 * Author URI:        {{BASE}}
 * License:           GPLv2 or later
 * Text Domain:       {{SLUG}}-woocommerce
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 7.4
 * WC tested up to:   9.3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( '{{CONST}}_FILE', __FILE__ );
define( '{{CONST}}_VERSION', '{{VERSION}}' );
define( '{{CONST}}_API_BASE', '{{BASE}}' );

add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', {{CONST}}_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', {{CONST}}_FILE, true );
		}
	}
);

add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
			return;
		}
		require_once __DIR__ . '/includes/class-gateway.php';
		add_filter(
			'woocommerce_payment_gateways',
			function ( $gateways ) {
				$gateways[] = 'WC_Gateway_{{CLASS}}';
				return $gateways;
			}
		);
	},
	11
);

add_action(
	'woocommerce_blocks_loaded',
	function () {
		if ( ! class_exists( '\Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {
			return;
		}
		require_once __DIR__ . '/includes/class-blocks.php';
		add_action(
			'woocommerce_blocks_payment_method_type_registration',
			function ( $registry ) {
				$registry->register( new {{CLASS}}_Blocks_Support() );
			}
		);
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=checkout&section={{ID}}' ) ) . '">' . esc_html__( 'Settings', '{{SLUG}}-woocommerce' ) . '</a>' );
		return $links;
	}
);
