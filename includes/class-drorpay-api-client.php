<?php
defined( 'ABSPATH' ) || exit;

final class WC_DrorPay_API_Client {
	const API_URL = 'https://market.dror1.com/api/v1/ordenes';
	private $api_key;
	private $debug;

	public function __construct( $api_key, $debug = false ) { $this->api_key = trim( (string) $api_key ); $this->debug = (bool) $debug; }

	public function create_order( array $payload ) {
		if ( ! $this->api_key ) return new WP_Error( 'drorpay_missing_key', 'Falta configurar la clave API de DrorPay.' );
		$response = wp_remote_post( self::API_URL, array(
			'timeout' => 20,
			'headers' => array( 'Authorization' => 'Bearer ' . $this->api_key, 'Content-Type' => 'application/json', 'Accept' => 'application/json' ),
			'body' => wp_json_encode( $payload ),
		) );
		if ( is_wp_error( $response ) ) {
			WC_DrorPay_Logger::log( 'Error de conexión al crear la orden.', 'error', array( 'error' => $response->get_error_code() ) );
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( $this->debug ) WC_DrorPay_Logger::log( 'Respuesta de creación de orden.', 'info', array( 'http_code' => $code, 'body' => is_array( $body ) ? $body : array( 'invalid_json' => true ) ) );
		if ( $code < 200 || $code >= 300 || ! is_array( $body ) ) return new WP_Error( 'drorpay_api_error', 'Respuesta inválida de DrorPay.', array( 'status' => $code ) );
		if ( empty( $body['url_pago'] ) || ! is_string( $body['url_pago'] ) ) return new WP_Error( 'drorpay_missing_payment_url', 'DrorPay no devolvió una URL de pago válida.' );
		$url = esc_url_raw( $body['url_pago'] );
		$parts = wp_parse_url( $url );
		if ( empty( $parts['scheme'] ) || 'https' !== strtolower( $parts['scheme'] ) ) return new WP_Error( 'drorpay_invalid_payment_url', 'La URL de pago no utiliza HTTPS.' );
		$body['url_pago'] = $url;
		return $body;
	}
}

