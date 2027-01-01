<?php

namespace Tests\Feature;

use App\Models\DosageSchedule;
use App\Models\DosageScheduleTime;
use App\Models\DosageScheduleWeekday;
use App\Models\DoseRecord;
use App\Models\Medication;
use App\Models\PatientProfile;
use App\Models\ScheduledDose;
use App\Models\Treatment;
use App\Models\TreatmentMedication;
use App\Models\User;
use App\Services\DoseTrackingService;
use App\Services\TreatmentService;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use LogicException;
use Tests\TestCase;

class SchedulesDosesAndAdherenceTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{user: User, patient: PatientProfile, regimen: TreatmentMedication, schedule: DosageSchedule, dose: ScheduledDose}
     */
    private function createScheduledDoseFixture(): array
    {
        $user = User::factory()->create();
        $patient = PatientProfile::create([
            'user_id' => $user->id,
            'profile_type' => PatientProfile::TYPE_AUTONOMOUS,
            'display_name' => 'Paciente Test',
            'timezone' => 'America/Lima',
        ]);

        $med = Medication::create([
            'scope' => Medication::SCOPE_PLATFORM,
            'patient_id' => null,
            'name' => 'Losartan',
            'strength_value' => 50,
            'strength_unit' => 'mg',
            'strength_display' => '50 mg',
            'pharmaceutical_form' => 'tableta',
        ]);

        $treatment = Treatment::create([
            'patient_id' => $patient->id,
            'name' => 'Hipertension',
            'start_date' => '2027-01-01',
            'created_by_user_id' => $user->id,
        ]);

        $regimen = (new TreatmentService)->addMedicationToTreatment($user, $treatment, $med, [
            'schedule_mode' => TreatmentMedication::MODE_SCHEDULED,
            'dosage_quantity' => 1,
            'dosage_unit' => 'tableta',
            'start_date' => '2027-01-01',
        ]);

        $schedule = DosageSchedule::create([
            'treatment_medication_id' => $regimen->id,
            'frequency_type' => DosageSchedule::FREQ_SPECIFIC_WEEKDAYS,
            'timezone' => 'America/Lima',
            'grace_period_minutes' => 60,
            'starts_at' => '2027-01-01 08:00:00-05',
        ]);

        DosageScheduleTime::create([
            'dosage_schedule_id' => $schedule->id,
            'time_of_day' => '08:00:00',
            'sort_order' => 0,
        ]);

        DosageScheduleWeekday::create([
            'dosage_schedule_id' => $schedule->id,
            'day_of_week' => 1,
        ]);

        $dose = ScheduledDose::create([
            'dosage_schedule_id' => $schedule->id,
            'treatment_medication_id' => $regimen->id,
            'patient_id' => $patient->id,
            'scheduled_at' => '2027-01-04 08:00:00-05',
            'scheduled_timezone' => 'America/Lima',
            'local_date' => '2027-01-04',
            'local_time' => '08:00:00',
            'grace_period_minutes' => 60,
            'medication_name_snapshot' => 'Losartan',
            'medication_strength_snapshot' => '50 mg',
            'pharmaceutical_form_snapshot' => 'tableta',
            'dosage_quantity_snapshot' => 1,
            'dosage_unit_snapshot' => 'tableta',
        ]);

        return compact('user', 'patient', 'regimen', 'schedule', 'dose');
    }

    public function test_normalized_schedule_tables_enforce_weekday_range_and_unique_times(): void
    {
        $fixture = $this->createScheduledDoseFixture();

        // Duplicate time must fail
        $this->assertThrows(
            fn () => DosageScheduleTime::create([
                'dosage_schedule_id' => $fixture['schedule']->id,
                'time_of_day' => '08:00:00',
            ]),
            QueryException::class,
        );

        // Out-of-range day_of_week (must be 1..7) must fail
        $this->expectException(QueryException::class);

        DosageScheduleWeekday::create([
            'dosage_schedule_id' => $fixture['schedule']->id,
            'day_of_week' => 8,
        ]);
    }

    public function test_history_flow_supports_late_declaration_idempotency_and_corrections(): void
    {
        $fixture = $this->createScheduledDoseFixture();
        $service = new DoseTrackingService;
        $dose = $fixture['dose'];
        $user = $fixture['user'];

        // 1. System marks dose as missed
        $missedEvent = $service->markMissedBySystem($dose, (string) Str::uuid7());
        $dose->refresh();
        $this->assertSame(ScheduledDose::STATUS_MISSED, $dose->status);
        $this->assertSame($missedEvent->id, $dose->current_dose_record_id);

        // 2. Patient submits late declaration (confirmed) offline
        $declClientEventId = (string) Str::uuid7();
        $decl = $service->recordScheduledDeclaration(
            $user,
            $dose,
            DoseRecord::OUTCOME_CONFIRMED,
            $declClientEventId,
            DoseRecord::SOURCE_MOBILE,
            '2027-01-04 09:30:00-05',
            'Tomada tarde',
        );
        $dose->refresh();
        $this->assertSame(ScheduledDose::STATUS_CONFIRMED, $dose->status);
        $this->assertSame($decl->id, $dose->current_dose_record_id);

        // 3. Offline retry with same client_event_id is idempotent
        $retry = $service->recordScheduledDeclaration(
            $user,
            $dose,
            DoseRecord::OUTCOME_CONFIRMED,
            $declClientEventId,
            DoseRecord::SOURCE_MOBILE,
            '2027-01-04 09:30:00-05',
        );
        $this->assertSame($decl->id, $retry->id);

        // 4. Conflicting second declaration with different client_event_id is rejected
        $this->assertThrows(
            fn () => $service->recordScheduledDeclaration(
                $user,
                $dose,
                DoseRecord::OUTCOME_SKIPPED,
                (string) Str::uuid7(),
                DoseRecord::SOURCE_MOBILE,
                '2027-01-04 09:45:00-05',
            ),
            DomainException::class,
        );

        // 5. Explicit correction supersedes prior declaration and preserves all 3 events
        $correction = $service->correctScheduledDose(
            $user,
            $dose,
            $decl,
            DoseRecord::OUTCOME_SKIPPED,
            'Marque confirmado por error',
            (string) Str::uuid7(),
            DoseRecord::SOURCE_MOBILE,
            '2027-01-04 09:50:00-05',
        );

        $dose->refresh();
        $this->assertSame(ScheduledDose::STATUS_SKIPPED, $dose->status);
        $this->assertSame($correction->id, $dose->current_dose_record_id);
        $this->assertCount(3, $dose->doseRecords);
        $this->assertSame($decl->id, $correction->supersedes_record_id);

        // 6. Append-only Eloquent protection
        $this->assertThrows(
            fn () => $decl->update(['note' => 'tampered']),
            LogicException::class,
        );
    }

    public function test_postgresql_blocks_prn_system_missed_and_cross_dose_supersede(): void
    {
        $fixture = $this->createScheduledDoseFixture();
        $otherUser = User::factory()->create();
        $otherPatient = PatientProfile::create([
            'user_id' => $otherUser->id,
            'profile_type' => PatientProfile::TYPE_AUTONOMOUS,
            'display_name' => 'Otro Paciente',
        ]);

        // 1. CHECK constraint forbids system_missed on PRN
        $this->assertThrows(
            fn () => DoseRecord::create([
                'administration_type' => DoseRecord::ADMIN_PRN,
                'scheduled_dose_id' => null,
                'treatment_medication_id' => $fixture['regimen']->id,
                'patient_id' => $fixture['patient']->id,
                'recorded_by_user_id' => null,
                'record_type' => DoseRecord::TYPE_SYSTEM_MISSED,
                'outcome' => DoseRecord::OUTCOME_MISSED,
                'source' => DoseRecord::SOURCE_SYSTEM,
                'client_event_id' => (string) Str::uuid7(),
                'recorded_at_device' => now(),
            ]),
            QueryException::class,
        );

        // 2. Trigger forbids dose_records with mismatched patient_id vs scheduled_doses
        $this->assertThrows(
            fn () => DoseRecord::create([
                'administration_type' => DoseRecord::ADMIN_SCHEDULED,
                'scheduled_dose_id' => $fixture['dose']->id,
                'treatment_medication_id' => $fixture['regimen']->id,
                'patient_id' => $otherPatient->id,
                'recorded_by_user_id' => $otherUser->id,
                'record_type' => DoseRecord::TYPE_DECLARATION,
                'outcome' => DoseRecord::OUTCOME_CONFIRMED,
                'source' => DoseRecord::SOURCE_MOBILE,
                'client_event_id' => (string) Str::uuid7(),
                'recorded_at_device' => now(),
            ]),
            QueryException::class,
        );
    }

    public function test_prn_recording_and_scheduled_adherence_exclude_unable_to_confirm_and_prn(): void
    {
        $fixture = $this->createScheduledDoseFixture();
        $service = new DoseTrackingService;
        $user = $fixture['user'];
        $patient = $fixture['patient'];

        // Confirm dose 1
        $service->recordScheduledDeclaration(
            $user,
            $fixture['dose'],
            DoseRecord::OUTCOME_CONFIRMED,
            (string) Str::uuid7(),
            DoseRecord::SOURCE_MOBILE,
            '2027-01-04 08:05:00-05',
        );

        // Dose 2: unable_to_confirm (must NOT count as missed/skipped in denominator)
        $dose2 = ScheduledDose::create([
            'dosage_schedule_id' => $fixture['schedule']->id,
            'treatment_medication_id' => $fixture['regimen']->id,
            'patient_id' => $patient->id,
            'scheduled_at' => '2027-01-05 08:00:00-05',
            'scheduled_timezone' => 'America/Lima',
            'local_date' => '2027-01-05',
            'local_time' => '08:00:00',
            'medication_name_snapshot' => 'Losartan',
            'dosage_quantity_snapshot' => 1,
            'dosage_unit_snapshot' => 'tableta',
        ]);

        $service->recordScheduledDeclaration(
            $user,
            $dose2,
            DoseRecord::OUTCOME_UNABLE_TO_CONFIRM,
            (string) Str::uuid7(),
            DoseRecord::SOURCE_MOBILE,
            '2027-01-05 10:00:00-05',
        );

        // Dose 3: skipped
        $dose3 = ScheduledDose::create([
            'dosage_schedule_id' => $fixture['schedule']->id,
            'treatment_medication_id' => $fixture['regimen']->id,
            'patient_id' => $patient->id,
            'scheduled_at' => '2027-01-06 08:00:00-05',
            'scheduled_timezone' => 'America/Lima',
            'local_date' => '2027-01-06',
            'local_time' => '08:00:00',
            'medication_name_snapshot' => 'Losartan',
            'dosage_quantity_snapshot' => 1,
            'dosage_unit_snapshot' => 'tableta',
        ]);

        $service->recordScheduledDeclaration(
            $user,
            $dose3,
            DoseRecord::OUTCOME_SKIPPED,
            (string) Str::uuid7(),
            DoseRecord::SOURCE_MOBILE,
            '2027-01-06 08:30:00-05',
        );

        // PRN regimen and administration
        $prnMed = Medication::create([
            'scope' => Medication::SCOPE_PLATFORM,
            'patient_id' => null,
            'name' => 'Paracetamol',
            'strength_display' => '500 mg',
            'pharmaceutical_form' => 'tableta',
        ]);

        $prnRegimen = (new TreatmentService)->addMedicationToTreatment($user, $fixture['regimen']->treatment, $prnMed, [
            'schedule_mode' => TreatmentMedication::MODE_AS_NEEDED,
            'dosage_quantity' => 1,
            'dosage_unit' => 'tableta',
            'prn_indication' => 'Dolor leve',
            'start_date' => '2027-01-01',
        ]);

        $prnRecord = $service->recordPrnAdministration(
            $user,
            $prnRegimen,
            (string) Str::uuid7(),
            DoseRecord::SOURCE_MOBILE,
            '2027-01-06 14:00:00-05',
        );

        $this->assertSame(DoseRecord::ADMIN_PRN, $prnRecord->administration_type);
        $this->assertNull($prnRecord->scheduled_dose_id);

        // Adherence: 1 confirmed / (1 confirmed + 1 skipped) = 50.0% (unable_to_confirm & PRN excluded)
        $adherence = $service->calculateScheduledAdherence($patient->id);
        $this->assertSame(1, $adherence['confirmed']);
        $this->assertSame(1, $adherence['skipped']);
        $this->assertSame(0, $adherence['missed']);
        $this->assertSame(1, $adherence['unable_to_confirm']);
        $this->assertSame(2, $adherence['evaluable']);
        $this->assertSame(50.0, $adherence['percentage']);
    }
}
