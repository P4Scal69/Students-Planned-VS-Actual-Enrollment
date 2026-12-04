<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicSemester;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AcademicSemesterController extends Controller
{
    public function index(Request $request)
    {
        $query = AcademicSemester::withCount(['enrolments', 'studyPlanSubjects', 'studentSubjectHistories']);

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('academic_session', 'like', "%{$search}%")
                  ->orWhere('label', 'like', "%{$search}%");
            });
        }

        $semesters = $query->orderByDesc('academic_session')->orderBy('semester_no')->paginate($request->integer('per_page', 10));

        return response()->json([
            'semesters' => $semesters,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'academic_session' => ['required', 'string', 'max:50'],
            'semester_no' => ['required', 'integer', 'min:1', 'max:10'],
            'label' => ['nullable', 'string', 'max:100'],
            'allow_add_drop' => ['boolean'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
        ]);

        $exists = AcademicSemester::where('academic_session', $data['academic_session'])
            ->where('semester_no', $data['semester_no'])->exists();
        if ($exists) {
            return response()->json(['message' => 'This academic session and semester number already exists.', 'errors' => ['semester_no' => ['Session/semester combination must be unique.']]], 422);
        }

        $data['allow_add_drop'] = $request->boolean('allow_add_drop', true);

        $semester = AcademicSemester::create($data);
        return response()->json([
            'message' => 'Academic semester created successfully.',
            'semester' => $semester->loadCount(['enrolments', 'studyPlanSubjects', 'studentSubjectHistories']),
        ], 201);
    }

    public function show(AcademicSemester $semester)
    {
        $semester->loadCount(['enrolments', 'studyPlanSubjects', 'studentSubjectHistories']);
        return response()->json(['semester' => $semester]);
    }

    public function update(Request $request, AcademicSemester $semester)
    {
        $data = $request->validate([
            'academic_session' => ['required', 'string', 'max:50'],
            'semester_no' => ['required', 'integer', 'min:1', 'max:10'],
            'label' => ['nullable', 'string', 'max:100'],
            'allow_add_drop' => ['boolean'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
        ]);

        $exists = AcademicSemester::where('academic_session', $data['academic_session'])
            ->where('semester_no', $data['semester_no'])
            ->where('id', '!=', $semester->id)->exists();
        if ($exists) {
            return response()->json(['message' => 'This academic session and semester number already exists.', 'errors' => ['semester_no' => ['Session/semester combination must be unique.']]], 422);
        }

        $data['allow_add_drop'] = $request->boolean('allow_add_drop', $semester->allow_add_drop ?? true);

        $semester->update($data);
        return response()->json([
            'message' => 'Academic semester updated successfully.',
            'semester' => $semester->fresh()->loadCount(['enrolments', 'studyPlanSubjects', 'studentSubjectHistories']),
        ]);
    }

    public function destroy(AcademicSemester $semester)
    {
        $semester->loadCount(['enrolments', 'studyPlanSubjects', 'studentSubjectHistories']);
        if ($semester->enrolments_count > 0 || $semester->study_plan_subjects_count > 0 || $semester->student_subject_histories_count > 0) {
            return response()->json([
                'message' => 'Cannot delete an academic semester that is referenced by enrolments, study plans, or subject history.',
            ], 422);
        }

        $semester->delete();
        return response()->json(['message' => 'Academic semester deleted successfully.']);
    }
}
