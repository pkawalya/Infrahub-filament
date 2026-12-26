<?php

use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\MobileController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\ProjectInvitationController;
use App\Livewire\ExternalDashboard;
use App\Livewire\ExternalLogin;
use Illuminate\Support\Facades\Route;

// ── PWA Launch Router (Device Aware: Mobile -> /mobile, Computer -> /app) ──
Route::get('/launch', function (\Illuminate\Http\Request $request) {
    $userAgent = $request->header('User-Agent', '');
    $isMobile = (bool) preg_match('/(android|bb\d+|meego).+mobile|avail-site|ios|iphone|ipad|ipod|windows phone|iemobile|opera mini|mobile/i', $userAgent);

    if ($isMobile) {
        return redirect('/mobile');
    }

    return redirect('/app');
})->name('pwa.launch');

Route::get('/', function (\Illuminate\Http\Request $request) {
    $userAgent = $request->header('User-Agent', '');
    $isMobile = (bool) preg_match('/(android|bb\d+|meego).+mobile|avail-site|ios|iphone|ipad|ipod|windows phone|iemobile|opera mini|mobile/i', $userAgent);

    if ($request->has('mobile') || ($isMobile && ! $request->has('desktop') && ! $request->has('welcome'))) {
        return redirect('/mobile');
    }

    return view('welcome');
});

// ── Health Check Endpoint ─────────────────────────────────
Route::get('/health', function () {
    $dbOk = false;
    try {
        \Illuminate\Support\Facades\DB::connection()->getPdo();
        $dbOk = true;
    } catch (\Throwable) {
    }

    $cacheOk = false;
    try {
        \Illuminate\Support\Facades\Cache::put('_health', 1, 10);
        $cacheOk = (bool) \Illuminate\Support\Facades\Cache::get('_health');
    } catch (\Throwable) {
    }

    $status = ($dbOk && $cacheOk) ? 'ok' : 'degraded';
    $code = ($dbOk && $cacheOk) ? 200 : 503;

    return response()->json([
        'status' => $status,
        'db' => $dbOk ? 'connected' : 'error',
        'cache' => $cacheOk ? 'ok' : 'error',
        'timestamp' => now()->toISOString(),
        'version' => config('app.version', '1.0.0'),
    ], $code);
})->middleware('throttle:60,1')->name('health');

// Email Invitation Acceptance
// One-click responses from emails (signed for one person and one item; see ActionLinkController)
Route::get('/respond/{kind}/{id}/{user}', [\App\Http\Controllers\ActionLinkController::class, 'show'])
    ->whereIn('kind', ['rfi', 'review', 'transmittal'])->whereNumber(['id', 'user'])
    ->middleware(['signed', 'throttle:30,1'])->name('action-link.show');
Route::post('/respond/{kind}/{id}/{user}', [\App\Http\Controllers\ActionLinkController::class, 'submit'])
    ->whereIn('kind', ['rfi', 'review', 'transmittal'])->whereNumber(['id', 'user'])
    ->middleware(['signed', 'throttle:10,1'])->name('action-link.submit');

Route::get('/invitation/accept/{token}', [InvitationController::class, 'accept'])->middleware('throttle:30,1')->name('invitation.accept');
Route::post('/invitation/accept/{token}', [InvitationController::class, 'confirm'])->middleware('throttle:5,1')->name('invitation.confirm');
Route::post('/invitation/renew/{token}', [InvitationController::class, 'renew'])->middleware('throttle:3,10')->name('invitation.renew');

// Project Invitation Acceptance
Route::get('/project-invite/{token}', [ProjectInvitationController::class, 'accept'])->middleware('throttle:30,1')->name('project-invitation.accept');
Route::post('/project-invite/{token}', [ProjectInvitationController::class, 'confirm'])->middleware('throttle:5,1')->name('project-invitation.confirm');
Route::post('/project-invite/{token}/register', [ProjectInvitationController::class, 'register'])->middleware('throttle:5,1')->name('project-invitation.register');

Route::get('/offline', function () {
    return response()->file(public_path('offline.html'));
});

Route::get('/login', function () {
    return redirect('/app/login');
})->name('login');

Route::get('/docs', function () {
    if (! Illuminate\Support\Facades\Auth::check()) {
        return view('docs-access-gate');
    }
    $groupedSections = App\Support\UserManualHelper::getGroupedSections();

    return view('user-manual', ['groupedSections' => $groupedSections]);
})->name('docs');

// Landing Page Pages (Navbar items based on User Manual)
Route::get('/products', function () {
    $groupedSections = App\Support\UserManualHelper::getGroupedSections();

    return view('pages.products', ['groupedSections' => $groupedSections]);
})->name('products');

Route::get('/solutions', function () {
    return view('pages.solutions');
})->name('solutions');

Route::get('/academy', function () {
    return view('pages.academy');
})->name('academy');

Route::get('/pricing', function () {
    return view('pages.pricing');
})->name('pricing');

Route::get('/about', function () {
    return view('pages.about');
})->name('about');

// Company Onboarding
Route::get('/get-started', [OnboardingController::class, 'show'])->name('onboarding');
Route::post('/get-started', [OnboardingController::class, 'store'])->middleware('throttle:5,1')->name('onboarding.store');
Route::get('/get-started/success', [OnboardingController::class, 'success'])->name('onboarding.success');

// Schedule a Call
Route::get('/schedule-call', [\App\Http\Controllers\AppointmentController::class, 'create'])->name('schedule-call');
Route::post('/schedule-call', [\App\Http\Controllers\AppointmentController::class, 'store'])->middleware('throttle:5,1')->name('schedule-call.store');

// Google Authentication Routes
Route::get('auth/google', [GoogleController::class, 'redirectToGoogle'])->name('auth.google');
Route::get('auth/google/callback', [GoogleController::class, 'handleGoogleCallback'])->name('auth.google.callback');

// External Dashboard Routes
Route::prefix('external')->name('external.')->middleware('throttle:10,1')->group(function () {
    Route::get('/{token}', ExternalLogin::class)->name('login');
    Route::get('/{token}/dashboard', ExternalDashboard::class)->name('dashboard');
});

// Document Download/Preview Routes (requires authentication)
Route::middleware(['auth'])->group(function () {
    Route::get('/documents/{version}/download', [\App\Http\Controllers\DocumentController::class, 'download'])
        ->name('documents.download');
    Route::get('/documents/{version}/preview', [\App\Http\Controllers\DocumentController::class, 'preview'])
        ->name('documents.preview');

    // Financial Print Routes
    Route::get('/print/invoice/{invoice}', [\App\Http\Controllers\FinancialPrintController::class, 'printInvoice'])
        ->name('print.invoice');
    Route::get('/print/receipt/{payment}', [\App\Http\Controllers\FinancialPrintController::class, 'printReceipt'])
        ->name('print.receipt');
    Route::get('/print/quotation/{quotation}', [\App\Http\Controllers\FinancialPrintController::class, 'printQuotation'])
        ->name('print.quotation');

    // Schedule Export Routes
    Route::get('/app/schedule/{record}/export-msp', [\App\Http\Controllers\ScheduleExportController::class, 'exportMsProject'])
        ->name('filament.app.schedule.export-msp');

    // Project documents: open in the browser, or ?download=1
    Route::get('/app/project-files/{document}/{version?}', \App\Http\Controllers\CdeFileController::class)
        ->whereNumber(['document', 'version'])
        ->name('cde-files.show');

    // Files attached to RFI / submittal discussions
    Route::get('/app/record-files/{message}/{index}', \App\Http\Controllers\RecordFileController::class)
        ->whereNumber(['message', 'index'])
        ->name('record-files.download');

    // Existing accounts accept an invitation to another company (consent required)
    Route::get('/team-invite/{token}', [\App\Http\Controllers\CompanyInvitationController::class, 'show'])->name('company-invitation.show');
    Route::post('/team-invite/{token}/accept', [\App\Http\Controllers\CompanyInvitationController::class, 'accept'])->middleware('throttle:10,1')->name('company-invitation.accept');
    Route::post('/team-invite/{token}/decline', [\App\Http\Controllers\CompanyInvitationController::class, 'decline'])->middleware('throttle:10,1')->name('company-invitation.decline');

    // Work in another company the person belongs to (multi-company accounts)
    Route::post('/app/switch-company/{company}', \App\Http\Controllers\CompanySwitchController::class)
        ->whereNumber('company')
        ->middleware('throttle:20,1')
        ->name('company.switch');

    // Company self-service backup download (company admins only)
    Route::get('/app/company-backups/{backup}/download', [\App\Http\Controllers\CompanyBackupController::class, 'download'])
        ->middleware('throttle:10,1')
        ->name('company-backups.download');

    // Printable A4 SHEQ Safety & Quality Pack (use browser Print -> Save as PDF)
    Route::get('/app/projects/{project}/sheq-report', \App\Http\Controllers\SheqReportController::class)
        ->name('projects.sheq-report');

    // Printable A4/A3 Drawing & Design Sheet (title block + spatial pins + revisions)
    Route::get('/app/drawings/{drawing}/print', \App\Http\Controllers\DrawingPrintController::class)
        ->name('drawings.print');

    // Printable A4 Project Executive & Commercial Report Packs (use browser Print -> Save as PDF)
    Route::get('/app/projects/{project}/executive-report', [\App\Http\Controllers\ProjectReportPackController::class, 'executive'])
        ->name('projects.executive-report');
    Route::get('/app/projects/{project}/commercial-report', [\App\Http\Controllers\ProjectReportPackController::class, 'commercial'])
        ->name('projects.commercial-report');
});

// ── Mobile PWA ─────────────────────────────────────────────
Route::prefix('mobile')->group(function () {
    Route::get('/login', [MobileController::class, 'login'])->name('mobile.login');
    Route::get('/', [MobileController::class, 'home'])->name('mobile.home');
    Route::get('/projects', [MobileController::class, 'projects'])->name('mobile.projects');
    Route::get('/projects/{id}', [MobileController::class, 'projectShow'])->name('mobile.projects.show');
    Route::get('/tasks', [MobileController::class, 'tasks'])->name('mobile.tasks');
    Route::get('/forms', [MobileController::class, 'forms'])->name('mobile.forms');
    Route::get('/profile', [MobileController::class, 'profile'])->name('mobile.profile');
    Route::get('/notifications', [MobileController::class, 'notifications'])->name('mobile.notifications');

    // Enterprise Field Modules
    Route::get('/diaries', [MobileController::class, 'diaries'])->name('mobile.diaries');
    Route::get('/attendance', [MobileController::class, 'attendance'])->name('mobile.attendance');
    Route::get('/safety', [MobileController::class, 'safety'])->name('mobile.safety');
    Route::get('/equipment', [MobileController::class, 'equipment'])->name('mobile.equipment');
    Route::get('/drawings', [MobileController::class, 'drawings'])->name('mobile.drawings');
    Route::get('/financials', [MobileController::class, 'financials'])->name('mobile.financials');
    Route::get('/subcontractors', [MobileController::class, 'subcontractors'])->name('mobile.subcontractors');
    Route::get('/tenders', [MobileController::class, 'tenders'])->name('mobile.tenders');
    Route::get('/rfis', [MobileController::class, 'rfis'])->name('mobile.rfis');
    Route::get('/materials', [MobileController::class, 'materials'])->name('mobile.materials');
    Route::get('/change-orders', [MobileController::class, 'changeOrders'])->name('mobile.change-orders');
    Route::get('/work-orders', [MobileController::class, 'workOrders'])->name('mobile.work-orders');
    Route::get('/quality', [MobileController::class, 'quality'])->name('mobile.quality');
    Route::get('/approvals', [MobileController::class, 'approvals'])->name('mobile.approvals');
    Route::get('/boq', [MobileController::class, 'boq'])->name('mobile.boq');
    Route::get('/planning', [MobileController::class, 'planning'])->name('mobile.planning');
    Route::get('/suggestions', [MobileController::class, 'suggestions'])->name('mobile.suggestions');
    Route::get('/reporting', [MobileController::class, 'reporting'])->name('mobile.reporting');
});
