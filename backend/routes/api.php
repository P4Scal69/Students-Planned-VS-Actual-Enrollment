<?php

use App\Http\Controllers\Api\AuditLogController;
use App\Http\Controllers\Api\ProgrammeController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ComparisonController;
use App\Http\Controllers\Api\EnrolmentController;
use App\Http\Controllers\Api\EnrolmentRecordController;
use App\Http\Controllers\Api\GradeAnalysisController;
use App\Http\Controllers\Api\LoadHistoryController;
use App\Http\Controllers\Api\PlanActualCompareController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\StudyPlanController;
use App\Http\Controllers\Api\StudyPlanImportController;
use App\Http\Controllers\Api\StudentListImportController;
use App\Http\Controllers\Api\TcmsImportController;
use App\Http\Controllers\Api\UserManagementController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1')->name('login');
Route::post('register', [AuthController::class, 'register'])->name('register');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('change-password', [AuthController::class, 'changePassword']);
    Route::post('logout', [AuthController::class, 'logout']);
    Route::get('me', [AuthController::class, 'me']);

    Route::get('user', function (Request $request) {
        return $request->user()->load('role', 'student');
    });

    // ===== Core TCMS routes - accessible by ALL authenticated users (staff + admin) =====
    Route::prefix('admin')->group(function () {
        Route::post('plan-actual/preview/plan', [\App\Http\Controllers\Api\PlanActualCompareController::class, 'previewPlan']);
        Route::post('plan-actual/preview/actual', [\App\Http\Controllers\Api\PlanActualCompareController::class, 'previewActual']);
        Route::post('plan-actual/compare', [\App\Http\Controllers\Api\PlanActualCompareController::class, 'compare']);
        Route::post('grades/preview', [\App\Http\Controllers\Api\GradeAnalysisController::class, 'preview']);

        Route::get('study-plans', [StudyPlanController::class, 'index']);
        Route::get('study-plans/student/{student}', [StudyPlanController::class, 'show']);
        Route::post('study-plans/student/{student}/generate', [StudyPlanController::class, 'generate']);
        Route::post('study-plans/student/{student}/regenerate', [StudyPlanController::class, 'regenerate']);
        Route::patch('study-plans/{studyPlan}', [StudyPlanController::class, 'updatePlan']);
        Route::post('study-plans/{studyPlan}/subjects', [StudyPlanController::class, 'addSubject']);
        Route::put('study-plans/{studyPlan}/subjects/{planSubject}', [StudyPlanController::class, 'updateSubject']);
        Route::delete('study-plans/{studyPlan}/subjects/{planSubject}', [StudyPlanController::class, 'removeSubject']);

        Route::get('enrolments/options', [EnrolmentController::class, 'options']);
        Route::get('enrolments/records', [EnrolmentRecordController::class, 'index']);
        Route::get('enrolments/student/{student}', [EnrolmentController::class, 'show']);
        Route::post('enrolments/student/{student}/add', [EnrolmentController::class, 'add']);
        Route::post('enrolments/student/{student}/drop', [EnrolmentController::class, 'drop']);
        Route::post('enrolments/student/{student}/confirm', [EnrolmentController::class, 'confirm']);

        Route::get('comparison/options', [ComparisonController::class, 'options']);
        Route::get('comparison/student/{student}', [ComparisonController::class, 'show']);

        Route::get('reports/students/options', [ReportController::class, 'studentOptions']);
        Route::get('reports/students/{student}', [ReportController::class, 'studentReport']);
        Route::get('reports/programmes/options', [ReportController::class, 'programmeOptions']);
        Route::get('reports/programmes', [ReportController::class, 'programmeReport']);

        Route::get('imports', [TcmsImportController::class, 'index']);
        Route::get('imports/template', [TcmsImportController::class, 'template']);
        Route::post('imports/preview', [TcmsImportController::class, 'preview']);
        Route::post('imports', [TcmsImportController::class, 'import']);

        Route::get('student-list-import/options', [StudentListImportController::class, 'options']);
        Route::get('student-list-import/template', [StudentListImportController::class, 'template']);
        Route::post('student-list-import/preview', [StudentListImportController::class, 'preview']);
        Route::post('student-list-import', [StudentListImportController::class, 'import']);

        Route::post('study-plan-import/preview', [StudyPlanImportController::class, 'preview']);
        Route::post('study-plan-import', [StudyPlanImportController::class, 'import']);

        // ===== Load History (per-user saved comparisons) =====
        Route::get('load-histories', [LoadHistoryController::class, 'index']);
        Route::post('load-histories', [LoadHistoryController::class, 'store']);
        Route::get('load-histories/{loadHistory}', [LoadHistoryController::class, 'show']);
        Route::put('load-histories/{loadHistory}', [LoadHistoryController::class, 'update']);
        Route::patch('load-histories/{loadHistory}', [LoadHistoryController::class, 'update']);
        Route::delete('load-histories/{loadHistory}', [LoadHistoryController::class, 'destroy']);
    });

    // ===== Admin-only: User Management =====
    Route::middleware('role:admin')->prefix('admin')->group(function () {
        Route::get('users', [UserManagementController::class, 'index']);
        Route::get('users/options', [UserManagementController::class, 'options']);
        Route::put('users/{user}', [UserManagementController::class, 'update']);
        Route::patch('users/{user}/status', [UserManagementController::class, 'toggleStatus']);
        Route::delete('users/{user}', [UserManagementController::class, 'destroy']);
        Route::post('users/{user}/reset-password', [UserManagementController::class, 'resetPassword']);
        Route::get('audit-logs', [AuditLogController::class, 'index']);

        // ===== Admin-only: Programme Management =====
        Route::get('programmes', [ProgrammeController::class, 'index']);
        Route::post('programmes', [ProgrammeController::class, 'store']);
        Route::put('programmes/{programme}', [ProgrammeController::class, 'update']);
        Route::delete('programmes/{programme}', [ProgrammeController::class, 'destroy']);
        Route::get('programmes/{programme}/structure', [ProgrammeController::class, 'structure']);
        Route::put('programmes/{programme}/structure', [ProgrammeController::class, 'updateStructure']);
    });
});
