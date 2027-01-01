# Módulo 4 — Horarios normalizados, dosis, PRN y adherencia

Resumen de lo implementado en `apps/backend` para el Módulo 4 sobre **Laravel 13** y **PostgreSQL 18.7**.

## Tablas y migraciones
* `dosage_schedules` (`2027_01_01_220800_create_dosage_schedules_table.php`): horarios **versionados** (`daily_times|interval_hours|specific_weekdays`), sin JSONB y exclusivos para pautas `scheduled`.
* `dosage_schedule_times` (`2027_01_01_220810_create_dosage_schedule_times_table.php`): horas normalizadas con `UNIQUE (dosage_schedule_id, time_of_day)`.
* `dosage_schedule_weekdays` (`2027_01_01_220820_create_dosage_schedule_weekdays_table.php`): días ISO (`1..7`) con `CHECK` y `UNIQUE (dosage_schedule_id, day_of_week)`.
* `scheduled_doses` (`2027_01_01_220830_create_scheduled_doses_table.php`): ocurrencias individuales con snapshots inmutables del medicamento/pauta, zona horaria IANA (`scheduled_timezone`, `local_date`, `local_time`), `grace_period_minutes` y proyección transaccional (`status` + `current_dose_record_id`).
* `dose_records` (`2027_01_01_220840_create_dose_records_table.php`): libro **append-only** (ADR-007) con `administration_type` (`scheduled|prn`), `record_type` (`declaration|correction|system_missed`), `supersedes_record_id` (índice único parcial anti-bifurcaciones), `client_event_id UNIQUE`, `CHECK` impidiendo `system_missed` en PRN, y trigger PostgreSQL `trg_dose_records_integrity` que garantiza coincidencia de paciente/pauta/dosis entre `scheduled_doses`, `dose_records` y `supersedes_record_id`.

## Modelos y servicio de dominio
* `App\Models\DosageSchedule`, `DosageScheduleTime`, `DosageScheduleWeekday`, `ScheduledDose` y `DoseRecord` (append-only con `LogicException`).
* `App\Services\DoseTrackingService`: `markMissedBySystem()`, `recordScheduledDeclaration()` (idempotente + declaración tardía sobre `missed` + rechazo de declaración duplicada incompatible), `correctScheduledDose()` (con auditoría), `recordPrnAdministration()` y `calculateScheduledAdherence()` (excluyendo `pending`, `cancelled`, `unable_to_confirm` y `prn`).

## Pruebas automatizadas
* `tests/Feature/SchedulesDosesAndAdherenceTest.php`: valida en PostgreSQL 18.7 (`medalarma_test`) restricciones de horarios, flujo completo `HISTORY` (`missed → late declaration → idempotent retry → conflict → correction`), trigger de integridad cruzada, bloqueo `system_missed` en PRN y cálculo de adherencia.
