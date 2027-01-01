<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreDoseCorrectionRequest;
use App\Http\Requests\Api\V1\StoreDoseDeclarationRequest;
use App\Http\Requests\Api\V1\StorePrnRecordRequest;
use App\Http\Requests\Api\V1\SyncDosesRequest;
use App\Models\AuditLog;
use App\Models\DoseRecord;
use App\Models\PatientProfile;
use App\Models\ScheduledDose;
use App\Models\TreatmentMedication;
use App\Models\User;
use App\Services\DoseTrackingService;
use App\Services\PatientAccessService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class DoseController extends Controller
{
    public function index(
        Request $request,
        PatientProfile $patient,
        PatientAccessService $access,
        DoseTrackingService $doses,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();

        if (! $access->canViewDoseHistory($user, $patient)) {
            abort(Response::HTTP_FORBIDDEN, 'Not authorized to view dose history for this patient.');
        }

        if (! $access->isAutonomousOwner($user, $patient)) {
            AuditLog::create([
                'actor_user_id' => $user->id,
                'patient_id' => $patient->id,
                'event_category' => AuditLog::CATEGORY_SENSITIVE_READ,
                'action' => 'dose_history.viewed',
                'entity_type' => 'patient_profiles',
                'entity_id' => $patient->id,
                'metadata' => array_filter([
                    'date' => $request->query('date'),
                    'from' => $request->query('from'),
                    'to' => $request->query('to'),
                ]),
                'ip_address' => $request->ip(),
            ]);
        }

        $query = ScheduledDose::query()
            ->with('currentDoseRecord')
            ->where('patient_id', $patient->id);

        if ($date = $request->query('date')) {
            $query->whereDate('local_date', $date);
        } else {
            if ($from = $request->query('from')) {
                $query->whereDate('local_date', '>=', $from);
            }
            if ($to = $request->query('to')) {
                $query->whereDate('local_date', '<=', $to);
            }
        }

        return response()->json([
            'doses' => $query->orderBy('scheduled_at')->get(),
            'adherence' => $doses->calculateScheduledAdherence($patient->id),
        ]);
    }

    public function storeDeclaration(
        StoreDoseDeclarationRequest $request,
        ScheduledDose $scheduledDose,
        PatientAccessService $access,
        DoseTrackingService $doses,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        $patient = $scheduledDose->patient()->firstOrFail();

        if (! $access->canRecordDose($user, $patient)) {
            abort(Response::HTTP_FORBIDDEN, 'Not authorized to record doses for this patient.');
        }

        $validated = $request->validated();

        $existing = DoseRecord::query()
            ->where('client_event_id', $validated['client_event_id'])
            ->first();

        if ($existing) {
            return response()->json([
                'dose_record' => $existing,
                'scheduled_dose' => $scheduledDose->fresh(),
                'idempotent' => true,
            ]);
        }

        if (in_array($scheduledDose->status, [
            ScheduledDose::STATUS_CONFIRMED,
            ScheduledDose::STATUS_SKIPPED,
            ScheduledDose::STATUS_UNABLE_TO_CONFIRM,
        ], true)) {
            return response()->json([
                'message' => 'Dose already has a declaration; submit an explicit correction referencing current_dose_record_id.',
                'current_dose_record_id' => $scheduledDose->current_dose_record_id,
            ], Response::HTTP_CONFLICT);
        }

        $record = $doses->recordScheduledDeclaration(
            $user,
            $scheduledDose,
            $validated['outcome'],
            $validated['client_event_id'],
            $validated['source'],
            $validated['recorded_at_device'],
            $validated['note'] ?? null,
        );

        return response()->json([
            'dose_record' => $record,
            'scheduled_dose' => $scheduledDose->fresh(),
            'idempotent' => false,
        ], Response::HTTP_CREATED);
    }

    public function storeCorrection(
        StoreDoseCorrectionRequest $request,
        ScheduledDose $scheduledDose,
        PatientAccessService $access,
        DoseTrackingService $doses,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        $patient = $scheduledDose->patient()->firstOrFail();
        $validated = $request->validated();

        $supersedes = DoseRecord::findOrFail($validated['supersedes_record_id']);

        if (! $access->canCorrectDoseRecord($user, $patient, $supersedes)) {
            abort(Response::HTTP_FORBIDDEN, 'Not authorized to correct this dose record.');
        }

        $existing = DoseRecord::query()
            ->where('client_event_id', $validated['client_event_id'])
            ->first();

        if ($existing) {
            return response()->json([
                'dose_record' => $existing,
                'scheduled_dose' => $scheduledDose->fresh(),
                'idempotent' => true,
            ]);
        }

        $record = $doses->correctScheduledDose(
            $user,
            $scheduledDose,
            $supersedes,
            $validated['outcome'],
            $validated['correction_reason'],
            $validated['client_event_id'],
            $validated['source'],
            $validated['recorded_at_device'],
            $validated['note'] ?? null,
        );

        return response()->json([
            'dose_record' => $record,
            'scheduled_dose' => $scheduledDose->fresh(),
            'idempotent' => false,
        ], Response::HTTP_CREATED);
    }

    public function storePrn(
        StorePrnRecordRequest $request,
        TreatmentMedication $treatmentMedication,
        PatientAccessService $access,
        DoseTrackingService $doses,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        $patient = $treatmentMedication->treatment()->firstOrFail()->patient()->firstOrFail();

        if (! $access->canRecordDose($user, $patient)) {
            abort(Response::HTTP_FORBIDDEN, 'Not authorized to record PRN administrations for this patient.');
        }

        $validated = $request->validated();

        $existing = DoseRecord::query()
            ->where('client_event_id', $validated['client_event_id'])
            ->first();

        if ($existing) {
            return response()->json([
                'dose_record' => $existing,
                'idempotent' => true,
            ]);
        }

        $record = $doses->recordPrnAdministration(
            $user,
            $treatmentMedication,
            $validated['client_event_id'],
            $validated['source'],
            $validated['recorded_at_device'],
            isset($validated['quantity_taken']) ? (float) $validated['quantity_taken'] : null,
            $validated['quantity_unit'] ?? null,
            $validated['note'] ?? null,
        );

        return response()->json([
            'dose_record' => $record,
            'idempotent' => false,
        ], Response::HTTP_CREATED);
    }

    public function sync(
        SyncDosesRequest $request,
        PatientAccessService $access,
        DoseTrackingService $doses,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        $results = [];

        foreach ($request->validated('events') as $event) {
            $clientEventId = $event['client_event_id'];

            // Always check idempotency before domain/conflict checks
            $existing = DoseRecord::query()
                ->where('client_event_id', $clientEventId)
                ->first();

            if ($existing) {
                $results[] = [
                    'client_event_id' => $clientEventId,
                    'status' => 'duplicate',
                    'dose_record_id' => $existing->id,
                ];

                continue;
            }

            try {
                if ($event['event_kind'] === 'scheduled_declaration') {
                    $dose = ScheduledDose::with('patient')->find($event['scheduled_dose_id'] ?? null);
                    if (! $dose) {
                        $results[] = [
                            'client_event_id' => $clientEventId,
                            'status' => 'error',
                            'message' => 'Scheduled dose not found.',
                        ];

                        continue;
                    }

                    if (! $access->canRecordDose($user, $dose->patient)) {
                        $results[] = [
                            'client_event_id' => $clientEventId,
                            'status' => 'forbidden',
                            'message' => 'Not authorized to record doses for this patient.',
                        ];

                        continue;
                    }

                    if (in_array($dose->status, [
                        ScheduledDose::STATUS_CONFIRMED,
                        ScheduledDose::STATUS_SKIPPED,
                        ScheduledDose::STATUS_UNABLE_TO_CONFIRM,
                    ], true)) {
                        $results[] = [
                            'client_event_id' => $clientEventId,
                            'status' => 'conflict',
                            'current_dose_record_id' => $dose->current_dose_record_id,
                            'message' => 'Dose already has a declaration; submit an explicit correction.',
                        ];

                        continue;
                    }

                    $record = $doses->recordScheduledDeclaration(
                        $user,
                        $dose,
                        $event['outcome'] ?? '',
                        $clientEventId,
                        $event['source'],
                        $event['recorded_at_device'],
                        $event['note'] ?? null,
                    );

                    $results[] = [
                        'client_event_id' => $clientEventId,
                        'status' => 'applied',
                        'dose_record_id' => $record->id,
                    ];

                    continue;
                }

                if ($event['event_kind'] === 'scheduled_correction') {
                    $dose = ScheduledDose::with('patient')->find($event['scheduled_dose_id'] ?? null);
                    $supersedes = DoseRecord::find($event['supersedes_record_id'] ?? null);

                    if (! $dose || ! $supersedes) {
                        $results[] = [
                            'client_event_id' => $clientEventId,
                            'status' => 'error',
                            'message' => 'Scheduled dose or superseded record not found.',
                        ];

                        continue;
                    }

                    if (! $access->canCorrectDoseRecord($user, $dose->patient, $supersedes)) {
                        $results[] = [
                            'client_event_id' => $clientEventId,
                            'status' => 'forbidden',
                            'message' => 'Not authorized to correct this dose record.',
                        ];

                        continue;
                    }

                    $record = $doses->correctScheduledDose(
                        $user,
                        $dose,
                        $supersedes,
                        $event['outcome'] ?? '',
                        $event['correction_reason'] ?? '',
                        $clientEventId,
                        $event['source'],
                        $event['recorded_at_device'],
                        $event['note'] ?? null,
                    );

                    $results[] = [
                        'client_event_id' => $clientEventId,
                        'status' => 'applied',
                        'dose_record_id' => $record->id,
                    ];

                    continue;
                }

                // prn_administration
                $regimen = TreatmentMedication::with('treatment.patient')->find($event['treatment_medication_id'] ?? null);
                if (! $regimen) {
                    $results[] = [
                        'client_event_id' => $clientEventId,
                        'status' => 'error',
                        'message' => 'Treatment medication not found.',
                    ];

                    continue;
                }

                if (! $access->canRecordDose($user, $regimen->treatment->patient)) {
                    $results[] = [
                        'client_event_id' => $clientEventId,
                        'status' => 'forbidden',
                        'message' => 'Not authorized to record PRN administrations for this patient.',
                    ];

                    continue;
                }

                $record = $doses->recordPrnAdministration(
                    $user,
                    $regimen,
                    $clientEventId,
                    $event['source'],
                    $event['recorded_at_device'],
                    isset($event['quantity_taken']) ? (float) $event['quantity_taken'] : null,
                    $event['quantity_unit'] ?? null,
                    $event['note'] ?? null,
                );

                $results[] = [
                    'client_event_id' => $clientEventId,
                    'status' => 'applied',
                    'dose_record_id' => $record->id,
                ];
            } catch (DomainException $e) {
                $results[] = [
                    'client_event_id' => $clientEventId,
                    'status' => 'conflict',
                    'message' => $e->getMessage(),
                ];
            }
        }

        return response()->json([
            'results' => $results,
        ]);
    }
}
