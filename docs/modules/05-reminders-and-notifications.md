# Módulo 5 — Recordatorios, reglas de alerta y notificaciones idempotentes

Resumen de lo implementado en `apps/backend` para el Módulo 5 sobre **Laravel 13** y **PostgreSQL 18.7**.

## Tablas y migraciones
* `reminder_preferences` (`2027_01_01_220900_create_reminder_preferences_table.php`): preferencias de recordatorios locales por paciente (`advance_minutes`, `snooze_minutes`, `max_snoozes`, `quiet_hours_*`, `ON DELETE CASCADE`).
* `notification_preferences` (`2027_01_01_220910_create_notification_preferences_table.php`): preferencias normalizadas por `(user_id, notification_type, channel)` (`ON DELETE CASCADE`).
* `notification_devices` (`2027_01_01_220920_create_notification_devices_table.php`): tokens push con estado activo basado únicamente en `revoked_at IS NULL`, `token_refreshed_at` y `last_error_code` (`ON DELETE CASCADE`).
* `alert_rules` (`2027_01_01_220930_create_alert_rules_table.php`): reglas `dose_missed|dose_skipped` por vinculación con `delay_minutes` separado de `grace_period_minutes` (`ON DELETE RESTRICT`).
* `notification_outbox` (`2027_01_01_220940_create_notification_outbox_table.php`): outbox operativo mutable con `deduplication_key UNIQUE` contra reintentos de Redis y `payload jsonb` mínimo no sensible (`ON DELETE RESTRICT`).
* `notification_attempts` (`2027_01_01_220950_create_notification_attempts_table.php`): historial estrictamente **append-only** de cada intento de entrega (`UNIQUE (outbox_id, attempt_number)`).

## Modelos y servicio de dominio
* `App\Models\ReminderPreference`, `NotificationPreference`, `NotificationDevice` (scope `active()`), `AlertRule`, `NotificationOutbox` y `NotificationAttempt` (append-only con `LogicException`).
* `App\Services\AlertDispatchService`: verifica vinculación `active`, permiso exacto (`receive_missed_dose_alerts` o `receive_skipped_dose_alerts` sin requerir `view_dose_history`), regla activa y preferencia de canal, encola de forma idempotente en `notification_outbox` y registra cada intento en `notification_attempts`.

## Pruebas automatizadas
* `tests/Feature/RemindersAndNotificationsTest.php`: valida en PostgreSQL 18.7 (`medalarma_test`) idempotencia por `deduplication_key`, payload mínimo sin fuga de medicamento, intentos append-only, bloqueo por falta de permiso o preferencia desactivada y revocación de dispositivos.
