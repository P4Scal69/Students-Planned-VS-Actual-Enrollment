<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Subject;
use App\Models\SubjectCategory;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SubjectController extends Controller
{
    public function index(Request $request)
    {
        $query = Subject::withCount(['curriculumSubjects', 'enrolments', 'studyPlanSubjects'])
            ->with(['curriculumSubjects.curriculum.programme:id,code,name', 'curriculumSubjects.subjectCategory:id,code,name']);

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                  ->orWhere('name', 'like', "%{$search}%");
            });
        }
        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }
        if ($request->filled('category_id')) {
            $query->whereHas('curriculumSubjects', fn ($q) => $q->where('subject_category_id', $request->query('category_id')));
        }

        $subjects = $query->orderBy('code')->paginate($request->integer('per_page', 10));

        return response()->json([
            'subjects' => $subjects,
            'filters' => [
                'categories' => SubjectCategory::orderBy('name')->get(['id', 'code', 'name']),
                'statuses' => ['active', 'inactive'],
            ],
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', 'unique:subjects,code'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'default_credit_hours' => ['required', 'integer', 'min:0', 'max:20'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        $subject = Subject::create($data);
        return response()->json([
            'message' => 'Subject created successfully.',
            'subject' => $subject->loadCount(['curriculumSubjects', 'enrolments', 'studyPlanSubjects']),
        ], 201);
    }

    public function show(Subject $subject)
    {
        $subject->load([
            'curriculumSubjects.curriculum.programme:id,code,name',
            'curriculumSubjects.subjectCategory:id,code,name',
            'prerequisites.curriculum:id,code,version',
            'prerequisites.prerequisiteSubject:id,code,name',
            'prerequisiteFor.curriculum:id,code,version',
            'prerequisiteFor.subject:id,code,name',
        ])->loadCount(['curriculumSubjects', 'enrolments', 'studyPlanSubjects', 'studentSubjectHistories']);

        return response()->json(['subject' => $subject]);
    }

    public function update(Request $request, Subject $subject)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', Rule::unique('subjects', 'code')->ignore($subject->id)],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'default_credit_hours' => ['required', 'integer', 'min:0', 'max:20'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        $subject->update($data);
        return response()->json([
            'message' => 'Subject updated successfully.',
            'subject' => $subject->fresh()->loadCount(['curriculumSubjects', 'enrolments', 'studyPlanSubjects']),
        ]);
    }

    public function destroy(Subject $subject)
    {
        $subject->loadCount(['curriculumSubjects', 'enrolments', 'studyPlanSubjects', 'studentSubjectHistories']);
        if ($subject->curriculum_subjects_count > 0 || $subject->enrolments_count > 0 || $subject->study_plan_subjects_count > 0 || $subject->student_subject_histories_count > 0) {
            return response()->json([
                'message' => 'Cannot delete a subject that is used in curricula, study plans, enrolments, or history. Deactivate it instead.',
            ], 422);
        }

        $subject->delete();
        return response()->json(['message' => 'Subject deleted successfully.']);
    }

    public function deactivate(Subject $subject)
    {
        $subject->update(['status' => 'inactive']);
        return response()->json([
            'message' => 'Subject deactivated successfully.',
            'subject' => $subject->fresh()->loadCount(['curriculumSubjects', 'enrolments', 'studyPlanSubjects']),
        ]);
    }
}
