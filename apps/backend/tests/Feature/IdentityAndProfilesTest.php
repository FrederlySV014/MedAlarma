<?php

namespace Tests\Feature;

use App\Models\CaregiverProfile;
use App\Models\ConsentEvent;
use App\Models\PatientProfile;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use LogicException;
use Tests\TestCase;

class IdentityAndProfilesTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_uses_uuidv7_normalizes_email_and_issues_sanctum_token(): void
    {
        $user = User::factory()->create([
            'email' => 'Paciente@MedAlarma.PE',
        ]);

        $this->assertTrue(Str::isUuid($user->id));
        $this->assertSame('paciente@medalarma.pe', $user->email);

        $token = $user->createToken('flutter-mobile');
        $this->assertNotEmpty($token->plainTextToken);
        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_type' => User::class,
            'tokenable_id' => $user->id,
            'name' => 'flutter-mobile',
        ]);
    }

    public function test_duplicate_email_different_case_is_rejected_by_postgresql(): void
    {
        User::factory()->create(['email' => 'ana@medalarma.pe']);

        $this->expectException(QueryException::class);

        User::query()->insert([
            'name' => 'Ana Duplicate',
            'email' => 'ANA@MEDALARMA.PE',
            'password' => bcrypt('secret'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_same_user_can_have_autonomous_patient_and_caregiver_profiles(): void
    {
        $user = User::factory()->create();

        $patient = PatientProfile::create([
            'user_id' => $user->id,
            'profile_type' => PatientProfile::TYPE_AUTONOMOUS,
            'display_name' => 'Carlos Paciente',
            'timezone' => 'America/Lima',
        ]);

        $caregiver = CaregiverProfile::create([
            'user_id' => $user->id,
            'display_name' => 'Carlos Cuidador',
        ]);

        $this->assertTrue($user->patientProfile->is($patient));
        $this->assertTrue($user->caregiverProfile->is($caregiver));
    }

    public function test_dependent_patient_profile_allows_null_user_id(): void
    {
        $dependent = PatientProfile::create([
            'user_id' => null,
            'profile_type' => PatientProfile::TYPE_DEPENDENT,
            'display_name' => 'Abuela Rosa',
            'timezone' => 'America/Lima',
        ]);

        $this->assertTrue(Str::isUuid($dependent->id));
        $this->assertNull($dependent->user_id);
        $this->assertSame(PatientProfile::TYPE_DEPENDENT, $dependent->profile_type);
    }

    public function test_autonomous_patient_profile_requires_user_id(): void
    {
        $this->expectException(QueryException::class);

        PatientProfile::create([
            'user_id' => null,
            'profile_type' => PatientProfile::TYPE_AUTONOMOUS,
            'display_name' => 'Invalid Autonomous',
        ]);
    }

    public function test_dependent_patient_profile_forbids_user_id(): void
    {
        $user = User::factory()->create();

        $this->expectException(QueryException::class);

        PatientProfile::create([
            'user_id' => $user->id,
            'profile_type' => PatientProfile::TYPE_DEPENDENT,
            'display_name' => 'Invalid Dependent',
        ]);
    }

    public function test_consent_events_are_append_only_and_prevent_double_revocation(): void
    {
        $user = User::factory()->create();

        $granted = ConsentEvent::create([
            'event_type' => ConsentEvent::EVENT_GRANTED,
            'consent_type' => 'health_data_processing',
            'document_version' => '2027.1',
            'acted_by_user_id' => $user->id,
            'subject_user_id' => $user->id,
            'acting_capacity' => 'self',
            'ip_address' => '127.0.0.1',
        ]);

        $revoked = ConsentEvent::create([
            'event_type' => ConsentEvent::EVENT_REVOKED,
            'consent_type' => 'health_data_processing',
            'document_version' => '2027.1',
            'acted_by_user_id' => $user->id,
            'subject_user_id' => $user->id,
            'acting_capacity' => 'self',
            'related_consent_event_id' => $granted->id,
        ]);

        $this->assertTrue($revoked->relatedConsentEvent->is($granted));

        // Append-only protection at Eloquent layer
        $this->assertThrows(
            fn () => $granted->update(['document_version' => '2027.2']),
            LogicException::class,
        );

        // Second revocation of same grant must fail PostgreSQL partial unique index
        $this->expectException(QueryException::class);

        ConsentEvent::create([
            'event_type' => ConsentEvent::EVENT_REVOKED,
            'consent_type' => 'health_data_processing',
            'document_version' => '2027.1',
            'acted_by_user_id' => $user->id,
            'subject_user_id' => $user->id,
            'acting_capacity' => 'self',
            'related_consent_event_id' => $granted->id,
        ]);
    }
}
