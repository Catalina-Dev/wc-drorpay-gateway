# Configuración

- **Modo de pruebas:** usa la clave `dror_test_...`.
- **Modo producción:** desactiva el modo de pruebas y configura la clave `dror_live_...`.
- **Secreto webhook:** debe coincidir con el secreto mostrado por DrorPay.
- **Moneda:** la primera implementación acepta USD, que es la moneda observada en el payload de DrorPay.
- **Logs:** mantenlos desactivados en producción salvo para diagnosticar un incidente.

El plugin nunca considera la redirección del navegador como confirmación de pago. La confirmación se realiza mediante el webhook firmado.

