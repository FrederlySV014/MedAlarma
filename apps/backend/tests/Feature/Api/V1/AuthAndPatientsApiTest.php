<?php

namespace Tests\Feature\Api\V1;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuthAndPatientsApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_endpoint_returns_ok(): void
    {
        $response = $this->getJson('/api/v1/health');

        $response
            ->assertOk()
            ->assertJson([
                'status' => 'ok',
                'service' => 'medalarma-api',
                'version' => 'v1',
            ])
            ->assertJsonStructure(['status', 'service', 'version', 'timestamp']);
    }

    public function test_register_creates_user_autonomous_profile_consents_and_token(): void
    {
        $payload = [
            'name' => 'Ana Pérez',
            'email' => 'Ana.Perez@MedAlarma.PE',
            'password' => 'SecurePass123!',
            'password_confirmation' => 'SecurePass123!',
            'phone' => '+51999111222',
            'device_name' => 'flutter-android-1',
            'timezone' => 'America/Lima',
            'accepted_privacy_version' => '2027.1',
            'accepted_terms_version' => '2027.1',
        ];

        $response = $this->postJson('/api/v1/auth/register', $payload);

        $response
            ->assertCreated()
            ->assertJsonStructure([
                'token',
                'user' => [
                    'id',
                    'name',
                    'email',
                    'patient_profile' => ['id', 'profile_type', 'timezone'],
                ],
            ])
            ->assertJsonPath('user.email', 'ana.perez@medalarma.pe')
            ->assertJsonPath('user.patient_profile.profile_type', 'autonomous');

        $this->assertDatabaseHas('consent_events', [
            'consent_type' => 'privacy_policy',
            'document_version' => '2027.1',
            'event_type' => 'granted',
        ]);

        $this->assertDatabaseHas('consent_events', [
            'consent_type' => 'terms_of_service',
            'document_version' => '2027.1',
            'event_type' => 'granted',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'event_category' => 'auth',
            'action' => 'user.registered',
        ]);

        // Duplicate email with different case must return 422
        $this->postJson('/api/v1/auth/register', [
            ...$payload,
            'email' => 'ana.perez@medalarma.pe',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);
    }

    public function test_login_and_logout_and_me_flow(): void
    {
        // Unauthenticated /me returns 401
        $this->getJson('/api/v1/me')->assertUnauthorized();

        $user = User::factory()->create([
            'email' => 'carlos@medalarma.pe',
            'password' => 'StrongPass123!',
            'is_active' => true,
        ]);

        // Invalid password returns 422
        $this->postJson('/api/v1/auth/login', [
            'email' => 'carlos@medalarma.pe',
            'password' => 'WrongPassword!',
            'device_name' => 'nextjs-web',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        // Valid login issues Sanctum bearer token
        $loginResponse = $this->postJson('/api/v1/auth/login', [
            'email' => 'CARLOS@MEDALARMA.PE',
            'password' => 'StrongPass123!',
            'device_name' => 'nextjs-web',
        ])->assertOk();

        $token = $loginResponse->json('token');
        $this->assertNotEmpty($token);

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('user.id', $user->id);

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/auth/logout')
            ->assertOk()
            ->assertJson(['message' => 'Logged out successfully.']);

        $this->assertDatabaseCount('personal_access_tokens', 0);

        // Inactive user receives 403
        $user->update(['is_active' => false]);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'carlos@medalarma.pe',
            'password' => 'StrongPass123!',
            'device_name' => 'nextjs-web',
        ])->assertForbidden();
    }

    public function test_authenticated_user_can_create_and_list_dependent_patients(): void
    {
        $user = User::factory()->create(['name' => 'Lucía Cuidadora']);
        Sanctum::actingAs($user);

        $createResponse = $this->postJson('/api/v1/patients/dependents', [
            'display_name' => 'Abuela Elena',
            'birth_date' => '1945-06-12',
            'timezone' => 'America/Lima',
            'relationship_label' => 'abuela',
        ]);

        $createResponse
            ->assertCreated()
            ->assertJsonPath('patient.profile_type', 'dependent')
            ->assertJsonPath('patient.display_name', 'Abuela Elena')
            ->assertJsonPath('relationship.is_primary', true)
            ->assertJsonPath('relationship.status', 'active');

        $patientId = $createResponse->json('patient.id');

        $this->getJson('/api/v1/patients')
            ->assertOk()
            ->assertJsonCount(1, 'accompanied_patients')
            ->assertJsonPath('accompanied_patients.0.patient.id', $patientId)
            ->assertJsonPath('accompanied_patients.0.is_primary', true);
    }
}
