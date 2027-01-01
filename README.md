# MedAlarma

Plataforma de seguimiento de tratamientos médicos y adherencia terapéutica, diseñada con arquitectura **offline-first** en móvil, API centralizada y soporte multi-rol para pacientes, cuidadores y futura expansión hacia profesionales de salud.

> **Alcance clínico y legal:** MedAlarma registra únicamente las indicaciones y tratamientos ingresados por el usuario. La plataforma **no prescribe, diagnostica ni modifica tratamientos médicos**, y una dosis confirmada representa la declaración del paciente, no una verificación clínica de ingesta.

---

## Arquitectura del monorepo

El repositorio está organizado como un monorepo políglota orquestado por **Moon 2.6.10**, permitiendo coordinar contratos y calidad entre backend, web y móvil mientras cada aplicación mantiene su propio gestor de dependencias y despliegue independiente.

| Ruta | Proyecto / Propósito | Stack principal |
| :--- | :--- | :--- |
| `apps/backend` | API REST, reglas de negocio, autorización y sincronización | Laravel 13 · PHP 8.5 · Composer · Predis |
| `apps/web` | Portal web, administración y seguimiento autorizado | Next.js 16.5 · React 19 · TypeScript · Tailwind CSS 4 · pnpm |
| `apps/mobile` | App móvil offline-first (recordatorios locales y sincronización) | Flutter · Dart 3.14 · Android & iOS |
| `packages/api-contracts` | Contrato OpenAPI compartido (fuente de verdad para clientes tipados) | OpenAPI |
| `infrastructure/docker` | Servicios de datos locales (PostgreSQL y Redis) | Docker Compose · PostgreSQL 18.7 · Redis 8.12.2 |
| `docs/` | Arquitectura, modelo de dominio, ADRs, base de datos y API | Markdown · Mermaid |

---

## Principios de arquitectura

1. **Una sola cuenta, múltiples roles:** una cuenta (`users`) puede actuar simultáneamente como paciente y como cuidador, mediante perfiles y relaciones desacopladas con permisos granulares.
2. **Offline-first con sincronización idempotente:** Flutter almacena localmente los tratamientos y dosis necesarias para disparar alarmas sin Internet; las confirmaciones y omisiones se sincronizan luego con Laravel mediante identificadores únicos e idempotencia.
3. **Fuente única de verdad en PostgreSQL 18.7:** una base de datos relacional modular (sin microservicios prematuros), con **UUIDv7** nativo, `timestamptz` y almacenamiento de zona horaria IANA por paciente (ej. `America/Lima`).
4. **Privacidad y cumplimiento desde el diseño:** consentimiento explícito, acceso por mínimo privilegio, revocación inmediata de cuidadores y trazabilidad de auditoría, alineado con la **Ley N.° 29733** (Protección de Datos Personales de Perú).
5. **Despliegue independiente:** cada aplicación (`web`, `backend`, `mobile`) cuenta con su propio pipeline de CI/CD y ciclo de publicación.

---

## Inicio rápido (entorno local)

### Requisitos previos
* Node.js + `pnpm`
* PHP 8.3+ (actualmente 8.5) con `pdo_pgsql` y `pgsql`, más Composer
* Flutter SDK (Android / iOS)
* Docker Desktop (Docker Compose v5+)
* Moon `2.6.10`

### 1. Levantar servicios de datos (PostgreSQL 18.7 y Redis 8.12.2)

```powershell
Copy-Item infrastructure/docker/.env.example infrastructure/docker/.env
# Edita infrastructure/docker/.env con tus contraseñas locales
docker compose --env-file infrastructure/docker/.env -f infrastructure/docker/compose.yaml up -d --wait
```

Consulta detalles y puertos en [infrastructure/docker/README.md](infrastructure/docker/README.md).

### 2. Configurar y migrar el backend (Laravel)

```powershell
Copy-Item apps/backend/.env.example apps/backend/.env
# Configura DB_CONNECTION=pgsql, DB_PORT, CACHE_STORE=redis, QUEUE_CONNECTION=redis y REDIS_CLIENT=predis
php apps/backend/artisan key:generate
php apps/backend/artisan migrate
```

### 3. Comandos principales con Moon

```powershell
# Desarrollo
moon run backend:dev
moon run web:dev

# Calidad, análisis y pruebas
moon run backend:lint backend:test
moon run web:lint web:typecheck web:build
moon run mobile:analyze mobile:test
```

---

## Documentación

Toda la documentación de diseño, arquitectura, base de datos y API vive en [`docs/`](docs/README.md):

* [Índice general de documentación](docs/README.md)
* [Modelo de dominio](docs/architecture/domain-model.md)
* [Registro de decisiones de arquitectura (ADRs)](docs/architecture/decisions.md)
* [Contratos de API](packages/api-contracts/README.md)
* [Infraestructura Docker](infrastructure/docker/README.md)
