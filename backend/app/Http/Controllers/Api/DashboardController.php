<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Enrolment;
use App\Models\EnrolmentImport;
use App\Models\Programme;
use App\Models\Student;
use App\Models\StudyPlan;
use App\Models\Subject;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index()
    {
        $totalStudents = Student::count();
        $totalProgrammes = Programme::count();
        $activeStudents = Student::where('academic_status', 'active')->count();
        $totalSubjects = Subject::count();

        // Students with at least one enrolment in a different semester than planned (latest plan), matching Plan vs Actual comparison logic
        $outOfSequenceBase = DB::table('enrolments as e')
            ->join('study_plan_subjects as sps', 'sps.subject_id', '=', 'e.subject_id')
            ->join('study_plans as sp', 'sp.id', '=', 'sps.study_plan_id')
            ->whereIn('sp.id', function ($q) {
                $q->select(DB::raw('MAX(id)'))->from('study_plans')->groupBy('student_id');
            })
            ->whereColumn('sp.student_id', 'e.student_id')
            ->whereIn('e.enrolment_status', ['Selected', 'Enrolled'])
            ->whereColumn('e.semester_no', '!=', 'sps.planned_semester_no');

        $outOfSequenceStudents = (clone $outOfSequenceBase)->distinct()->count('e.student_id');

        $outOfSequenceStudentsList = (clone $outOfSequenceBase)
            ->join('students as s', 's.id', '=', 'e.student_id')
            ->select('s.id', 's.student_code', 's.full_name', DB::raw('COUNT(DISTINCT e.subject_id) as out_of_sequence_count'))
            ->groupBy('s.id', 's.student_code', 's.full_name')
            ->orderByDesc('out_of_sequence_count')
            ->limit(10)
            ->get();

        $studentsByProgramme = Programme::withCount('students')
            ->get()
            ->map(fn ($p) => ['programme' => $p->code, 'name' => $p->name, 'total' => $p->students_count]);

        // Student-level enrolment status (per student, any semester): counts students, not subject-enrolment rows
        $studentsWithAnyEnrolment = Student::whereHas('enrolments')->count();
        $studentsNotEnrolled = max(0, $totalStudents - $studentsWithAnyEnrolment);
        $enrolmentStatus = collect([
            ['enrolment_status' => 'Enrolled', 'total' => $studentsWithAnyEnrolment],
            ['enrolment_status' => 'Not enrolled', 'total' => $studentsNotEnrolled],
        ])->values();

        $semesterOverview = Enrolment::select('academic_session', 'semester_no', DB::raw('count(*) as total'))
            ->groupBy('academic_session', 'semester_no')
            ->orderBy('academic_session')
            ->orderBy('semester_no')
            ->get();

        $recentStudents = Student::with('programme')->latest()->take(5)->get(['id', 'student_code', 'full_name', 'programme_id', 'intake', 'academic_status', 'created_at']);
        $recentImports = EnrolmentImport::latest()->take(5)->get(['id', 'file_name', 'status', 'academic_session', 'total_rows', 'valid_rows', 'imported_at', 'created_at']);

        $recentActivities = Enrolment::with(['student:id,student_code,full_name', 'subject:id,code,name'])
            ->latest()->take(5)->get(['id', 'student_id', 'subject_id', 'academic_session', 'semester_no', 'enrolment_status', 'created_at']);

        return response()->json([
            'stats' => [
                'total_students' => $totalStudents,
                'total_programmes' => $totalProgrammes,
                'active_students' => $activeStudents,
                'total_subjects' => $totalSubjects,
                'out_of_sequence_students' => $outOfSequenceStudents,
            ],
            'charts' => [
                'students_by_programme' => $studentsByProgramme,
                'enrolment_status' => $enrolmentStatus,
                'semester_overview' => $semesterOverview,
            ],
            'out_of_sequence_students_list' => $outOfSequenceStudentsList,
            'recent_students' => $recentStudents,
            'recent_imports' => $recentImports,
            'recent_activities' => $recentActivities,
        ]);
    }
}
