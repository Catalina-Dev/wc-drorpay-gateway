<?php
defined( 'ABSPATH' ) || exit;
if ( ! class_exists( 'WC_Payment_Gateway' ) ) return;

final class WC_Gateway_DrorPay extends WC_Payment_Gateway {
	private $testmode;
	private $test_key;
	private $live_key;
	private $debug_log;

	public function __construct() {
		$this->id = 'drorpay';
		$this->has_fields = false;
		$this->method_title = 'DrorPay';
		$this->method_description = 'Pago mediante DrorPay con confirmación por webhook.';
		$this->supports = array( 'products' );
		$this->init_form_fields();
		$this->init_settings();
		$this->title = $this->get_option( 'title', 'DrorPay' );
		$this->description = $this->get_option( 'description', 'Paga de forma segura con DrorPay.' );
		$this->enabled = $this->get_option( 'enabled', 'no' );
		$this->testmode = 'yes' === $this->get_option( 'testmode', 'yes' );
		$this->test_key = $this->get_option( 'test_key', '' );
		$this->live_key = $this->get_option( 'live_key', '' );
		$this->debug_log = 'yes' === $this->get_option( 'debug_log', 'no' );
		$this->icon = esc_url( $this->get_option( 'logo_url', 'https://market.dror1.com/logo.png' ) );
		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
	}

	public function init_form_fields() {
		$this->form_fields = array(
			'enabled' => array( 'title' => 'Activar / Desactivar', 'type' => 'checkbox', 'label' => 'Activar DrorPay', 'default' => 'no' ),
			'title' => array( 'title' => 'Título en checkout', 'type' => 'text', 'default' => 'DrorPay' ),
			'logo_url' => array( 'title' => 'URL del logo', 'type' => 'text', 'default' => 'https://market.dror1.com/logo.png' ),
			'description' => array( 'title' => 'Descripción', 'type' => 'textarea', 'default' => 'Paga de forma segura con DrorPay.' ),
			'testmode' => array( 'title' => 'Modo de pruebas', 'type' => 'checkbox', 'label' => 'Usar clave de pruebas', 'default' => 'yes' ),
			'test_key' => array( 'title' => 'Clave de pruebas', 'type' => 'password', 'default' => '' ),
			'live_key' => array( 'title' => 'Clave de producción', 'type' => 'password', 'default' => '' ),
			'webhook_secret' => array( 'title' => 'Secreto del webhook', 'type' => 'password', 'default' => '' ),
			'debug_log' => array( 'title' => 'Registro', 'type' => 'checkbox', 'label' => 'Activar registro técnico', 'default' => 'no' ),
		);
	}

	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) { wc_add_notice( 'No se pudo cargar el pedido.', 'error' ); return array( 'result' => 'failure' ); }
		$api_key = $this->testmode ? trim( $this->test_key ) : trim( $this->live_key );
		if ( ! $api_key ) { wc_add_notice( 'Falta configurar la clave API de DrorPay.', 'error' ); return array( 'result' => 'failure' ); }
		$existing_ref = (string) $order->get_meta( '_drorpay_ref', true );
		$existing_url = (string) $order->get_meta( '_drorpay_payment_url', true );
		$uncertain_attempt = $order->get_meta( '_drorpay_uncertain_create_attempt', true );
		if ( $uncertain_attempt ) {
			wc_add_notice( 'Este pedido tiene una solicitud DrorPay pendiente de verificar. No se creará otra orden automáticamente.', 'error' );
			return array( 'result' => 'failure' );
		}
		if ( $existing_ref && $existing_url && $order->has_status( array( 'pending', 'on-hold' ) ) ) return array( 'result' => 'success', 'redirect' => esc_url_raw( $existing_url ) );
		if ( 'USD' !== strtoupper( (string) $order->get_currency() ) ) { wc_add_notice( 'DrorPay actualmente requiere pedidos en USD.', 'error' ); return array( 'result' => 'failure' ); }
		$name = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
		$phone = preg_replace( '/[^\d+]/', '', (string) $order->get_billing_phone() );
		if ( ! $phone ) { wc_add_notice( 'Necesitamos un teléfono válido para procesar el pago.', 'error' ); return array( 'result' => 'failure' ); }
		$return_url = add_query_arg( array( 'order_id' => $order->get_id(), 'key' => $order->get_order_key() ), home_url( '/wp-json/drorpay/v1/return' ) );
		$payload = array( 'orden_externa' => (string) $order->get_id(), 'monto' => (float) wc_format_decimal( $order->get_total(), 2 ), 'comprador' => array( 'nombre' => $name ? $name : 'Cliente', 'telefono' => $phone ), 'url_retorno' => esc_url_raw( $return_url ) );
		$order->update_meta_data( '_drorpay_uncertain_create_attempt', array( 'created' => time(), 'request_id' => wp_generate_uuid4() ) );
		$order->save();
		$result = ( new WC_DrorPay_API_Client( $api_key, $this->debug_log ) )->create_order( $payload );
		if ( is_wp_error( $result ) ) {
			$status = (int) $result->get_error_data( 'status' );
			if ( $status >= 400 && $status < 500 ) $order->delete_meta_data( '_drorpay_uncertain_create_attempt' );
			$order->save();
			WC_DrorPay_Logger::log( 'No se pudo crear la orden de DrorPay.', 'error', array( 'order_id' => $order_id, 'error' => $result->get_error_code(), 'status' => $status ) );
			wc_add_notice( 'DrorPay no pudo crear el pago. Revisa el pedido antes de reintentarlo.', 'error' );
			return array( 'result' => 'failure' );
		}
		if ( ! empty( $result['ref'] ) ) $order->update_meta_data( '_drorpay_ref', sanitize_text_field( $result['ref'] ) );
		$order->delete_meta_data( '_drorpay_uncertain_create_attempt' );
		$order->update_meta_data( '_drorpay_payment_url', esc_url_raw( $result['url_pago'] ) );
		$order->update_status( 'pending', 'Orden enviada a DrorPay. Esperando confirmación.' );
		$order->save();
		return array( 'result' => 'success', 'redirect' => esc_url_raw( $result['url_pago'] ) );
	}
}

