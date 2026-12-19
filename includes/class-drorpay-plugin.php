<?php
defined( 'ABSPATH' ) || exit;

final class WC_DrorPay_Plugin {
	public static function init() {
		if ( ! class_exists( 'WooCommerce' ) || ! class_exists( 'WC_Payment_Gateway' ) ) { add_action( 'admin_notices', array( __CLASS__, 'woocommerce_notice' ) ); return; }
		require_once WC_DRORPAY_DIR . 'includes/class-drorpay-gateway.php';
		add_filter( 'woocommerce_payment_gateways', array( __CLASS__, 'register_gateway' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		add_action( 'wp_head', array( __CLASS__, 'checkout_css' ) );
	}

	public static function activate() {
		if ( ! get_option( 'woocommerce_drorpay_settings', false ) ) add_option( 'woocommerce_drorpay_settings', array( 'enabled' => 'no', 'testmode' => 'yes', 'debug_log' => 'no' ) );
	}
	public static function register_gateway( $gateways ) { $gateways[] = 'WC_Gateway_DrorPay'; return $gateways; }
	public static function register_routes() {
		register_rest_route( 'drorpay/v1', '/webhook', array( 'methods' => 'POST', 'callback' => array( 'WC_DrorPay_Webhook_Handler', 'handle' ), 'permission_callback' => '__return_true' ) );
		register_rest_route( 'drorpay/v1', '/return', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'handle_return' ), 'permission_callback' => '__return_true' ) );
	}
	public static function handle_return( WP_REST_Request $request ) {
		$order_id = absint( $request->get_param( 'order_id' ) );
		$key = sanitize_text_field( (string) $request->get_param( 'key' ) );
		$order = $order_id ? wc_get_order( $order_id ) : false;
		$target = ( $order && hash_equals( $order->get_order_key(), $key ) ) ? $order->get_checkout_order_received_url() : wc_get_checkout_url();
		wp_safe_redirect( $target ); exit;
	}
	public static function checkout_css() { if ( function_exists( 'is_checkout' ) && is_checkout() ) echo '<style id="wc-drorpay-checkout-css">.payment_method_drorpay label img,label[for="payment_method_drorpay"] img{max-height:22px!important;width:auto!important;vertical-align:middle;margin-left:8px;border-radius:3px}</style>'; }
	public static function declare_hpos() { if ( class_exists( 'Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', WC_DRORPAY_FILE, true ); }
	public static function woocommerce_notice() { if ( current_user_can( 'activate_plugins' ) ) echo '<div class="notice notice-warning"><p>WooCommerce DrorPay Gateway requiere WooCommerce activo.</p></div>'; }
}

