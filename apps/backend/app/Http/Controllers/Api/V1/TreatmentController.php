<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreRegimenVersionRequest;
use App\Http\Requests\Api\V1\StoreTreatmentMedicationRequest;
use App\Http\Requests\Api\V1\StoreTreatmentRequest;
use App\Models\AuditLog;
use App\Models\Medication;
use App\Models\PatientProfile;
use App\Models\Treatment;
use App\Models\TreatmentMedication;
use App\Models\User;
use App\Services\PatientAccessService;
use App\Services\TreatmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TreatmentController extends Controller
{
    public function index(
        Request $request,
        PatientProfile $patient,
        PatientAccessService $access,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();

        if (! $access->canViewTreatments($user, $patient)) {
            abort(Response::HTTP_FORBIDDEN, 'Not authorized to view treatments for this patient.');
        }

        if (! $access->isAutonomousOwner($user, $patient)) {
            AuditLog::create([
                'actor_user_id' => $user->id,
                'patient_id' => $patient->id,
                'event_category' => AuditLog::CATEGORY_SENSITIVE_READ,
                'action' => 'treatments.viewed',
                'entity_type' => 'patient_profiles',
                'entity_id' => $patient->id,
                'ip_address' => $request->ip(),
            ]);
        }

        $treatments = Treatment::query()
            ->with([
                'currentMedications.medication',
                'currentMedications.dosageSchedules' => fn ($query) => $query->where('is_current', true),
            ])
            ->where('patient_id', $patient->id)
            ->orderByDesc('created_at')
            ->get();

        return response()->json([
            'treatments' => $treatments,
        ]);
    }

    public function store(
        StoreTreatmentRequest $request,
        PatientProfile $patient,
        PatientAccessService $access,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();

        if (! $access->canManageTreatments($user, $patient)) {
            abort(Response::HTTP_FORBIDDEN, 'Not authorized to manage treatments for this patient.');
        }

        $validated = $request->validated();

        $treatment = Treatment::create([
            'patient_id' => $patient->id,
            'name' => $validated['name'],
            'instructions' => $validated['instructions'] ?? null,
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'] ?? null,
            'created_by_user_id' => $user->id,
        ]);

        AuditLog::create([
            'actor_user_id' => $user->id,
            'patient_id' => $patient->id,
            'event_category' => AuditLog::CATEGORY_MUTATION,
            'action' => 'treatment.created',
            'entity_type' => 'treatments',
            'entity_id' => $treatment->id,
            'ip_address' => $request->ip(),
        ]);

        return response()->json([
            'treatment' => $treatment,
        ], Response::HTTP_CREATED);
    }

    public function storeMedication(
        StoreTreatmentMedicationRequest $request,
        Treatment $treatment,
        PatientAccessService $access,
        TreatmentService $treatments,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        $patient = $treatment->patient()->firstOrFail();

        if (! $access->canManageTreatments($user, $patient)) {
            abort(Response::HTTP_FORBIDDEN, 'Not authorized to manage this treatment.');
        }

        $validated = $request->validated();
        $medication = Medication::findOrFail($validated['medication_id']);

        $regimen = $treatments->addMedicationToTreatment($user, $treatment, $medication, $validated);

        return response()->json([
            'treatment_medication' => $regimen->load('medication'),
        ], Response::HTTP_CREATED);
    }

    public function storeVersion(
        StoreRegimenVersionRequest $request,
        TreatmentMedication $treatmentMedication,
        PatientAccessService $access,
        TreatmentService $treatments,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        $patient = $treatmentMedication->treatment()->firstOrFail()->patient()->firstOrFail();

        if (! $access->canManageTreatments($user, $patient)) {
            abort(Response::HTTP_FORBIDDEN, 'Not authorized to version this regimen.');
        }

        $next = $treatments->createNewRegimenVersion($user, $treatmentMedication, $request->validated());

        return response()->json([
            'treatment_medication' => $next->load('medication'),
        ], Response::HTTP_CREATED);
    }
}
