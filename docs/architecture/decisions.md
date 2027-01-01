# Registro de Decisiones de Arquitectura (ADRs)

Este documento registra las decisiones estructurales clave de **MedAlarma** antes de implementar las migraciones en **Laravel 13** sobre **PostgreSQL 18.7**.

---

## ADR-001: Cuenta única multi-rol (`users` + perfiles desacoplados)

* **Estado:** Aceptada
* **Contexto:** Una misma persona puede gestionar sus propios tratamientos como paciente y, simultáneamente, acompañar a uno o más familiares como cuidador. Separar tablas de autenticación por rol obligaría a duplicar cuentas y credenciales.
* **Decisión:** Utilizar una única tabla `users` para identidad y autenticación, desacoplando los roles del dominio en perfiles (`patient_profiles`, `caregiver_profiles` y, en fases futuras, `clinician_profiles`) y relaciones explícitas (`patient_caregiver_relationships`).
* **Consecuencias positivas:**
  * Elimina cuentas duplicadas y simplifica el inicio de sesión único en móvil y web.
  * Permite escalar hacia nuevos roles (profesionales de salud) sin alterar la tabla `users`.
* **Consecuencias negativas o compromisos:**
  * La capa de autorización en Laravel debe evaluar el contexto activo (perfil de paciente o vinculación de cuidador) en cada petición, no solo un rol global en `users`.
* **Alternativas consideradas:** Tablas independientes `patients` y `caregivers` con autenticación separada (descartada por fricción UX y duplicación de identidad).

---

## ADR-002: Soporte para perfiles de pacientes dependientes (`patient_profiles.user_id` nullable)

* **Estado:** Aceptada (actualizada por ADR-008)
* **Contexto:** En el cuidado familiar es frecuente gestionar tratamientos de adultos mayores o menores que no poseen cuenta ni teléfono propio.
* **Decisión:** Mantener `patient_profiles.user_id` como `NULL` permitido y diferenciar el perfil mediante `profile_type` (`autonomous` | `dependent`), permitiendo vincular una cuenta propia en el futuro sin perder el historial clínico del paciente. La responsabilidad administrativa principal se gestiona exclusivamente mediante `patient_caregiver_relationships.is_primary = true` (ver ADR-008), eliminando `managed_by_user_id`.
* **Consecuencias positivas:**
  * Soporta pacientes dependientes desde el MVP sin duplicar fuentes de verdad sobre quién los administra.
  * Permite la transición de dependiente a autónomo vinculando una cuenta `users` al mismo `patient_profiles.id`.
* **Consecuencias negativas o compromisos:**
  * Requiere índices únicos parciales (`WHERE user_id IS NOT NULL`) y reglas de negocio explícitas para evitar perfiles dependientes huérfanos sin cuidador principal activo.
* **Alternativas consideradas:** Columna `managed_by_user_id` en `patient_profiles` (descartada por duplicar la responsabilidad principal representada en `patient_caregiver_relationships`).

---

## ADR-003: Consentimientos verificables y permisos granulares separados

* **Estado:** Aceptada (refinada)
* **Contexto:** Los datos de salud son datos personales sensibles sujetos a obligaciones de protección de datos en Perú (Ley N.° 29733 y su reglamento vigente). El diseño inicial mezclaba `accepted_at` y `revoked_at` en una tabla declarada append-only y no separaba con suficiente nitidez el consentimiento de privacidad de la autorización de acceso de cuidadores.
* **Decisión:**
  1. Modelar los consentimientos mediante una tabla estrictamente **append-only** (`consent_events`) que registra eventos inmutables de tipo `granted` y `revoked`, indicando quién actuó, sobre qué titular (cuenta o perfil dependiente), el documento/versión y la capacidad declarada (`self`, `primary_caregiver_declared`, `legal_representative_declared`).
  2. Separar expresamente los consentimientos de privacidad/tratamiento de datos de las autorizaciones de compartición y permisos operativos de cuidadores (`patient_caregiver_relationships` + `relationship_permissions`).
* **Consecuencias positivas:**
  * Historial verificable sin contradicciones con el principio append-only.
  * Un permiso operativo de acceso nunca sustituye un consentimiento de privacidad ni presume representación legal automática.
* **Consecuencias negativas o compromisos:**
  * Consultar el estado vigente de un consentimiento requiere evaluar el último evento no revocado (o indexar por tipo/titular/fecha).
* **Alternativas consideradas:** Actualizar `revoked_at` sobre la misma fila en `user_consents` (descartada por romper el principio append-only y dificultar la auditoría de revocaciones).

---

## ADR-004: Separación de pautas versionadas, horarios normalizados, dosis programadas y registros

* **Estado:** Aceptada (refinada)
* **Contexto:** Modificar una pauta o un horario no debe alterar retrospectivamente la interpretación de dosis pasadas. Además, los campos JSONB para horarios/días dificultan validaciones declarativas y consultas relacionales, y los medicamentos de uso según necesidad (PRN) no tienen horarios fijos.
* **Decisión:**
  1. Versionar de forma no destructiva `treatment_medications` y `dosage_schedules` (`version_group_id`, `version_number`, `previous_version_id`, `effective_from`, `effective_to`, `is_current`).
  2. Normalizar horarios y días de la semana en `dosage_schedule_times` y `dosage_schedule_weekdays` (reemplazando `times_of_day` y `days_of_week` JSONB).
  3. Separar medicamentos programados (`schedule_mode = 'scheduled'`) de medicamentos según necesidad (`schedule_mode = 'as_needed'`), evitando generar `dosage_schedules` o `scheduled_doses` artificiales para PRN.
  4. Almacenar en `scheduled_doses` una fotografía (snapshot) inmutable de nombre, concentración, presentación, cantidad y unidad del medicamento al momento de generar la ocurrencia.
* **Consecuencias positivas:**
  * Historial fiel e inalterable incluso tras múltiples cambios de dosis o suspensión de tratamientos.
  * Integridad declarativa en PostgreSQL para horarios únicos y días válidos (`1..7`).
* **Consecuencias negativas o compromisos:**
  * Mayor número de tablas y necesidad de ejecutar las actualizaciones de pautas dentro de transacciones atómicas en Laravel.
* **Alternativas consideradas:** Mantener `times_of_day` y `days_of_week` en JSONB (descartada para el MVP por menor rigor de validación SQL) y crear `scheduled_doses` ficticias para PRN (descartada por distorsionar recordatorios y adherencia).

---

## ADR-005: Claves primarias UUIDv7, fechas `timestamptz` y compatibilidad PostgreSQL 18.7 / Laravel 13

* **Estado:** Aceptada (refinada)
* **Contexto:** Flutter operará sin conexión generando eventos localmente antes de sincronizar con PostgreSQL 18.7. PostgreSQL 18.7 incorpora `uuidv7()` nativo del lado servidor, pero no puede generar IDs mientras el dispositivo móvil está desconectado.
* **Decisión:**
  1. Usar **UUIDv7** como clave primaria en todas las tablas del dominio (`DEFAULT uuidv7()` en PostgreSQL 18.7 para creación en servidor; generación local de UUIDv7 en Flutter para `client_event_id` y registros offline, validados por Laravel 13).
  2. Migrar `users.id` y `sessions.user_id` a `uuid` y configurar Sanctum (`personal_access_tokens`) con `uuidMorphs('tokenable')`.
  3. Almacenar toda marca de tiempo como `timestamptz` (UTC) junto con la zona horaria IANA del paciente (`America/Lima` por defecto) y la fecha/hora local de referencia en `scheduled_doses`.
* **Consecuencias positivas:**
  * Unicidad global para sincronización offline sin colisiones y con ordenamiento cronológico amigable para índices B-Tree.
  * Compatibilidad directa con PostgreSQL 18.7 y Laravel 13.
* **Consecuencias negativas o compromisos:**
  * Requiere migrar la tabla `users` inicial de Laravel antes de pasar a producción y escribir SQL explícito (`DB::statement`) para índices parciales y restricciones `CHECK` avanzados.
* **Alternativas consideradas:** `bigint` autoincremental (descartado por dificultar creación offline y exponer secuencias) y UUIDv4 (descartado por mayor fragmentación de índices frente a UUIDv7).

---

## ADR-006: Monolito modular en Laravel 13 + una base de datos PostgreSQL para el MVP

* **Estado:** Aceptada
* **Contexto:** El proyecto involucra tres clientes (Flutter, Next.js y futura expansión), pero dividir el backend en microservicios durante el MVP introduciría complejidad operativa, latencia de red y transacciones distribuidas innecesarias.
* **Decisión:** Mantener un monolito modular en **Laravel 13** respaldado por una única base de datos **PostgreSQL 18.7** y **Redis 8.12.2** para caché, colas y evaluación de alertas, con límites claros por módulo de dominio.
* **Consecuencias positivas:**
  * Transacciones ACID simples para operaciones críticas (versionado de pautas, proyección de estado de dosis, transferencia de cuidador principal).
  * Despliegue y mantenimiento ágiles para el equipo.
* **Consecuencias negativas o compromisos:**
  * Exige disciplina modular en el código Laravel para evitar acoplamiento indebido entre módulos.
* **Alternativas consideradas:** Microservicios independientes por módulo (descartada por sobre-ingeniería para el MVP).

---

## ADR-007: Historial inmutable y corrección de registros de dosis (HISTORY)

* **Estado:** Aceptada
* **Contexto:** En el seguimiento terapéutico real, un paciente o cuidador puede equivocarse al marcar una dosis, declarar tardíamente una dosis ya marcada como `missed`, o reintentar una sincronización offline. El campo `client_event_id` previene duplicar el mismo envío, pero no resuelve declaraciones incompatibles ni correcciones posteriores.
* **Decisión:**
  1. Mantener `dose_records` como un libro de acontecimientos **append-only** (sin `UNIQUE(scheduled_dose_id)`, sin sobrescritura ni borrado).
  2. Incorporar `record_type` (`declaration`, `correction`, `system_missed`), `supersedes_record_id` (con índice único parcial para garantizar una cadena lineal sin bifurcaciones ni ciclos) y `correction_reason` obligatorio para correcciones.
  3. Mantener en `scheduled_doses` una **proyección materializada del estado vigente** (`status` + `current_dose_record_id`) actualizada transaccionalmente con bloqueo de fila (`SELECT ... FOR UPDATE`) al insertar cada evento en `dose_records`.
  4. Soportar los seis estados: `pending`, `confirmed`, `skipped`, `missed`, `cancelled` y `unable_to_confirm` (este último sin interpretarse automáticamente como omisión).
  5. Permitir declaraciones tardías sobre dosis en estado `missed` conservando el evento `system_missed` previo, y rechazar con conflicto (`409`) una segunda `declaration` incompatible cuando ya existe una declaración vigente, exigiendo una `correction` explícita.
* **Consecuencias positivas:**
  * Trazabilidad completa de declaraciones originales, eventos del sistema y correcciones.
  * Lecturas rápidas de agenda diaria y cálculos de adherencia gracias a la proyección en `scheduled_doses`, sin recalcular todo el historial en cada consulta.
  * Idempotencia sólida para reintentos offline mediante `client_event_id UNIQUE`.
* **Consecuencias negativas o compromisos:**
  * Toda escritura sobre `dose_records` debe pasar por un servicio transaccional único en Laravel que actualice la proyección de `scheduled_doses` y valide la cadena `supersedes_record_id`.
* **Alternativas consideradas:**
  * *Calcular siempre el estado vigente desde `dose_records` sin proyección en `scheduled_doses`:* descartada porque encarece consultas frecuentes de agenda móvil, reportes y el worker de alertas de Redis.
  * *Sobrescribir el registro único de la dosis:* descartada por pérdida de trazabilidad histórica.

---

## ADR-008: Pacientes dependientes con cuidador principal y delegación controlada (GUARDIAN)

* **Estado:** Aceptada
* **Contexto:** Mantener simultáneamente `patient_profiles.managed_by_user_id` y `patient_caregiver_relationships` generaba dos posibles fuentes de verdad sobre quién administra a un paciente dependiente.
* **Decisión:**
  1. Eliminar `patient_profiles.managed_by_user_id`.
  2. Definir `patient_profiles.profile_type` (`autonomous` | `dependent`) y usar `patient_caregiver_relationships.is_primary` junto con un índice único parcial (`WHERE is_primary = true AND status = 'active'`) como única fuente de verdad del cuidador principal activo.
  3. Incorporar permisos dedicados: `manage_dependent_profile`, `invite_caregivers` y `delegate_permissions`, además de separar `receive_missed_dose_alerts` y `receive_skipped_dose_alerts`.
  4. Aplicar el principio de **no escalamiento de privilegios**: ningún cuidador secundario puede delegar permisos que él mismo no posee.
  5. Distinguir explícitamente la autorización operativa dentro de MedAlarma de la representación legal de una persona.
  6. Permitir transferencia atómica de cuidador principal, vinculación posterior de cuenta propia para un dependiente y delegación controlada en pacientes autónomos sin perder el historial.
* **Consecuencias positivas:**
  * Elimina duplicidad estructural y estados inconsistentes entre tablas.
  * Soporta escenarios reales de cuidado familiar compartido con trazabilidad completa.
* **Consecuencias negativas o compromisos:**
  * La creación de un perfil dependiente y su relación `is_primary = true` deben ejecutarse en una sola transacción atómica, y no se puede revocar al cuidador principal de un dependiente sin transferencia previa o vinculación de cuenta propia.
* **Alternativas consideradas:** Conservar `managed_by_user_id` sincronizado mediante triggers o lógica de aplicación (descartada por duplicación de responsabilidad y riesgo de desincronización).

---

## ADR-009: Catálogo compartido y medicamentos personalizados (BOTH)

* **Estado:** Aceptada
* **Contexto:** El campo booleano `is_catalog` no expresaba con precisión la propiedad ni la visibilidad de los medicamentos registrados manualmente por pacientes frente a los administrados por la plataforma.
* **Decisión:**
  1. Sustituir `is_catalog` por `scope` (`platform` | `personal`) y añadir `patient_id` nullable en `medications`.
  2. Imponer la restricción `CHECK ((scope = 'platform' AND patient_id IS NULL) OR (scope = 'personal' AND patient_id IS NOT NULL))`.
  3. Incorporar `is_active` para desactivación lógica no destructiva (con `ON DELETE RESTRICT` desde `treatment_medications`), garantizando que desactivar un medicamento del catálogo impida usarlo en tratamientos nuevos pero nunca altere tratamientos ni dosis históricas.
  4. Separar explícitamente concentración (`strength_value`, `strength_unit`, `strength_display`), presentación farmacéutica (`pharmaceutical_form`), unidad de inventario (`default_inventory_unit`) y cantidad administrada (`treatment_medications.dosage_quantity`, `dosage_unit`), sin conversiones farmacológicas automáticas en el MVP.
* **Consecuencias positivas:**
  * Aislamiento estricto: los medicamentos personales nunca se filtran al catálogo compartido.
  * Permite iniciar el MVP con registro libre y crecer progresivamente hacia un catálogo curado sin migraciones disruptivas.
* **Consecuencias negativas o compromisos:**
  * Pueden existir medicamentos personales con nombres similares entre distintos pacientes (comportamiento esperado y aceptable por privacidad).
* **Alternativas consideradas:** Solo catálogo global (descartada por fricción inicial al faltar medicamentos locales) o solo registros personales (descartada por impedir estandarización y futuras mejoras de búsqueda).
