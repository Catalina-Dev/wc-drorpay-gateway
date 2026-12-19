# Changelog

## 2.1.1

- Paquete de instalación corregido con la carpeta `includes/` incluida.

## 2.1.0

- Identidad del producto actualizada a Catalina Dev.
- Requisitos declarados: PHP 8.1+ y WooCommerce 8.0+.
- Bootstrap de producción consolidado.

## 2.0.0

- Separación del cliente API, gateway, logger y webhook handler.
- Validación de firma, timestamp, evento, importe y moneda.
- Idempotencia básica para avisos repetidos.
- Uso de `payment_complete()` para pagos confirmados.
- Compatibilidad declarada con HPOS.
- Documentación inicial de API y auditoría de seguridad.
- Conciliación automática pendiente de endpoint oficial de consulta de DrorPay.

