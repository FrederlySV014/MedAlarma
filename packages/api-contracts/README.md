# API Contracts

Contrato OpenAPI compartido para **MedAlarma**.

- **Fuente de verdad del contrato:** `openapi.yaml`.
- **Implementación:** `apps/backend` (Laravel).
- **Consumidores:** `apps/web` (Next.js) y `apps/mobile` (Flutter).

Aquí vivirá `openapi.yaml`, que definirá los endpoints, esquemas, parámetros y respuestas de la API. A partir de este contrato se podrán generar tipos y clientes sincronizados para web y móvil.