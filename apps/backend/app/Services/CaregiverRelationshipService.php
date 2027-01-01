<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\CaregiverProfile;
use App\Models\PatientCaregiverRelationship;
use App\Models\PatientProfile;
use App\Models\RelationshipPermission;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

class CaregiverRelationshipService
{
    /**
     * Atomically create a dependent patient profile together with its active primary caregiver.
     *
     * @param  array{display_name: string, birth_date?: ?string, timezone?: string, notes?: ?string}  $patientAttributes
     * @return array{patient: PatientProfile, relationship: PatientCaregiverRelationship}
     */
    public function createDependentPatient(
        User $actor,
        CaregiverProfile $primaryCaregiver,
        array $patientAttributes,
        ?string $relationshipLabel = null,
    ): array {
        return DB::transaction(function () use ($actor, $primaryCaregiver, $patientAttributes, $relationshipLabel): array {
            $patient = PatientProfile::create([
                'user_id' => null,
                'profile_type' => PatientProfile::TYPE_DEPENDENT,
                'display_name' => $patientAttributes['display_name'],
                'birth_date' => $patientAttributes['birth_date'] ?? null,
                'timezone' => $patientAttributes['timezone'] ?? 'America/Lima',
                'notes' => $patientAttributes['notes'] ?? null,
            ]);

            $now = now();

            $relationship = PatientCaregiverRelationship::create([
                'patient_id' => $patient->id,
                'caregiver_id' => $primaryCaregiver->id,
                'is_primary' => true,
                'status' => PatientCaregiverRelationship::STATUS_ACTIVE,
                'relationship_label' => $relationshipLabel,
                'initiated_by_user_id' => $actor->id,
                'invited_at' => $now,
                'accepted_at' => $now,
            ]);

            foreach (RelationshipPermission::ALL as $permissionKey) {
                RelationshipPermission::create([
                    'relationship_id' => $relationship->id,
                    'permission_key' => $permissionKey,
                    'granted' => true,
                    'granted_by_user_id' => $actor->id,
                ]);
            }

            AuditLog::create([
                'actor_user_id' => $actor->id,
                'patient_id' => $patient->id,
                'event_category' => AuditLog::CATEGORY_MUTATION,
                'action' => 'dependent_patient.created',
                'entity_type' => 'patient_profiles',
                'entity_id' => $patient->id,
                'metadata' => [
                    'primary_caregiver_id' => $primaryCaregiver->id,
                    'relationship_id' => $relationship->id,
                ],
            ]);

            return [
                'patient' => $patient,
                'relationship' => $relationship,
            ];
        });
    }

    /**
     * Grant permissions to a caregiver relationship without privilege escalation.
     *
     * @param  list<string>  $permissionKeys
     */
    public function delegatePermissions(
        User $actor,
        PatientCaregiverRelationship $targetRelationship,
        array $permissionKeys,
    ): void {
        DB::transaction(function () use ($actor, $targetRelationship, $permissionKeys): void {
            $patient = $targetRelationship->patient()->firstOrFail();

            $isAutonomousOwner = $patient->profile_type === PatientProfile::TYPE_AUTONOMOUS
                && $patient->user_id === $actor->id;

            if (! $isAutonomousOwner) {
                $actorCaregiver = $actor->caregiverProfile;
                $actorRelationship = $actorCaregiver
                    ? PatientCaregiverRelationship::query()
                        ->where('patient_id', $patient->id)
                        ->where('caregiver_id', $actorCaregiver->id)
                        ->where('status', PatientCaregiverRelationship::STATUS_ACTIVE)
                        ->first()
                    : null;

                if (! $actorRelationship || ! $actorRelationship->hasPermission(RelationshipPermission::DELEGATE_PERMISSIONS)) {
                    throw new DomainException('Actor is not authorized to delegate permissions for this patient.');
                }

                if (! $actorRelationship->is_primary) {
                    foreach ($permissionKeys as $permissionKey) {
                        if (! $actorRelationship->hasPermission($permissionKey)) {
                            throw new DomainException("Cannot delegate permission [{$permissionKey}] without holding it.");
                        }
                    }
                }
            }

            foreach ($permissionKeys as $permissionKey) {
                RelationshipPermission::updateOrCreate(
                    [
                        'relationship_id' => $targetRelationship->id,
                        'permission_key' => $permissionKey,
                    ],
                    [
                        'granted' => true,
                        'granted_by_user_id' => $actor->id,
                    ],
                );
            }

            AuditLog::create([
                'actor_user_id' => $actor->id,
                'patient_id' => $patient->id,
                'event_category' => AuditLog::CATEGORY_MUTATION,
                'action' => 'relationship.permissions_delegated',
                'entity_type' => 'patient_caregiver_relationships',
                'entity_id' => $targetRelationship->id,
                'metadata' => [
                    'permissions' => array_values($permissionKeys),
                ],
            ]);
        });
    }

    /**
     * Atomically transfer primary caregiver responsibility without leaving a dependent orphaned.
     */
    public function transferPrimaryCaregiver(
        User $actor,
        PatientProfile $patient,
        PatientCaregiverRelationship $newPrimaryRelationship,
    ): PatientCaregiverRelationship {
        return DB::transaction(function () use ($actor, $patient, $newPrimaryRelationship): PatientCaregiverRelationship {
            if ($newPrimaryRelationship->patient_id !== $patient->id) {
                throw new DomainException('Target relationship does not belong to this patient.');
            }

            if ($newPrimaryRelationship->status !== PatientCaregiverRelationship::STATUS_ACTIVE) {
                throw new DomainException('New primary caregiver relationship must be active.');
            }

            $currentPrimary = PatientCaregiverRelationship::query()
                ->with('caregiver')
                ->where('patient_id', $patient->id)
                ->where('is_primary', true)
                ->where('status', PatientCaregiverRelationship::STATUS_ACTIVE)
                ->lockForUpdate()
                ->first();

            $isAutonomousOwner = $patient->profile_type === PatientProfile::TYPE_AUTONOMOUS
                && $patient->user_id === $actor->id;
            $isCurrentPrimary = $currentPrimary?->caregiver?->user_id === $actor->id;

            if (! $isAutonomousOwner && ! $isCurrentPrimary) {
                throw new DomainException('Actor is not authorized to transfer primary caregiver responsibility.');
            }

            if ($currentPrimary && $currentPrimary->id !== $newPrimaryRelationship->id) {
                $currentPrimary->update(['is_primary' => false]);
            }

            $newPrimaryRelationship->update(['is_primary' => true]);

            AuditLog::create([
                'actor_user_id' => $actor->id,
                'patient_id' => $patient->id,
                'event_category' => AuditLog::CATEGORY_MUTATION,
                'action' => 'relationship.primary_transferred',
                'entity_type' => 'patient_caregiver_relationships',
                'entity_id' => $newPrimaryRelationship->id,
                'metadata' => [
                    'previous_primary_relationship_id' => $currentPrimary?->id,
                    'new_primary_relationship_id' => $newPrimaryRelationship->id,
                ],
            ]);

            return $newPrimaryRelationship->refresh();
        });
    }

    /**
     * Revoke a caregiver relationship while preventing a dependent patient from losing their sole primary caregiver.
     */
    public function revokeRelationship(
        User $actor,
        PatientCaregiverRelationship $relationship,
        ?string $reason = null,
    ): PatientCaregiverRelationship {
        return DB::transaction(function () use ($actor, $relationship, $reason): PatientCaregiverRelationship {
            $patient = $relationship->patient()->firstOrFail();
            $relationship->loadMissing('caregiver');

            $isAutonomousOwner = $patient->profile_type === PatientProfile::TYPE_AUTONOMOUS
                && $patient->user_id === $actor->id;
            $isSelfCaregiver = $relationship->caregiver?->user_id === $actor->id;
            $isCurrentPrimary = PatientCaregiverRelationship::query()
                ->with('caregiver')
                ->where('patient_id', $patient->id)
                ->where('is_primary', true)
                ->where('status', PatientCaregiverRelationship::STATUS_ACTIVE)
                ->first()
                ?->caregiver?->user_id === $actor->id;

            if (! $isAutonomousOwner && ! $isCurrentPrimary && ! $isSelfCaregiver) {
                throw new DomainException('Actor is not authorized to revoke this caregiver relationship.');
            }

            if ($relationship->is_primary && $patient->profile_type === PatientProfile::TYPE_DEPENDENT) {
                throw new DomainException('Cannot revoke the sole active primary caregiver of a dependent patient without transferring responsibility first.');
            }

            $relationship->update([
                'is_primary' => false,
                'status' => PatientCaregiverRelationship::STATUS_REVOKED,
                'revoked_at' => now(),
                'revoked_by_user_id' => $actor->id,
                'revocation_reason' => $reason,
            ]);

            AuditLog::create([
                'actor_user_id' => $actor->id,
                'patient_id' => $patient->id,
                'event_category' => AuditLog::CATEGORY_MUTATION,
                'action' => 'relationship.revoked',
                'entity_type' => 'patient_caregiver_relationships',
                'entity_id' => $relationship->id,
                'metadata' => [
                    'reason' => $reason,
                ],
            ]);

            return $relationship->refresh();
        });
    }
}
