<?php
defined( 'ABSPATH' ) || exit;

final class WC_DrorPay_Webhook_Handler {
	const MAX_TIMESTAMP_AGE = 300;

	public static function handle( WP_REST_Request $request ) {
		$settings = get_option( 'woocommerce_drorpay_settings', array() );
		$secret = isset( $settings['webhook_secret'] ) ? trim( (string) $settings['webhook_secret'] ) : '';
		$debug = isset( $settings['debug_log'] ) && 'yes' === $settings['debug_log'];
		$event = trim( (string) $request->get_header( 'x-dror-event' ) );
		$timestamp = trim( (string) $request->get_header( 'x-dror-timestamp' ) );
		$signature = trim( (string) $request->get_header( 'x-dror-signature' ) );
		$raw_body = (string) $request->get_body();

		if ( $debug ) WC_DrorPay_Logger::log( 'Webhook recibido.', 'info', array( 'event' => $event, 'timestamp' => $timestamp, 'body_bytes' => strlen( $raw_body ) ) );
		if ( ! $event || ! $secret || ! $timestamp || ! $signature ) return new WP_REST_Response( array( 'error' => 'Missing signature headers' ), 401 );
		if ( ! self::is_recent_timestamp( $timestamp ) ) return new WP_REST_Response( array( 'error' => 'Stale timestamp' ), 401 );

		$clean = strtolower( preg_replace( '/^(sha256=|v1=)/i', '', $signature ) );
		// DrorPay documenta que firma el sello y el cuerpo juntos, sin separador.
		$valid = hash_equals( hash_hmac( 'sha256', $timestamp . $raw_body, $secret ), $clean );
		if ( ! $valid ) return new WP_REST_Response( array( 'error' => 'Invalid signature' ), 401 );

		$data = json_decode( $raw_body, true );
		if ( ! is_array( $data ) ) return new WP_REST_Response( array( 'error' => 'Invalid JSON' ), 400 );
		if ( ! empty( $data['evento'] ) && $event !== sanitize_text_field( $data['evento'] ) ) return new WP_REST_Response( array( 'error' => 'Event mismatch' ), 400 );
		if ( empty( $data['orden_externa'] ) ) return new WP_REST_Response( array( 'ok' => true, 'ignored' => 'panel_order' ), 200 );
		if ( ! is_scalar( $data['orden_externa'] ) || ! preg_match( '/^\d+$/', (string) $data['orden_externa'] ) ) return new WP_REST_Response( array( 'error' => 'Invalid external order' ), 422 );

		$order = wc_get_order( (int) $data['orden_externa'] );
		if ( ! $order ) return new WP_REST_Response( array( 'error' => 'Order not found' ), 404 );
		$lock = self::acquire_lock( $order->get_id() );
		if ( ! $lock ) return new WP_REST_Response( array( 'ok' => true, 'duplicate' => 'processing' ), 200 );
		try { return self::process( $order, $event, $data, $timestamp, $raw_body ); } finally { self::release_lock( $order->get_id(), $lock ); }
	}

	private static function process( WC_Order $order, $event, array $data, $timestamp, $raw_body ) {
		$key = hash( 'sha256', $timestamp . '|' . $raw_body );
		$events = $order->get_meta( '_drorpay_webhook_events', true );
		$events = is_array( $events ) ? $events : array();
		if ( in_array( $key, $events, true ) ) return new WP_REST_Response( array( 'ok' => true, 'duplicate' => true ), 200 );

		$financial_event = in_array( $event, array( 'orden.pagada', 'orden.devuelta' ), true );
		if ( $financial_event && ( ! array_key_exists( 'monto', $data ) || ! array_key_exists( 'acreditado', $data ) || ! is_numeric( $data['monto'] ) || ! is_numeric( $data['acreditado'] ) ) ) return new WP_REST_Response( array( 'error' => 'Missing or invalid amount' ), 422 );
		if ( $financial_event && ( ! isset( $data['moneda'] ) || ! is_string( $data['moneda'] ) ) ) return new WP_REST_Response( array( 'error' => 'Missing currency' ), 422 );
		$expected = (float) wc_format_decimal( $order->get_total(), 2 );
		$monto = isset( $data['monto'] ) && is_numeric( $data['monto'] ) ? (float) $data['monto'] : null;
		$acreditado = isset( $data['acreditado'] ) && is_numeric( $data['acreditado'] ) ? (float) $data['acreditado'] : null;
		if ( null !== $monto && ( $monto < 0 || abs( $expected - $monto ) > 0.009 ) ) return new WP_REST_Response( array( 'error' => 'Amount mismatch' ), 422 );
		if ( null !== $acreditado && ( $acreditado < 0 || abs( $expected - $acreditado ) > 0.009 ) ) return new WP_REST_Response( array( 'error' => 'Credited amount mismatch' ), 422 );
		if ( null !== $monto && null !== $acreditado && abs( $monto - $acreditado ) > 0.009 ) return new WP_REST_Response( array( 'error' => 'Amount fields mismatch' ), 422 );
		if ( ! empty( $data['moneda'] ) && strtoupper( $order->get_currency() ) !== strtoupper( sanitize_text_field( $data['moneda'] ) ) ) return new WP_REST_Response( array( 'error' => 'Currency mismatch' ), 422 );

		$ref = ! empty( $data['ref'] ) ? sanitize_text_field( $data['ref'] ) : (string) $order->get_meta( '_drorpay_ref', true );
		$stored_ref = (string) $order->get_meta( '_drorpay_ref', true );
		if ( $financial_event && ! $ref ) return new WP_REST_Response( array( 'error' => 'Missing transaction reference' ), 422 );
		if ( $stored_ref && $ref && ! hash_equals( $stored_ref, $ref ) ) return new WP_REST_Response( array( 'error' => 'Transaction reference mismatch' ), 422 );
		if ( $ref ) $order->update_meta_data( '_drorpay_ref', $ref );
		switch ( $event ) {
			case 'orden.pagada':
				if ( ! $order->is_paid() && ! $order->has_status( 'refunded' ) ) { $order->payment_complete( $ref ); $order->add_order_note( 'DrorPay: pago confirmado mediante orden.pagada.' ); }
				break;
			case 'orden.en_revision':
				if ( ! $order->is_paid() && ! $order->has_status( 'refunded' ) ) $order->update_status( 'on-hold', 'DrorPay: pago en revisión.' );
				break;
			case 'orden.devuelta':
				if ( $order->is_paid() && ! $order->has_status( 'refunded' ) ) {
					$order->update_meta_data( '_drorpay_refunded_amount', (string) $monto );
					$order->update_status( 'refunded', 'DrorPay: pago revertido. Importe: ' . wc_price( $monto, array( 'currency' => $order->get_currency() ) ) );
				}
				break;
			case 'orden.vencida':
				if ( ! $order->is_paid() && $order->has_status( array( 'pending', 'on-hold' ) ) ) $order->update_status( 'cancelled', 'DrorPay: orden vencida sin pago.' );
				break;
			default: $order->add_order_note( 'DrorPay evento recibido: ' . sanitize_text_field( $event ) );
		}
		$events[] = $key;
		$order->update_meta_data( '_drorpay_webhook_events', array_slice( array_unique( $events ), -20 ) );
		$order->save();
		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}

	private static function acquire_lock( $order_id ) {
		$key = '_wc_drorpay_webhook_lock_' . absint( $order_id );
		$token = wp_generate_uuid4();
		$existing = get_option( $key, false );
		if ( is_array( $existing ) && ! empty( $existing['created'] ) && ( time() - (int) $existing['created'] ) > 120 ) delete_option( $key );
		return add_option( $key, array( 'token' => $token, 'created' => time() ), '', false ) ? $token : false;
	}

	private static function release_lock( $order_id, $token ) {
		$key = '_wc_drorpay_webhook_lock_' . absint( $order_id );
		$lock = get_option( $key, array() );
		if ( is_array( $lock ) && isset( $lock['token'] ) && hash_equals( (string) $lock['token'], (string) $token ) ) delete_option( $key );
	}

	private static function is_recent_timestamp( $timestamp ) {
		$time = ctype_digit( $timestamp ) ? (int) $timestamp : strtotime( $timestamp );
		return $time && abs( time() - $time ) <= self::MAX_TIMESTAMP_AGE;
	}
}

