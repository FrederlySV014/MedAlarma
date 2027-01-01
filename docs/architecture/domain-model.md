# Modelo de Dominio — MedAlarma

Este documento define los principios del negocio, módulos, actores, entidades conceptuales, reglas operativas y arquitectura de datos de **MedAlarma**, alineado con las decisiones arquitectónicas ([decisions.md](decisions.md)) y el Modelo Entidad-Relación físico ([../database/erd.md](../database/erd.md)).

---

## 1. Principios fundamentales y límites clínicos

* **Propósito:** ayudar a pacientes y cuidadores a organizar tratamientos, recibir recordatorios confiables, registrar declaraciones sobre la administración de medicamentos y consultar el historial de adherencia.
* **Límite clínico obligatorio:** MedAlarma **no diagnostica, no prescribe ni modifica tratamientos médicos**. Tampoco recomienda dosis adicionales, ajustes ni cómo compensar una dosis omitida.
* **Naturaleza de las declaraciones:** una dosis marcada como `confirmed` significa que el usuario **declaró** haberla tomado; no constituye verificación clínica de ingesta.
* **Inmutabilidad histórica:** los tratamientos, pautas y declaraciones pasadas no se alteran retrospectivamente cuando cambia una indicación o se realiza una corrección.
* **Offline-first:** los recordatorios locales y el registro de declaraciones funcionan sin Internet en Flutter; la sincronización con Laravel es idempotente y tolerante a desconexiones.
* **Privacidad y mínimo privilegio:** el paciente es el centro del sistema; ningún cuidador accede sin autorización explícita y auditable.

---

## 2. Organización funcional por fases

### MVP (Alcance inicial)
1. Usuarios, perfiles y autenticación (`users`, Sanctum, sesiones).
2. Pacientes autónomos y dependientes (`patient_profiles`).
3. Cuidadores, vinculaciones, consentimientos verificables y permisos granulares (`caregiver_profiles`, `patient_caregiver_relationships`, `relationship_permissions`, `consent_events`).
4. Catálogo compartido y medicamentos personalizados (`medications`).
5. Tratamientos y pautas versionadas (`treatments`, `treatment_medications`).
6. Horarios normalizados y dosis programadas (`dosage_schedules`, `dosage_schedule_times`, `dosage_schedule_weekdays`, `scheduled_doses`).
7. Registro de adherencia, PRN, correcciones inmutables y sincronización offline (`dose_records`).
8. Recordatorios locales y notificaciones/alertas idempotentes (`reminder_preferences`, `notification_preferences`, `notification_devices`, `alert_rules`, `notification_outbox`, `notification_attempts`).
9. Auditoría de escrituras y lecturas sensibles (`audit_logs`).

### Fase 2 (Expansión planificada)
* Seguimiento voluntario de bienestar sin recopilación excesiva (`wellness_check_ins`).
* Control estimado de existencias y reposición, diferenciado del consumo confirmado (`medication_stock`, `stock_movements`).
* Resúmenes avanzados de adherencia derivados y recalculables (`adherence_summaries`).
* Integración con profesionales de salud (`clinician_profiles` y vinculación clínica autorizada).

### Futuras funcionalidades (Post-Fase 2)
* Asistente de voz.
* OCR para captura asistida de recetas/empaques (siempre validada por el usuario).
* Funcionalidades de IA sujetas a límites estrictos de seguridad clínica (sin prescripción ni recomendación de dosis).

---

## 3. Actores, perfiles y pacientes dependientes (ADR-001, ADR-002, ADR-008)

Existe una **única tabla de cuentas (`users`)**. Una misma persona puede gestionar sus propios tratamientos y, al mismo tiempo, acompañar a familiares como cuidador.

| Actor | Responsabilidad |
| :--- | :--- |
| **Paciente autónomo** | Posee cuenta propia (`profile_type = 'autonomous'`, `user_id NOT NULL`), gestiona sus tratamientos y controla qué cuidadores acceden. |
| **Paciente dependiente** | Perfil sin cuenta propia (`profile_type = 'dependent'`, `user_id IS NULL`), administrado por un **cuidador principal autorizado** (`is_primary = true`). |
| **Cuidador principal** | Administra el perfil dependiente, puede invitar cuidadores secundarios y delegar permisos dentro de los límites permitidos. |
| **Cuidador secundario** | Acompaña al paciente y actúa únicamente dentro de los permisos explícitamente concedidos. |
| **Profesional de salud** *(Fase 2)* | Seguimiento autorizado de adherencia y reportes bajo consentimiento explícito. |
| **Administrador** | Gestión operativa y del catálogo compartido (`scope = 'platform'`); todo acceso sensible queda auditado. |

### Reglas de administración de pacientes dependientes (GUARDIAN)
* **Fuente única de verdad:** se elimina `managed_by_user_id`. La responsabilidad principal se representa únicamente en `patient_caregiver_relationships` con `is_primary = true` y `status = 'active'`, protegida por un índice único parcial que garantiza **a lo sumo un cuidador principal activo por paciente**.
* **Autorización operativa vs. representación legal:** ser cuidador principal en MedAlarma es una autorización operativa dentro de la plataforma y **no presume ni sustituye la representación legal** de una persona (tutela, curatela o patria potestad).
* **No escalamiento de privilegios:** un cuidador secundario jamás puede delegar permisos superiores a los que él mismo posee.
* **Transferencia de responsabilidad:** cambiar el cuidador principal se realiza de forma atómica en una transacción (se desmarca `is_primary` en el actual y se activa en el nuevo cuidador activo), conservando íntegramente el historial del paciente y registrando el evento en `audit_logs`.
* **Revocación y protección contra orfandad:** no se permite revocar al único cuidador principal activo de un perfil `dependent` sin antes transferir la responsabilidad principal o vincular una cuenta propia al paciente. Si el cuidador principal pierde acceso a su cuenta, el sistema contempla un flujo de recuperación verificada (ver puntos pendientes).
* **Transición dependiente → autónomo:** un paciente dependiente puede vincular posteriormente una cuenta `users` propia (`user_id` pasa de `NULL` a su UUID y `profile_type` cambia a `autonomous`) conservando todo su historial; el paciente pasa a tener control soberano sobre las vinculaciones existentes.
* **Transición autónomo con administración asistida:** un paciente autónomo que necesite apoyo administrativo puede designar a un cuidador con `is_primary = true` y permisos amplios manteniendo su propia cuenta (`autonomous`) y facultad de revocación; una transición completa a `dependent` (desvinculando su cuenta) solo se admite mediante un procedimiento verificado y auditado.

---

## 4. Consentimientos y permisos granulares (ADR-003)

Se separan expresamente dos dominios distintos que **nunca se sustituyen entre sí**:

1. **Consentimientos de privacidad y tratamiento de datos (`consent_events`):**
   * Tabla estrictamente **append-only** que registra eventos inmutables `granted` y `revoked`, el tipo de consentimiento (`privacy_policy`, `terms_of_service`, `health_data_processing`, `caregiver_data_sharing`), la versión del documento, quién actuó (`acted_by_user_id`), sobre qué titular (`subject_user_id` y/o `subject_patient_id`) y la capacidad declarada (`self`, `primary_caregiver_declared`, `legal_representative_declared`).
   * Un permiso operativo de acceso jamás sustituye un consentimiento de protección de datos personales.
2. **Autorización operativa de cuidadores (`patient_caregiver_relationships` + `relationship_permissions`):**
   * Ciclo de vida de la vinculación: `pending` → `active` | `rejected` | `revoked`.
   * Permisos independientes:
     * `view_treatments` — consultar tratamientos y pautas.
     * `view_dose_history` — consultar historial de dosis y adherencia.
     * `manage_treatments` — crear/modificar tratamientos, pautas y medicamentos personales.
     * `manage_reminders` — configurar preferencias de recordatorios del paciente.
     * `receive_missed_dose_alerts` — recibir alertas por dosis no confirmadas tras el periodo de gracia.
     * `receive_skipped_dose_alerts` — recibir alertas cuando se declara una dosis omitida (`skipped`).
     * `manage_dependent_profile` — administrar datos del perfil dependiente.
     * `invite_caregivers` — invitar nuevos cuidadores para el paciente.
     * `delegate_permissions` — otorgar/revocar permisos a otros cuidadores (sin exceder los propios).
   * Un cuidador puede tener permiso para recibir alertas (`receive_missed_dose_alerts` o `receive_skipped_dose_alerts`) **sin** tener acceso a `view_dose_history` ni `view_treatments`.

---

## 5. Medicamentos, catálogo y pautas versionadas (ADR-004, ADR-009)

### Catálogo compartido y medicamentos personalizados (`medications`)
* **`scope = 'platform'` (`patient_id IS NULL`):** catálogo compartido mantenido por administradores de la plataforma; visible para todos los usuarios activos.
* **`scope = 'personal'` (`patient_id IS NOT NULL`):** medicamento registrado por o para un paciente específico; visible **únicamente** para ese paciente y sus cuidadores autorizados. Nunca aparece en el catálogo compartido.
* **Desactivación no destructiva (`is_active = false`):** desactivar un medicamento del catálogo impide seleccionarlo en nuevos tratamientos, pero **no afecta** tratamientos ni dosis históricas que lo referencian.
* **Separación farmacológica básica (sin conversiones automáticas en el MVP):**
  * En `medications`: concentración/contenido (`strength_value`, `strength_unit`, `strength_display`), presentación farmacéutica (`pharmaceutical_form`, ej. `tableta`) y unidad de inventario por defecto (`default_inventory_unit`, para Fase 2).
  * En `treatment_medications`: cantidad indicada por administración (`dosage_quantity`, ej. `1`) y unidad de administración (`dosage_unit`, ej. `tableta`). Nunca se confunde `500 mg` con `1 tableta` ni se realizan conversiones automáticas.

### Versionado no destructivo de pautas y horarios
Tanto `treatment_medications` como `dosage_schedules` son **versionados** (`version_group_id`, `version_number`, `previous_version_id`, `effective_from`, `effective_to`, `is_current`):
1. Al modificar una pauta o un horario, se cierra la versión vigente (`is_current = false`, `effective_to = now()`, `status = 'superseded'`).
2. Se crea una nueva versión vinculada vía `previous_version_id`.
3. Todas las `scheduled_doses` pasadas permanecen inalteradas y conservan su **fotografía (snapshot)** del medicamento, concentración, presentación, cantidad y unidad.
4. Solo se marcan como `cancelled` las `scheduled_doses` **futuras en estado `pending`** de la versión anterior y se generan nuevas ocurrencias con la nueva versión.

### Normalización de horarios y medicamentos PRN (`as_needed`)
* **Medicamentos programados (`treatment_medications.schedule_mode = 'scheduled'`):** utilizan `dosage_schedules` (`daily_times`, `interval_hours`, `specific_weekdays`) junto con las tablas normalizadas `dosage_schedule_times` y `dosage_schedule_weekdays` (sin campos JSONB para horarios o días). Las ocurrencias concretas se generan en `scheduled_doses` por ventana deslizante (ej. 14–30 días), conservando la zona horaria IANA (`America/Lima` por defecto) y la hora local original (`local_date`, `local_time`).
* **Medicamentos según necesidad (`treatment_medications.schedule_mode = 'as_needed'`):** **no** crean `dosage_schedules`, **no** generan `scheduled_doses` ni recordatorios automáticos. Conservan `prn_indication` (indicación registrada por el usuario) y sus administraciones se registran directamente en `dose_records` con `administration_type = 'prn'` y `scheduled_dose_id IS NULL`.

---

## 6. Historial de dosis, correcciones y sincronización offline (ADR-007)

### Estados de `scheduled_doses` (proyección transaccional del estado vigente)
| Estado | Significado |
| :--- | :--- |
| `pending` | Dosis programada aún sin declaración dentro de su ventana. |
| `confirmed` | El usuario declaró haber tomado la dosis. |
| `skipped` | El usuario declaró que no tomó la dosis. |
| `unable_to_confirm` | El usuario declaró que no puede confirmar lo sucedido (no se interpreta automáticamente como omisión). |
| `missed` | Venció `grace_period_minutes` sin declaración registrada. |
| `cancelled` | La dosis dejó de corresponder (cambio de versión de pauta, pausa o cancelación de tratamiento). |

### Flujo de declaraciones, correcciones y sincronización
1. **`dose_records` es append-only:** cada evento tiene `client_event_id` (UUIDv7 generado en el cliente), `record_type` (`declaration`, `correction`, `system_missed`), `outcome`, `recorded_by_user_id`, `recorded_at_device` y `synced_at`.
2. **Idempotencia:** reenviar un evento con el mismo `client_event_id` devuelve el resultado ya persistido sin duplicar filas ni alertas.
3. **Proyección atómica:** cada inserción válida en `dose_records` bloquea la fila correspondiente de `scheduled_doses` (`SELECT ... FOR UPDATE`) y actualiza `status` y `current_dose_record_id` dentro de la misma transacción.
4. **Declaración tardía sobre `missed`:** si una dosis pasó a `missed` (`system_missed`) y el usuario declara después, se inserta un nuevo `dose_records` (`record_type = 'declaration'`), se conserva el `system_missed` original en el historial y la proyección de `scheduled_doses` pasa al resultado declarado.
5. **Declaraciones incompatibles:** si la dosis ya tiene una declaración vigente (`confirmed`, `skipped`, `unable_to_confirm`) y llega otra `declaration` con distinto `client_event_id`, el backend responde con conflicto (`409 Conflict`) informando el `current_dose_record_id` para que el cliente emita una `correction` explícita.
6. **Correcciones (`record_type = 'correction'`):** requieren `supersedes_record_id` (apuntando al registro vigente de la misma dosis/pauta) y `correction_reason`. Un índice único parcial sobre `supersedes_record_id` garantiza una cadena lineal sin bifurcaciones ni ciclos.
7. **Autorización de correcciones sobre registros de terceros:**
   * Un paciente autónomo puede corregir cualquier registro de su propio perfil.
   * El cuidador principal de un dependiente puede corregir registros de cuidadores secundarios.
   * Un cuidador secundario solo puede corregir sus propios registros, salvo que posea `manage_treatments`. Toda corrección sobre un registro de otro usuario se audita obligatoriamente en `audit_logs`.

### Cálculo de adherencia (solo dosis programadas)
$$\text{Adherencia (\%)} = \frac{\text{Dosis confirmadas}}{\text{Dosis evaluables}} \times 100$$

* **Evaluables (denominador):** dosis programadas con estado vigente `confirmed`, `skipped` o `missed`.
* **Excluidas del denominador:** `pending`, `cancelled`, `unable_to_confirm` *(se reportan por separado para no distorsionar el porcentaje como omisión)* y administraciones `prn` *(se reportan en sección independiente de uso según necesidad)*.

---

## 7. Recordatorios, alertas idempotentes y zonas horarias

* **Separación de tiempos:**
  * `scheduled_doses.grace_period_minutes`: tiempo de tolerancia del **paciente** tras `scheduled_at` antes de marcar la dosis como `missed`.
  * `alert_rules.delay_minutes`: tiempo de espera adicional tras el evento (`dose_missed` o `dose_skipped`) antes de notificar al **cuidador**.
* **Evaluación estricta de alertas:** antes de despachar cualquier notificación a un cuidador, el worker de Redis verifica: vinculación `active`, permiso específico (`receive_missed_dose_alerts` o `receive_skipped_dose_alerts`), regla `alert_rules.is_active = true` y preferencia del destinatario en `notification_preferences` (por tipo de notificación, canal y horas silenciosas).
* **Idempotencia y privacidad en notificaciones (`notification_outbox` + `notification_attempts`):** el outbox operativo usa `deduplication_key UNIQUE` combinando evento origen, destinatario, regla y canal para impedir duplicados por reintentos de Redis, mientras `notification_attempts` conserva el historial append-only de cada intento. Los payloads push omiten información médica innecesaria (sin diagnósticos ni detalles sensibles visibles en pantalla bloqueada).
* **Tokens push (`notification_devices`):** soporta rotación (`token_refreshed_at`), revocación (`revoked_at`) y desactivación automática ante errores permanentes de FCM/APNs (`last_error_code`).
* **Cambios de zona horaria y horario de verano (DST):** si cambia `patient_profiles.timezone`, las dosis pasadas conservan intactos `scheduled_at`, `scheduled_timezone`, `local_date` y `local_time`; solo se recalculan las dosis futuras en estado `pending`.

---

## 8. Eliminación, anonimización y protección de datos

* **Sin `ON DELETE CASCADE` destructivos en datos históricos:** eliminar o desactivar una cuenta **no** borra automáticamente historiales de dosis, tratamientos, consentimientos ni auditoría (`ON DELETE RESTRICT`).
* **Desactivación y anonimización:** las cuentas se desactivan (`is_active = false`, `deactivated_at`) y, ante solicitudes de supresión compatibles con obligaciones legales de conservación, los datos identificativos (PII) se anonimizan (`anonymized_at`) preservando la integridad referencial y los registros de auditoría/consentimiento.
* **Auditoría integral (`audit_logs`):** registra tanto mutaciones relevantes como **consultas sensibles** (visualización de historial de dosis por cuidadores, exportación de datos, cambios de permisos o transferencias de responsabilidad).
* **Marco normativo:** el diseño contempla controles técnicos orientados al cumplimiento de la **Ley peruana N.° 29733** y su normativa reglamentaria vigente; las políticas definitivas de retención, supresión y textos legales deberán validarse con asesoría jurídica antes del lanzamiento a producción.

---

## 9. Arquitectura de datos y sincronización

```mermaid
flowchart LR
    Mobile["Flutter 3.50.4 / Dart 3.14.4\nSQLite · Alarmas locales · Cola offline · UUIDv7"]
    Web["Next.js 16.5.3 / React 19\nPortal · Seguimiento · Administración"]
    API["Laravel 13 (Monolito modular)\nSanctum · Reglas · Permisos · Sync idempotente"]
    PG[("PostgreSQL 18.7\nFuente central de verdad · uuidv7()")]
    Redis[("Redis 8.12.2\nCaché · Colas · Alertas")]

    Mobile <-->|"HTTPS · REST · OpenAPI"| API
    Web <-->|"HTTPS · REST · OpenAPI"| API
    API <--> PG
    API <--> Redis
```
