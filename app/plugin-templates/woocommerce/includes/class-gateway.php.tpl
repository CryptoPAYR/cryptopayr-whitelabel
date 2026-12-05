<?php
/**
 * {{BRAND}} payment gateway: creates a payment through the {{BRAND}} API,
 * sends the buyer to the hosted checkout, and completes the order from the
 * signed webhook (HMAC-SHA256 of the body with your API key).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WC_Gateway_{{CLASS}} extends WC_Payment_Gateway {

	/** @var string */
	protected $api_key;
	public $complete_underpaid = false;

	public function __construct() {
		$this->id                 = '{{ID}}';
		$this->method_title       = '{{BRAND_PHP}}';
		$this->method_description = __( 'Accept cryptocurrency: the buyer pays on a secure hosted checkout and the order completes automatically.', '{{SLUG}}-woocommerce' );
		$this->has_fields         = false;
		$this->supports           = array( 'products' );

		$this->init_form_fields();
		$this->init_settings();

		$this->title       = $this->get_option( 'title' );
		$this->description = $this->get_option( 'description' );
		$this->api_key     = trim( (string) $this->get_option( 'api_key' ) );
		$this->complete_underpaid = 'yes' === $this->get_option( 'complete_underpaid', 'no' );

		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
		add_action( 'woocommerce_api_{{ID}}', array( $this, 'handle_webhook' ) );
	}

	public function init_form_fields() {
		$this->form_fields = array(
			'enabled'     => array(
				'title'   => __( 'Enable', '{{SLUG}}-woocommerce' ),
				'type'    => 'checkbox',
				'label'   => __( 'Accept cryptocurrency payments', '{{SLUG}}-woocommerce' ),
				'default' => 'yes',
			),
			'title'       => array(
				'title'   => __( 'Title', '{{SLUG}}-woocommerce' ),
				'type'    => 'text',
				'default' => __( 'Cryptocurrency', '{{SLUG}}-woocommerce' ),
			),
			'description' => array(
				'title'   => __( 'Description', '{{SLUG}}-woocommerce' ),
				'type'    => 'textarea',
				'default' => __( 'Pay with Bitcoin, Ethereum, USDT, USDC and more.', '{{SLUG}}-woocommerce' ),
			),
			'api_key'     => array(
				'title'       => __( 'API key', '{{SLUG}}-woocommerce' ),
				'type'        => 'password',
				'description' => sprintf(
					/* translators: %s: dashboard URL */
					__( 'Your wl_live_ key from %s — or a wl_test_ key to try everything without real money.', '{{SLUG}}-woocommerce' ),
					'<a href="{{BASE}}/portal/developers" target="_blank" rel="noopener">{{BASE}}/portal/developers</a>'
				),
			),
			'complete_underpaid' => array(
				'title'       => __( 'Underpaid orders', '{{SLUG}}-woocommerce' ),
				'type'        => 'checkbox',
				'label'       => __( 'Complete orders paid short', '{{SLUG}}-woocommerce' ),
				'default'     => 'no',
				'description' => __( 'Off: a short payment puts the order on hold with the amount received in a note, so nothing ships until you decide. On: the order completes as if paid in full.', '{{SLUG}}-woocommerce' ),
			),
		);
	}

	public function is_available() {
		return parent::is_available() && '' !== $this->api_key;
	}

	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return array( 'result' => 'failure' );
		}

		$response = wp_remote_post(
			{{CONST}}_API_BASE . '/api/v1/payment/create',
			array(
				'timeout' => 30,
				'headers' => array(
					'Authorization'   => 'Bearer ' . $this->api_key,
					'Content-Type'    => 'application/json',
					'Accept'          => 'application/json',
					'Idempotency-Key' => 'wc-' . $order->get_id() . '-' . $order->get_order_key(),
				),
				'body'    => wp_json_encode(
					array(
						'amount'         => (float) $order->get_total(),
						'currency'       => $order->get_currency(),
						'order_id'       => (string) $order->get_order_number(),
						'description'    => sprintf( /* translators: %s: order number */ __( 'Order %s', '{{SLUG}}-woocommerce' ), $order->get_order_number() ),
						'customer_email' => (string) $order->get_billing_email(),
						'metadata'       => (string) $order->get_id(),
						'success_url'    => $this->get_return_url( $order ),
						'cancel_url'     => $order->get_cancel_order_url_raw(),
						'webhook_url'    => WC()->api_request_url( '{{ID}}' ),
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			wc_add_notice( __( 'Could not reach the payment service. Please try again.', '{{SLUG}}-woocommerce' ), 'error' );
			return array( 'result' => 'failure' );
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( empty( $data['data']['checkout_url'] ) ) {
			$msg = ! empty( $data['error'] ) ? $data['error'] : __( 'Could not start the crypto checkout. Please try again.', '{{SLUG}}-woocommerce' );
			wc_add_notice( $msg, 'error' );
			return array( 'result' => 'failure' );
		}

		$order->update_meta_data( '_{{ID}}_payment_id', sanitize_text_field( $data['data']['id'] ) );
		$order->update_status( 'pending', __( 'Awaiting crypto payment.', '{{SLUG}}-woocommerce' ) );
		$order->save();

		return array(
			'result'   => 'success',
			'redirect' => esc_url_raw( $data['data']['checkout_url'] ),
		);
	}

	/**
	 * Signed webhook: X-Webhook-Signature = HMAC-SHA256(raw body, API key).
	 * Test payments are signed with the test key, so they only verify against a
	 * store configured with that test key.
	 */
	public function handle_webhook() {
		$raw = file_get_contents( 'php://input' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$sig = isset( $_SERVER['HTTP_X_WEBHOOK_SIGNATURE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_WEBHOOK_SIGNATURE'] ) ) : '';

		if ( '' === $sig || '' === $this->api_key || ! hash_equals( hash_hmac( 'sha256', (string) $raw, $this->api_key ), $sig ) ) {
			status_header( 400 );
			exit( 'bad signature' );
		}

		$event    = json_decode( (string) $raw, true );
		$order_id = isset( $event['metadata'] ) ? absint( $event['metadata'] ) : 0;
		$order    = $order_id ? wc_get_order( $order_id ) : false;
		$status   = strtoupper( (string) ( $event['status'] ?? '' ) );
		$pid      = sanitize_text_field( (string) ( $event['id'] ?? '' ) );

		if ( $order && $order->get_payment_method() === $this->id ) {
			if ( 'COMPLETED' === $status && ! $order->is_paid() ) {
				$amount_ok   = isset( $event['amount'] ) && abs( (float) $event['amount'] - (float) $order->get_total() ) < 0.01;
				$currency_ok = isset( $event['currency'] ) && strtoupper( (string) $event['currency'] ) === strtoupper( $order->get_currency() );
				// A payment accepted short still arrives as COMPLETED with `amount` = the
				// order total; `underpaid` / `amount_paid` say what really arrived.
				$underpaid = ! empty( $event['underpaid'] ) && filter_var( $event['underpaid'], FILTER_VALIDATE_BOOLEAN );
				$paid      = isset( $event['amount_paid'] ) ? (float) $event['amount_paid'] : (float) $order->get_total();
				if ( $amount_ok && $currency_ok && $underpaid && ! $this->complete_underpaid ) {
					if ( $order->get_meta( '_wl_underpaid_id' ) !== $pid ) {
						$order->update_meta_data( '_wl_underpaid_id', $pid );
						$order->update_meta_data( '_wl_amount_paid', wc_format_decimal( $paid, 2 ) );
						$order->save();
						/* translators: 1: amount received 2: order total 3: currency 4: payment id */
						$order->update_status( 'on-hold', sprintf( __( 'Paid short: received %1$s of %2$s %3$s (%4$s). Not completed: collect the rest or refund, then complete the order yourself.', '{{SLUG}}-woocommerce' ), wc_format_decimal( $paid, 2 ), wc_format_decimal( $order->get_total(), 2 ), $order->get_currency(), $pid ) );
					}
				} elseif ( $amount_ok && $currency_ok ) {
					$order->payment_complete( $pid );
					if ( $underpaid ) {
						/* translators: 1: amount received 2: order total 3: currency */
						$order->add_order_note( sprintf( __( 'Paid short: received %1$s of %2$s %3$s.', '{{SLUG}}-woocommerce' ), wc_format_decimal( $paid, 2 ), wc_format_decimal( $order->get_total(), 2 ), $order->get_currency() ) );
					}
					$order->add_order_note( sprintf( /* translators: 1: payment id 2: coin */ __( 'Crypto payment confirmed (%1$s, paid in %2$s).', '{{SLUG}}-woocommerce' ), $pid, (string) ( $event['coin'] ?? '' ) ) . ( ! empty( $event['test'] ) ? ' [TEST]' : '' ) );
				} else {
					$order->add_order_note( __( 'Webhook ignored: amount or currency does not match the order.', '{{SLUG}}-woocommerce' ) );
				}
			} elseif ( in_array( $status, array( 'EXPIRED', 'CANCELLED' ), true ) && $order->has_status( 'pending' ) ) {
				$order->add_order_note( sprintf( /* translators: %s: status */ __( 'Crypto payment %s.', '{{SLUG}}-woocommerce' ), strtolower( $status ) ) );
			}
		}

		status_header( 200 );
		exit( 'OK' );
	}
}
