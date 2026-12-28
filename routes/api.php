<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BoqController;
use App\Http\Controllers\Api\ChangeOrderController;
use App\Http\Controllers\Api\CrewAttendanceController;
use App\Http\Controllers\Api\DailySiteDiaryController;
use App\Http\Controllers\Api\DocumentController;
use App\Http\Controllers\Api\DocumentSubmissionController;
use App\Http\Controllers\Api\EquipmentController;
use App\Http\Controllers\Api\FieldController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\NcrController;
use App\Http\Controllers\Api\OfflineSyncController;
use App\Http\Controllers\Api\PaymentCertificateController;
use App\Http\Controllers\Api\ProjectController;
use App\Http\Controllers\Api\RfiController;
use App\Http\Controllers\Api\SafetyController;
use App\Http\Controllers\Api\SubmittalController;
use App\Http\Controllers\Api\TaskController;
use App\Http\Controllers\Api\WorkOrderController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| InfraHub REST API v1
|--------------------------------------------------------------------------
| Authentication: Bearer token via Laravel Sanctum
| Base URL: /api/v1
| Rate Limit: 60 requests/minute (authenticated)
|
| Permission Middleware:
| - module:projects.view   → requires 'projects.view' permission
| - module:tasks.create    → requires 'tasks.create' permission
| - Super admins and company admins bypass all permission checks
|
*/

// ── Health Check (unauthenticated, for monitoring) ─────────
Route::get('/health', HealthController::class)->middleware('throttle:30,1');

// ── Public Auth Routes ─────────────────────────────────────
Route::prefix('v1')->group(function () {
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
    Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:3,1');
    Route::get('/field/photos/{report}/{index}', [FieldController::class, 'photo'])
        ->whereNumber(['report', 'index'])->middleware(['signed', 'throttle:300,1'])->name('field.photo');
});

// ── Authenticated Routes ───────────────────────────────────
Route::prefix('v1')
    ->middleware(['auth:sanctum', 'throttle:60,1', \App\Http\Middleware\BlockDuringCompanyRestore::class, \App\Http\Middleware\KeepExternalPeopleInProjects::class])
    ->group(function () {

        // ─ Auth & Profile ─────────────────────────────────
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::post('/auth/tokens', [AuthController::class, 'createToken']);
        Route::delete('/auth/tokens/{tokenId}', [AuthController::class, 'revokeToken']);

        // ─ Projects ───────────────────────────────────────
        Route::middleware('module:projects.view')->group(function () {
            Route::get('projects', [ProjectController::class, 'index']);
            Route::get('projects/{project}', [ProjectController::class, 'show']);
            Route::get('projects/{project}/stats', [ProjectController::class, 'stats']);
        });
        Route::middleware('module:projects.create')->post('projects', [ProjectController::class, 'store']);
        Route::middleware('module:projects.update')->put('projects/{project}', [ProjectController::class, 'update']);
        Route::middleware('module:projects.delete')->delete('projects/{project}', [ProjectController::class, 'destroy']);

        // ─ Global / Mobile Endpoints ────────────────────────
        Route::middleware('module:documents.view')->group(function () {
            Route::get('documents', [DocumentController::class, 'allDocuments']);
            Route::get('drawings', [DocumentController::class, 'allDocuments']);
            Route::get('rfis', [RfiController::class, 'allRfis']);
        });
        Route::middleware('module:tasks.view')->group(function () {
            Route::get('tasks', [TaskController::class, 'allTasks']);
        });

        // ─ Documents (scoped to project) ──────────────────
        Route::prefix('projects/{project}')->group(function () {
            Route::middleware('module:documents.view')->group(function () {
                Route::get('documents', [DocumentController::class, 'index']);
                Route::get('documents/{document}', [DocumentController::class, 'show']);
            });
            Route::middleware('module:documents.create')->post('documents', [DocumentController::class, 'store']);
            Route::middleware('module:documents.update')->put('documents/{document}', [DocumentController::class, 'update']);
            Route::middleware('module:documents.delete')->delete('documents/{document}', [DocumentController::class, 'destroy']);
            Route::middleware('module:documents.approve')->group(function () {
                Route::post('documents/{document}/submit-for-review', [DocumentController::class, 'submitForReview']);
                Route::post('documents/{document}/approve', [DocumentController::class, 'approve']);
                Route::post('documents/{document}/reject', [DocumentController::class, 'reject']);
            });

            // ─ RFIs ───────────────────────────────────────
            Route::middleware('module:documents.view')->group(function () {
                Route::get('rfis', [RfiController::class, 'index']);
                Route::get('rfis/{rfi}', [RfiController::class, 'show']);
            });
            Route::middleware('module:documents.create')->post('rfis', [RfiController::class, 'store']);
            Route::middleware('module:documents.update')->group(function () {
                Route::put('rfis/{rfi}', [RfiController::class, 'update']);
                Route::post('rfis/{rfi}/answer', [RfiController::class, 'answer']);
                Route::post('rfis/{rfi}/close', [RfiController::class, 'close']);
            });

            // ─ Submittals ─────────────────────────────────
            Route::middleware('module:documents.view')->group(function () {
                Route::get('submittals', [SubmittalController::class, 'index']);
                Route::get('submittals/{submittal}', [SubmittalController::class, 'show']);
            });
            Route::middleware('module:documents.create')->post('submittals', [SubmittalController::class, 'store']);
            Route::middleware('module:documents.approve')->group(function () {
                Route::post('submittals/{submittal}/review', [SubmittalController::class, 'review']);
                Route::post('submittals/{submittal}/resubmit', [SubmittalController::class, 'resubmit']);
            });

            // ─ Work Orders ────────────────────────────────
            Route::middleware('module:work_orders.view')->group(function () {
                Route::get('work-orders', [WorkOrderController::class, 'index']);
                Route::get('work-orders/{workOrder}', [WorkOrderController::class, 'show']);
            });
            Route::middleware('module:work_orders.create')->post('work-orders', [WorkOrderController::class, 'store']);
            Route::middleware('module:work_orders.update')->put('work-orders/{workOrder}', [WorkOrderController::class, 'update']);
            Route::middleware('module:work_orders.delete')->delete('work-orders/{workOrder}', [WorkOrderController::class, 'destroy']);

            // ─ Tasks ──────────────────────────────────────
            Route::middleware('module:tasks.view')->group(function () {
                Route::get('tasks', [TaskController::class, 'index']);
                Route::get('tasks/{task}', [TaskController::class, 'show']);
            });
            Route::middleware('module:tasks.create')->post('tasks', [TaskController::class, 'store']);
            Route::middleware('module:tasks.update')->group(function () {
                Route::put('tasks/{task}', [TaskController::class, 'update']);
                Route::patch('tasks/{task}/progress', [TaskController::class, 'updateProgress']);
            });
            Route::middleware('module:tasks.delete')->delete('tasks/{task}', [TaskController::class, 'destroy']);

            // ─ NCRs ───────────────────────────────────────────
            Route::middleware('module:quality.view')->group(function () {
                Route::get('ncrs', [NcrController::class, 'index']);
                Route::get('ncrs/{ncr}', [NcrController::class, 'show']);
            });
            Route::middleware('module:quality.create')->post('ncrs', [NcrController::class, 'store']);
            Route::middleware('module:quality.update')->group(function () {
                Route::put('ncrs/{ncr}', [NcrController::class, 'update']);
                Route::post('ncrs/{ncr}/investigate', [NcrController::class, 'investigate']);
                Route::post('ncrs/{ncr}/corrective-action', [NcrController::class, 'proposeCorrectiveAction']);
                Route::post('ncrs/{ncr}/verify', [NcrController::class, 'verify']);
                Route::post('ncrs/{ncr}/close', [NcrController::class, 'closeNcr']);
            });
            Route::middleware('module:quality.delete')->delete('ncrs/{ncr}', [NcrController::class, 'destroy']);

            // ─ Document Submissions ───────────────────────────
            Route::middleware('module:documents.view')->group(function () {
                Route::get('document-submissions', [DocumentSubmissionController::class, 'index']);
                Route::get('document-submissions/{submission}', [DocumentSubmissionController::class, 'show']);
            });
            Route::middleware('module:documents.create')->post('document-submissions', [DocumentSubmissionController::class, 'store']);
            Route::middleware('module:documents.update')->group(function () {
                Route::put('document-submissions/{submission}', [DocumentSubmissionController::class, 'update']);
                Route::post('document-submissions/{submission}/submit', [DocumentSubmissionController::class, 'submit']);
                Route::post('document-submissions/{submission}/approve', [DocumentSubmissionController::class, 'approve']);
                Route::post('document-submissions/{submission}/reject', [DocumentSubmissionController::class, 'reject']);
            });
            Route::middleware('module:documents.delete')->delete('document-submissions/{submission}', [DocumentSubmissionController::class, 'destroy']);

            // ─ Commercial (BOQs, Change Orders, Payment Certificates) ─
            Route::middleware('module:boq.view')->group(function () {
                Route::get('boqs', [BoqController::class, 'index']);
                Route::get('boqs/{boq}', [BoqController::class, 'show']);
            });
            Route::middleware('module:financials.view')->group(function () {
                Route::get('change-orders', [ChangeOrderController::class, 'index']);
                Route::get('change-orders/{changeOrder}', [ChangeOrderController::class, 'show']);
                Route::get('payment-certificates', [PaymentCertificateController::class, 'index']);
                Route::get('payment-certificates/{paymentCertificate}', [PaymentCertificateController::class, 'show']);
            });
        });

        // ─ Daily Site Diaries ─────────────────────────────
        Route::middleware('module:field_logs.view')->group(function () {
            Route::get('site-diaries', [DailySiteDiaryController::class, 'index']);
            Route::get('site-diaries/{diary}', [DailySiteDiaryController::class, 'show']);
        });
        Route::middleware('module:field_logs.create')->post('site-diaries', [DailySiteDiaryController::class, 'store']);
        Route::middleware('module:field_logs.update')->put('site-diaries/{diary}', [DailySiteDiaryController::class, 'update']);
        Route::middleware('module:field_logs.approve')->post('site-diaries/{diary}/approve', [DailySiteDiaryController::class, 'approve']);

        // ─ Crew Attendance ────────────────────────────────
        Route::middleware('module:crew.view')->group(function () {
            Route::get('attendance', [CrewAttendanceController::class, 'index']);
            Route::get('attendance/today', [CrewAttendanceController::class, 'today']);
            Route::get('attendance/{attendance}', [CrewAttendanceController::class, 'show']);
        });
        Route::middleware('module:crew.create')->post('attendance', [CrewAttendanceController::class, 'store']);

        // ─ Equipment ──────────────────────────────────────
        Route::middleware('module:equipment.view')->group(function () {
            Route::get('equipment/allocations', [EquipmentController::class, 'allocations']);
            Route::get('equipment/fuel-logs', [EquipmentController::class, 'fuelLogs']);
        });
        Route::middleware('module:equipment.create')->group(function () {
            Route::post('equipment/allocations', [EquipmentController::class, 'storeAllocation']);
            Route::post('equipment/fuel-logs', [EquipmentController::class, 'storeFuelLog']);
        });

        // ─ Safety Incidents ───────────────────────────────
        Route::middleware('module:safety.view')->group(function () {
            Route::get('safety-incidents', [SafetyController::class, 'index']);
            Route::get('safety-incidents/{incident}', [SafetyController::class, 'show']);
        });
        Route::middleware('module:safety.create')->post('safety-incidents', [SafetyController::class, 'store']);
        Route::middleware('module:safety.update')->put('safety-incidents/{incident}', [SafetyController::class, 'update']);

        // ─ Field screens: the phone app (mobile/) and the phone web (/mobile) ─
        Route::prefix('field')->controller(FieldController::class)->group(function () {
            Route::get('home', 'home');
            Route::get('notifications', 'notifications');
            Route::post('notifications/read', 'readNotifications');
            Route::middleware('module:projects.view')->get('projects/{project}', 'project')->whereNumber('project');
            Route::middleware('module:tasks.view')->get('tasks', 'tasks');
            Route::middleware('module:tasks.update')->post('tasks/{task}/progress', 'taskProgress')->whereNumber('task');
            Route::middleware('module:crew.view')->get('attendance', 'attendance');
            Route::middleware('module:crew.create')->post('attendance/clock', 'clock');
            Route::middleware('module:field_logs.view')->get('reports', 'reports');
            Route::middleware('module:field_logs.create')->post('reports', 'storeReport');
            Route::middleware('module:inventory.view')->get('materials', 'materials');
            Route::middleware('module:inventory.create')->post('requisitions', 'storeRequisition');
        });

        // ─ Offline Sync (field workers) ───────────────────
        Route::prefix('offline-sync')->group(function () {
            Route::get('workers', [OfflineSyncController::class, 'workers']);
            Route::post('batch', [OfflineSyncController::class, 'syncBatch']);
            Route::post('generic', [OfflineSyncController::class, 'syncGeneric']);
            Route::post('site-diaries', [OfflineSyncController::class, 'syncSiteDiary']);
            Route::post('attendance', [OfflineSyncController::class, 'syncAttendance']);
            Route::post('safety-incidents', [OfflineSyncController::class, 'syncSafetyIncident']);
        });
    });
