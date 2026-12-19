# Análisis de la API DrorPay

## Confirmado

- Base: `https://market.dror1.com/api/v1`.
- Creación: `POST /ordenes`.
- Autenticación: `Authorization: Bearer <clave>`.
- Cuerpo: `orden_externa`, `monto`, `comprador` y opcionalmente `url_retorno`.
- Respuesta de creación: `ref` y `url_pago`.
- Webhook con `X-Dror-Event`, `X-Dror-Timestamp` y `X-Dror-Signature`.
- Eventos observados: `orden.pagada`, `orden.en_revision`, `orden.devuelta`, `orden.vencida`.
- DrorPay reintenta avisos fallidos.
- Solo `orden.pagada` autoriza el despacho.
- Los avisos del panel pueden tener `origen: panel` y `orden_externa` vacío.
- El payload observado incluye `ref`, `monto`, `cuando`, `evento`, `moneda`, `origen`, `pagador`, `acreditado` y `orden_externa`.

## Pendiente

- Confirmar con DrorPay que el formato canónico es `timestamp + cuerpo` sin separador.
- Endpoint oficial para consultar el estado de una transacción.
- Endpoint de reembolsos.
- Límites, importes mínimos/máximos y estados adicionales.

No se implementa conciliación por consulta hasta confirmar el endpoint oficial.

