<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreDependentPatientRequest;
use App\Models\CaregiverProfile;
use App\Models\PatientCaregiverRelationship;
use App\Models\User;
use App\Services\CaregiverRelationshipService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PatientController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $ownProfile = $user->patientProfile;
        $caregiverProfile = $user->caregiverProfile;

        $accompaniedPatients = [];

        if ($caregiverProfile) {
            $accompaniedPatients = PatientCaregiverRelationship::query()
                ->with([
                    'patient',
                    'permissions' => fn ($query) => $query->where('granted', true),
                ])
                ->where('caregiver_id', $caregiverProfile->id)
                ->where('status', PatientCaregiverRelationship::STATUS_ACTIVE)
                ->get();
        }

        return response()->json([
            'own_profile' => $ownProfile,
            'accompanied_patients' => $accompaniedPatients,
        ]);
    }

    public function storeDependent(
        StoreDependentPatientRequest $request,
        CaregiverRelationshipService $service,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        $caregiverProfile = CaregiverProfile::firstOrCreate(
            ['user_id' => $user->id],
            ['display_name' => $user->name],
        );

        $result = $service->createDependentPatient(
            $user,
            $caregiverProfile,
            [
                'display_name' => $validated['display_name'],
                'birth_date' => $validated['birth_date'] ?? null,
                'timezone' => $validated['timezone'] ?? 'America/Lima',
                'notes' => $validated['notes'] ?? null,
            ],
            $validated['relationship_label'] ?? null,
        );

        return response()->json([
            'patient' => $result['patient'],
            'relationship' => $result['relationship'],
        ], Response::HTTP_CREATED);
    }
}
