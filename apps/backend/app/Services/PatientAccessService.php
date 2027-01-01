<?php

namespace App\Services;

use App\Models\DoseRecord;
use App\Models\PatientCaregiverRelationship;
use App\Models\PatientProfile;
use App\Models\RelationshipPermission;
use App\Models\User;

class PatientAccessService
{
    public function isAutonomousOwner(User $user, PatientProfile $patient): bool
    {
        return $patient->profile_type === PatientProfile::TYPE_AUTONOMOUS
            && $patient->user_id === $user->id;
    }

    public function activeRelationship(User $user, PatientProfile $patient): ?PatientCaregiverRelationship
    {
        $caregiverProfile = $user->caregiverProfile;
        if (! $caregiverProfile) {
            return null;
        }

        return PatientCaregiverRelationship::query()
            ->where('patient_id', $patient->id)
            ->where('caregiver_id', $caregiverProfile->id)
            ->where('status', PatientCaregiverRelationship::STATUS_ACTIVE)
            ->first();
    }

    public function canViewTreatments(User $user, PatientProfile $patient): bool
    {
        if ($this->isAutonomousOwner($user, $patient)) {
            return true;
        }

        $relationship = $this->activeRelationship($user, $patient);
        if (! $relationship) {
            return false;
        }

        return $relationship->is_primary
            || $relationship->hasPermission(RelationshipPermission::VIEW_TREATMENTS)
            || $relationship->hasPermission(RelationshipPermission::MANAGE_TREATMENTS);
    }

    public function canManageTreatments(User $user, PatientProfile $patient): bool
    {
        if ($this->isAutonomousOwner($user, $patient)) {
            return true;
        }

        $relationship = $this->activeRelationship($user, $patient);
        if (! $relationship) {
            return false;
        }

        return $relationship->is_primary
            || $relationship->hasPermission(RelationshipPermission::MANAGE_TREATMENTS);
    }

    public function canViewDoseHistory(User $user, PatientProfile $patient): bool
    {
        if ($this->isAutonomousOwner($user, $patient)) {
            return true;
        }

        $relationship = $this->activeRelationship($user, $patient);
        if (! $relationship) {
            return false;
        }

        return $relationship->is_primary
            || $relationship->hasPermission(RelationshipPermission::VIEW_DOSE_HISTORY);
    }

    public function canRecordDose(User $user, PatientProfile $patient): bool
    {
        if ($this->isAutonomousOwner($user, $patient)) {
            return true;
        }

        $relationship = $this->activeRelationship($user, $patient);
        if (! $relationship) {
            return false;
        }

        return $relationship->is_primary
            || $relationship->hasPermission(RelationshipPermission::MANAGE_TREATMENTS);
    }

    public function canCorrectDoseRecord(User $user, PatientProfile $patient, DoseRecord $record): bool
    {
        if ($this->isAutonomousOwner($user, $patient)) {
            return true;
        }

        $relationship = $this->activeRelationship($user, $patient);
        if (! $relationship) {
            return false;
        }

        return $relationship->is_primary
            || $record->recorded_by_user_id === $user->id
            || $relationship->hasPermission(RelationshipPermission::MANAGE_TREATMENTS);
    }
}
