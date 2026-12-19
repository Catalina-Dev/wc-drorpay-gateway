# Plan de pruebas automatizadas

Este proyecto todavía no incluye el entorno `WP_UnitTestCase` ni las dependencias de PHPUnit. Antes de activar pagos reales deben añadirse pruebas con WordPress y WooCommerce reales o sus fixtures oficiales.

La suite debe cubrir como mínimo los casos enumerados en `docs/TESTING.md`, especialmente dos webhooks concurrentes, importes manipulados, firmas inválidas y timeouts después de la creación remota.
