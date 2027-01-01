<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StorePersonalMedicationRequest;
use App\Models\AuditLog;
use App\Models\Medication;
use App\Models\PatientProfile;
use App\Models\User;
use App\Services\PatientAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class MedicationController extends Controller
{
    public function index(
        Request $request,
        PatientProfile $patient,
        PatientAccessService $access,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();

        if (! $access->canViewTreatments($user, $patient)) {
            abort(Response::HTTP_FORBIDDEN, 'Not authorized to view medications for this patient.');
        }

        $medications = Medication::availableForPatient($patient->id)
            ->orderBy('name')
            ->get();

        return response()->json([
            'medications' => $medications,
        ]);
    }

    public function store(
        StorePersonalMedicationRequest $request,
        PatientProfile $patient,
        PatientAccessService $access,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();

        if (! $access->canManageTreatments($user, $patient)) {
            abort(Response::HTTP_FORBIDDEN, 'Not authorized to create medications for this patient.');
        }

        $validated = $request->validated();

        $medication = Medication::create([
            'scope' => Medication::SCOPE_PERSONAL,
            'patient_id' => $patient->id,
            'name' => $validated['name'],
            'active_ingredient' => $validated['active_ingredient'] ?? null,
            'strength_value' => $validated['strength_value'] ?? null,
            'strength_unit' => $validated['strength_unit'] ?? null,
            'strength_display' => $validated['strength_display'] ?? null,
            'pharmaceutical_form' => $validated['pharmaceutical_form'] ?? null,
            'default_inventory_unit' => $validated['default_inventory_unit'] ?? null,
            'description' => $validated['description'] ?? null,
            'created_by_user_id' => $user->id,
        ]);

        AuditLog::create([
            'actor_user_id' => $user->id,
            'patient_id' => $patient->id,
            'event_category' => AuditLog::CATEGORY_MUTATION,
            'action' => 'personal_medication.created',
            'entity_type' => 'medications',
            'entity_id' => $medication->id,
            'ip_address' => $request->ip(),
        ]);

        return response()->json([
            'medication' => $medication,
        ], Response::HTTP_CREATED);
    }
}
