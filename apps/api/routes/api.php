<?php

use App\Assessment\ResearchFinal;
use App\Assessment\ResearchPilot;
use App\Assessment\SyntheticUatPublication;
use App\Http\Controllers\AccessGrantController;
use App\Http\Controllers\AssessmentController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CredentialController;
use App\Http\Controllers\EducationController;
use App\Http\Controllers\EnrollmentController;
use App\Http\Controllers\HealthItuesController;
use App\Http\Controllers\InstrumentPublicationController;
use App\Http\Controllers\OperationalEmailController;
use App\Http\Controllers\ParticipantController;
use App\Http\Controllers\ResearchPilotExportController;
use App\Http\Controllers\SyntheticCommunicationController;
use App\Http\Controllers\SyntheticMonitoringController;
use App\Http\Controllers\SyntheticResearchController;
use App\Http\Controllers\SyntheticStaffDirectoryController;
use App\Http\Controllers\SyntheticWhatsAppRecipientController;
use App\Http\Controllers\SyntheticWhatsAppWebhookController;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/health', function () {
    try {
        DB::select('SELECT 1');
    } catch (QueryException) {
        return response()->json(['status' => 'unavailable', 'database' => 'disconnected'], 503);
    }

    return response()->json(['status' => 'ok', 'database' => 'connected']);
});

Route::get('/research-final/profile', function () {
    abort_unless(ResearchFinal::active(), 404);

    return response()->json(['profile' => 'TELENAPAS_RESEARCH_FINAL'])->header('Cache-Control', 'no-store');
});

Route::get('/research-pilot/profile', function () {
    abort_unless(ResearchPilot::configured(), 404);

    return response()->json(['profile' => 'TELENAPAS_RESEARCH_PILOT'])->header('Cache-Control', 'no-store');
});

Route::get('/synthetic-uat/profile', function () {
    abort_unless(SyntheticUatPublication::isIsolated()
        && DB::selectOne('SELECT DATABASE() AS name')->name === 'telenapas_synthetic_uat_test', 404);

    return response()->json(['profile' => 'TELENAPAS_SYNTHETIC_UAT', 'health_itues' => config('health_itues.collection_enabled') === true])
        ->header('Cache-Control', 'no-store');
});

Route::get('/webhooks/whatsapp', [SyntheticWhatsAppWebhookController::class, 'verify']);
Route::post('/webhooks/whatsapp', [SyntheticWhatsAppWebhookController::class, 'receive']);

Route::post('/auth/staff/login', [AuthController::class, 'staffLogin'])->middleware('throttle:staff-login')->name('auth.staff.login');
Route::post('/auth/patient/login', [AuthController::class, 'patientLogin'])->middleware('throttle:patient-login')->name('auth.patient.login');

Route::middleware(['auth:sanctum', 'principal.active'])->group(function () {
    Route::middleware('throttle:assessment')->group(function () {
        Route::get('/patient/assessments/status', [AssessmentController::class, 'status']);
        Route::post('/patient/assessments', [AssessmentController::class, 'store']);
        Route::get('/patient/assessments', [AssessmentController::class, 'history']);
        Route::get('/participants/{participant}/assessments', [AssessmentController::class, 'researcherHistory']);
    });
    Route::middleware('throttle:assessment')->group(function () {
        Route::get('/research/notification-emails', [OperationalEmailController::class, 'index']);
        Route::patch('/research/notification-emails/{staff}', [OperationalEmailController::class, 'replace'])->whereNumber('staff');
        Route::post('/research/notification-emails/{staff}/{action}', [OperationalEmailController::class, 'action'])
            ->whereNumber('staff')->whereIn('action', ['test', 'otp', 'verify', 'confirm', 'cancel', 'deactivate']);
        Route::get('/research/synthetic-staff/evidence', [SyntheticStaffDirectoryController::class, 'evidence']);
        Route::get('/research/synthetic-staff', [SyntheticStaffDirectoryController::class, 'index']);
        Route::patch('/research/synthetic-staff/{kind}/{staff}', [SyntheticStaffDirectoryController::class, 'save'])->whereIn('kind', ['email', 'contact'])->whereNumber('staff');
        Route::delete('/research/synthetic-staff/{kind}/{staff}', [SyntheticStaffDirectoryController::class, 'archive'])->whereIn('kind', ['email', 'contact'])->whereNumber('staff');
        Route::post('/research/synthetic-staff/email/{staff}/challenge', [SyntheticStaffDirectoryController::class, 'challenge'])->whereNumber('staff');
        Route::post('/research/synthetic-staff/email/{staff}/verify', [SyntheticStaffDirectoryController::class, 'verify'])->whereNumber('staff');
        Route::get('/research/synthetic-assignments/{participant}', [SyntheticStaffDirectoryController::class, 'assignments'])->whereUuid('participant');
        Route::post('/research/synthetic-assignments/{participant}', [SyntheticStaffDirectoryController::class, 'assign'])->whereUuid('participant');
        Route::post('/research/synthetic-assignments/{participant}/{assignment}/end', [SyntheticStaffDirectoryController::class, 'end'])->whereUuid('participant')->whereNumber('assignment');
        Route::get('/patient/synthetic-communication/contacts', [SyntheticCommunicationController::class, 'contacts']);
        Route::post('/patient/synthetic-communication/inbox', [SyntheticCommunicationController::class, 'inbox']);
        Route::post('/patient/synthetic-communication/inbox/{id}/read', [SyntheticCommunicationController::class, 'read'])->where('id', '[a-f0-9]{64}');
        Route::get('/patient/synthetic-communication/incidents', [SyntheticCommunicationController::class, 'history']);
        Route::post('/patient/synthetic-communication/incidents', [SyntheticCommunicationController::class, 'report']);
        Route::get('/research/synthetic-communication/incidents', [SyntheticCommunicationController::class, 'researcher']);
        Route::post('/research/synthetic-monitoring/escalations', [SyntheticMonitoringController::class, 'escalate']);
        Route::get('/patient/synthetic-monitoring', [SyntheticMonitoringController::class, 'patient']);
        Route::post('/patient/synthetic-monitoring/{case}/repeat', [SyntheticMonitoringController::class, 'repeat'])->whereUuid('case');
        Route::get('/research/synthetic-whatsapp/recipients', [SyntheticWhatsAppRecipientController::class, 'index']);
        Route::post('/research/synthetic-whatsapp/recipients/{staff}', [SyntheticWhatsAppRecipientController::class, 'store'])->whereNumber('staff');
        Route::get('/research/synthetic-monitoring', [SyntheticMonitoringController::class, 'dashboard']);
        Route::post('/research/synthetic-monitoring/missed', [SyntheticMonitoringController::class, 'missed']);
        Route::post('/research/synthetic-monitoring/{case}/contact', [SyntheticMonitoringController::class, 'contact'])->whereUuid('case');
        Route::post('/research/synthetic-monitoring/{case}/repeat-schedule', [SyntheticMonitoringController::class, 'scheduleRepeat'])->whereUuid('case');
        Route::post('/research/synthetic-monitoring/{case}/follow-up', [SyntheticMonitoringController::class, 'followUp'])->whereUuid('case');
    });
    Route::get('/patient/education', [EducationController::class, 'patientIndex']);
    Route::get('/patient/education/{code}', [EducationController::class, 'patientShow']);
    Route::get('/research/education', [EducationController::class, 'index']);
    Route::post('/research/education', [EducationController::class, 'create']);
    Route::get('/research/education/{code}', [EducationController::class, 'show']);
    Route::put('/research/education/{code}', [EducationController::class, 'update']);
    Route::post('/research/education/{code}/publish', [EducationController::class, 'publish']);
    Route::post('/research/education/{code}/archive', [EducationController::class, 'archive']);
    Route::get('/patient/health-itues/status', [HealthItuesController::class, 'status'])->middleware('throttle:assessment');
    Route::post('/patient/health-itues/responses', [HealthItuesController::class, 'store'])->middleware('throttle:assessment');
    Route::get('/research/health-itues/responses', [HealthItuesController::class, 'responses'])->middleware('throttle:assessment');
    Route::get('/research/pilot/exports/{dataset}', ResearchPilotExportController::class)
        ->whereIn('dataset', ['participants', 'daily'])->middleware('throttle:assessment');
    Route::prefix('research/synthetic-data')->middleware('throttle:assessment')->group(function () {
        Route::get('/health-itues-preview', [SyntheticResearchController::class, 'preview']);
        Route::post('/participant-discharge', [SyntheticResearchController::class, 'participantDischarge']);
        Route::get('/outcomes', [SyntheticResearchController::class, 'outcomes']);
        Route::post('/outcomes', [SyntheticResearchController::class, 'recordOutcome']);
        Route::get('/exports/{dataset}', [SyntheticResearchController::class, 'export']);
    });
    Route::get('/research/health-itues/instrument', [HealthItuesController::class, 'review'])->middleware('throttle:assessment');
    Route::get('/research/daily-instruments', [InstrumentPublicationController::class, 'index'])->middleware('throttle:assessment');
    Route::post('/research/daily-instruments/publish', [InstrumentPublicationController::class, 'publish'])->middleware('throttle:assessment');
    Route::get('/research/access', [EnrollmentController::class, 'access']);
    Route::post('/research/participants/search', [EnrollmentController::class, 'search']);
    Route::post('/research/participants', [EnrollmentController::class, 'store']);
    Route::get('/research/participants/{participant}', [EnrollmentController::class, 'show']);
    Route::patch('/research/participants/{participant}', [EnrollmentController::class, 'update']);
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::post('/auth/logout-all', [AuthController::class, 'logoutAll']);
    Route::delete('/staff/{staff}/tokens', [CredentialController::class, 'revokeStaffTokens'])->whereNumber('staff');
    Route::get('/participants', [ParticipantController::class, 'index']);
    Route::get('/participants/{participant}', [ParticipantController::class, 'show']);
    foreach (['contact', 'entries', 'classifications', 'alerts', 'outcome'] as $resource) {
        Route::get('/participants/{participant}/'.$resource, [ParticipantController::class, $resource]);
    }
    Route::get('/participants/{participant}/follow-ups', [ParticipantController::class, 'followUps']);
    Route::get('/participants/{participant}/credentials', [CredentialController::class, 'status']);
    Route::post('/participants/{participant}/credentials', [CredentialController::class, 'issue']);
    Route::delete('/participants/{participant}/credentials', [CredentialController::class, 'revoke']);
    Route::post('/participants/{participant}/identified-access', [AccessGrantController::class, 'store']);
    Route::delete('/participants/{participant}/identified-access/{grant}', [AccessGrantController::class, 'destroy'])->whereNumber('grant');
});
