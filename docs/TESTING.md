# Pruebas

La validación ejecutada en este entorno fue:

- `php -l` sobre todos los archivos PHP: correcta.
- Revisión estática del flujo de webhook y creación de pagos.

Pendiente:

- PHPUnit con WordPress y WooCommerce.
- Pruebas de webhook firmado con payloads reales de DrorPay.
- Pruebas de Checkout Blocks.
- Pruebas de concurrencia y reintentos.

No se realizaron pagos reales.

