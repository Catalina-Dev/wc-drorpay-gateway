<?php
/**
 * Plugin Name: WooCommerce DrorPay Gateway
 * Description: Pasarela de pagos DrorPay para WooCommerce con guía de configuración integrada, logo en checkout, modo pruebas/producción, HMAC-SHA256, estados y retorno.
 * Version: 2.0.0
 * Author: Yoel Ramos
 * Text Domain: wc-drorpay
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/*
 * Bootstrap de la implementación modular. El código legado se conserva más
 * abajo como referencia histórica, pero no se ejecuta.
 */
define( 'WC_DRORPAY_FILE', __FILE__ );
define( 'WC_DRORPAY_DIR', plugin_dir_path( __FILE__ ) );
require_once WC_DRORPAY_DIR . 'includes/class-drorpay-logger.php';
require_once WC_DRORPAY_DIR . 'includes/class-drorpay-api-client.php';
require_once WC_DRORPAY_DIR . 'includes/class-drorpay-webhook-handler.php';
require_once WC_DRORPAY_DIR . 'includes/class-drorpay-plugin.php';
add_action( 'before_woocommerce_init', array( 'WC_DrorPay_Plugin', 'declare_hpos' ) );
add_action( 'plugins_loaded', array( 'WC_DrorPay_Plugin', 'init' ), 11 );
register_activation_hook( __FILE__, array( 'WC_DrorPay_Plugin', 'activate' ) );
return;

function wc_drorpay_log( $message, $level = 'info' ) {
    if ( function_exists( 'wc_get_logger' ) ) {
        wc_get_logger()->log( $level, $message, array( 'source' => 'wc-drorpay' ) );
    }
}

add_action( 'rest_api_init', function () {
    register_rest_route( 'drorpay/v1', '/webhook', array(
        'methods'             => 'POST',
        'callback'            => 'wc_drorpay_handle_webhook',
        'permission_callback' => '__return_true',
    ) );

    register_rest_route( 'drorpay/v1', '/return', array(
        'methods'             => 'GET',
        'callback'            => 'wc_drorpay_handle_return',
        'permission_callback' => '__return_true',
    ) );
} );

add_action( 'wp_head', function () {
    if ( function_exists( 'is_checkout' ) && is_checkout() ) {
        echo '<style id="wc-drorpay-checkout-css">
            .payment_method_drorpay label img,
            label[for="payment_method_drorpay"] img,
            .wc-block-checkout__payment-method .wc-drorpay-icon {
                max-height: 22px !important;
                width: auto !important;
                display: inline-block !important;
                vertical-align: middle !important;
                margin-left: 8px !important;
                border-radius: 3px;
            }
        </style>';
    }
} );

add_action( 'plugins_loaded', 'wc_drorpay_init_gateway', 11 );
function wc_drorpay_init_gateway() {
    if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
        return;
    }

    class WC_Gateway_DrorPay extends WC_Payment_Gateway {

        public function __construct() {
            $this->id                 = 'drorpay';
            $this->has_fields         = false;
            $this->method_title       = 'DrorPay';
            $this->method_description = $this->get_admin_guide_html();
            $this->supports           = array( 'products' );

            $this->init_form_fields();
            $this->init_settings();

            $this->title          = $this->get_option( 'title' );
            $this->description    = $this->get_option( 'description' );
            $this->enabled        = $this->get_option( 'enabled' );
            $this->testmode       = 'yes' === $this->get_option( 'testmode' );
            $this->test_key       = $this->get_option( 'test_key' );
            $this->live_key       = $this->get_option( 'live_key' );
            $this->webhook_secret = $this->get_option( 'webhook_secret' );
            $this->debug_log      = 'yes' === $this->get_option( 'debug_log', 'yes' );

            $logo_url   = $this->get_option( 'logo_url', 'https://market.dror1.com/logo.png' );
            $this->icon = esc_url( $logo_url );

            add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
        }

        private function get_admin_guide_html() {
            $webhook_url = esc_url( home_url( '/wp-json/drorpay/v1/webhook' ) );
            $return_url  = esc_url( home_url( '/wp-json/drorpay/v1/return' ) );

            return '
            <div style="background:#fff;border:1px solid #ccd0d4;border-left:4px solid #2271b1;padding:12px 16px;margin-top:10px;border-radius:4px;">
                <h3 style="margin:0 0 8px;">Guía de configuración para el administrador</h3>
                <ol style="margin:0 0 8px 18px;">
                    <li><strong>Claves API:</strong> Entra al panel de Dror y pega tu <em>Clave de pruebas</em> (<code>dror_test_...</code>) y tu <em>Clave de producción</em> (<code>dror_live_...</code>).</li>
                    <li><strong>Modo de pruebas:</strong> Marca <em>Modo de pruebas</em> para simular cobros sin dinero real. Desmárcalo solo cuando pases a producción.</li>
                    <li><strong>Secreto del Webhook:</strong> Copia el <code>whsec_...</code> desde Dror y pégalo en <em>Secreto del Webhook</em>.</li>
                    <li><strong>URL del Webhook en Dror:</strong> Pega esta URL en el panel de Dror (<em>Dónde te avisamos</em>):<br><code>' . $webhook_url . '</code></li>
                    <li><strong>Retorno al pedido:</strong> El plugin envía <code>url_retorno</code> apuntando a <code>' . $return_url . '</code> para devolver al cliente a la página de confirmación de WooCommerce.</li>
                    <li><strong>Estados de pedido:</strong> Al crear la orden queda en <em>Esperando pago</em>; con <code>orden.pagada</code> pasa a <em>Procesando</em>; con <code>orden.en_revision</code> a <em>En espera</em>; con <code>orden.devuelta</code> a <em>Reembolsado</em>; con <code>orden.vencida</code> permanece en <em>Esperando pago</em>.</li>
                    <li><strong>Diagnóstico:</strong> Activa <em>Registro de depuración</em> y revisa <strong>WooCommerce → Estado → Registros</strong> (fuente <code>wc-drorpay</code>) si ocurre algún fallo.</li>
                </ol>
            </div>';
        }

        public function init_form_fields() {
            $webhook_url = home_url( '/wp-json/drorpay/v1/webhook' );

            $this->form_fields = array(
                'enabled' => array(
                    'title'   => 'Activar / Desactivar',
                    'type'    => 'checkbox',
                    'label'   => 'Activar DrorPay en el checkout',
                    'default' => 'yes',
                ),
                'title' => array(
                    'title'       => 'Título en checkout',
                    'type'        => 'text',
                    'description' => 'Nombre visible junto al logo de DrorPay en el checkout.',
                    'default'     => 'DrorPay',
                    'desc_tip'    => true,
                ),
                'logo_url' => array(
                    'title'       => 'URL del logo (pequeño)',
                    'type'        => 'text',
                    'description' => 'Se muestra en tamaño pequeño al lado del método de pago en el checkout.',
                    'default'     => 'https://market.dror1.com/logo.png',
                ),
                'description' => array(
                    'title'       => 'Descripción',
                    'type'        => 'textarea',
                    'default'     => 'Paga de forma segura con DrorPay y vuelve automáticamente a tu pedido.',
                ),
                'testmode' => array(
                    'title'       => 'Modo de pruebas',
                    'type'        => 'checkbox',
                    'label'       => 'Activar modo de pruebas (usa dror_test_...)',
                    'default'     => 'yes',
                    'description' => 'Desmarca esta casilla para cobrar con la clave de producción.',
                ),
                'test_key' => array(
                    'title'       => 'Clave de pruebas',
                    'type'        => 'text',
                    'description' => 'Ejemplo: dror_test_...',
                    'default'     => '',
                ),
                'live_key' => array(
                    'title'       => 'Clave de producción',
                    'type'        => 'password',
                    'description' => 'Clave real para cobros en producción.',
                    'default'     => '',
                ),
                'webhook_secret' => array(
                    'title'       => 'Secreto del Webhook (whsec_...)',
                    'type'        => 'password',
                    'description' => 'Requerido para verificar <code>X-Dror-Signature</code>. Configura en Dror esta URL: <code>' . esc_url( $webhook_url ) . '</code>',
                    'default'     => '',
                ),
                'debug_log' => array(
                    'title'   => 'Registro de depuración',
                    'type'    => 'checkbox',
                    'label'   => 'Registrar eventos y errores en WooCommerce → Estado → Registros (wc-drorpay)',
                    'default' => 'yes',
                ),
            );
        }

        public function process_payment( $order_id ) {
            $order   = wc_get_order( $order_id );
            $api_key = $this->testmode ? trim( $this->test_key ) : trim( $this->live_key );

            if ( empty( $api_key ) ) {
                wc_add_notice( 'Falta configurar la clave API de DrorPay.', 'error' );
                return array( 'result' => 'failure' );
            }

            $nombre = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
            $phone  = preg_replace( '/[^\d+]/', '', (string) $order->get_billing_phone() );
            if ( empty( $phone ) ) {
                $phone = '+13055551234';
            }

            $return_url = add_query_arg(
                array(
                    'order_id' => $order->get_id(),
                    'key'      => $order->get_order_key(),
                ),
                home_url( '/wp-json/drorpay/v1/return' )
            );

            $payload = array(
                'orden_externa' => (string) $order->get_id(),
                'monto'         => (float) round( (float) $order->get_total(), 2 ),
                'comprador'     => array(
                    'nombre'   => ! empty( $nombre ) ? $nombre : 'Cliente',
                    'telefono' => $phone,
                ),
                'url_retorno'   => $return_url,
            );

            if ( $this->debug_log ) {
                wc_drorpay_log( 'Creando orden #' . $order->get_id() . ' payload: ' . wp_json_encode( $payload ) );
            }

            $response = wp_remote_post( 'https://market.dror1.com/api/v1/ordenes', array(
                'method'  => 'POST',
                'timeout' => 20,
                'headers' => array(
                    'Authorization' => 'Bearer ' . $api_key,
                    'Content-Type'  => 'application/json',
                    'Accept'        => 'application/json',
                ),
                'body' => wp_json_encode( $payload ),
            ) );

            if ( is_wp_error( $response ) ) {
                wc_drorpay_log( 'WP_Error en orden #' . $order->get_id() . ': ' . $response->get_error_message(), 'error' );
                wc_add_notice( 'Error de conexión con DrorPay: ' . $response->get_error_message(), 'error' );
                return array( 'result' => 'failure' );
            }

            $code = wp_remote_retrieve_response_code( $response );
            $raw  = wp_remote_retrieve_body( $response );
            $body = json_decode( $raw, true );

            if ( $this->debug_log ) {
                wc_drorpay_log( 'Respuesta DrorPay HTTP ' . $code . ' para orden #' . $order->get_id() . ': ' . $raw );
            }

            if ( $code < 200 || $code >= 300 || empty( $body['url_pago'] ) ) {
                $msg = isset( $body['message'] ) ? $body['message'] : 'HTTP ' . $code;
                wc_add_notice( 'DrorPay rechazó la orden: ' . $msg, 'error' );
                return array( 'result' => 'failure' );
            }

            if ( ! empty( $body['ref'] ) ) {
                $order->update_meta_data( '_drorpay_ref', sanitize_text_field( $body['ref'] ) );
            }

            $order->update_status( 'pending', 'Orden enviada a DrorPay. Esperando pago.' );
            $order->save();

            return array(
                'result'   => 'success',
                'redirect' => esc_url_raw( $body['url_pago'] ),
            );
        }
    }
}

add_filter( 'woocommerce_payment_gateways', function ( $gateways ) {
    $gateways[] = 'WC_Gateway_DrorPay';
    return $gateways;
} );

function wc_drorpay_handle_webhook( WP_REST_Request $request ) {
    $settings = get_option( 'woocommerce_drorpay_settings', array() );
    $secret   = isset( $settings['webhook_secret'] ) ? trim( $settings['webhook_secret'] ) : '';
    $debug    = isset( $settings['debug_log'] ) ? ( 'yes' === $settings['debug_log'] ) : true;

    $event     = (string) $request->get_header( 'x-dror-event' );
    $timestamp = (string) $request->get_header( 'x-dror-timestamp' );
    $signature = (string) $request->get_header( 'x-dror-signature' );
    $raw_body  = (string) $request->get_body();

    if ( $debug ) {
        wc_drorpay_log( "Webhook recibido event={$event} ts={$timestamp} sig={$signature} body={$raw_body}" );
    }

    if ( empty( $secret ) ) {
        return new WP_REST_Response( array( 'error' => 'Missing webhook secret' ), 500 );
    }

    if ( empty( $timestamp ) || empty( $signature ) ) {
        return new WP_REST_Response( array( 'error' => 'Missing signature headers' ), 401 );
    }

    $sig_dot    = hash_hmac( 'sha256', $timestamp . '.' . $raw_body, $secret );
    $sig_concat = hash_hmac( 'sha256', $timestamp . $raw_body, $secret );
    $clean_sig  = strtolower( preg_replace( '/^(sha256=|v1=)/i', '', trim( $signature ) ) );

    $valid = hash_equals( $sig_dot, $clean_sig ) || hash_equals( $sig_concat, $clean_sig );

    if ( ! $valid ) {
        wc_drorpay_log( "Firma inválida en webhook. expected_dot={$sig_dot} got={$clean_sig}", 'warning' );
        return new WP_REST_Response( array( 'error' => 'Invalid signature' ), 401 );
    }

    $data = json_decode( $raw_body, true );
    if ( ! is_array( $data ) ) {
        return new WP_REST_Response( array( 'error' => 'Invalid JSON' ), 400 );
    }

    if ( empty( $data['orden_externa'] ) ) {
        return new WP_REST_Response( array( 'ok' => true, 'ignored' => 'panel_order' ), 200 );
    }

    $order = wc_get_order( absint( $data['orden_externa'] ) );
    if ( ! $order ) {
        return new WP_REST_Response( array( 'error' => 'Order not found' ), 404 );
    }

    $ref = ! empty( $data['ref'] ) ? sanitize_text_field( $data['ref'] ) : (string) $order->get_meta( '_drorpay_ref' );
    if ( $ref ) {
        $order->update_meta_data( '_drorpay_ref', $ref );
    }

    switch ( $event ) {
        case 'orden.pagada':
            if ( 'processing' !== $order->get_status() && 'completed' !== $order->get_status() ) {
                $order->set_transaction_id( $ref );
                $order->update_status( 'processing', 'DrorPay: Pago confirmado (orden.pagada). Ref: ' . $ref );
            }
            break;

        case 'orden.en_revision':
            $order->update_status( 'on-hold', 'DrorPay: Pago en revisión (orden.en_revision). Verificar con el cliente.' );
            break;

        case 'orden.devuelta':
            $order->update_status( 'refunded', 'DrorPay: Pago revertido (orden.devuelta).' );
            break;

        case 'orden.vencida':
            if ( ! $order->is_paid() ) {
                $order->update_status( 'pending', 'DrorPay: Orden vencida sin pago (orden.vencida); se mantiene en esperando pago.' );
            }
            break;

        default:
            $order->add_order_note( 'DrorPay evento recibido: ' . sanitize_text_field( $event ) );
            break;
    }

    $order->save();
    return new WP_REST_Response( array( 'ok' => true ), 200 );
}

function wc_drorpay_handle_return( WP_REST_Request $request ) {
    $order_id = absint( $request->get_param( 'order_id' ) );
    $key      = sanitize_text_field( (string) $request->get_param( 'key' ) );
    $order    = $order_id ? wc_get_order( $order_id ) : false;

    if ( $order && hash_equals( $order->get_order_key(), $key ) ) {
        $target = $order->get_checkout_order_received_url();
    } else {
        $target = function_exists( 'wc_get_checkout_url' ) ? wc_get_checkout_url() : home_url( '/' );
    }

    wp_safe_redirect( $target );
    exit;
}
