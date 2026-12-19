# WooCommerce DrorPay Gateway

Gateway de WooCommerce para crear órdenes DrorPay y confirmarlas mediante webhook firmado.

Instala el directorio en `wp-content/plugins/wc-drorpay-gateway`, activa WooCommerce y configura las claves en `WooCommerce > Ajustes > Pagos > DrorPay`.

Configura en DrorPay la URL `/wp-json/drorpay/v1/webhook`.

La conciliación automática por consulta de estado queda pendiente hasta disponer del endpoint oficial de DrorPay.

