<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\DosageSchedule;
use App\Models\Medication;
use App\Models\ScheduledDose;
use App\Models\Treatment;
use App\Models\TreatmentMedication;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

class TreatmentService
{
    /**
     * Attach an active platform or owner-personal medication to a treatment (version 1).
     *
     * @param  array{
     *   dosage_quantity: float|int|string,
     *   dosage_unit: string,
     *   schedule_mode?: string,
     *   route?: ?string,
     *   instructions?: ?string,
     *   prn_indication?: ?string,
     *   start_date: string,
     *   end_date?: ?string
     * }  $attributes
     */
    public function addMedicationToTreatment(
        User $actor,
        Treatment $treatment,
        Medication $medication,
        array $attributes,
    ): TreatmentMedication {
        if (! $medication->is_active) {
            throw new DomainException('Cannot add an inactive medication to a treatment.');
        }

        if ($medication->scope === Medication::SCOPE_PERSONAL && $medication->patient_id !== $treatment->patient_id) {
            throw new DomainException('Personal medication belongs to a different patient.');
        }

        return DB::transaction(function () use ($actor, $treatment, $medication, $attributes): TreatmentMedication {
            $regimen = TreatmentMedication::create([
                'treatment_id' => $treatment->id,
                'medication_id' => $medication->id,
                'version_number' => 1,
                'is_current' => true,
                'effective_from' => now(),
                'schedule_mode' => $attributes['schedule_mode'] ?? TreatmentMedication::MODE_SCHEDULED,
                'dosage_quantity' => $attributes['dosage_quantity'],
                'dosage_unit' => $attributes['dosage_unit'],
                'route' => $attributes['route'] ?? null,
                'instructions' => $attributes['instructions'] ?? null,
                'prn_indication' => $attributes['prn_indication'] ?? null,
                'start_date' => $attributes['start_date'],
                'end_date' => $attributes['end_date'] ?? null,
                'status' => TreatmentMedication::STATUS_ACTIVE,
                'created_by_user_id' => $actor->id,
            ]);

            AuditLog::create([
                'actor_user_id' => $actor->id,
                'patient_id' => $treatment->patient_id,
                'event_category' => AuditLog::CATEGORY_MUTATION,
                'action' => 'treatment_medication.created',
                'entity_type' => 'treatment_medications',
                'entity_id' => $regimen->id,
                'metadata' => [
                    'treatment_id' => $treatment->id,
                    'medication_id' => $medication->id,
                    'version_number' => 1,
                ],
            ]);

            return $regimen;
        });
    }

    /**
     * Non-destructively supersede the current regimen version and create version N+1.
     *
     * @param  array{
     *   dosage_quantity?: float|int|string,
     *   dosage_unit?: string,
     *   schedule_mode?: string,
     *   route?: ?string,
     *   instructions?: ?string,
     *   prn_indication?: ?string,
     *   start_date?: string,
     *   end_date?: ?string
     * }  $changes
     */
    public function createNewRegimenVersion(
        User $actor,
        TreatmentMedication $currentRegimen,
        array $changes,
    ): TreatmentMedication {
        return DB::transaction(function () use ($actor, $currentRegimen, $changes): TreatmentMedication {
            $locked = TreatmentMedication::query()
                ->whereKey($currentRegimen->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->is_current) {
                throw new DomainException('Only the current regimen version can be superseded.');
            }

            $now = now();

            $locked->update([
                'is_current' => false,
                'effective_to' => $now,
                'status' => TreatmentMedication::STATUS_SUPERSEDED,
            ]);

            DosageSchedule::query()
                ->where('treatment_medication_id', $locked->id)
                ->where('is_current', true)
                ->update([
                    'is_current' => false,
                    'is_active' => false,
                    'effective_to' => DB::raw('GREATEST(effective_from, now())'),
                ]);

            $cancelledFutureDoses = ScheduledDose::query()
                ->where('treatment_medication_id', $locked->id)
                ->where('status', ScheduledDose::STATUS_PENDING)
                ->where('scheduled_at', '>', $now)
                ->update([
                    'status' => ScheduledDose::STATUS_CANCELLED,
                ]);

            $next = TreatmentMedication::create([
                'treatment_id' => $locked->treatment_id,
                'medication_id' => $locked->medication_id,
                'version_group_id' => $locked->version_group_id,
                'version_number' => $locked->version_number + 1,
                'previous_version_id' => $locked->id,
                'is_current' => true,
                'effective_from' => $now,
                'schedule_mode' => $changes['schedule_mode'] ?? $locked->schedule_mode,
                'dosage_quantity' => $changes['dosage_quantity'] ?? $locked->dosage_quantity,
                'dosage_unit' => $changes['dosage_unit'] ?? $locked->dosage_unit,
                'route' => array_key_exists('route', $changes) ? $changes['route'] : $locked->route,
                'instructions' => array_key_exists('instructions', $changes) ? $changes['instructions'] : $locked->instructions,
                'prn_indication' => array_key_exists('prn_indication', $changes) ? $changes['prn_indication'] : $locked->prn_indication,
                'start_date' => $changes['start_date'] ?? $locked->start_date->toDateString(),
                'end_date' => array_key_exists('end_date', $changes) ? $changes['end_date'] : $locked->end_date?->toDateString(),
                'status' => TreatmentMedication::STATUS_ACTIVE,
                'created_by_user_id' => $actor->id,
            ]);

            AuditLog::create([
                'actor_user_id' => $actor->id,
                'patient_id' => $locked->treatment->patient_id,
                'event_category' => AuditLog::CATEGORY_MUTATION,
                'action' => 'treatment_medication.versioned',
                'entity_type' => 'treatment_medications',
                'entity_id' => $next->id,
                'metadata' => [
                    'version_group_id' => $next->version_group_id,
                    'previous_version_id' => $locked->id,
                    'version_number' => $next->version_number,
                    'cancelled_future_doses' => $cancelledFutureDoses,
                ],
            ]);

            return $next;
        });
    }
}
