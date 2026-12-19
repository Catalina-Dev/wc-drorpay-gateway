# Changelog

## 2.0.0

- Separación del cliente API, gateway, logger y webhook handler.
- Validación de firma, timestamp, evento, importe y moneda.
- Idempotencia básica para avisos repetidos.
- Uso de `payment_complete()` para pagos confirmados.
- Compatibilidad declarada con HPOS.
- Documentación inicial de API y auditoría de seguridad.
- Conciliación automática pendiente de endpoint oficial de consulta de DrorPay.

