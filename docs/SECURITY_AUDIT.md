# Auditoría de seguridad

## Corregido en 2.0.0

- Logs sin claves, firmas ni cuerpos completos.
- Validación HMAC y timestamp de cinco minutos.
- Validación de evento, importe y moneda.
- Idempotencia por huella del webhook.
- Bloqueo básico de procesamiento concurrente.
- Uso de `payment_complete()` para confirmar pagos.
- La redirección nunca confirma el pago.
- URL de pago restringida a HTTPS.
- Compatibilidad HPOS declarada.

## Pendiente

- Confirmar el formato único de HMAC.
- Implementar conciliación cuando DrorPay documente consulta de transacciones.
- Implementar y probar Checkout Blocks real.
- Añadir PHPUnit e integración WordPress/WooCommerce.

No se declara listo para producción hasta resolver estos puntos y ejecutar pruebas con órdenes de prueba.

