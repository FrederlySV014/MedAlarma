# Módulo 3 — Medicamentos y tratamientos versionados

Resumen de lo implementado en `apps/backend` para el Módulo 3 sobre **Laravel 13** y **PostgreSQL 18.7**.

## Tablas y migraciones
* `medications` (`2027_01_01_220700_create_medications_table.php`): ámbito dual `scope` (`platform|personal`) con `CHECK` excluyente sobre `patient_id` (ADR-009), desactivación no destructiva (`is_active`), separación de concentración (`strength_value`, `strength_unit`, `strength_display`), presentación (`pharmaceutical_form`) y unidad de inventario (`default_inventory_unit`).
* `treatments` (`2027_01_01_220710_create_treatments_table.php`): plan de tratamiento por paciente con `status` (`active|paused|completed|cancelled`) y validación de rango de fechas.
* `treatment_medications` (`2027_01_01_220720_create_treatment_medications_table.php`): pautas **versionadas** (`version_group_id`, `version_number`, `previous_version_id`, `is_current`, `effective_from`, `effective_to`), soporte para `schedule_mode` (`scheduled|as_needed`) + `prn_indication`, cantidad y unidad separadas de la concentración, e índices únicos parciales para garantizar una sola versión vigente y una sola sucesora por versión.

## Modelos y servicio de dominio
* `App\Models\Medication` (scopes `platformCatalog()` y `availableForPatient()`).
* `App\Models\Treatment` (relación `currentMedications()`).
* `App\Models\TreatmentMedication` (generación automática de `version_group_id` UUIDv7).
* `App\Services\TreatmentService`:
  * Validación de estado activo y propiedad de medicamentos personales al asociarlos a un tratamiento.
  * Versionado atómico no destructivo (`createNewRegimenVersion`) con `lockForUpdate()`, cierre de `dosage_schedules` vigentes, cancelación únicamente de `scheduled_doses` futuras en estado `pending` y registro en `audit_logs`.

## Pruebas automatizadas
* `tests/Feature/MedicationsAndTreatmentsTest.php`: valida en PostgreSQL 18.7 (`medalarma_test`) el aislamiento `platform`/`personal`, `CHECK` de ámbito, bloqueo de medicamentos inactivos o ajenos, versionado no destructivo y modo PRN (`as_needed`).
