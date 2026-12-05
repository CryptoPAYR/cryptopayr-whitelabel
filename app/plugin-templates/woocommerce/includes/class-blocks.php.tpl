<?php
/**
 * Registers the gateway with the block-based Cart/Checkout.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

final class {{CLASS}}_Blocks_Support extends AbstractPaymentMethodType {

	protected $name = '{{ID}}';

	public function initialize() {
		$this->settings = get_option( 'woocommerce_{{ID}}_settings', array() );
	}

	public function is_active() {
		return ! empty( $this->settings['enabled'] ) && 'yes' === $this->settings['enabled'] && ! empty( $this->settings['api_key'] );
	}

	public function get_payment_method_script_handles() {
		wp_register_script(
			'{{SLUG}}-blocks',
			plugins_url( 'assets/blocks.js', {{CONST}}_FILE ),
			array( 'wc-blocks-registry', 'wp-element', 'wp-html-entities', 'wc-settings' ),
			{{CONST}}_VERSION,
			true
		);
		return array( '{{SLUG}}-blocks' );
	}

	public function get_payment_method_data() {
		return array(
			'title'       => isset( $this->settings['title'] ) ? $this->settings['title'] : 'Cryptocurrency',
			'description' => isset( $this->settings['description'] ) ? $this->settings['description'] : '',
			'supports'    => array( 'products' ),
		);
	}
}
