# Convenciones de la API REST — MedAlarma

Guía breve para el desarrollo y consumo de la API de **MedAlarma** (`apps/backend`) desde **Next.js** (`apps/web`) y **Flutter** (`apps/mobile`).

## 1. Versionado y URLs
* Prefijo base: **`/api/v1`**.
* Formato de datos: **`application/json`** UTF-8 (siempre enviar `Accept: application/json`).
* Fechas y horas: ISO-8601 con zona horaria (`timestamptz` en UTC), más la zona IANA del paciente cuando corresponda (`America/Lima` por defecto).

## 2. Autenticación (Laravel Sanctum)
* Los clientes usan tokens **Bearer** emitidos por `POST /api/v1/auth/register` y `POST /api/v1/auth/login`, indicando un `device_name` descriptivo.
* `POST /api/v1/auth/logout` revoca únicamente el token actual del dispositivo.
* Respuestas estándar: `401 Unauthorized` (sin token o inválido) y `403 Forbidden` (cuenta inactiva o sin permiso).

## 3. Errores y reglas de dominio
* Validación de entrada (`FormRequest`) y excepciones de dominio (`DomainException`) devuelven **`422 Unprocessable Entity`** con formato JSON:
  ```json
  {
    "message": "Descripción legible del error.",
    "errors": {
      "email": ["The email has already been taken."]
    }
  }
  ```

## 4. Identificadores e idempotencia offline
* Todos los IDs de dominio son **UUIDv7**.
* En los endpoints de sincronización de dosis (próximo bloque), el cliente envía un `client_event_id` (UUIDv7 generado en Flutter) para garantizar idempotencia ante reintentos por conectividad inestable.

## 5. Contrato OpenAPI compartido
* El contrato oficial vive en [`packages/api-contracts/openapi.yaml`](../../packages/api-contracts/openapi.yaml) (**OpenAPI 3.1**).
* Cada nuevo bloque de endpoints en `/api/v1` debe actualizar `openapi.yaml` en el mismo cambio para mantener sincronizados los clientes TypeScript y Dart.
