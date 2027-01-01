<?php

namespace Tests\Feature;

use App\Models\AlertRule;
use App\Models\CaregiverProfile;
use App\Models\DosageSchedule;
use App\Models\Medication;
use App\Models\NotificationAttempt;
use App\Models\NotificationDevice;
use App\Models\NotificationOutbox;
use App\Models\NotificationPreference;
use App\Models\PatientCaregiverRelationship;
use App\Models\PatientProfile;
use App\Models\RelationshipPermission;
use App\Models\ReminderPreference;
use App\Models\ScheduledDose;
use App\Models\Treatment;
use App\Models\TreatmentMedication;
use App\Models\User;
use App\Services\AlertDispatchService;
use App\Services\CaregiverRelationshipService;
use App\Services\TreatmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class RemindersAndNotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_idempotent_outbox_delivery_attempts_and_minimal_payload_for_alert_only_caregiver(): void
    {
        $patientUser = User::factory()->create();
        $caregiverUser = User::factory()->create();

        $patient = PatientProfile::create([
            'user_id' => $patientUser->id,
            'profile_type' => PatientProfile::TYPE_AUTONOMOUS,
            'display_name' => 'Don Julio',
        ]);

        ReminderPreference::create([
            'patient_id' => $patient->id,
            'advance_minutes' => 5,
            'snooze_minutes' => 10,
        ]);

        $caregiver = CaregiverProfile::create([
            'user_id' => $caregiverUser->id,
            'display_name' => 'Laura Cuidadora',
        ]);

        $relationship = PatientCaregiverRelationship::create([
            'patient_id' => $patient->id,
            'caregiver_id' => $caregiver->id,
            'is_primary' => false,
            'status' => PatientCaregiverRelationship::STATUS_ACTIVE,
            'initiated_by_user_id' => $patientUser->id,
            'accepted_at' => now(),
        ]);

        // Grant ONLY receive_missed_dose_alerts (no view_dose_history, no view_treatments)
        (new CaregiverRelationshipService)->delegatePermissions($patientUser, $relationship, [
            RelationshipPermission::RECEIVE_MISSED_DOSE_ALERTS,
        ]);

        $med = Medication::create([
            'scope' => Medication::SCOPE_PLATFORM,
            'patient_id' => null,
            'name' => 'Metformina',
            'strength_display' => '850 mg',
        ]);

        $treatment = Treatment::create([
            'patient_id' => $patient->id,
            'name' => 'Plan Metabolico',
            'start_date' => '2027-01-01',
            'created_by_user_id' => $patientUser->id,
        ]);

        $regimen = (new TreatmentService)->addMedicationToTreatment($patientUser, $treatment, $med, [
            'schedule_mode' => TreatmentMedication::MODE_SCHEDULED,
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
            'status' => ScheduledDose::STATUS_MISSED,
            'medication_name_snapshot' => 'Metformina',
            'dosage_quantity_snapshot' => 1,
            'dosage_unit_snapshot' => 'tableta',
        ]);

        $rule = AlertRule::create([
            'relationship_id' => $relationship->id,
            'trigger_type' => AlertRule::TRIGGER_DOSE_MISSED,
            'delay_minutes' => 30,
            'created_by_user_id' => $patientUser->id,
        ]);

        $dispatcher = new AlertDispatchService;

        $outbox1 = $dispatcher->queueCaregiverDoseAlert($rule, $dose);
        $outbox2 = $dispatcher->queueCaregiverDoseAlert($rule, $dose);

        $this->assertNotNull($outbox1);
        $this->assertSame($outbox1->id, $outbox2->id);
        $this->assertSame(NotificationOutbox::STATUS_QUEUED, $outbox1->status);
        $this->assertArrayNotHasKey('medication_name', $outbox1->payload);

        // Attempt 1 fails, attempt 2 succeeds
        $attempt1 = $dispatcher->recordDeliveryAttempt($outbox1, NotificationAttempt::STATUS_FAILED, 'FCM_TIMEOUT', 'Timeout');
        $attempt2 = $dispatcher->recordDeliveryAttempt($outbox1, NotificationAttempt::STATUS_SENT);

        $outbox1->refresh();
        $this->assertSame(NotificationOutbox::STATUS_SENT, $outbox1->status);
        $this->assertNotNull($outbox1->sent_at);
        $this->assertSame(1, $attempt1->attempt_number);
        $this->assertSame(2, $attempt2->attempt_number);
        $this->assertCount(2, $outbox1->attempts);

        // NotificationAttempt is strictly append-only
        $this->assertThrows(
            fn () => $attempt1->update(['status' => NotificationAttempt::STATUS_SENT]),
            LogicException::class,
        );
    }

    public function test_alert_dispatch_respects_preferences_permissions_and_device_revocation(): void
    {
        $patientUser = User::factory()->create();
        $caregiverUser = User::factory()->create();

        $patient = PatientProfile::create([
            'user_id' => $patientUser->id,
            'profile_type' => PatientProfile::TYPE_AUTONOMOUS,
            'display_name' => 'Paciente',
        ]);

        $caregiver = CaregiverProfile::create([
            'user_id' => $caregiverUser->id,
            'display_name' => 'Cuidador',
        ]);

        $relationship = PatientCaregiverRelationship::create([
            'patient_id' => $patient->id,
            'caregiver_id' => $caregiver->id,
            'is_primary' => false,
            'status' => PatientCaregiverRelationship::STATUS_ACTIVE,
            'initiated_by_user_id' => $patientUser->id,
            'accepted_at' => now(),
        ]);

        $med = Medication::create([
            'scope' => Medication::SCOPE_PLATFORM,
            'patient_id' => null,
            'name' => 'Omeprazol',
        ]);

        $treatment = Treatment::create([
            'patient_id' => $patient->id,
            'name' => 'Plan',
            'start_date' => '2027-01-01',
            'created_by_user_id' => $patientUser->id,
        ]);

        $regimen = (new TreatmentService)->addMedicationToTreatment($patientUser, $treatment, $med, [
            'dosage_quantity' => 1,
            'dosage_unit' => 'capsula',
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
            'local_date' => '2027-01-04',
            'local_time' => '08:00:00',
            'status' => ScheduledDose::STATUS_SKIPPED,
            'medication_name_snapshot' => 'Omeprazol',
            'dosage_quantity_snapshot' => 1,
            'dosage_unit_snapshot' => 'capsula',
        ]);

        $skippedRule = AlertRule::create([
            'relationship_id' => $relationship->id,
            'trigger_type' => AlertRule::TRIGGER_DOSE_SKIPPED,
            'delay_minutes' => 15,
            'created_by_user_id' => $patientUser->id,
        ]);

        $dispatcher = new AlertDispatchService;

        // Without receive_skipped_dose_alerts permission -> blocked
        $this->assertNull($dispatcher->queueCaregiverDoseAlert($skippedRule, $dose));

        // Grant permission, but user disables push preference -> blocked
        (new CaregiverRelationshipService)->delegatePermissions($patientUser, $relationship, [
            RelationshipPermission::RECEIVE_SKIPPED_DOSE_ALERTS,
        ]);

        NotificationPreference::create([
            'user_id' => $caregiverUser->id,
            'notification_type' => NotificationPreference::TYPE_SKIPPED_DOSE_ALERT,
            'channel' => NotificationPreference::CHANNEL_PUSH,
            'is_enabled' => false,
        ]);

        $this->assertNull($dispatcher->queueCaregiverDoseAlert($skippedRule, $dose));

        // Active device scope uses revoked_at IS NULL
        $activeDevice = NotificationDevice::create([
            'user_id' => $caregiverUser->id,
            'platform' => NotificationDevice::PLATFORM_ANDROID,
            'device_token' => 'fcm-token-active-1',
        ]);

        NotificationDevice::create([
            'user_id' => $caregiverUser->id,
            'platform' => NotificationDevice::PLATFORM_IOS,
            'device_token' => 'apns-token-revoked-1',
            'revoked_at' => now(),
            'last_error_code' => 'UNREGISTERED',
        ]);

        $this->assertEquals([$activeDevice->id], NotificationDevice::active()->pluck('id')->all());
    }
}
