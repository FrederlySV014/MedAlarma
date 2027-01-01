# Módulo 1 — Identidad, perfiles y consentimientos

Resumen de lo implementado en `apps/backend` para el Módulo 1 sobre **Laravel 13** y **PostgreSQL 18.7**.

## Tablas y migraciones
* `users` (`0001_01_01_000000_create_users_table.php`): PK `uuid DEFAULT uuidv7()`, índice `UNIQUE (lower(email))`, `role` (`user|admin`), `is_active`, `deactivated_at`, `anonymized_at`, `sessions.user_id` como `uuid`.
* `personal_access_tokens` (`2027_01_01_220439_create_personal_access_tokens_table.php`): **Laravel Sanctum 4.5** adaptado con `uuidMorphs('tokenable')` y `timestampTz`.
* `patient_profiles` (`2027_01_01_220500_create_patient_profiles_table.php`): `profile_type` (`autonomous|dependent`), `user_id` nullable con `CHECK` de coherencia e índice único parcial `WHERE user_id IS NOT NULL`, `timezone` (`America/Lima`), `ON DELETE RESTRICT`.
* `caregiver_profiles` (`2027_01_01_220510_create_caregiver_profiles_table.php`): relación 1:1 con `users`, `is_active`, `anonymized_at`, `ON DELETE RESTRICT`.
* `consent_events` (`2027_01_01_220520_create_consent_events_table.php`): tabla **append-only** (`granted|revoked`), `acted_by_user_id`, `subject_user_id`, `subject_patient_id`, `acting_capacity`, `related_consent_event_id` con índice único parcial para evitar doble revocación.

## Modelos Eloquent
* `App\Models\User` (`HasApiTokens`, `HasUuids` — UUIDv7 nativo en Laravel 13, normalización automática de `email` a minúsculas).
* `App\Models\PatientProfile` (`HasUuids`).
* `App\Models\CaregiverProfile` (`HasUuids`).
* `App\Models\ConsentEvent` (`HasUuids`, `UPDATED_AT = null`, bloqueo de `update`/`delete` mediante `LogicException`).

## Pruebas automatizadas
* `phpunit.xml` configurado contra PostgreSQL 18.7 (`medalarma_test`) para validar restricciones reales de BD (`uuidv7()`, `CHECK`, índices parciales e `inet`).
* `tests/Feature/IdentityAndProfilesTest.php`: cubre UUIDv7, unicidad case-insensitive de correo, tokens Sanctum, multi-rol paciente+cuidador, perfiles dependientes/autónomos y consentimientos append-only.
