<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DoseController;
use App\Http\Controllers\Api\V1\MedicationController;
use App\Http\Controllers\Api\V1\PatientController;
use App\Http\Controllers\Api\V1\TreatmentController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('health', fn () => response()->json([
        'status' => 'ok',
        'service' => 'medalarma-api',
        'version' => 'v1',
        'timestamp' => now()->toIso8601String(),
    ]));

    Route::prefix('auth')->group(function (): void {
        Route::post('register', [AuthController::class, 'register']);
        Route::post('login', [AuthController::class, 'login']);
    });

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::get('me', [AuthController::class, 'me']);

        Route::get('patients', [PatientController::class, 'index']);
        Route::post('patients/dependents', [PatientController::class, 'storeDependent']);

        Route::get('patients/{patient}/medications', [MedicationController::class, 'index']);
        Route::post('patients/{patient}/medications', [MedicationController::class, 'store']);

        Route::get('patients/{patient}/treatments', [TreatmentController::class, 'index']);
        Route::post('patients/{patient}/treatments', [TreatmentController::class, 'store']);
        Route::post('treatments/{treatment}/medications', [TreatmentController::class, 'storeMedication']);
        Route::post('treatment-medications/{treatmentMedication}/versions', [TreatmentController::class, 'storeVersion']);

        Route::get('patients/{patient}/doses', [DoseController::class, 'index']);
        Route::post('scheduled-doses/{scheduledDose}/declarations', [DoseController::class, 'storeDeclaration']);
        Route::post('scheduled-doses/{scheduledDose}/corrections', [DoseController::class, 'storeCorrection']);
        Route::post('treatment-medications/{treatmentMedication}/prn-records', [DoseController::class, 'storePrn']);
        Route::post('doses/sync', [DoseController::class, 'sync']);
    });
});
