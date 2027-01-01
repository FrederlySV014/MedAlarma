# Módulo 2 — Vinculaciones, permisos y auditoría

Resumen de lo implementado en `apps/backend` para el Módulo 2 sobre **Laravel 13** y **PostgreSQL 18.7**.

## Tablas y migraciones
* `patient_caregiver_relationships` (`2027_01_01_220600_create_patient_caregiver_relationships_table.php`): ciclo `pending|active|rejected|revoked`, `is_primary` con `CHECK (NOT is_primary OR status = 'active')`, índice único parcial para evitar duplicados activos/pendientes e índice único parcial `UNIQUE (patient_id) WHERE is_primary = true AND status = 'active'` (ADR-008). Todas las FKs usan `ON DELETE RESTRICT`.
* `relationship_permissions` (`2027_01_01_220610_create_relationship_permissions_table.php`): `UNIQUE (relationship_id, permission_key)` con `CHECK` de los 9 permisos granulares (`view_treatments`, `view_dose_history`, `manage_treatments`, `manage_reminders`, `receive_missed_dose_alerts`, `receive_skipped_dose_alerts`, `manage_dependent_profile`, `invite_caregivers`, `delegate_permissions`).
* `audit_logs` (`2027_01_01_220620_create_audit_logs_table.php`): tabla **append-only** con categorías `mutation|sensitive_read|auth|consent`, `metadata jsonb`, `ip_address inet` e índices por paciente, actor, categoría y entidad.

## Modelos y servicio de dominio
* `App\Models\PatientCaregiverRelationship` (`hasPermission()` verifica siempre `status === 'active'`).
* `App\Models\RelationshipPermission` (constantes de los 9 permisos).
* `App\Models\AuditLog` (`UPDATED_AT = null`, bloqueo de `update`/`delete` mediante `LogicException`).
* `App\Services\CaregiverRelationshipService`:
  * Creación atómica de paciente dependiente + cuidador principal activo + auditoría.
  * Delegación de permisos sin escalamiento de privilegios.
  * Transferencia atómica de cuidador principal (validando autoridad del actor: dueño autónomo o cuidador principal activo).
  * Protección contra revocación del único cuidador principal activo de un paciente dependiente y validación de autoridad del actor (dueño autónomo, cuidador principal activo o auto-revocación del cuidador).

## Pruebas automatizadas
* `tests/Feature/CaregiverRelationshipsAndAuditTest.php`: valida en PostgreSQL 18.7 (`medalarma_test`) las restricciones parciales, `CHECK`, no escalamiento de privilegios, transferencia atómica, bloqueo de orfandad y `audit_logs` append-only.
