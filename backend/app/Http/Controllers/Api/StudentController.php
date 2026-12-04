<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicSemester;
use App\Models\Curriculum;
use App\Models\CurriculumSubject;
use App\Models\Enrolment;
use App\Models\Programme;
use App\Models\Role;
use App\Models\Student;
use App\Models\StudyPlan;
use App\Models\StudyPlanSubject;
use App\Models\StudentSubjectHistory;
use App\Models\Subject;
use App\Models\User;
use App\Services\StudyPlanRestructureService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class StudentController extends Controller
{
    public function index(Request $request)
    {
        $query = Student::with(['programme:id,code,name', 'curriculum:id,code,version']);

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('student_code', 'like', "%{$search}%")
                  ->orWhere('full_name', 'like', "%{$search}%");
            });
        }
        if ($request->filled('programme_id')) $query->where('programme_id', $request->query('programme_id'));
        if ($request->filled('intake')) $query->where('intake', $request->query('intake'));
        if ($request->filled('academic_status')) $query->where('academic_status', $request->query('academic_status'));

        $students = $query->orderBy('student_code')->paginate($request->integer('per_page', 10));

        $filters = [
            'programmes' => Programme::orderBy('name')->get(['id', 'code', 'name']),
            'intakes' => Student::select('intake')->whereNotNull('intake')->distinct()->orderBy('intake')->pluck('intake'),
            'statuses' => ['active', 'inactive', 'graduated', 'probation', 'deactivated'],
        ];

        return response()->json(['students' => $students, 'filters' => $filters]);
    }

    public function options()
    {
        return response()->json([
            'programmes' => Programme::with(['curriculums:id,programme_id,code,version,effective_intake,status'])->orderBy('name')->get(['id', 'code', 'name', 'level']),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'student_number' => ['required', 'digits:3'],
            'full_name' => ['required', 'string', 'max:255'],
            'contact_number' => ['nullable', 'string', 'max:50'],
            'programme_id' => ['required', 'exists:programmes,id'],
            'intake' => ['nullable', 'string', 'max:50'],
            'current_semester' => ['required', 'integer', 'min:1', 'max:20'],
            'study_mode' => ['nullable', Rule::in(['full_time', 'part_time'])],
            'academic_status' => ['required', 'string', 'max:50'],
            'admission_date' => ['nullable', 'date'],
        ]);
        $data['study_mode'] = $data['study_mode'] ?? 'full_time';

        // Auto-select active curriculum for the programme
        $curriculum = Curriculum::where('programme_id', $data['programme_id'])
            ->where('status', 'active')
            ->orderByDesc('version')
            ->first();

        if (!$curriculum) {
            return response()->json(['message' => 'No active curriculum found for the selected programme.', 'errors' => ['programme_id' => ['Programme has no active curriculum.']]], 422);
        }
        $data['curriculum_id'] = $curriculum->id;

        $studentCode = 'INTISTUDENT' . $data['student_number'];
        $email = 'intistudent' . $data['student_number'] . '@newinti.edu.my';
        if (Student::where('student_code', $studentCode)->exists()) {
            return response()->json(['message' => 'Student ID already exists.', 'errors' => ['student_number' => ['This student number is already assigned.']]], 422);
        }
        if (User::where('email', $email)->exists()) {
            return response()->json(['message' => 'A user account with this student email already exists.', 'errors' => ['student_number' => ['This student number/email is already in use.']]], 422);
        }

        $studentRole = Role::where('name', 'student')->first();
        if (!$studentRole) {
            return response()->json(['message' => 'Student role is not configured.'], 422);
        }

        $data['student_code'] = $studentCode;
        $data['email'] = $email;
        unset($data['student_number']);

        $student = DB::transaction(function () use ($data, $request, $studentRole) {
            $user = User::create([
                'role_id' => $studentRole->id,
                'name' => $data['full_name'],
                'email' => $data['email'],
                'password' => Hash::make('password'),
                'status' => 'active',
            ]);

            $student = Student::create($data + ['user_id' => $user->id]);

            if ($student->curriculum_id) {
                $plan = StudyPlan::create([
                    'student_id' => $student->id,
                    'curriculum_id' => $student->curriculum_id,
                    'generated_at' => now(),
                    'status' => 'active',
                    'generated_by' => $request->user()?->id,
                    'notes' => 'Auto-generated on student creation from curriculum ' . $student->curriculum_id,
                ]);

                $historyBySubject = StudentSubjectHistory::where('student_id', $student->id)->get()->groupBy('subject_id');
                $rows = CurriculumSubject::where('curriculum_id', $student->curriculum_id)->get();
                foreach ($rows as $row) {
                    $hist = $historyBySubject->get($row->subject_id);
                    $status = 'planned';
                    if ($hist && $hist->isNotEmpty()) {
                        if ($hist->contains('result_status', 'exempted')) $status = 'exempted';
                        elseif ($hist->contains('result_status', 'passed')) $status = 'completed';
                        elseif ($hist->contains('result_status', 'repeated')) $status = 'repeated';
                        elseif ($hist->contains('result_status', 'failed')) $status = 'outstanding';
                    }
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
                StudyPlanRestructureService::restructureActivePlanForStudent($student->id, $student->study_mode ?? 'full_time');
            }

            return $student;
        });

        return response()->json(['message' => 'Student created successfully. Login: ' . $email . ' / password. Study plan generated.', 'student' => $student->load(['programme', 'curriculum'])], 201);
    }

    public function show(Student $student)
    {
        $student->load([
            'programme',
            'curriculum',
            'studyPlans' => fn ($q) => $q->latest()->with(['curriculum', 'studyPlanSubjects.subject', 'studyPlanSubjects.subjectCategory']),
            'enrolments.subject',
            'enrolments.academicSemester',
            'studentSubjectHistories.subject',
            'studentSubjectHistories.academicSemester',
        ]);

        $activePlan = $student->studyPlans->firstWhere('status', 'active') ?? $student->studyPlans->first();
        $completed = $student->studentSubjectHistories->whereIn('result_status', ['passed', 'exempted']);
        $completedIds = $completed->pluck('subject_id')->unique();
        $plannedIds = $activePlan ? $activePlan->studyPlanSubjects->pluck('subject_id')->unique() : collect();
        $outstandingIds = $plannedIds->diff($completedIds);

        $progress = [
            'planned_subjects' => $plannedIds->count(),
            'completed_subjects' => $completedIds->count(),
            'outstanding_subjects' => $outstandingIds->count(),
            'total_enrolments' => $student->enrolments->count(),
            'credits_earned' => (int) $completed->sum('credit_hours_earned'),
        ];

        $curriculumSubjectIds = \App\Models\CurriculumSubject::where('curriculum_id', $student->curriculum_id)->pluck('subject_id');
        $options = [
            'subjects' => Subject::whereIn('id', $curriculumSubjectIds)->where('status', 'active')->orderBy('code')->get(['id', 'code', 'name', 'default_credit_hours']),
            'semesters' => AcademicSemester::orderBy('academic_session')->orderBy('semester_no')->get(['id', 'academic_session', 'semester_no', 'label']),
            'result_statuses' => ['passed', 'failed', 'exempted', 'repeated'],
            'study_modes' => ['full_time', 'part_time'],
        ];

        return response()->json(['student' => $student, 'progress' => $progress, 'active_study_plan' => $activePlan, 'options' => $options]);
    }

    public function storeSubjectHistory(Request $request, Student $student)
    {
        $data = $request->validate([
            'subject_id' => ['required', 'exists:subjects,id'],
            'academic_semester_id' => ['required', 'exists:academic_semesters,id'],
            'grade' => ['required', 'string', 'max:20'],
            'result_status' => ['required', Rule::in(['passed', 'failed', 'exempted', 'repeated'])],
            'credit_hours_earned' => ['nullable', 'integer', 'min:0', 'max:30'],
            'completed_at' => ['nullable', 'date'],
        ]);

        $inCurriculum = \App\Models\CurriculumSubject::where('curriculum_id', $student->curriculum_id)->where('subject_id', $data['subject_id'])->exists();
        if (!$inCurriculum) {
            return response()->json(['message' => 'Selected subject is not part of this student\'s programme/curriculum.', 'errors' => ['subject_id' => ['Subject must belong to the student\'s programme.']]], 422);
        }

        $subject = Subject::find($data['subject_id']);
        $credits = $data['credit_hours_earned'] ?? ($subject?->default_credit_hours ?? 0);
        if (in_array($data['result_status'], ['passed', 'exempted'], true) && empty($data['credit_hours_earned'])) {
            $data['credit_hours_earned'] = $credits;
        } elseif (!in_array($data['result_status'], ['passed', 'exempted'], true) && !isset($data['credit_hours_earned'])) {
            $data['credit_hours_earned'] = 0;
        }

        $history = StudentSubjectHistory::create($data + ['student_id' => $student->id]);
        $this->syncStudyPlanStatus($student, (int)$data['subject_id'], $data['result_status']);

        return response()->json([
            'message' => 'Subject result recorded successfully.',
            'history' => $history->load(['subject:id,code,name', 'academicSemester:id,academic_session,semester_no,label']),
        ], 201);
    }

    public function updateSubjectHistory(Request $request, Student $student, StudentSubjectHistory $history)
    {
        if ((int)$history->student_id !== (int)$student->id) abort(404);
        $data = $request->validate([
            'subject_id' => ['required', 'exists:subjects,id'],
            'academic_semester_id' => ['required', 'exists:academic_semesters,id'],
            'grade' => ['required', 'string', 'max:20'],
            'result_status' => ['required', Rule::in(['passed', 'failed', 'exempted', 'repeated'])],
            'credit_hours_earned' => ['nullable', 'integer', 'min:0', 'max:30'],
            'completed_at' => ['nullable', 'date'],
        ]);

        $inCurriculum = \App\Models\CurriculumSubject::where('curriculum_id', $student->curriculum_id)->where('subject_id', $data['subject_id'])->exists();
        if (!$inCurriculum) {
            return response()->json(['message' => 'Selected subject is not part of this student\'s programme/curriculum.', 'errors' => ['subject_id' => ['Subject must belong to the student\'s programme.']]], 422);
        }

        $subject = Subject::find($data['subject_id']);
        $credits = $data['credit_hours_earned'] ?? ($subject?->default_credit_hours ?? 0);
        if (in_array($data['result_status'], ['passed', 'exempted'], true) && !isset($data['credit_hours_earned'])) {
            $data['credit_hours_earned'] = $credits;
        } elseif (!in_array($data['result_status'], ['passed', 'exempted'], true) && !isset($data['credit_hours_earned'])) {
            $data['credit_hours_earned'] = 0;
        }

        $history->update($data);
        $this->syncStudyPlanStatus($student, (int)$data['subject_id'], $data['result_status']);

        return response()->json([
            'message' => 'Subject result updated successfully.',
            'history' => $history->fresh()->load(['subject:id,code,name', 'academicSemester:id,academic_session,semester_no,label']),
        ]);
    }

    public function destroySubjectHistory(Student $student, StudentSubjectHistory $history)
    {
        if ((int)$history->student_id !== (int)$student->id) abort(404);
        $subjectId = $history->subject_id;
        $history->delete();
        // Recompute status from remaining history for this subject
        $remaining = StudentSubjectHistory::where('student_id', $student->id)->where('subject_id', $subjectId)->get();
        $status = 'planned';
        if ($remaining->contains('result_status', 'exempted')) $status = 'exempted';
        elseif ($remaining->contains('result_status', 'passed')) $status = 'completed';
        elseif ($remaining->contains('result_status', 'repeated')) $status = 'repeated';
        elseif ($remaining->contains('result_status', 'failed')) $status = 'outstanding';

        // If no history-derived status and subject is currently enrolled, revert to enrolled (not planned)
        if ($status === 'planned') {
            $hasEnrolled = Enrolment::where('student_id', $student->id)
                ->where('subject_id', $subjectId)
                ->where('enrolment_status', 'Enrolled')
                ->exists();
            if ($hasEnrolled) $status = 'enrolled';
        }

        $this->syncStudyPlanStatus($student, (int)$subjectId, $status, true);

        return response()->json(['message' => 'Subject result removed successfully.']);
    }

    private function syncStudyPlanStatus(Student $student, int $subjectId, string $resultStatus, bool $derived = false): void
    {
        $map = [
            'passed' => 'completed',
            'exempted' => 'exempted',
            'failed' => 'outstanding',
            'repeated' => 'repeated',
            'in_progress' => 'planned',
            'completed' => 'completed',
            'outstanding' => 'outstanding',
            'planned' => 'planned',
            'enrolled' => 'enrolled',
            'selected' => 'selected',
        ];
        $planStatus = $derived ? ($map[$resultStatus] ?? 'planned') : ($map[$resultStatus] ?? 'planned');
        $plans = StudyPlan::where('student_id', $student->id)->get();
        foreach ($plans as $plan) {
            StudyPlanSubject::where('study_plan_id', $plan->id)->where('subject_id', $subjectId)->update(['status' => $planStatus]);
        }
    }

    public function update(Request $request, Student $student)
    {
        $data = $request->validate([
            'student_code' => ['required', 'string', 'max:50', Rule::unique('students', 'student_code')->ignore($student->id)],
            'full_name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'contact_number' => ['nullable', 'string', 'max:50'],
            'programme_id' => ['required', 'exists:programmes,id'],
            'intake' => ['nullable', 'string', 'max:50'],
            'current_semester' => ['required', 'integer', 'min:1', 'max:20'],
            'study_mode' => ['nullable', Rule::in(['full_time', 'part_time'])],
            'academic_status' => ['required', 'string', 'max:50'],
            'admission_date' => ['nullable', 'date'],
        ]);
        $data['study_mode'] = $data['study_mode'] ?? ($student->study_mode ?? 'full_time');

        $oldMode = $student->study_mode ?? 'full_time';
        $programmeChanged = (int)$data['programme_id'] !== (int)$student->programme_id;

        // Auto-select active curriculum for the programme (if programme changed)
        if ($programmeChanged) {
            $curriculum = Curriculum::where('programme_id', $data['programme_id'])
                ->where('status', 'active')
                ->orderByDesc('version')
                ->first();

            if (!$curriculum) {
                return response()->json(['message' => 'No active curriculum found for the selected programme.', 'errors' => ['programme_id' => ['Programme has no active curriculum.']]], 422);
            }
            $data['curriculum_id'] = $curriculum->id;
        } else {
            $data['curriculum_id'] = $student->curriculum_id;
        }

        $student = DB::transaction(function () use ($student, $data, $oldMode, $programmeChanged) {
            $student->update($data);

            if ($programmeChanged) {
                // regenerate plan for new curriculum if possible; archive existing active/draft
                $existingActive = StudyPlan::where('student_id', $student->id)->whereIn('status', ['active', 'draft'])->latest()->first();
                if ($existingActive && $existingActive->status !== 'approved') {
                    $existingActive->update(['status' => 'archived', 'notes' => trim(($existingActive->notes ? $existingActive->notes.' ' : '').'[Archived on programme change '.now()->toDateTimeString().']')]);
                }
                if (!$existingActive || $existingActive->status !== 'approved') {
                    $plan = StudyPlan::create([
                        'student_id' => $student->id,
                        'curriculum_id' => $student->curriculum_id,
                        'generated_at' => now(),
                        'status' => 'active',
                        'generated_by' => auth()->id(),
                        'notes' => 'Auto-regenerated on programme change',
                    ]);
                    $historyBySubject = StudentSubjectHistory::where('student_id', $student->id)->get()->groupBy('subject_id');
                    $rows = CurriculumSubject::where('curriculum_id', $student->curriculum_id)->get();
                    foreach ($rows as $row) {
                        $hist = $historyBySubject->get($row->subject_id);
                        $status = 'planned';
                        if ($hist && $hist->isNotEmpty()) {
                            if ($hist->contains('result_status', 'exempted')) $status = 'exempted';
                            elseif ($hist->contains('result_status', 'passed')) $status = 'completed';
                            elseif ($hist->contains('result_status', 'repeated')) $status = 'repeated';
                            elseif ($hist->contains('result_status', 'failed')) $status = 'outstanding';
                        }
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
            }

            $newMode = $student->study_mode ?? 'full_time';
            if ($oldMode !== $newMode || $programmeChanged) {
                StudyPlanRestructureService::restructureActivePlanForStudent($student->id, $newMode);
            }

            return $student;
        });

        $msg = 'Student updated successfully.';
        if (($oldMode ?? 'full_time') !== ($student->study_mode ?? 'full_time')) {
            $msg .= ' Study plan restructured for ' . ($student->study_mode === 'part_time' ? 'part-time' : 'full-time') . ' mode.';
        }
        return response()->json(['message' => $msg, 'student' => $student->fresh(['programme', 'curriculum'])]);
    }

    public function destroy(Student $student)
    {
        DB::transaction(function () use ($student) {
            $user = $student->user_id ? User::find($student->user_id) : null;
            $user = $user ?: ($student->email ? User::where('email', $student->email)->first() : null);

            $student->delete();

            if ($user && $user->role?->name === 'student') {
                $user->tokens()->delete();
                $user->delete();
            }
        });

        return response()->json(['message' => 'Student and linked login credentials deleted successfully.']);
    }

    public function deactivate(Student $student)
    {
        $newStatus = $student->academic_status === 'deactivated' ? 'active' : 'deactivated';
        $student->update(['academic_status' => $newStatus]);
        return response()->json([
            'message' => $newStatus === 'deactivated' ? 'Student deactivated successfully.' : 'Student reactivated successfully.',
            'student' => $student->fresh(['programme', 'curriculum']),
        ]);
    }
}
