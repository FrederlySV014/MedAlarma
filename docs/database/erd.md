# Mapa de Datos e Invariantes — PostgreSQL 18.7

Resumen visual y reglas de integridad críticas de **MedAlarma** sobre **PostgreSQL 18.7** y **Laravel 13**.

> **Nota documental:** Este archivo define el mapa de entidades, relaciones e invariantes clave. El detalle exacto de cada columna e índice vive en las migraciones de `apps/backend/database/migrations/` (fuente física de verdad) y en los resúmenes incrementales de `docs/modules/`.

---

## 1. Convenciones globales

* **PKs:** `uuid PRIMARY KEY DEFAULT uuidv7()` en servidor; UUIDv7 generados localmente en Flutter para eventos offline (ADR-005).
* **Fechas y horas:** `timestamptz` (UTC) + zona horaria IANA por paciente (`America/Lima` por defecto).
* **Estados:** `varchar` + restricciones `CHECK`.
* **Cantidades/dosis:** `numeric(10,3)` (sin conversiones farmacológicas automáticas en el MVP).
* **Inmutabilidad:** `consent_events`, `dose_records`, `notification_attempts` y `audit_logs` son **append-only**.
* **Eliminación:** `ON DELETE RESTRICT` en todo dato histórico, consentimiento y auditoría; solo `ON DELETE CASCADE` en configuraciones operativas no clínicas (`reminder_preferences`, `notification_preferences`, `notification_devices`).
* **Ciclo de vida de cuentas y perfiles:** `is_active` + `deactivated_at` / `anonymized_at` (sin `deleted_at` en `patient_profiles` ni `caregiver_profiles` para evitar borrados lógicos ambiguos).

---

## 2. Diagrama Entidad-Relación (MVP)

```mermaid
erDiagram
    users ||--o| patient_profiles : "owns_autonomous"
    users ||--o| caregiver_profiles : "has_profile"
    users ||--o{ consent_events : "acts_on"
    users ||--o{ notification_preferences : "configures"
    users ||--o{ notification_devices : "registers"
    users ||--o{ notification_outbox : "receives"
    users ||--o{ audit_logs : "acts_in"

    patient_profiles ||--o{ consent_events : "subject_of"
    patient_profiles ||--o{ patient_caregiver_relationships : "authorizes"
    caregiver_profiles ||--o{ patient_caregiver_relationships : "accompanies"
    patient_caregiver_relationships ||--o{ relationship_permissions : "grants"
    patient_caregiver_relationships ||--o{ alert_rules : "defines"

    patient_profiles ||--o| reminder_preferences : "configures"
    patient_profiles ||--o{ medications : "owns_personal"
    patient_profiles ||--o{ treatments : "owns"
    treatments ||--o{ treatment_medications : "contains"
    medications ||--o{ treatment_medications : "used_in"
    treatment_medications ||--o| treatment_medications : "previous_version"

    treatment_medications ||--o{ dosage_schedules : "defines_when_scheduled"
    dosage_schedules ||--o| dosage_schedules : "previous_version"
    dosage_schedules ||--o{ dosage_schedule_times : "has_times"
    dosage_schedules ||--o{ dosage_schedule_weekdays : "has_weekdays"
    dosage_schedules ||--o{ scheduled_doses : "generates"
    treatment_medications ||--o{ scheduled_doses : "referenced_by"

    scheduled_doses ||--o{ dose_records : "recorded_by"
    treatment_medications ||--o{ dose_records : "records_prn_or_scheduled"
    dose_records ||--o| dose_records : "supersedes"

    scheduled_doses ||--o{ notification_outbox : "triggers"
    alert_rules ||--o{ notification_outbox : "produces"
    notification_outbox ||--o{ notification_attempts : "logs_attempts"
```

---

## 3. Entidades del MVP e invariantes críticas por módulo

### Módulo 1 — Identidad, perfiles y consentimientos
* **`users`:** PK UUIDv7, unicidad case-insensitive con índice `UNIQUE (lower(email))`, `role` (`user|admin`), `is_active`, `deactivated_at`, `anonymized_at`. Tablas Laravel adaptadas: `sessions.user_id` (`uuid`) y Sanctum `personal_access_tokens` con `uuidMorphs('tokenable')`.
* **`patient_profiles`:** `profile_type` (`autonomous|dependent`), `user_id` nullable con `CHECK ((profile_type = 'autonomous' AND user_id IS NOT NULL) OR (profile_type = 'dependent' AND user_id IS NULL))` e índice parcial `UNIQUE (user_id) WHERE user_id IS NOT NULL`. Sin `managed_by_user_id` ni `deleted_at`.
* **`caregiver_profiles`:** 1:1 con `users`, `is_active`, `anonymized_at` (sin `deleted_at`).
* **`consent_events` *(append-only)*:** `event_type` (`granted|revoked`), `consent_type` (`privacy_policy|terms_of_service|health_data_processing|caregiver_data_sharing`), `document_version`, `acted_by_user_id`, `subject_user_id`, `subject_patient_id`, `acting_capacity` (`self|primary_caregiver_declared|legal_representative_declared`), `related_consent_event_id`.
  * *Invariantes:* al menos un titular (`subject_user_id` o `subject_patient_id`); un `revoked` referencia un único `granted` del mismo titular y tipo (`UNIQUE (related_consent_event_id) WHERE related_consent_event_id IS NOT NULL`).

### Módulo 2 — Cuidadores, vinculaciones y permisos
* **`patient_caregiver_relationships`:** `status` (`pending|active|rejected|revoked`), `is_primary` con `CHECK (NOT is_primary OR status = 'active')`.
  * *Índices parciales:* `UNIQUE (patient_id, caregiver_id) WHERE status IN ('pending', 'active')` y `UNIQUE (patient_id) WHERE is_primary = true AND status = 'active'`.
  * *Regla transaccional:* todo perfil `dependent` se crea y mantiene con un cuidador principal activo; transferir o revocar es atómico.
* **`relationship_permissions`:** `UNIQUE (relationship_id, permission_key)` con los 9 permisos independientes (`view_treatments`, `view_dose_history`, `manage_treatments`, `manage_reminders`, `receive_missed_dose_alerts`, `receive_skipped_dose_alerts`, `manage_dependent_profile`, `invite_caregivers`, `delegate_permissions`). Un cuidador secundario nunca delega permisos superiores a los propios.

### Módulo 3 — Catálogo de medicamentos y tratamientos versionados
* **`medications`:** `scope` (`platform|personal`), `patient_id` nullable con `CHECK ((scope = 'platform' AND patient_id IS NULL) OR (scope = 'personal' AND patient_id IS NOT NULL))`, `is_active` (desactivación lógica). Separa concentración (`strength_value`, `strength_unit`, `strength_display`), presentación (`pharmaceutical_form`) y unidad de inventario (`default_inventory_unit`).
* **`treatments`:** `status` (`active|paused|completed|cancelled`), `CHECK (end_date IS NULL OR end_date >= start_date)`.
* **`treatment_medications` *(versionada)*:** `version_group_id`, `version_number`, `previous_version_id`, `is_current`, `effective_from`, `effective_to`, `schedule_mode` (`scheduled|as_needed`), `dosage_quantity > 0`, `dosage_unit`, `route`, `prn_indication`, `status` (`active|paused|completed|cancelled|superseded`).
  * *Índices parciales:* `UNIQUE (version_group_id) WHERE is_current = true` y `UNIQUE (previous_version_id) WHERE previous_version_id IS NOT NULL`.

### Módulo 4 — Horarios normalizados, dosis y adherencia
* **`dosage_schedules` *(versionada, solo `scheduled`)*:** `frequency_type` (`daily_times|interval_hours|specific_weekdays`), `interval_hours`, `timezone`, `grace_period_minutes`, `starts_at`, `ends_at`. En `interval_hours`, las ocurrencias se calculan a partir de `starts_at` (ancla fija, nunca desde la hora real de confirmación).
* **`dosage_schedule_times`** (`UNIQUE (dosage_schedule_id, time_of_day)`) y **`dosage_schedule_weekdays`** (`day_of_week BETWEEN 1 AND 7`, `UNIQUE (dosage_schedule_id, day_of_week)`).
* **`scheduled_doses`:** `UNIQUE (dosage_schedule_id, scheduled_at)`, `scheduled_at`, `scheduled_timezone`, `local_date`, `local_time`, `grace_period_minutes`, proyección transaccional (`status` en `pending|confirmed|skipped|missed|cancelled|unable_to_confirm` + `current_dose_record_id`) y snapshot inmutable (`medication_name_snapshot`, `medication_strength_snapshot`, `pharmaceutical_form_snapshot`, `dosage_quantity_snapshot`, `dosage_unit_snapshot`).
* **`dose_records` *(append-only, sin `UNIQUE(scheduled_dose_id)`)*:** `administration_type` (`scheduled|prn`), `scheduled_dose_id` nullable, `treatment_medication_id`, `patient_id`, `recorded_by_user_id`, `record_type` (`declaration|correction|system_missed`), `outcome` (`confirmed|skipped|unable_to_confirm|missed`), `supersedes_record_id`, `correction_reason`, `quantity_taken`, `quantity_unit`, `source` (`mobile|web|system`), `client_event_id UNIQUE`, `recorded_at_device`, `synced_at`.
  * *Invariantes críticas:*
    * `scheduled` exige `scheduled_dose_id NOT NULL`; `prn` exige `scheduled_dose_id IS NULL`.
    * `system_missed` solo aplica a `administration_type = 'scheduled'` (`outcome = 'missed'`, `source = 'system'`, `recorded_by_user_id IS NULL`).
    * `correction` exige `supersedes_record_id NOT NULL` (`<> id`) y `correction_reason` no vacío, con `UNIQUE (supersedes_record_id) WHERE supersedes_record_id IS NOT NULL`.
    * Coherencia cruzada (transacción + constraint/trigger al implementar Módulo 4): `scheduled_doses`, `dose_records`, `current_dose_record_id` y `supersedes_record_id` deben pertenecer siempre al mismo paciente, dosis y versión de pauta, sin ciclos.

### Módulo 5 — Recordatorios, alertas e idempotencia
* **`reminder_preferences`:** 1:1 con `patient_profiles` (`advance_minutes`, `snooze_minutes`, `max_snoozes`, `quiet_hours_*`).
* **`notification_preferences`:** `UNIQUE (user_id, notification_type, channel)` (`missed_dose_alert|skipped_dose_alert|caregiver_invitation|system_notice`).
* **`notification_devices`:** `device_token UNIQUE`, `platform` (`android|ios|web`), `token_refreshed_at`, `revoked_at` (estado activo determinado por `revoked_at IS NULL`), `last_error_code`.
* **`alert_rules`:** `UNIQUE (relationship_id, trigger_type)` (`dose_missed|dose_skipped`), `delay_minutes` (espera adicional tras el evento, independiente de `grace_period_minutes`).
* **`notification_outbox` *(mutable)*:** `deduplication_key UNIQUE`, `event_type`, `user_id`, `scheduled_dose_id`, `dose_record_id`, `alert_rule_id`, `channel`, `status` (`queued|sent|failed|suppressed`), `payload` (mínimo no sensible), `sent_at`.
* **`notification_attempts` *(append-only)*:** registra cada intento de envío (`outbox_id FK`, `attempt_number`, `status`, `error_code`, `error_message`, `attempted_at`).

### Módulo 6 — Auditoría (MVP)
* **`audit_logs` *(append-only)*:** `actor_user_id`, `patient_id`, `event_category` (`mutation|sensitive_read|auth|consent`), `action`, `entity_type`, `entity_id`, `metadata` (sin secretos), `ip_address`, `created_at`.

---

## 4. Orden de implementación vertical (módulos en Laravel 13)

1. **Módulo 1 — Identidad y perfiles:** `users` (UUIDv7), `sessions` (`uuid`), Sanctum (`uuidMorphs`), `patient_profiles`, `caregiver_profiles`, `consent_events` + tests PHPUnit en PostgreSQL 18.7.
2. **Módulo 2 — Vinculaciones y permisos:** `patient_caregiver_relationships`, `relationship_permissions`, `audit_logs`.
3. **Módulo 3 — Medicamentos y tratamientos:** `medications`, `treatments`, `treatment_medications`.
4. **Módulo 4 — Horarios, dosis y sync offline:** `dosage_schedules`, `dosage_schedule_times`, `dosage_schedule_weekdays`, `scheduled_doses`, `dose_records`.
5. **Módulo 5 — Recordatorios y alertas:** `reminder_preferences`, `notification_preferences`, `notification_devices`, `alert_rules`, `notification_outbox`, `notification_attempts`.

*(Fase 2 reservada sin ruptura: `adherence_summaries`, `wellness_check_ins`, `medication_stock`, `stock_movements`, `clinician_profiles`.)*
