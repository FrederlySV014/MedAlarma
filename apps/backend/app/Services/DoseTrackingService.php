<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\DoseRecord;
use App\Models\ScheduledDose;
use App\Models\TreatmentMedication;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

class DoseTrackingService
{
    /**
     * Mark a pending scheduled dose as missed by the system after grace_period_minutes.
     */
    public function markMissedBySystem(ScheduledDose $dose, string $clientEventId): DoseRecord
    {
        $existing = DoseRecord::query()->where('client_event_id', $clientEventId)->first();
        if ($existing) {
            return $existing;
        }

        return DB::transaction(function () use ($dose, $clientEventId): DoseRecord {
            $locked = ScheduledDose::query()->whereKey($dose->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== ScheduledDose::STATUS_PENDING) {
                throw new DomainException('Only pending scheduled doses can be marked as missed by the system.');
            }

            $now = now();

            $record = DoseRecord::create([
                'administration_type' => DoseRecord::ADMIN_SCHEDULED,
                'scheduled_dose_id' => $locked->id,
                'treatment_medication_id' => $locked->treatment_medication_id,
                'patient_id' => $locked->patient_id,
                'recorded_by_user_id' => null,
                'record_type' => DoseRecord::TYPE_SYSTEM_MISSED,
                'outcome' => DoseRecord::OUTCOME_MISSED,
                'source' => DoseRecord::SOURCE_SYSTEM,
                'client_event_id' => $clientEventId,
                'recorded_at_device' => $now,
                'synced_at' => $now,
            ]);

            $locked->update([
                'status' => ScheduledDose::STATUS_MISSED,
                'current_dose_record_id' => $record->id,
            ]);

            return $record;
        });
    }

    /**
     * Record an idempotent declaration for a scheduled dose (allows late declaration after missed).
     */
    public function recordScheduledDeclaration(
        User $actor,
        ScheduledDose $dose,
        string $outcome,
        string $clientEventId,
        string $source,
        string $recordedAtDevice,
        ?string $note = null,
    ): DoseRecord {
        $existing = DoseRecord::query()->where('client_event_id', $clientEventId)->first();
        if ($existing) {
            return $existing;
        }

        return DB::transaction(function () use ($actor, $dose, $outcome, $clientEventId, $source, $recordedAtDevice, $note): DoseRecord {
            $locked = ScheduledDose::query()->whereKey($dose->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === ScheduledDose::STATUS_CANCELLED) {
                throw new DomainException('Cannot record a declaration for a cancelled dose.');
            }

            if (! in_array($locked->status, [ScheduledDose::STATUS_PENDING, ScheduledDose::STATUS_MISSED], true)) {
                throw new DomainException('Dose already has a declaration; submit an explicit correction referencing current_dose_record_id.');
            }

            $record = DoseRecord::create([
                'administration_type' => DoseRecord::ADMIN_SCHEDULED,
                'scheduled_dose_id' => $locked->id,
                'treatment_medication_id' => $locked->treatment_medication_id,
                'patient_id' => $locked->patient_id,
                'recorded_by_user_id' => $actor->id,
                'record_type' => DoseRecord::TYPE_DECLARATION,
                'outcome' => $outcome,
                'note' => $note,
                'source' => $source,
                'client_event_id' => $clientEventId,
                'recorded_at_device' => $recordedAtDevice,
                'synced_at' => now(),
            ]);

            $locked->update([
                'status' => $outcome,
                'current_dose_record_id' => $record->id,
            ]);

            return $record;
        });
    }

    /**
     * Record an immutable correction superseding the current dose record and updating the projection.
     */
    public function correctScheduledDose(
        User $actor,
        ScheduledDose $dose,
        DoseRecord $supersedesRecord,
        string $newOutcome,
        string $correctionReason,
        string $clientEventId,
        string $source,
        string $recordedAtDevice,
        ?string $note = null,
    ): DoseRecord {
        $existing = DoseRecord::query()->where('client_event_id', $clientEventId)->first();
        if ($existing) {
            return $existing;
        }

        return DB::transaction(function () use (
            $actor,
            $dose,
            $supersedesRecord,
            $newOutcome,
            $correctionReason,
            $clientEventId,
            $source,
            $recordedAtDevice,
            $note,
        ): DoseRecord {
            $locked = ScheduledDose::query()->whereKey($dose->id)->lockForUpdate()->firstOrFail();

            if ($locked->current_dose_record_id !== $supersedesRecord->id) {
                throw new DomainException('Correction must supersede the current active dose record.');
            }

            $record = DoseRecord::create([
                'administration_type' => DoseRecord::ADMIN_SCHEDULED,
                'scheduled_dose_id' => $locked->id,
                'treatment_medication_id' => $locked->treatment_medication_id,
                'patient_id' => $locked->patient_id,
                'recorded_by_user_id' => $actor->id,
                'record_type' => DoseRecord::TYPE_CORRECTION,
                'outcome' => $newOutcome,
                'supersedes_record_id' => $supersedesRecord->id,
                'correction_reason' => $correctionReason,
                'note' => $note,
                'source' => $source,
                'client_event_id' => $clientEventId,
                'recorded_at_device' => $recordedAtDevice,
                'synced_at' => now(),
            ]);

            $locked->update([
                'status' => $newOutcome,
                'current_dose_record_id' => $record->id,
            ]);

            AuditLog::create([
                'actor_user_id' => $actor->id,
                'patient_id' => $locked->patient_id,
                'event_category' => AuditLog::CATEGORY_MUTATION,
                'action' => 'dose_record.corrected',
                'entity_type' => 'dose_records',
                'entity_id' => $record->id,
                'metadata' => [
                    'scheduled_dose_id' => $locked->id,
                    'supersedes_record_id' => $supersedesRecord->id,
                    'previous_actor_user_id' => $supersedesRecord->recorded_by_user_id,
                    'new_outcome' => $newOutcome,
                ],
            ]);

            return $record;
        });
    }

    /**
     * Record a PRN (as-needed) administration directly linked to treatment_medications without scheduled_doses.
     */
    public function recordPrnAdministration(
        User $actor,
        TreatmentMedication $regimen,
        string $clientEventId,
        string $source,
        string $recordedAtDevice,
        ?float $quantityTaken = null,
        ?string $quantityUnit = null,
        ?string $note = null,
    ): DoseRecord {
        $existing = DoseRecord::query()->where('client_event_id', $clientEventId)->first();
        if ($existing) {
            return $existing;
        }

        if ($regimen->schedule_mode !== TreatmentMedication::MODE_AS_NEEDED) {
            throw new DomainException('PRN administrations can only be recorded for as_needed regimens.');
        }

        return DoseRecord::create([
            'administration_type' => DoseRecord::ADMIN_PRN,
            'scheduled_dose_id' => null,
            'treatment_medication_id' => $regimen->id,
            'patient_id' => $regimen->treatment->patient_id,
            'recorded_by_user_id' => $actor->id,
            'record_type' => DoseRecord::TYPE_DECLARATION,
            'outcome' => DoseRecord::OUTCOME_CONFIRMED,
            'quantity_taken' => $quantityTaken ?? (float) $regimen->dosage_quantity,
            'quantity_unit' => $quantityUnit ?? $regimen->dosage_unit,
            'note' => $note,
            'source' => $source,
            'client_event_id' => $clientEventId,
            'recorded_at_device' => $recordedAtDevice,
            'synced_at' => now(),
        ]);
    }

    /**
     * Calculate scheduled adherence excluding pending, cancelled, unable_to_confirm, and PRN.
     *
     * @return array{confirmed: int, skipped: int, missed: int, unable_to_confirm: int, evaluable: int, percentage: ?float}
     */
    public function calculateScheduledAdherence(string $patientId): array
    {
        $counts = ScheduledDose::query()
            ->where('patient_id', $patientId)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $confirmed = (int) ($counts[ScheduledDose::STATUS_CONFIRMED] ?? 0);
        $skipped = (int) ($counts[ScheduledDose::STATUS_SKIPPED] ?? 0);
        $missed = (int) ($counts[ScheduledDose::STATUS_MISSED] ?? 0);
        $unableToConfirm = (int) ($counts[ScheduledDose::STATUS_UNABLE_TO_CONFIRM] ?? 0);
        $evaluable = $confirmed + $skipped + $missed;

        return [
            'confirmed' => $confirmed,
            'skipped' => $skipped,
            'missed' => $missed,
            'unable_to_confirm' => $unableToConfirm,
            'evaluable' => $evaluable,
            'percentage' => $evaluable > 0 ? round(($confirmed / $evaluable) * 100, 2) : null,
        ];
    }
}
