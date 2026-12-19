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
- Rechazo de webhooks financieros sin `monto`, `acreditado`, moneda o referencia.
- Comparación de `monto` y `acreditado` entre sí y contra el pedido.
- Bloqueo persistente por pedido mediante inserción atómica.
- Bloqueo de reintentos después de un timeout ambiguo de creación.
- Uso de una sola fórmula HMAC: `timestamp + cuerpo`.

## Pendiente

- Verificar con DrorPay que `timestamp + cuerpo` es la fórmula canónica.
- Implementar conciliación cuando DrorPay documente consulta de transacciones.
- Implementar y probar Checkout Blocks real.
- Añadir PHPUnit e integración WordPress/WooCommerce.

No se declara listo para producción hasta resolver estos puntos y ejecutar pruebas con órdenes de prueba.

