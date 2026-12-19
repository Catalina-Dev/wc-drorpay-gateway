# Pruebas

La validación ejecutada en este entorno fue:

- `php -l` sobre todos los archivos PHP: correcta.
- Revisión estática del flujo de webhook y creación de pagos.

Pendiente:

- PHPUnit con WordPress y WooCommerce.
- Pruebas de webhook firmado con payloads reales de DrorPay.
- Pruebas de Checkout Blocks.
- Pruebas de concurrencia y reintentos.

Casos mínimos para validar los cambios de seguridad:

- Dos webhooks válidos simultáneos para el mismo pedido.
- Webhook `orden.pagada` sin `monto`, `acreditado`, moneda o `ref`.
- `monto` distinto de `acreditado`.
- `ref` distinta a la referencia guardada.
- Timeout después de que DrorPay haya aceptado una orden.
- Reintento válido con timestamp antiguo.
- Reembolso completo y reembolso parcial.

No se realizaron pagos reales.

