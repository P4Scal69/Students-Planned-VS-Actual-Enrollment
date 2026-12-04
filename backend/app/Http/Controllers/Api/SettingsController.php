<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicSemester;
use App\Models\Enrolment;
use App\Models\EnrolmentImport;
use App\Models\Programme;
use App\Models\Student;
use App\Models\StudyPlan;
use App\Models\Subject;
use App\Models\User;

class SettingsController extends Controller
{
    public function index()
    {
        $latest = AcademicSemester::orderByDesc('academic_session')->orderByDesc('semester_no')->first();
        return response()->json([
            'system' => [
                'app_name' => config('app.name'),
                'app_env' => config('app.env'),
                'app_url' => config('app.url'),
                'php_version' => PHP_VERSION,
                'laravel_version' => app()->version(),
                'timezone' => config('app.timezone'),
                'database' => config('database.default'),
            ],
            'academic' => [
                'latest_semester' => $latest,
                'total_semesters' => AcademicSemester::count(),
            ],
            'counts' => [
                'users' => User::count(),
                'students' => Student::count(),
                'programmes' => Programme::count(),
                'subjects' => Subject::count(),
                'study_plans' => StudyPlan::count(),
                'enrolments' => Enrolment::count(),
                'imports' => EnrolmentImport::count(),
            ],
        ]);
    }
}
