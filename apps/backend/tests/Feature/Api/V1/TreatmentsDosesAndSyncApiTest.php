<?php

namespace Tests\Feature\Api\V1;

use App\Models\CaregiverProfile;
use App\Models\DosageSchedule;
use App\Models\DoseRecord;
use App\Models\Medication;
use App\Models\PatientCaregiverRelationship;
use App\Models\PatientProfile;
use App\Models\RelationshipPermission;
use App\Models\ScheduledDose;
use App\Models\Treatment;
use App\Models\TreatmentMedication;
use App\Models\User;
use App\Services\CaregiverRelationshipService;
use App\Services\TreatmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TreatmentsDosesAndSyncApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_patient_can_create_personal_medication_treatment_and_versioned_regimen(): void
    {
        $user = User::factory()->create();
        $patient = PatientProfile::create([
            'user_id' => $user->id,
            'profile_type' => PatientProfile::TYPE_AUTONOMOUS,
            'display_name' => 'Paciente API',
        ]);

        Sanctum::actingAs($user);

        // 1. Create personal medication
        $medResponse = $this->postJson("/api/v1/patients/{$patient->id}/medications", [
            'name' => 'Gotas Vitamina D',
            'strength_value' => 1000,
            'strength_unit' => 'UI',
            'strength_display' => '1000 UI',
            'pharmaceutical_form' => 'gotas',
        ])->assertCreated();

        $medId = $medResponse->json('medication.id');
        $this->assertSame(Medication::SCOPE_PERSONAL, $medResponse->json('medication.scope'));

        // List medications includes personal med
        $this->getJson("/api/v1/patients/{$patient->id}/medications")
            ->assertOk()
            ->assertJsonCount(1, 'medications');

        // 2. Create treatment
        $treatmentResponse = $this->postJson("/api/v1/patients/{$patient->id}/treatments", [
            'name' => 'Suplementación',
            'start_date' => '2027-01-01',
        ])->assertCreated();

        $treatmentId = $treatmentResponse->json('treatment.id');

        // 3. Attach medication to treatment (v1)
        $regimenV1Response = $this->postJson("/api/v1/treatments/{$treatmentId}/medications", [
            'medication_id' => $medId,
            'schedule_mode' => TreatmentMedication::MODE_SCHEDULED,
            'dosage_quantity' => 5,
            'dosage_unit' => 'gotas',
            'start_date' => '2027-01-01',
        ])->assertCreated();

        $regimenV1Id = $regimenV1Response->json('treatment_medication.id');
        $this->assertSame(1, $regimenV1Response->json('treatment_medication.version_number'));

        // 4. Version regimen (v2)
        $regimenV2Response = $this->postJson("/api/v1/treatment-medications/{$regimenV1Id}/versions", [
            'dosage_quantity' => 10,
            'instructions' => 'Después del almuerzo',
        ])->assertCreated();

        $this->assertSame(2, $regimenV2Response->json('treatment_medication.version_number'));
        $this->assertTrue($regimenV2Response->json('treatment_medication.is_current'));

        // 5. List treatments shows only current regimen v2
        $this->getJson("/api/v1/patients/{$patient->id}/treatments")
            ->assertOk()
            ->assertJsonPath('treatments.0.current_medications.0.version_number', 2);
    }

    public function test_alert_only_caregiver_cannot_view_dose_history_while_authorized_caregiver_is_audited(): void
    {
        $patientUser = User::factory()->create();
        $alertOnlyUser = User::factory()->create();
        $authorizedUser = User::factory()->create();

        $patient = PatientProfile::create([
            'user_id' => $patientUser->id,
            'profile_type' => PatientProfile::TYPE_AUTONOMOUS,
            'display_name' => 'Paciente',
        ]);

        $alertOnlyCaregiver = CaregiverProfile::create(['user_id' => $alertOnlyUser->id, 'display_name' => 'Alert Only']);
        $authorizedCaregiver = CaregiverProfile::create(['user_id' => $authorizedUser->id, 'display_name' => 'Authorized']);

        $relAlertOnly = PatientCaregiverRelationship::create([
            'patient_id' => $patient->id,
            'caregiver_id' => $alertOnlyCaregiver->id,
            'is_primary' => false,
            'status' => PatientCaregiverRelationship::STATUS_ACTIVE,
            'initiated_by_user_id' => $patientUser->id,
            'accepted_at' => now(),
        ]);

        $relAuthorized = PatientCaregiverRelationship::create([
            'patient_id' => $patient->id,
            'caregiver_id' => $authorizedCaregiver->id,
            'is_primary' => false,
            'status' => PatientCaregiverRelationship::STATUS_ACTIVE,
            'initiated_by_user_id' => $patientUser->id,
            'accepted_at' => now(),
        ]);

        $relService = new CaregiverRelationshipService;
        $relService->delegatePermissions($patientUser, $relAlertOnly, [
            RelationshipPermission::RECEIVE_MISSED_DOSE_ALERTS,
        ]);
        $relService->delegatePermissions($patientUser, $relAuthorized, [
            RelationshipPermission::VIEW_DOSE_HISTORY,
        ]);

        // Alert-only caregiver is forbidden from viewing dose history
        Sanctum::actingAs($alertOnlyUser);
        $this->getJson("/api/v1/patients/{$patient->id}/doses")->assertForbidden();

        // Authorized caregiver can view dose history and generates sensitive_read audit log
        Sanctum::actingAs($authorizedUser);
        $this->getJson("/api/v1/patients/{$patient->id}/doses")
            ->assertOk()
            ->assertJsonStructure(['doses', 'adherence']);

        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $authorizedUser->id,
            'patient_id' => $patient->id,
            'event_category' => 'sensitive_read',
            'action' => 'dose_history.viewed',
        ]);
    }

    public function test_scheduled_dose_declaration_conflict_409_and_explicit_correction_flow(): void
    {
        $user = User::factory()->create();
        $patient = PatientProfile::create([
            'user_id' => $user->id,
            'profile_type' => PatientProfile::TYPE_AUTONOMOUS,
            'display_name' => 'Paciente',
        ]);

        $med = Medication::create([
            'scope' => Medication::SCOPE_PLATFORM,
            'patient_id' => null,
            'name' => 'Losartan',
            'strength_display' => '50 mg',
        ]);

        $treatment = Treatment::create([
            'patient_id' => $patient->id,
            'name' => 'Plan',
            'start_date' => '2027-01-01',
            'created_by_user_id' => $user->id,
        ]);

        $regimen = (new TreatmentService)->addMedicationToTreatment($user, $treatment, $med, [
            'dosage_quantity' => 1,
            'dosage_unit' => 'tableta',
            'start_date' => '2027-01-01',
        ]);

        $schedule = DosageSchedule::create([
            'treatment_medication_id' => $regimen->id,
            'frequency_type' => DosageSchedule::FREQ_DAILY_TIMES,
            'starts_at' => '2027-01-01 08:00:00-05',
        ]);

        $dose = ScheduledDose::create([
            'dosage_schedule_id' => $schedule->id,
            'treatment_medication_id' => $regimen->id,
            'patient_id' => $patient->id,
            'scheduled_at' => '2027-01-04 08:00:00-05',
            'scheduled_timezone' => 'America/Lima',
            'local_date' => '2027-01-04',
            'local_time' => '08:00:00',
            'medication_name_snapshot' => 'Losartan',
            'dosage_quantity_snapshot' => 1,
            'dosage_unit_snapshot' => 'tableta',
        ]);

        Sanctum::actingAs($user);
        $clientEventId = (string) Str::uuid7();

        // 1. Initial declaration -> 201
        $declResponse = $this->postJson("/api/v1/scheduled-doses/{$dose->id}/declarations", [
            'outcome' => DoseRecord::OUTCOME_CONFIRMED,
            'client_event_id' => $clientEventId,
            'source' => DoseRecord::SOURCE_MOBILE,
            'recorded_at_device' => '2027-01-04T08:05:00-05:00',
        ])->assertCreated()
            ->assertJsonPath('idempotent', false)
            ->assertJsonPath('scheduled_dose.status', 'confirmed');

        $recordId = $declResponse->json('dose_record.id');

        // 2. Retry with same client_event_id -> 200 idempotent
        $this->postJson("/api/v1/scheduled-doses/{$dose->id}/declarations", [
            'outcome' => DoseRecord::OUTCOME_CONFIRMED,
            'client_event_id' => $clientEventId,
            'source' => DoseRecord::SOURCE_MOBILE,
            'recorded_at_device' => '2027-01-04T08:05:00-05:00',
        ])->assertOk()
            ->assertJsonPath('idempotent', true)
            ->assertJsonPath('dose_record.id', $recordId);

        // 3. Conflicting declaration with new client_event_id -> 409 Conflict
        $this->postJson("/api/v1/scheduled-doses/{$dose->id}/declarations", [
            'outcome' => DoseRecord::OUTCOME_SKIPPED,
            'client_event_id' => (string) Str::uuid7(),
            'source' => DoseRecord::SOURCE_MOBILE,
            'recorded_at_device' => '2027-01-04T08:15:00-05:00',
        ])->assertConflict()
            ->assertJsonPath('current_dose_record_id', $recordId);

        // 4. Explicit correction -> 201
        $this->postJson("/api/v1/scheduled-doses/{$dose->id}/corrections", [
            'supersedes_record_id' => $recordId,
            'outcome' => DoseRecord::OUTCOME_SKIPPED,
            'correction_reason' => 'Error al confirmar',
            'client_event_id' => (string) Str::uuid7(),
            'source' => DoseRecord::SOURCE_MOBILE,
            'recorded_at_device' => '2027-01-04T08:20:00-05:00',
        ])->assertCreated()
            ->assertJsonPath('scheduled_dose.status', 'skipped')
            ->assertJsonPath('dose_record.supersedes_record_id', $recordId);
    }

    public function test_offline_batch_sync_handles_applied_duplicate_prn_and_conflict_together(): void
    {
        $user = User::factory()->create();
        $patient = PatientProfile::create([
            'user_id' => $user->id,
            'profile_type' => PatientProfile::TYPE_AUTONOMOUS,
            'display_name' => 'Paciente Sync',
        ]);

        $med = Medication::create([
            'scope' => Medication::SCOPE_PLATFORM,
            'patient_id' => null,
            'name' => 'Paracetamol',
            'strength_display' => '500 mg',
        ]);

        $treatment = Treatment::create([
            'patient_id' => $patient->id,
            'name' => 'Plan Sync',
            'start_date' => '2027-01-01',
            'created_by_user_id' => $user->id,
        ]);

        $treatmentService = new TreatmentService;

        $scheduledRegimen = $treatmentService->addMedicationToTreatment($user, $treatment, $med, [
            'schedule_mode' => TreatmentMedication::MODE_SCHEDULED,
            'dosage_quantity' => 1,
            'dosage_unit' => 'tableta',
            'start_date' => '2027-01-01',
        ]);

        $prnRegimen = $treatmentService->addMedicationToTreatment($user, $treatment, $med, [
            'schedule_mode' => TreatmentMedication::MODE_AS_NEEDED,
            'dosage_quantity' => 1,
            'dosage_unit' => 'tableta',
            'prn_indication' => 'Dolor',
            'start_date' => '2027-01-01',
        ]);

        $schedule = DosageSchedule::create([
            'treatment_medication_id' => $scheduledRegimen->id,
            'frequency_type' => DosageSchedule::FREQ_DAILY_TIMES,
            'starts_at' => '2027-01-01 08:00:00-05',
        ]);

        $dose = ScheduledDose::create([
            'dosage_schedule_id' => $schedule->id,
            'treatment_medication_id' => $scheduledRegimen->id,
            'patient_id' => $patient->id,
            'scheduled_at' => '2027-01-04 08:00:00-05',
            'scheduled_timezone' => 'America/Lima',
            'local_date' => '2027-01-04',
            'local_time' => '08:00:00',
            'medication_name_snapshot' => 'Paracetamol',
            'dosage_quantity_snapshot' => 1,
            'dosage_unit_snapshot' => 'tableta',
        ]);

        Sanctum::actingAs($user);

        $declEventId = (string) Str::uuid7();
        $prnEventId = (string) Str::uuid7();
        $conflictEventId = (string) Str::uuid7();

        $syncResponse = $this->postJson('/api/v1/doses/sync', [
            'events' => [
                [
                    'event_kind' => 'scheduled_declaration',
                    'scheduled_dose_id' => $dose->id,
                    'outcome' => DoseRecord::OUTCOME_CONFIRMED,
                    'client_event_id' => $declEventId,
                    'source' => DoseRecord::SOURCE_MOBILE,
                    'recorded_at_device' => '2027-01-04T08:05:00-05:00',
                ],
                [
                    'event_kind' => 'scheduled_declaration',
                    'scheduled_dose_id' => $dose->id,
                    'outcome' => DoseRecord::OUTCOME_CONFIRMED,
                    'client_event_id' => $declEventId,
                    'source' => DoseRecord::SOURCE_MOBILE,
                    'recorded_at_device' => '2027-01-04T08:05:00-05:00',
                ],
                [
                    'event_kind' => 'scheduled_declaration',
                    'scheduled_dose_id' => $dose->id,
                    'outcome' => DoseRecord::OUTCOME_SKIPPED,
                    'client_event_id' => $conflictEventId,
                    'source' => DoseRecord::SOURCE_MOBILE,
                    'recorded_at_device' => '2027-01-04T08:15:00-05:00',
                ],
                [
                    'event_kind' => 'prn_administration',
                    'treatment_medication_id' => $prnRegimen->id,
                    'client_event_id' => $prnEventId,
                    'source' => DoseRecord::SOURCE_MOBILE,
                    'recorded_at_device' => '2027-01-04T15:00:00-05:00',
                    'note' => 'Dolor de cabeza leve',
                ],
            ],
        ])->assertOk();

        $results = $syncResponse->json('results');
        $this->assertSame('applied', $results[0]['status']);
        $this->assertSame('duplicate', $results[1]['status']);
        $this->assertSame($results[0]['dose_record_id'], $results[1]['dose_record_id']);
        $this->assertSame('conflict', $results[2]['status']);
        $this->assertSame($results[0]['dose_record_id'], $results[2]['current_dose_record_id']);
        $this->assertSame('applied', $results[3]['status']);
    }
}
