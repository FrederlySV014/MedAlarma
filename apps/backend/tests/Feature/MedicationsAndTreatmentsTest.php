<?php

namespace Tests\Feature;

use App\Models\DosageSchedule;
use App\Models\Medication;
use App\Models\PatientProfile;
use App\Models\ScheduledDose;
use App\Models\Treatment;
use App\Models\TreatmentMedication;
use App\Models\User;
use App\Services\TreatmentService;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MedicationsAndTreatmentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_platform_and_personal_medication_scopes_are_isolated_and_checked(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $patientA = PatientProfile::create([
            'user_id' => $userA->id,
            'profile_type' => PatientProfile::TYPE_AUTONOMOUS,
            'display_name' => 'Paciente A',
        ]);

        $patientB = PatientProfile::create([
            'user_id' => $userB->id,
            'profile_type' => PatientProfile::TYPE_AUTONOMOUS,
            'display_name' => 'Paciente B',
        ]);

        $platformMed = Medication::create([
            'scope' => Medication::SCOPE_PLATFORM,
            'patient_id' => null,
            'name' => 'Paracetamol',
            'strength_value' => 500,
            'strength_unit' => 'mg',
            'strength_display' => '500 mg',
            'pharmaceutical_form' => 'tableta',
            'default_inventory_unit' => 'tableta',
        ]);

        $personalMedA = Medication::create([
            'scope' => Medication::SCOPE_PERSONAL,
            'patient_id' => $patientA->id,
            'name' => 'Gotas Artesanales A',
            'pharmaceutical_form' => 'gotas',
            'created_by_user_id' => $userA->id,
        ]);

        // Personal medications must never appear in platform catalog
        $this->assertEquals([$platformMed->id], Medication::platformCatalog()->pluck('id')->all());

        // Patient B only sees platform med, never Patient A's personal med
        $this->assertEquals(
            [$platformMed->id],
            Medication::availableForPatient($patientB->id)->pluck('id')->all(),
        );

        // Patient A sees both platform and their own personal med
        $this->assertEqualsCanonicalizing(
            [$platformMed->id, $personalMedA->id],
            Medication::availableForPatient($patientA->id)->pluck('id')->all(),
        );

        // PostgreSQL CHECK forbids platform med with patient_id
        $this->assertThrows(
            fn () => Medication::create([
                'scope' => Medication::SCOPE_PLATFORM,
                'patient_id' => $patientA->id,
                'name' => 'Invalid Platform',
            ]),
            QueryException::class,
        );

        // PostgreSQL CHECK forbids personal med without patient_id
        $this->expectException(QueryException::class);

        Medication::create([
            'scope' => Medication::SCOPE_PERSONAL,
            'patient_id' => null,
            'name' => 'Invalid Personal',
        ]);
    }

    public function test_treatment_service_enforces_medication_ownership_and_active_status(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $patientA = PatientProfile::create([
            'user_id' => $userA->id,
            'profile_type' => PatientProfile::TYPE_AUTONOMOUS,
            'display_name' => 'Paciente A',
        ]);

        $patientB = PatientProfile::create([
            'user_id' => $userB->id,
            'profile_type' => PatientProfile::TYPE_AUTONOMOUS,
            'display_name' => 'Paciente B',
        ]);

        $personalMedA = Medication::create([
            'scope' => Medication::SCOPE_PERSONAL,
            'patient_id' => $patientA->id,
            'name' => 'Privado A',
            'created_by_user_id' => $userA->id,
        ]);

        $inactiveCatalogMed = Medication::create([
            'scope' => Medication::SCOPE_PLATFORM,
            'patient_id' => null,
            'name' => 'Descontinuado',
            'is_active' => false,
        ]);

        $treatmentB = Treatment::create([
            'patient_id' => $patientB->id,
            'name' => 'Plan B',
            'start_date' => '2027-01-01',
            'created_by_user_id' => $userB->id,
        ]);

        $service = new TreatmentService;

        $this->assertThrows(
            fn () => $service->addMedicationToTreatment($userB, $treatmentB, $personalMedA, [
                'dosage_quantity' => 1,
                'dosage_unit' => 'tableta',
                'start_date' => '2027-01-01',
            ]),
            DomainException::class,
        );

        $this->expectException(DomainException::class);

        $service->addMedicationToTreatment($userB, $treatmentB, $inactiveCatalogMed, [
            'dosage_quantity' => 1,
            'dosage_unit' => 'tableta',
            'start_date' => '2027-01-01',
        ]);
    }

    public function test_regimen_versioning_preserves_history_and_supports_prn_mode(): void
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
            'name' => 'Ibuprofeno',
            'strength_value' => 400,
            'strength_unit' => 'mg',
            'strength_display' => '400 mg',
            'pharmaceutical_form' => 'tableta',
        ]);

        $treatment = Treatment::create([
            'patient_id' => $patient->id,
            'name' => 'Tratamiento Dolor',
            'start_date' => '2027-01-01',
            'created_by_user_id' => $user->id,
        ]);

        $service = new TreatmentService;

        $v1 = $service->addMedicationToTreatment($user, $treatment, $med, [
            'schedule_mode' => TreatmentMedication::MODE_AS_NEEDED,
            'dosage_quantity' => 1,
            'dosage_unit' => 'tableta',
            'prn_indication' => 'Solo en caso de fiebre o dolor segun indicacion medica',
            'start_date' => '2027-01-01',
        ]);

        $v2 = $service->createNewRegimenVersion($user, $v1, [
            'dosage_quantity' => 0.5,
            'instructions' => 'Tomar con alimentos',
        ]);

        $v1->refresh();

        $this->assertFalse($v1->is_current);
        $this->assertSame(TreatmentMedication::STATUS_SUPERSEDED, $v1->status);
        $this->assertNotNull($v1->effective_to);
        $this->assertEquals('1.000', $v1->dosage_quantity);

        $this->assertTrue($v2->is_current);
        $this->assertSame(2, $v2->version_number);
        $this->assertSame($v1->version_group_id, $v2->version_group_id);
        $this->assertSame($v1->id, $v2->previous_version_id);
        $this->assertEquals('0.500', $v2->dosage_quantity);
        $this->assertSame(TreatmentMedication::MODE_AS_NEEDED, $v2->schedule_mode);

        // Cannot supersede v1 again
        $this->assertThrows(
            fn () => $service->createNewRegimenVersion($user, $v1, ['dosage_quantity' => 2]),
            DomainException::class,
        );

        // Deactivating catalog medication does not break existing treatment_medications
        $med->update(['is_active' => false]);
        $this->assertSame($med->id, $v2->fresh()->medication_id);
    }

    public function test_versioning_regimen_closes_schedules_and_cancels_only_future_pending_doses(): void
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
            'name' => 'Enalapril',
            'strength_display' => '10 mg',
            'pharmaceutical_form' => 'tableta',
        ]);

        $treatment = Treatment::create([
            'patient_id' => $patient->id,
            'name' => 'Control Arterial',
            'start_date' => '2027-01-01',
            'created_by_user_id' => $user->id,
        ]);

        $service = new TreatmentService;

        $v1 = $service->addMedicationToTreatment($user, $treatment, $med, [
            'schedule_mode' => TreatmentMedication::MODE_SCHEDULED,
            'dosage_quantity' => 1,
            'dosage_unit' => 'tableta',
            'start_date' => '2027-01-01',
        ]);

        $schedule = DosageSchedule::create([
            'treatment_medication_id' => $v1->id,
            'frequency_type' => DosageSchedule::FREQ_DAILY_TIMES,
            'starts_at' => now()->subDays(2),
        ]);

        $pastConfirmedDose = ScheduledDose::create([
            'dosage_schedule_id' => $schedule->id,
            'treatment_medication_id' => $v1->id,
            'patient_id' => $patient->id,
            'scheduled_at' => now()->subDay(),
            'scheduled_timezone' => 'America/Lima',
            'local_date' => now()->subDay()->toDateString(),
            'local_time' => '08:00:00',
            'status' => ScheduledDose::STATUS_CONFIRMED,
            'medication_name_snapshot' => 'Enalapril',
            'dosage_quantity_snapshot' => 1,
            'dosage_unit_snapshot' => 'tableta',
        ]);

        $futurePendingDose = ScheduledDose::create([
            'dosage_schedule_id' => $schedule->id,
            'treatment_medication_id' => $v1->id,
            'patient_id' => $patient->id,
            'scheduled_at' => now()->addDay(),
            'scheduled_timezone' => 'America/Lima',
            'local_date' => now()->addDay()->toDateString(),
            'local_time' => '08:00:00',
            'status' => ScheduledDose::STATUS_PENDING,
            'medication_name_snapshot' => 'Enalapril',
            'dosage_quantity_snapshot' => 1,
            'dosage_unit_snapshot' => 'tableta',
        ]);

        $service->createNewRegimenVersion($user, $v1, [
            'dosage_quantity' => 2,
        ]);

        $schedule->refresh();
        $pastConfirmedDose->refresh();
        $futurePendingDose->refresh();

        $this->assertFalse($schedule->is_current);
        $this->assertFalse($schedule->is_active);
        $this->assertNotNull($schedule->effective_to);
        $this->assertSame(ScheduledDose::STATUS_CONFIRMED, $pastConfirmedDose->status);
        $this->assertSame(ScheduledDose::STATUS_CANCELLED, $futurePendingDose->status);
    }
}
