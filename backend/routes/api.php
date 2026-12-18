<?php

use App\Http\Controllers\Api\AcademicSemesterController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ComparisonController;
use App\Http\Controllers\Api\CurriculumController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\EnrolmentController;
use App\Http\Controllers\Api\EnrolmentRecordController;
use App\Http\Controllers\Api\GradeAnalysisController;
use App\Http\Controllers\Api\PlanActualCompareController;
use App\Http\Controllers\Api\ProgrammeController;
use App\Http\Controllers\Api\ProjectSubmissionController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\SettingsController;
use App\Http\Controllers\Api\StudyPlanController;
use App\Http\Controllers\Api\StudyPlanImportController;
use App\Http\Controllers\Api\StudentController;
use App\Http\Controllers\Api\StudentListImportController;
use App\Http\Controllers\Api\SubjectController;
use App\Http\Controllers\Api\TcmsImportController;
use App\Http\Controllers\Api\UserManagementController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Handle CORS preflight for all API endpoints
Route::match(['OPTIONS'], '/{any}', function () {
    return response('', 200)
        ->header('Access-Control-Allow-Origin', 'https://studyplan-vs-actual.up.railway.app')
        ->header('Access-Control-Allow-Methods', 'GET, POST, PUT, PATCH, DELETE, OPTIONS')
        ->header('Access-Control-Allow-Headers', 'Content-Type, Authorization, Accept, X-Requested-With')
        ->header('Access-Control-Allow-Credentials', 'true')
        ->header('Access-Control-Max-Age', '86400');
})->where('any', '.*');

Route::post('/login', [AuthController::class, 'login']);
Route::post('/register', [AuthController::class, 'register']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/change-password', [AuthController::class, 'changePassword']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);

    Route::get('/user', function (Request $request) {
        return $request->user()->load('role', 'student');
    });

    // ===== Core TCMS routes - accessible by all authenticated users (admin + staff) =====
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
    });

    // ===== Admin-only management routes (role:admin required) =====
    Route::middleware('role:admin')->prefix('admin')->group(function () {
        Route::get('dashboard', [DashboardController::class, 'index']);
        Route::get('students/options', [StudentController::class, 'options']);
        Route::patch('students/{student}/deactivate', [StudentController::class, 'deactivate']);
        Route::post('students/{student}/subject-history', [StudentController::class, 'storeSubjectHistory']);
        Route::put('students/{student}/subject-history/{history}', [StudentController::class, 'updateSubjectHistory']);
        Route::delete('students/{student}/subject-history/{history}', [StudentController::class, 'destroySubjectHistory']);
        Route::apiResource('students', StudentController::class);
        Route::patch('programmes/{programme}/deactivate', [ProgrammeController::class, 'deactivate']);
        Route::apiResource('programmes', ProgrammeController::class);

        Route::get('curriculums/options', [CurriculumController::class, 'options']);
        Route::patch('curriculums/{curriculum}/deactivate', [CurriculumController::class, 'deactivate']);
        Route::post('curriculums/{curriculum}/subjects', [CurriculumController::class, 'addSubject']);
        Route::put('curriculums/{curriculum}/subjects/{curriculumSubject}', [CurriculumController::class, 'updateSubject']);
        Route::delete('curriculums/{curriculum}/subjects/{curriculumSubject}', [CurriculumController::class, 'removeSubject']);
        Route::post('curriculums/{curriculum}/prerequisites', [CurriculumController::class, 'addPrerequisite']);
        Route::delete('curriculums/{curriculum}/prerequisites/{prerequisite}', [CurriculumController::class, 'removePrerequisite']);
        Route::apiResource('curriculums', CurriculumController::class);

        Route::patch('subjects/{subject}/deactivate', [SubjectController::class, 'deactivate']);
        Route::apiResource('subjects', SubjectController::class);

        Route::apiResource('semesters', AcademicSemesterController::class)->parameters(['semesters' => 'semester']);

        Route::get('settings', [SettingsController::class, 'index']);

        Route::get('project-submissions', [ProjectSubmissionController::class, 'adminIndex']);
        Route::put('project-submissions/{projectSubmission}', [ProjectSubmissionController::class, 'adminUpdate']);

        Route::get('users/options', [UserManagementController::class, 'options']);
        Route::patch('users/{user}/toggle-status', [UserManagementController::class, 'toggleStatus']);
        Route::post('users/{user}/reset-password', [AuthController::class, 'resetUserPassword']);
        Route::apiResource('users', UserManagementController::class)->except(['show']);
    });
});
