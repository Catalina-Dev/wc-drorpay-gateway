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
		if ( ! $secret || ! $timestamp || ! $signature ) return new WP_REST_Response( array( 'error' => 'Missing signature headers' ), 401 );
		if ( ! self::is_recent_timestamp( $timestamp ) ) return new WP_REST_Response( array( 'error' => 'Stale timestamp' ), 401 );

		$clean = strtolower( preg_replace( '/^(sha256=|v1=)/i', '', $signature ) );
		$valid = hash_equals( hash_hmac( 'sha256', $timestamp . $raw_body, $secret ), $clean ) || hash_equals( hash_hmac( 'sha256', $timestamp . '.' . $raw_body, $secret ), $clean );
		if ( ! $valid ) return new WP_REST_Response( array( 'error' => 'Invalid signature' ), 401 );

		$data = json_decode( $raw_body, true );
		if ( ! is_array( $data ) ) return new WP_REST_Response( array( 'error' => 'Invalid JSON' ), 400 );
		if ( ! empty( $data['evento'] ) && $event !== sanitize_text_field( $data['evento'] ) ) return new WP_REST_Response( array( 'error' => 'Event mismatch' ), 400 );
		if ( empty( $data['orden_externa'] ) ) return new WP_REST_Response( array( 'ok' => true, 'ignored' => 'panel_order' ), 200 );

		$order = wc_get_order( absint( $data['orden_externa'] ) );
		if ( ! $order ) return new WP_REST_Response( array( 'error' => 'Order not found' ), 404 );
		$lock = 'wc_drorpay_lock_' . $order->get_id();
		if ( ! wp_cache_add( $lock, 1, 'wc-drorpay', 30 ) ) return new WP_REST_Response( array( 'ok' => true, 'duplicate' => 'processing' ), 200 );
		try { return self::process( $order, $event, $data, $timestamp, $raw_body ); } finally { wp_cache_delete( $lock, 'wc-drorpay' ); }
	}

	private static function process( WC_Order $order, $event, array $data, $timestamp, $raw_body ) {
		$key = hash( 'sha256', $timestamp . '|' . $raw_body );
		$events = $order->get_meta( '_drorpay_webhook_events', true );
		$events = is_array( $events ) ? $events : array();
		if ( in_array( $key, $events, true ) ) return new WP_REST_Response( array( 'ok' => true, 'duplicate' => true ), 200 );

		$expected = (float) wc_format_decimal( $order->get_total(), 2 );
		$received = isset( $data['acreditado'] ) ? (float) $data['acreditado'] : ( isset( $data['monto'] ) ? (float) $data['monto'] : null );
		if ( null !== $received && abs( $expected - $received ) > 0.009 ) return new WP_REST_Response( array( 'error' => 'Amount mismatch' ), 422 );
		if ( ! empty( $data['moneda'] ) && strtoupper( $order->get_currency() ) !== strtoupper( sanitize_text_field( $data['moneda'] ) ) ) return new WP_REST_Response( array( 'error' => 'Currency mismatch' ), 422 );

		$ref = ! empty( $data['ref'] ) ? sanitize_text_field( $data['ref'] ) : (string) $order->get_meta( '_drorpay_ref', true );
		if ( $ref ) $order->update_meta_data( '_drorpay_ref', $ref );
		switch ( $event ) {
			case 'orden.pagada':
				if ( ! $order->is_paid() && ! $order->has_status( 'refunded' ) ) { $order->payment_complete( $ref ); $order->add_order_note( 'DrorPay: pago confirmado mediante orden.pagada.' ); }
				break;
			case 'orden.en_revision':
				if ( ! $order->is_paid() && ! $order->has_status( 'refunded' ) ) $order->update_status( 'on-hold', 'DrorPay: pago en revisión.' );
				break;
			case 'orden.devuelta':
				if ( $order->is_paid() && ! $order->has_status( 'refunded' ) ) $order->update_status( 'refunded', 'DrorPay: pago revertido.' );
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

	private static function is_recent_timestamp( $timestamp ) {
		$time = ctype_digit( $timestamp ) ? (int) $timestamp : strtotime( $timestamp );
		return $time && abs( time() - $time ) <= self::MAX_TIMESTAMP_AGE;
	}
}

