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
		$this->method_description = $this->get_admin_guide_html();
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

	private function get_admin_guide_html() {
		$webhook_url = esc_url( home_url( '/wp-json/drorpay/v1/webhook' ) );
		$return_url  = esc_url( home_url( '/wp-json/drorpay/v1/return' ) );

		return '<style>
		.wc-drorpay-guide{--dp-blue:#1769ff;--dp-ink:#172033;--dp-muted:#657089;--dp-border:rgba(38,61,104,.14);--dp-shadow:0 18px 50px rgba(34,55,100,.12);max-width:980px;margin:18px 0 24px;color:var(--dp-ink);font-family:-apple-system,BlinkMacSystemFont,"SF Pro Display","Segoe UI",sans-serif}
		.wc-drorpay-guide *{box-sizing:border-box}.wc-drorpay-guide .dp-hero{position:relative;overflow:hidden;padding:28px;border:1px solid rgba(255,255,255,.7);border-radius:24px;background:linear-gradient(135deg,rgba(255,255,255,.92),rgba(237,244,255,.76));box-shadow:var(--dp-shadow);backdrop-filter:blur(18px);-webkit-backdrop-filter:blur(18px)}
		.wc-drorpay-guide .dp-hero:after{content:"";position:absolute;width:180px;height:180px;right:-50px;top:-70px;border-radius:50%;background:linear-gradient(135deg,#8db8ff,#d8e7ff);opacity:.7;filter:blur(2px)}
		.wc-drorpay-guide .dp-kicker{position:relative;z-index:1;margin:0 0 8px;color:var(--dp-blue);font-size:11px;font-weight:800;letter-spacing:.12em;text-transform:uppercase}.wc-drorpay-guide h2{position:relative;z-index:1;margin:0 0 8px;font-size:25px;line-height:1.15}.wc-drorpay-guide .dp-lead{position:relative;z-index:1;max-width:720px;margin:0;color:var(--dp-muted);font-size:14px;line-height:1.6}
		.wc-drorpay-guide .dp-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px;margin-top:14px}.wc-drorpay-guide .dp-card{padding:20px;border:1px solid var(--dp-border);border-radius:18px;background:rgba(255,255,255,.82);box-shadow:0 8px 25px rgba(34,55,100,.07);backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px)}.wc-drorpay-guide .dp-card h3{display:flex;align-items:center;gap:9px;margin:0 0 10px;font-size:15px}.wc-drorpay-guide .dp-card p,.wc-drorpay-guide .dp-card li{color:var(--dp-muted);font-size:13px;line-height:1.55}.wc-drorpay-guide .dp-card ol,.wc-drorpay-guide .dp-card ul{margin:8px 0 0 19px;padding:0}.wc-drorpay-guide .dp-number{display:inline-grid;place-items:center;width:25px;height:25px;border-radius:50%;background:#e8f0ff;color:var(--dp-blue);font-size:12px;font-weight:800}.wc-drorpay-guide code{display:block;overflow:auto;margin:8px 0;padding:10px 12px;border:1px solid rgba(38,61,104,.12);border-radius:10px;background:#f5f8fc;color:#263858;font-size:11px;line-height:1.5}.wc-drorpay-guide .dp-url{word-break:break-all}.wc-drorpay-guide .dp-callout{margin-top:14px;padding:15px 18px;border-radius:15px;background:linear-gradient(135deg,#edf5ff,#f8fbff);border:1px solid #cfe0ff;color:#31517e;font-size:13px;line-height:1.55}.wc-drorpay-guide .dp-callout strong{color:#174d9f}.wc-drorpay-guide .dp-checklist{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px;margin:10px 0 0;padding:0;list-style:none}.wc-drorpay-guide .dp-checklist li{margin:0;padding:9px 11px;border-radius:10px;background:#f7fafc}.wc-drorpay-guide .dp-checklist li:before{content:"✓";margin-right:7px;color:#159447;font-weight:800}@media(max-width:760px){.wc-drorpay-guide .dp-grid,.wc-drorpay-guide .dp-checklist{grid-template-columns:1fr}}
		</style>
		<div class="wc-drorpay-guide">
			<section class="dp-hero">
				<p class="dp-kicker">Configuración inicial · Catalina Dev</p>
				<h2>Conecta DrorPay con tu tienda</h2>
				<p class="dp-lead">Sigue esta guía paso a paso. Primero realiza una prueba sin dinero real y, cuando el webhook confirme correctamente el pedido, cambia a producción.</p>
			</section>
			<div class="dp-grid">
				<section class="dp-card"><h3><span class="dp-number">1</span>Antes de empezar</h3><ol><li>Comprueba que tu sitio utiliza HTTPS.</li><li>Ten a mano tu clave de pruebas de DrorPay.</li><li>Usa la misma moneda configurada en DrorPay y en WooCommerce: USD.</li><li>No pegues claves en el frontend, JavaScript ni URLs públicas.</li></ol></section>
				<section class="dp-card"><h3><span class="dp-number">2</span>Configura las credenciales</h3><ol><li>Activa <strong>Modo de pruebas</strong>.</li><li>Pega la clave <code style="display:inline;padding:2px 5px;margin:0">dror_test_...</code> en <strong>Clave de pruebas</strong>.</li><li>Pega el secreto <code style="display:inline;padding:2px 5px;margin:0">whsec_...</code> en <strong>Secreto del webhook</strong>.</li><li>Guarda los cambios antes de probar el checkout.</li></ol></section>
				<section class="dp-card"><h3><span class="dp-number">3</span>Configura el webhook en DrorPay</h3><p>En tu comercio de DrorPay, abre la sección de integración y registra esta dirección:</p><code class="dp-url">' . $webhook_url . '</code><p>DrorPay enviará tres cabeceras: <strong>X-Dror-Event</strong>, <strong>X-Dror-Timestamp</strong> y <strong>X-Dror-Signature</strong>. El plugin valida la firma antes de actualizar el pedido.</p></section>
				<section class="dp-card"><h3><span class="dp-number">4</span>Haz la primera prueba</h3><ol><li>Crea un pedido de prueba de al menos el mínimo permitido por DrorPay.</li><li>Selecciona DrorPay en el checkout.</li><li>Completa el pago desde el enlace recibido.</li><li>Revisa que el pedido pase de <strong>Pendiente</strong> a <strong>Procesando</strong>.</li><li>Comprueba el registro en <strong>WooCommerce → Estado → Registros</strong>, fuente <code style="display:inline;padding:2px 5px;margin:0">wc-drorpay</code>.</li></ol></section>
				<section class="dp-card"><h3><span class="dp-number">5</span>Cómo funciona el retorno</h3><p>Después del pago, DrorPay devuelve al cliente a:</p><code class="dp-url">' . $return_url . '?order_id=ID&amp;key=CLAVE_DEL_PEDIDO</code><p>Esta redirección solo muestra el pedido. La confirmación real siempre depende del webhook firmado.</p></section>
				<section class="dp-card"><h3><span class="dp-number">6</span>Pasar a producción</h3><ol><li>Confirma que la prueba llegó correctamente.</li><li>Desactiva <strong>Modo de pruebas</strong>.</li><li>Pega la clave <code style="display:inline;padding:2px 5px;margin:0">dror_live_...</code>.</li><li>Verifica que el secreto del webhook sea el correcto.</li><li>Realiza una compra real pequeña y confirma el aviso.</li></ol></section>
			</div>
			<div class="dp-callout"><strong>Importante:</strong> nunca marques manualmente un pedido como pagado por la redirección del navegador. Solo <strong>orden.pagada</strong>, con firma, importe, moneda y referencia válidos, confirma el pago.</div>
			<section class="dp-card" style="margin-top:14px"><h3>Lista de verificación</h3><ul class="dp-checklist"><li>HTTPS activo</li><li>Clave correcta</li><li>Secreto webhook guardado</li><li>Webhook configurado en DrorPay</li><li>Prueba completada</li><li>Logs revisados</li></ul></section>
		</div>';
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

