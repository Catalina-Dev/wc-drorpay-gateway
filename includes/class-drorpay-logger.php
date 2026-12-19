<?php
defined( 'ABSPATH' ) || exit;

final class WC_DrorPay_Logger {
	public static function log( $message, $level = 'info', $context = array() ) {
		if ( ! function_exists( 'wc_get_logger' ) ) return;
		$line = is_string( $message ) ? $message : wp_json_encode( $message );
		if ( $context ) $line .= ' ' . wp_json_encode( self::redact( $context ) );
		wc_get_logger()->log( $level, $line, array( 'source' => 'wc-drorpay' ) );
	}

	public static function redact( $value ) {
		if ( ! is_array( $value ) ) return $value;
		$sensitive = array( 'authorization', 'signature', 'secret', 'api_key', 'test_key', 'live_key', 'token', 'password' );
		$result = array();
		foreach ( $value as $key => $item ) {
			$hidden = false;
			foreach ( $sensitive as $word ) if ( false !== strpos( strtolower( (string) $key ), $word ) ) $hidden = true;
			$personal = in_array( $key_string, array( 'nombre', 'telefono', 'comprador', 'pagador', 'banco', 'email', 'correo' ), true );
			$result[ $key ] = ( $hidden || $personal ) ? '[redacted]' : ( is_array( $item ) ? self::redact( $item ) : $item );
		}
		return $result;
	}
}

