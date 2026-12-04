<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicSemester;
use App\Models\Enrolment;
use App\Models\Programme;
use App\Models\Student;
use Illuminate\Http\Request;

class EnrolmentRecordController extends Controller
{
    public function index(Request $request)
    {
        $query = Enrolment::with([
            'student:id,student_code,full_name,programme_id,intake',
            'student.programme:id,code,name',
            'subject:id,code,name',
            'academicSemester:id,academic_session,semester_no,label',
            'enrolmentImport:id,file_name',
        ]);

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->whereHas('student', function ($sq) use ($search) {
                    $sq->where('student_code', 'like', "%{$search}%")
                       ->orWhere('full_name', 'like', "%{$search}%");
                })->orWhereHas('subject', function ($sq) use ($search) {
                    $sq->where('code', 'like', "%{$search}%")
                       ->orWhere('name', 'like', "%{$search}%");
                });
            });
        }
        if ($request->filled('programme_id')) {
            $query->whereHas('student', fn ($q) => $q->where('programme_id', $request->query('programme_id')));
        }
        if ($request->filled('intake')) {
            $query->whereHas('student', fn ($q) => $q->where('intake', $request->query('intake')));
        }
        if ($request->filled('academic_session')) $query->where('academic_session', $request->query('academic_session'));
        if ($request->filled('semester_no')) $query->where('semester_no', $request->query('semester_no'));
        if ($request->filled('enrolment_status')) $query->where('enrolment_status', $request->query('enrolment_status'));
        if ($request->filled('source')) $query->where('source', $request->query('source'));

        $records = $query->orderByDesc('id')->paginate($request->integer('per_page', 15));

        return response()->json([
            'records' => $records,
            'filters' => [
                'programmes' => Programme::orderBy('name')->get(['id', 'code', 'name']),
                'intakes' => Student::select('intake')->whereNotNull('intake')->distinct()->orderBy('intake')->pluck('intake'),
                'semesters' => AcademicSemester::orderByDesc('academic_session')->orderBy('semester_no')->get(['id','academic_session','semester_no','label']),
                'statuses' => ['Selected', 'Enrolled', 'Dropped', 'Completed'],
                'sources' => ['manual', 'import'],
            ],
        ]);
    }
}
