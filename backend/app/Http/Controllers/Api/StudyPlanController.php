<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CurriculumSubject;
use App\Models\Student;
use App\Models\StudentSubjectHistory;
use App\Models\StudyPlan;
use App\Models\StudyPlanSubject;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class StudyPlanController extends Controller
{
    public function index(Request $request)
    {
        $query = Student::with([
            'programme:id,code,name',
            'curriculum:id,code,version',
            'studyPlans' => fn ($q) => $q->latest()->withCount('studyPlanSubjects'),
        ]);

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('student_code', 'like', "%{$search}%")
                  ->orWhere('full_name', 'like', "%{$search}%");
            });
        }
        if ($request->filled('programme_id')) $query->where('programme_id', $request->query('programme_id'));
        if ($request->filled('intake')) $query->where('intake', $request->query('intake'));
        if ($request->filled('plan_status')) {
            if ($request->plan_status === 'none') {
                $query->whereDoesntHave('studyPlans');
            } else {
                $query->whereHas('studyPlans', fn ($q) => $q->where('status', $request->plan_status));
            }
        }

        $students = $query->orderBy('student_code')->paginate($request->integer('per_page', 10));

        return response()->json([
            'students' => $students,
            'filters' => [
                'programmes' => \App\Models\Programme::orderBy('name')->get(['id', 'code', 'name']),
                'intakes' => Student::select('intake')->whereNotNull('intake')->distinct()->orderBy('intake')->pluck('intake'),
                'statuses' => ['active', 'draft', 'approved', 'none'],
            ],
        ]);
    }

    public function show(Student $student)
    {
        $student->load(['programme', 'curriculum']);
        $plan = StudyPlan::with([
            'curriculum',
            'generatedBy:id,name',
            'studyPlanSubjects.subject:id,code,name',
            'studyPlanSubjects.subjectCategory:id,code,name',
            'studyPlanSubjects.academicSemester:id,academic_session,semester_no,label',
        ])->where('student_id', $student->id)->latest()->first();

        $history = StudentSubjectHistory::with('subject:id,code,name')
            ->where('student_id', $student->id)->get();

        $curriculumSubjects = CurriculumSubject::with(['subject:id,code,name', 'subjectCategory:id,code,name'])
            ->where('curriculum_id', $student->curriculum_id)
            ->orderBy('semester_no')->orderBy('sort_order')->get();

        return response()->json([
            'student' => $student,
            'plan' => $plan,
            'history' => $history,
            'curriculum_subjects' => $curriculumSubjects,
        ]);
    }

    public function generate(Request $request, Student $student)
    {
        $data = $request->validate([
            'force' => ['sometimes', 'boolean'],
        ]);

        $existingActive = StudyPlan::where('student_id', $student->id)->whereIn('status', ['active', 'draft'])->latest()->first();
        if ($existingActive && ! $request->boolean('force')) {
            return response()->json([
                'message' => 'An active/draft study plan already exists. Use regenerate with safeguards if you need to update it, or create with force to generate a new plan version.',
                'plan_id' => $existingActive->id,
            ], 422);
        }
        if ($existingActive && $request->boolean('force') && $existingActive->status === 'approved') {
            return response()->json(['message' => 'Approved study plans cannot be overwritten. Create manual adjustments if needed.'], 422);
        }

        return DB::transaction(function () use ($student, $request, $existingActive) {
            if ($existingActive && $request->boolean('force') && $existingActive->status !== 'approved') {
                // archive old active/draft before creating new version
                $existingActive->update(['status' => 'archived', 'notes' => trim(($existingActive->notes ? $existingActive->notes.' ' : '').'[Archived on regeneration '.now()->toDateTimeString().']')]);
            }

            $plan = StudyPlan::create([
                'student_id' => $student->id,
                'curriculum_id' => $student->curriculum_id,
                'generated_at' => now(),
                'status' => 'active',
                'generated_by' => $request->user()?->id,
                'notes' => 'Generated from curriculum '.$student->curriculum_id,
            ]);

            $this->populatePlanFromCurriculum($plan, $student);

            return response()->json([
                'message' => 'Study plan generated successfully.',
                'plan' => $plan->load(['studyPlanSubjects.subject', 'studyPlanSubjects.subjectCategory']),
            ], 201);
        });
    }

    public function regenerate(Request $request, Student $student)
    {
        $plan = StudyPlan::where('student_id', $student->id)->latest()->first();
        if (! $plan) {
            return $this->generate($request, $student);
        }
        if ($plan->status === 'approved') {
            return response()->json(['message' => 'Approved study plans cannot be regenerated or overwritten. Create a new plan version or adjust manually if necessary.'], 422);
        }

        return DB::transaction(function () use ($plan, $student, $request) {
            $plan->update([
                'curriculum_id' => $student->curriculum_id,
                'generated_at' => now(),
                'generated_by' => $request->user()?->id,
            ]);

            $existing = $plan->studyPlanSubjects()->get()->keyBy(fn ($s) => $s->subject_id.'-'.$s->planned_semester_no);
            $historyBySubject = StudentSubjectHistory::where('student_id', $student->id)->get()->groupBy('subject_id');
            $curriculumRows = CurriculumSubject::where('curriculum_id', $student->curriculum_id)->get();
            $seenKeys = [];

            foreach ($curriculumRows as $row) {
                $key = $row->subject_id.'-'.$row->semester_no;
                $seenKeys[] = $key;
                $status = $this->deriveStatus($row->subject_id, $historyBySubject);
                if ($existing->has($key)) {
                    $sps = $existing[$key];
                    // Safeguards: do not overwrite completed/exempted, manual adjustments, or repeated markers set intentionally
                    $protected = in_array($sps->status, ['completed', 'exempted'], true) || $sps->source === 'manual';
                    $sps->update([
                        'subject_category_id' => $sps->source === 'manual' ? $sps->subject_category_id : $row->subject_category_id,
                        'credit_hours' => $sps->source === 'manual' ? $sps->credit_hours : $row->credit_hours,
                        'status' => $protected ? $sps->status : ($status ?? $sps->status ?? 'planned'),
                    ]);
                } else {
                    StudyPlanSubject::create([
                        'study_plan_id' => $plan->id,
                        'subject_id' => $row->subject_id,
                        'planned_semester_no' => $row->semester_no,
                        'subject_category_id' => $row->subject_category_id,
                        'credit_hours' => $row->credit_hours,
                        'status' => $status ?? 'planned',
                        'source' => 'generated',
                    ]);
                }
            }

            // Keep manual/extra subjects not in curriculum; remove unprotected generated subjects no longer in curriculum
            foreach ($existing as $key => $sps) {
                if (! in_array($key, $seenKeys, true)) {
                    $protected = in_array($sps->status, ['completed', 'exempted'], true) || $sps->source === 'manual';
                    if (! $protected) {
                        $sps->delete();
                    }
                }
            }

            return response()->json([
                'message' => 'Study plan regenerated with safeguards (completed/exempted/manual records preserved).',
                'plan' => $plan->fresh()->load(['studyPlanSubjects.subject', 'studyPlanSubjects.subjectCategory']),
            ]);
        });
    }

    public function updatePlan(Request $request, StudyPlan $studyPlan)
    {
        $data = $request->validate([
            'status' => ['sometimes', Rule::in(['draft', 'active', 'approved', 'archived'])],
            'notes' => ['nullable', 'string'],
        ]);
        $studyPlan->update($data);
        return response()->json(['message' => 'Study plan updated.', 'plan' => $studyPlan->fresh()]);
    }

    public function addSubject(Request $request, StudyPlan $studyPlan)
    {
        if ($studyPlan->status === 'approved') {
            return response()->json(['message' => 'Cannot modify an approved study plan.'], 422);
        }
        $data = $request->validate([
            'subject_id' => ['required', 'exists:subjects,id'],
            'planned_semester_no' => ['required', 'integer', 'min:1', 'max:20'],
            'subject_category_id' => ['required', 'exists:subject_categories,id'],
            'credit_hours' => ['required', 'integer', 'min:0', 'max:20'],
            'status' => ['required', Rule::in(['planned', 'completed', 'repeated', 'exempted', 'outstanding'])],
        ]);
        $exists = StudyPlanSubject::where('study_plan_id', $studyPlan->id)
            ->where('subject_id', $data['subject_id'])
            ->where('planned_semester_no', $data['planned_semester_no'])->exists();
        if ($exists) {
            return response()->json(['message' => 'This subject is already in the study plan for that semester.', 'errors' => ['subject_id' => ['Duplicate plan subject for semester.']]], 422);
        }
        $sps = StudyPlanSubject::create($data + ['study_plan_id' => $studyPlan->id, 'source' => 'manual']);
        return response()->json(['message' => 'Subject added to study plan.', 'subject' => $sps->load(['subject', 'subjectCategory'])], 201);
    }

    public function updateSubject(Request $request, StudyPlan $studyPlan, StudyPlanSubject $planSubject)
    {
        if ($planSubject->study_plan_id !== $studyPlan->id) abort(404);
        if ($studyPlan->status === 'approved') {
            return response()->json(['message' => 'Cannot modify an approved study plan.'], 422);
        }
        $data = $request->validate([
            'planned_semester_no' => ['required', 'integer', 'min:1', 'max:20'],
            'subject_category_id' => ['required', 'exists:subject_categories,id'],
            'credit_hours' => ['required', 'integer', 'min:0', 'max:20'],
            'status' => ['required', Rule::in(['planned', 'completed', 'repeated', 'exempted', 'outstanding'])],
        ]);
        $planSubject->update($data + ['source' => 'manual']);
        return response()->json(['message' => 'Study plan subject updated.', 'subject' => $planSubject->fresh(['subject', 'subjectCategory'])]);
    }

    public function removeSubject(StudyPlan $studyPlan, StudyPlanSubject $planSubject)
    {
        if ($planSubject->study_plan_id !== $studyPlan->id) abort(404);
        if ($studyPlan->status === 'approved') {
            return response()->json(['message' => 'Cannot modify an approved study plan.'], 422);
        }
        $planSubject->delete();
        return response()->json(['message' => 'Subject removed from study plan.']);
    }

    private function populatePlanFromCurriculum(StudyPlan $plan, Student $student): void
    {
        $historyBySubject = StudentSubjectHistory::where('student_id', $student->id)->get()->groupBy('subject_id');
        $rows = CurriculumSubject::where('curriculum_id', $student->curriculum_id)->get();
        foreach ($rows as $row) {
            $status = $this->deriveStatus($row->subject_id, $historyBySubject) ?? 'planned';
            StudyPlanSubject::create([
                'study_plan_id' => $plan->id,
                'subject_id' => $row->subject_id,
                'planned_semester_no' => $row->semester_no,
                'subject_category_id' => $row->subject_category_id,
                'credit_hours' => $row->credit_hours,
                'status' => $status,
                'source' => 'generated',
            ]);
        }
    }

    private function deriveStatus($subjectId, $historyBySubject): ?string
    {
        $hist = $historyBySubject->get($subjectId);
        if (! $hist || $hist->isEmpty()) return null;
        if ($hist->contains('result_status', 'exempted')) return 'exempted';
        if ($hist->contains('result_status', 'passed')) return 'completed';
        if ($hist->contains('result_status', 'repeated')) return 'repeated';
        if ($hist->contains('result_status', 'failed')) return 'outstanding';
        return null;
    }
}
