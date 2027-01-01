<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\LoginRequest;
use App\Http\Requests\Api\V1\RegisterRequest;
use App\Models\AuditLog;
use App\Models\ConsentEvent;
use App\Models\PatientProfile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\Response;

class AuthController extends Controller
{
    public function register(RegisterRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $result = DB::transaction(function () use ($validated, $request): array {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => $validated['password'],
                'phone' => $validated['phone'] ?? null,
            ]);

            $now = now();

            ConsentEvent::create([
                'event_type' => ConsentEvent::EVENT_GRANTED,
                'consent_type' => 'privacy_policy',
                'document_version' => $validated['accepted_privacy_version'],
                'acted_by_user_id' => $user->id,
                'subject_user_id' => $user->id,
                'acting_capacity' => 'self',
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'occurred_at' => $now,
            ]);

            ConsentEvent::create([
                'event_type' => ConsentEvent::EVENT_GRANTED,
                'consent_type' => 'terms_of_service',
                'document_version' => $validated['accepted_terms_version'],
                'acted_by_user_id' => $user->id,
                'subject_user_id' => $user->id,
                'acting_capacity' => 'self',
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'occurred_at' => $now,
            ]);

            $createPatientProfile = $validated['create_patient_profile'] ?? true;
            if ($createPatientProfile) {
                PatientProfile::create([
                    'user_id' => $user->id,
                    'profile_type' => PatientProfile::TYPE_AUTONOMOUS,
                    'display_name' => $user->name,
                    'timezone' => $validated['timezone'] ?? 'America/Lima',
                ]);
            }

            AuditLog::create([
                'actor_user_id' => $user->id,
                'event_category' => AuditLog::CATEGORY_AUTH,
                'action' => 'user.registered',
                'entity_type' => 'users',
                'entity_id' => $user->id,
                'ip_address' => $request->ip(),
            ]);

            $token = $user->createToken($validated['device_name'])->plainTextToken;

            return [
                'token' => $token,
                'user' => $user->load(['patientProfile', 'caregiverProfile']),
            ];
        });

        return response()->json($result, Response::HTTP_CREATED);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $email = mb_strtolower(trim($validated['email']));

        $user = User::query()
            ->whereRaw('lower(email) = ?', [$email])
            ->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            return response()->json([
                'message' => 'The provided credentials are incorrect.',
                'errors' => [
                    'email' => ['The provided credentials are incorrect.'],
                ],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if (! $user->is_active) {
            return response()->json([
                'message' => 'This account is inactive.',
            ], Response::HTTP_FORBIDDEN);
        }

        AuditLog::create([
            'actor_user_id' => $user->id,
            'event_category' => AuditLog::CATEGORY_AUTH,
            'action' => 'user.logged_in',
            'entity_type' => 'users',
            'entity_id' => $user->id,
            'ip_address' => $request->ip(),
        ]);

        $token = $user->createToken($validated['device_name'])->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => $user->load(['patientProfile', 'caregiverProfile']),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->currentAccessToken()?->delete();

        AuditLog::create([
            'actor_user_id' => $user->id,
            'event_category' => AuditLog::CATEGORY_AUTH,
            'action' => 'user.logged_out',
            'entity_type' => 'users',
            'entity_id' => $user->id,
            'ip_address' => $request->ip(),
        ]);

        return response()->json([
            'message' => 'Logged out successfully.',
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'user' => $user->load(['patientProfile', 'caregiverProfile']),
        ]);
    }
}
