# Documentación de MedAlarma

Este directorio centraliza la arquitectura, las decisiones clave y el registro incremental por módulo de **MedAlarma**.

> **Principio documental:** La documentación define el negocio, los ADRs y las invariantes críticas. El detalle físico exacto de columnas e índices vive en las migraciones de `apps/backend/database/migrations/` y cada módulo implementado se documenta de forma breve en `docs/modules/`.

## Estructura

```text
docs/
├── README.md                        # Este índice y hoja de ruta
├── architecture/
│   ├── decisions.md                 # Registro de decisiones de arquitectura (ADR-001 a ADR-009)
│   └── domain-model.md              # Modelo de dominio, actores, reglas de negocio y sincronización
├── database/
│   └── erd.md                       # Mapa visual e invariantes críticas para PostgreSQL 18.7
├── modules/                         # Documentación breve por módulo ya implementado
└── api/                             # Convenciones REST, Sanctum, OpenAPI y protocolo de sync
```

## Hoja de ruta

| Fase | Entregable | Estado |
| :--- | :--- | :--- |
| **1. Dominio y ADRs** | `architecture/domain-model.md` y `architecture/decisions.md` (ADR-001 a ADR-009) | Aprobada |
| **2. Mapa de datos e invariantes** | `database/erd.md` (PostgreSQL 18.7 + Laravel 13) | Aprobada para implementación incremental |
| **3. Implementación por módulos (MVP)** | Migraciones, modelos, servicios y tests PHPUnit contra PostgreSQL 18.7 | Siguiente paso (Módulo 1: Identidad y perfiles) |
| **4. Contrato API y Sync** | OpenAPI en `packages/api-contracts/` y documentación en `api/` | Pendiente |

## Alcance por etapas

* **MVP:** Identidad y perfiles · Pacientes autónomos/dependientes · Cuidadores, consentimientos y permisos · Catálogo dual · Tratamientos y pautas versionadas · Horarios normalizados, PRN, adherencia y sync offline · Recordatorios y notificaciones idempotentes · Auditoría.
* **Fase 2:** Bienestar · Inventario estimado · Resúmenes de adherencia · Profesionales de salud.
* **Futuro:** Asistente de voz · OCR · IA con límites de seguridad clínica.
