<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CaregiverProfile;
use App\Models\PatientCaregiverRelationship;
use App\Models\PatientProfile;
use App\Models\RelationshipPermission;
use App\Models\User;
use App\Services\CaregiverRelationshipService;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class CaregiverRelationshipsAndAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_dependent_patient_with_active_primary_caregiver_and_audit_log(): void
    {
        $actor = User::factory()->create();
        $caregiver = CaregiverProfile::create([
            'user_id' => $actor->id,
            'display_name' => 'María Hija',
        ]);

        $service = new CaregiverRelationshipService;
        $result = $service->createDependentPatient(
            $actor,
            $caregiver,
            ['display_name' => 'Don Pedro'],
            'padre',
        );

        $this->assertSame(PatientProfile::TYPE_DEPENDENT, $result['patient']->profile_type);
        $this->assertNull($result['patient']->user_id);
        $this->assertTrue($result['relationship']->is_primary);
        $this->assertSame(PatientCaregiverRelationship::STATUS_ACTIVE, $result['relationship']->status);
        $this->assertTrue($result['relationship']->hasPermission(RelationshipPermission::MANAGE_DEPENDENT_PROFILE));

        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $actor->id,
            'patient_id' => $result['patient']->id,
            'action' => 'dependent_patient.created',
        ]);
    }

    public function test_postgresql_enforces_single_active_primary_caregiver_per_patient(): void
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();
        $caregiver1 = CaregiverProfile::create(['user_id' => $user1->id, 'display_name' => 'C1']);
        $caregiver2 = CaregiverProfile::create(['user_id' => $user2->id, 'display_name' => 'C2']);

        $service = new CaregiverRelationshipService;
        $created = $service->createDependentPatient($user1, $caregiver1, ['display_name' => 'Paciente']);

        $this->expectException(QueryException::class);

        PatientCaregiverRelationship::create([
            'patient_id' => $created['patient']->id,
            'caregiver_id' => $caregiver2->id,
            'is_primary' => true,
            'status' => PatientCaregiverRelationship::STATUS_ACTIVE,
            'initiated_by_user_id' => $user1->id,
        ]);
    }

    public function test_postgresql_forbids_is_primary_on_non_active_relationship(): void
    {
        $user = User::factory()->create();
        $caregiver = CaregiverProfile::create(['user_id' => $user->id, 'display_name' => 'C1']);
        $patient = PatientProfile::create([
            'user_id' => null,
            'profile_type' => PatientProfile::TYPE_DEPENDENT,
            'display_name' => 'Paciente',
        ]);

        $this->expectException(QueryException::class);

        PatientCaregiverRelationship::create([
            'patient_id' => $patient->id,
            'caregiver_id' => $caregiver->id,
            'is_primary' => true,
            'status' => PatientCaregiverRelationship::STATUS_PENDING,
            'initiated_by_user_id' => $user->id,
        ]);
    }

    public function test_secondary_caregiver_cannot_escalate_privileges_when_delegating(): void
    {
        $primaryUser = User::factory()->create();
        $secondaryUser = User::factory()->create();
        $thirdUser = User::factory()->create();

        $primaryCaregiver = CaregiverProfile::create(['user_id' => $primaryUser->id, 'display_name' => 'Primary']);
        $secondaryCaregiver = CaregiverProfile::create(['user_id' => $secondaryUser->id, 'display_name' => 'Secondary']);
        $thirdCaregiver = CaregiverProfile::create(['user_id' => $thirdUser->id, 'display_name' => 'Third']);

        $service = new CaregiverRelationshipService;
        $created = $service->createDependentPatient($primaryUser, $primaryCaregiver, ['display_name' => 'Paciente']);
        $patient = $created['patient'];

        $secondaryRel = PatientCaregiverRelationship::create([
            'patient_id' => $patient->id,
            'caregiver_id' => $secondaryCaregiver->id,
            'is_primary' => false,
            'status' => PatientCaregiverRelationship::STATUS_ACTIVE,
            'initiated_by_user_id' => $primaryUser->id,
            'accepted_at' => now(),
        ]);

        $thirdRel = PatientCaregiverRelationship::create([
            'patient_id' => $patient->id,
            'caregiver_id' => $thirdCaregiver->id,
            'is_primary' => false,
            'status' => PatientCaregiverRelationship::STATUS_ACTIVE,
            'initiated_by_user_id' => $primaryUser->id,
            'accepted_at' => now(),
        ]);

        // Primary grants secondary only alert permissions + delegate_permissions (NOT view_dose_history)
        $service->delegatePermissions($primaryUser, $secondaryRel, [
            RelationshipPermission::RECEIVE_MISSED_DOSE_ALERTS,
            RelationshipPermission::RECEIVE_SKIPPED_DOSE_ALERTS,
            RelationshipPermission::DELEGATE_PERMISSIONS,
        ]);

        // Alert-only caregiver can receive alerts without viewing full dose history
        $this->assertTrue($secondaryRel->hasPermission(RelationshipPermission::RECEIVE_MISSED_DOSE_ALERTS));
        $this->assertFalse($secondaryRel->hasPermission(RelationshipPermission::VIEW_DOSE_HISTORY));

        // Secondary CAN delegate a permission they hold
        $service->delegatePermissions($secondaryUser, $thirdRel, [
            RelationshipPermission::RECEIVE_MISSED_DOSE_ALERTS,
        ]);
        $this->assertTrue($thirdRel->hasPermission(RelationshipPermission::RECEIVE_MISSED_DOSE_ALERTS));

        // Secondary CANNOT escalate to view_dose_history
        $this->expectException(DomainException::class);

        $service->delegatePermissions($secondaryUser, $thirdRel, [
            RelationshipPermission::VIEW_DOSE_HISTORY,
        ]);
    }

    public function test_primary_caregiver_transfer_and_revocation_guard_for_dependent(): void
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();
        $caregiver1 = CaregiverProfile::create(['user_id' => $user1->id, 'display_name' => 'C1']);
        $caregiver2 = CaregiverProfile::create(['user_id' => $user2->id, 'display_name' => 'C2']);

        $service = new CaregiverRelationshipService;
        $created = $service->createDependentPatient($user1, $caregiver1, ['display_name' => 'Paciente']);
        $patient = $created['patient'];
        $primaryRel = $created['relationship'];

        // Cannot revoke sole active primary caregiver of a dependent
        $this->assertThrows(
            fn () => $service->revokeRelationship($user1, $primaryRel, 'attempt'),
            DomainException::class,
        );

        $secondRel = PatientCaregiverRelationship::create([
            'patient_id' => $patient->id,
            'caregiver_id' => $caregiver2->id,
            'is_primary' => false,
            'status' => PatientCaregiverRelationship::STATUS_ACTIVE,
            'initiated_by_user_id' => $user1->id,
            'accepted_at' => now(),
        ]);

        // Atomic transfer succeeds
        $service->transferPrimaryCaregiver($user1, $patient, $secondRel);

        $primaryRel->refresh();
        $secondRel->refresh();

        $this->assertFalse($primaryRel->is_primary);
        $this->assertTrue($secondRel->is_primary);

        // Now the former primary (now secondary) can be revoked cleanly
        $service->revokeRelationship($user2, $primaryRel, 'no longer caregiver');
        $primaryRel->refresh();

        $this->assertSame(PatientCaregiverRelationship::STATUS_REVOKED, $primaryRel->status);
        $this->assertFalse($primaryRel->hasPermission(RelationshipPermission::VIEW_TREATMENTS));
    }

    public function test_audit_logs_support_sensitive_reads_and_are_append_only(): void
    {
        $user = User::factory()->create();

        $log = AuditLog::create([
            'actor_user_id' => $user->id,
            'event_category' => AuditLog::CATEGORY_SENSITIVE_READ,
            'action' => 'dose_history.viewed',
            'entity_type' => 'patient_profiles',
            'metadata' => ['range_days' => 30],
            'ip_address' => '127.0.0.1',
        ]);

        $this->assertThrows(
            fn () => $log->update(['action' => 'tampered']),
            LogicException::class,
        );

        $this->assertThrows(
            fn () => $log->delete(),
            LogicException::class,
        );
    }

    public function test_unauthorized_actor_cannot_transfer_or_revoke_caregiver_relationships(): void
    {
        $primaryUser = User::factory()->create();
        $secondaryUser = User::factory()->create();
        $unrelatedUser = User::factory()->create();

        $primaryCaregiver = CaregiverProfile::create(['user_id' => $primaryUser->id, 'display_name' => 'Primary']);
        $secondaryCaregiver = CaregiverProfile::create(['user_id' => $secondaryUser->id, 'display_name' => 'Secondary']);

        $service = new CaregiverRelationshipService;
        $created = $service->createDependentPatient($primaryUser, $primaryCaregiver, ['display_name' => 'Paciente']);
        $patient = $created['patient'];

        $secondaryRel = PatientCaregiverRelationship::create([
            'patient_id' => $patient->id,
            'caregiver_id' => $secondaryCaregiver->id,
            'is_primary' => false,
            'status' => PatientCaregiverRelationship::STATUS_ACTIVE,
            'initiated_by_user_id' => $primaryUser->id,
            'accepted_at' => now(),
        ]);

        $this->assertThrows(
            fn () => $service->transferPrimaryCaregiver($unrelatedUser, $patient, $secondaryRel),
            DomainException::class,
        );

        $this->assertThrows(
            fn () => $service->revokeRelationship($unrelatedUser, $secondaryRel, 'unauthorized attempt'),
            DomainException::class,
        );
    }
}
