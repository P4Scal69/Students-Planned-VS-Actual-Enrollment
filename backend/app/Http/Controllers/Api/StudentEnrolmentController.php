<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicSemester;
use App\Models\CurriculumSubject;
use App\Models\Enrolment;
use App\Models\StudentSubjectHistory;
use App\Models\StudyPlan;
use App\Models\StudyPlanSubject;
use App\Models\SubjectPrerequisite;
use Illuminate\Http\Request;

class StudentEnrolmentController extends Controller
{
    private function student(Request $request)
    {
        $user = $request->user();
        $student = $user?->student()->with(['programme', 'curriculum'])->first();
        if (!$student) abort(response()->json(['message' => 'No student profile linked to this account.'], 404));
        return $student;
    }

    private function allowedContext($student): array
    {
        $semesterNo = (int) ($student->current_semester ?: 1);
        $sem = AcademicSemester::where('semester_no', $semesterNo)
            ->orderByDesc('academic_session')->first();
        if (!$sem) {
            $sem = AcademicSemester::orderByDesc('academic_session')->orderByDesc('semester_no')->first()
                ?? AcademicSemester::orderBy('semester_no')->first();
            $semesterNo = $sem ? (int)$sem->semester_no : $semesterNo;
        }
        return ['academic_session' => $sem?->academic_session, 'semester_no' => $semesterNo, 'semester' => $sem];
    }

    private function enforceContext($student, string $academicSession, int $semesterNo): void
    {
        $allowed = $this->allowedContext($student);
        if ($academicSession !== ($allowed['academic_session'] ?? null) || (int)$semesterNo !== (int)$allowed['semester_no']) {
            abort(response()->json([
                'message' => 'Enrolment is only allowed for your current semester/term (Term '.$allowed['semester_no'].'). This is set by admin.',
                'errors' => ['semester_no' => ['You can only enrol in your current semester/term.']],
                'allowed_context' => ['academic_session' => $allowed['academic_session'], 'semester_no' => $allowed['semester_no']],
            ], 422));
        }
    }

    private function modeConfig($student): array
    {
        $mode = $student->study_mode ?? 'full_time';
        $maxSubjects = $mode === 'part_time' ? 1 : 2;
        $maxCredits = $mode === 'part_time' ? 4 : 4; // keep credit cap; subject cap is primary
        return [
            'study_mode' => $mode,
            'max_subjects_per_term' => $maxSubjects,
            'max_credits_per_term' => $maxCredits,
        ];
    }

    private function enforceAddDropOpen($student, ?array $allowed = null): void
    {
        $allowed = $allowed ?? $this->allowedContext($student);
        $sem = $allowed['semester'] ?? null;
        if ($sem && ($sem->allow_add_drop ?? true) === false) {
            abort(response()->json([
                'message' => 'Add/drop is currently closed for this term. Please contact admin or wait for the next enrolment period.',
                'errors' => ['enrolment' => ['Add/drop period is closed.']],
            ], 422));
        }
    }

    public function options(Request $request)
    {
        $student = $this->student($request);
        $allowed = $this->allowedContext($student);
        $cfg = $this->modeConfig($student);
        return response()->json([
            'student' => $student,
            'current_semester' => $allowed['semester'],
            'allowed_context' => ['academic_session' => $allowed['academic_session'], 'semester_no' => $allowed['semester_no']],
            'study_mode' => $cfg['study_mode'],
            'max_subjects_per_term' => $cfg['max_subjects_per_term'],
            'max_credits_per_term' => $cfg['max_credits_per_term'],
            'allow_add_drop' => (bool)($allowed['semester']->allow_add_drop ?? true),
            'semesters' => AcademicSemester::orderBy('semester_no')->get(['id','academic_session','semester_no','label','allow_add_drop']),
        ]);
    }

    public function show(Request $request)
    {
        $student = $this->student($request);
        $allowed = $this->allowedContext($student);
        $academicSession = $allowed['academic_session'];
        $semesterNo = (int) $allowed['semester_no'];

        $curriculumSubjects = CurriculumSubject::with(['subject:id,code,name,status', 'subjectCategory:id,code,name'])
            ->where('curriculum_id', $student->curriculum_id)
            ->orderBy('subject_category_id')->orderBy('semester_no')->orderBy('sort_order')->get();

        $history = StudentSubjectHistory::where('student_id', $student->id)->get();
        $passedOrExemptedIds = $history->whereIn('result_status', ['passed', 'exempted'])->pluck('subject_id')->unique()->values();

        $termEnrolments = Enrolment::with('subject:id,code,name')
            ->where('student_id', $student->id)
            ->where('academic_session', $academicSession)
            ->where('semester_no', $semesterNo)
            ->get();

        $allEnrolments = Enrolment::where('student_id', $student->id)->get();
        $allEnrolledSubjectIds = $allEnrolments->pluck('subject_id')->unique();
        $prereqs = SubjectPrerequisite::where('curriculum_id', $student->curriculum_id)->get()->groupBy('subject_id');

        $plan = StudyPlan::with('studyPlanSubjects')
            ->where('student_id', $student->id)
            ->latest()
            ->first();
        $plannedSemesterBySubject = $plan
            ? $plan->studyPlanSubjects->pluck('planned_semester_no', 'subject_id')
            : collect();

        $categorized = [];
        $categoryMeta = [];
        foreach ($curriculumSubjects as $cs) {
            $cat = $cs->subjectCategory?->name ?? 'Other';
            if (!isset($categorized[$cat])) $categorized[$cat] = [];
            if (!isset($categoryMeta[$cat])) $categoryMeta[$cat] = ['required_credits' => 0, 'completed_credits' => 0, 'enrolled_credits' => 0, 'required_subjects' => 0];

            $subjectId = $cs->subject_id;
            $alreadyPassed = $passedOrExemptedIds->contains($subjectId);
            $enrolledThisTerm = $termEnrolments->firstWhere('subject_id', $subjectId);
            $enrolledAny = $allEnrolments->firstWhere('subject_id', $subjectId);

            $categoryMeta[$cat]['required_credits'] += (int)$cs->credit_hours;
            $categoryMeta[$cat]['required_subjects'] += 1;
            if ($alreadyPassed) $categoryMeta[$cat]['completed_credits'] += (int)$cs->credit_hours;
            if ($enrolledThisTerm) $categoryMeta[$cat]['enrolled_credits'] += (int)$cs->credit_hours;

            // Hide completed/exempted subjects from portal listing (requirement): skip them
            if ($alreadyPassed) continue;

            $reasons = [];
            $eligible = true;

            if ($cs->subject?->status !== 'active') { $eligible = false; $reasons[] = 'Subject is inactive.'; }
            if ($enrolledThisTerm) { $eligible = false; $reasons[] = 'Already selected/enrolled for this term.'; }
            elseif ($enrolledAny) { $eligible = false; $reasons[] = 'Already enrolled/selected in another term.'; }

            $reqs = $prereqs->get($subjectId, collect());
            $missingPrereqs = $reqs->filter(fn ($p) => !$passedOrExemptedIds->contains($p->prerequisite_subject_id));
            if ($missingPrereqs->isNotEmpty()) {
                $eligible = false;
                $codes = $missingPrereqs->map(fn ($p) => \App\Models\Subject::find($p->prerequisite_subject_id)?->code)->filter()->implode(', ');
                $reasons[] = 'Prerequisite not completed: '.($codes ?: 'required subject(s)');
            }

            $plannedSem = (int) ($plannedSemesterBySubject[$subjectId] ?? $cs->semester_no);
            $categorized[$cat][] = [
                'curriculum_subject_id' => $cs->id,
                'subject_id' => $subjectId,
                'subject_code' => $cs->subject?->code,
                'subject_name' => $cs->subject?->name,
                'credit_hours' => $cs->credit_hours,
                'semester' => $plannedSem,
                'category' => $cat,
                'is_one_time_requirement' => $cs->is_one_time_requirement,
                'eligible' => $eligible,
                'reasons' => $reasons,
                'enrolment_status' => $enrolledThisTerm?->enrolment_status,
                'enrolment_id' => $enrolledThisTerm?->id,
                'in_this_term' => $plannedSem === $semesterNo,
            ];
        }

        $selected = $termEnrolments->map(function ($e) use ($curriculumSubjects) {
            $cs = $curriculumSubjects->firstWhere('subject_id', $e->subject_id);
            return [
                'enrolment_id' => $e->id,
                'subject_id' => $e->subject_id,
                'subject_code' => $e->subject?->code,
                'subject_name' => $e->subject?->name,
                'credit_hours' => $cs?->credit_hours ?? 0,
                'category' => $cs?->subjectCategory?->name,
                'enrolment_status' => $e->enrolment_status,
            ];
        })->values();

        $cfg = $this->modeConfig($student);

        return response()->json([
            'student' => $student,
            'context' => ['academic_session' => $academicSession, 'semester_no' => $semesterNo],
            'allowed_context' => ['academic_session' => $academicSession, 'semester_no' => $semesterNo],
            'study_mode' => $cfg['study_mode'],
            'allow_add_drop' => (bool)($allowed['semester']->allow_add_drop ?? true),
            'categories' => $categorized,
            'category_meta' => $categoryMeta,
            'selected' => $selected,
            'total_credit_hours' => $selected->sum('credit_hours'),
            'summary' => [
                'selected_count' => $selected->count(),
                'max_subjects_per_term' => $cfg['max_subjects_per_term'],
                'max_credits_per_term' => $cfg['max_credits_per_term'],
                'study_mode' => $cfg['study_mode'],
            ],
        ]);
    }

    public function add(Request $request)
    {
        $student = $this->student($request);
        $data = $request->validate([
            'subject_id' => ['required', 'exists:subjects,id'],
            'academic_session' => ['required', 'string'],
            'semester_no' => ['required', 'integer', 'min:1', 'max:20'],
        ]);
        $this->enforceContext($student, $data['academic_session'], (int)$data['semester_no']);
        $this->enforceAddDropOpen($student, $this->allowedContext($student));

        $cs = CurriculumSubject::with('subjectCategory', 'subject')
            ->where('curriculum_id', $student->curriculum_id)
            ->where('subject_id', $data['subject_id'])->first();
        if (!$cs) {
            return response()->json(['message' => "Subject is not in your programme/curriculum ({$student->programme?->code}).", 'errors' => ['subject_id' => ['Not eligible for your programme.']]], 422);
        }

        $history = StudentSubjectHistory::where('student_id', $student->id)->get();
        $passedOrExemptedIds = $history->whereIn('result_status', ['passed', 'exempted'])->pluck('subject_id');
        if ($passedOrExemptedIds->contains($data['subject_id'])) {
            return response()->json(['message' => 'Subject already completed/exempted.', 'errors' => ['subject_id' => ['Subject already completed or exempted.']]], 422);
        }

        $cfg = $this->modeConfig($student);
        $termCount = Enrolment::where('student_id', $student->id)
            ->where('academic_session', $data['academic_session'])
            ->where('semester_no', $data['semester_no'])->count();
        if ($termCount >= $cfg['max_subjects_per_term']) {
            $msg = $cfg['study_mode'] === 'part_time'
                ? 'Part-time enrolment limit reached: maximum 1 subject per term.'
                : 'Enrolment limit reached: maximum 2 subjects per term.';
            return response()->json(['message' => $msg, 'errors' => ['subject_id' => ['Maximum '.$cfg['max_subjects_per_term'].' subject(s) per term allowed.']]], 422);
        }

        $dup = Enrolment::where('student_id', $student->id)
            ->where('subject_id', $data['subject_id'])
            ->where('academic_session', $data['academic_session'])
            ->where('semester_no', $data['semester_no'])->exists();
        if ($dup) return response()->json(['message' => 'Subject already selected for this term.', 'errors' => ['subject_id' => ['Duplicate enrolment in same term.']]], 422);

        $anyEnrolment = Enrolment::where('student_id', $student->id)->where('subject_id', $data['subject_id'])->exists();
        if ($anyEnrolment) {
            return response()->json(['message' => 'Subject is already enrolled/selected in another term.', 'errors' => ['subject_id' => ['Subject already enrolled/selected in another term.']]], 422);
        }

        $prereqs = SubjectPrerequisite::where('curriculum_id', $student->curriculum_id)->where('subject_id', $data['subject_id'])->get();
        foreach ($prereqs as $p) {
            if (!$passedOrExemptedIds->contains($p->prerequisite_subject_id)) {
                $code = \App\Models\Subject::find($p->prerequisite_subject_id)?->code;
                return response()->json(['message' => 'Prerequisite not completed.', 'errors' => ['subject_id' => ['Missing prerequisite: '.($code ?? $p->prerequisite_subject_id)]]], 422);
            }
        }

        $catName = $cs->subjectCategory?->name;

        $sem = AcademicSemester::where('academic_session', $data['academic_session'])->where('semester_no', $data['semester_no'])->first();
        $enrolment = Enrolment::create([
            'student_id' => $student->id,
            'subject_id' => $data['subject_id'],
            'academic_semester_id' => $sem?->id,
            'enrolment_import_id' => null,
            'academic_session' => $data['academic_session'],
            'semester_no' => $data['semester_no'],
            'enrolment_status' => 'Selected',
            'source' => 'manual',
        ]);

        $this->syncStudyPlan($student->id, (int)$data['subject_id'], 'selected');

        return response()->json(['message' => 'Subject added to selection.', 'enrolment' => $enrolment->load('subject')], 201);
    }

    public function drop(Request $request)
    {
        $student = $this->student($request);
        $data = $request->validate([
            'subject_id' => ['required', 'exists:subjects,id'],
            'academic_session' => ['required', 'string'],
            'semester_no' => ['required', 'integer', 'min:1', 'max:20'],
        ]);
        $this->enforceContext($student, $data['academic_session'], (int)$data['semester_no']);
        $this->enforceAddDropOpen($student, $this->allowedContext($student));
        $deleted = Enrolment::where('student_id', $student->id)
            ->where('subject_id', $data['subject_id'])
            ->where('academic_session', $data['academic_session'])
            ->where('semester_no', $data['semester_no'])
            ->where('source', 'manual')
            ->delete();
        if (!$deleted) return response()->json(['message' => 'No manual selection found to drop for this subject/term.'], 422);
        $this->syncStudyPlan($student->id, (int)$data['subject_id'], 'planned');
        return response()->json(['message' => 'Subject removed from selection.']);
    }

    public function confirm(Request $request)
    {
        $student = $this->student($request);
        $data = $request->validate([
            'academic_session' => ['required', 'string'],
            'semester_no' => ['required', 'integer', 'min:1', 'max:20'],
        ]);
        $this->enforceContext($student, $data['academic_session'], (int)$data['semester_no']);
        $cfg = $this->modeConfig($student);

        $query = Enrolment::where('student_id', $student->id)
            ->where('academic_session', $data['academic_session'])
            ->where('semester_no', $data['semester_no'])
            ->where('source', 'manual');

        $selectedCount = (clone $query)->where('enrolment_status', 'Selected')->count();
        $enrolledCount = (clone $query)->where('enrolment_status', 'Enrolled')->count();

        if ($selectedCount <= 0) {
            return response()->json(['message' => 'No selected subjects to confirm for this term.'], 422);
        }

        if (($cfg['study_mode'] ?? 'full_time') === 'full_time' && ($selectedCount + $enrolledCount) < 2) {
            return response()->json([
                'message' => 'Full-time students must select 2 subjects before confirming enrolment.',
                'errors' => ['selection' => ['Please select 2 subjects for this term before confirming.']],
            ], 422);
        }
        if (($cfg['study_mode'] ?? 'full_time') === 'part_time' && ($selectedCount + $enrolledCount) < 1) {
            return response()->json([
                'message' => 'Part-time students must select 1 subject before confirming enrolment.',
                'errors' => ['selection' => ['Please select 1 subject for this term before confirming.']],
            ], 422);
        }

        $toConfirm = (clone $query)->where('enrolment_status', 'Selected')->pluck('subject_id');
        $updated = (clone $query)->where('enrolment_status', 'Selected')->update(['enrolment_status' => 'Enrolled']);
        foreach ($toConfirm as $sid) $this->syncStudyPlan($student->id, (int)$sid, 'enrolled');
        return response()->json(['message' => "Selection confirmed. {$updated} subject(s) enrolled.", 'enrolled_count' => $updated]);
    }

    private function syncStudyPlan(int $studentId, int $subjectId, string $status): void
    {
        $plans = StudyPlan::where('student_id', $studentId)->pluck('id');
        if ($plans->isEmpty()) return;
        // Do not override completed/exempted
        StudyPlanSubject::whereIn('study_plan_id', $plans)
            ->where('subject_id', $subjectId)
            ->whereNotIn('status', ['completed', 'exempted'])
            ->update(['status' => $status]);
    }
}
