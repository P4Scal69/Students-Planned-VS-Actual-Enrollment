<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicSemester;
use App\Models\CurriculumSubject;
use App\Models\Enrolment;
use App\Models\Student;
use App\Models\StudentSubjectHistory;
use App\Models\SubjectPrerequisite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EnrolmentController extends Controller
{
    public function options()
    {
        return response()->json([
            'students' => Student::with(['programme:id,code,name', 'curriculum:id,code,version'])
                ->orderBy('student_code')->get(['id', 'student_code', 'full_name', 'programme_id', 'curriculum_id', 'current_semester']),
            'semesters' => AcademicSemester::orderByDesc('academic_session')->orderBy('semester_no')->get(),
            'default_semester' => AcademicSemester::orderByDesc('academic_session')->orderByDesc('semester_no')->first(),
        ]);
    }

    public function show(Request $request, Student $student)
    {
        $student->load(['programme', 'curriculum']);
        $default = AcademicSemester::orderByDesc('academic_session')->orderByDesc('semester_no')->first();
        $academicSession = $request->query('academic_session', $default?->academic_session);
        $semesterNo = (int) $request->query('semester_no', $default?->semester_no ?? $student->current_semester ?? 1);

        $curriculumSubjects = CurriculumSubject::with(['subject:id,code,name,status', 'subjectCategory:id,code,name'])
            ->where('curriculum_id', $student->curriculum_id)
            ->orderBy('semester_no')->orderBy('sort_order')->get();

        $history = StudentSubjectHistory::where('student_id', $student->id)->get();
        $passedOrExemptedIds = $history->whereIn('result_status', ['passed', 'exempted'])->pluck('subject_id')->unique()->values();
        $attemptedIds = $history->pluck('subject_id')->unique()->values();

        $termEnrolments = Enrolment::with('subject:id,code,name')
            ->where('student_id', $student->id)
            ->where('academic_session', $academicSession)
            ->where('semester_no', $semesterNo)
            ->get();

        $allEnrolments = Enrolment::where('student_id', $student->id)->get();
        $prereqs = SubjectPrerequisite::where('curriculum_id', $student->curriculum_id)->get()->groupBy('subject_id');

        $categorized = [];
        foreach ($curriculumSubjects as $cs) {
            $cat = $cs->subjectCategory?->name ?? 'Other';
            if (!isset($categorized[$cat])) $categorized[$cat] = [];
            $subjectId = $cs->subject_id;
            $reasons = [];
            $eligible = true;

            $enrolledThisTerm = $termEnrolments->firstWhere('subject_id', $subjectId);
            $alreadyPassed = $passedOrExemptedIds->contains($subjectId);

            if ($cs->subject?->status !== 'active') { $eligible = false; $reasons[] = 'Subject is inactive.'; }
            if ($enrolledThisTerm) { $eligible = false; $reasons[] = 'Already selected/enrolled for this semester.'; }
            if ($alreadyPassed) { $eligible = false; $reasons[] = 'Subject already completed/exempted.'; }

            // prerequisites: all required must be passed/exempted
            $reqs = $prereqs->get($subjectId, collect());
            $missingPrereqs = $reqs->filter(fn ($p) => !$passedOrExemptedIds->contains($p->prerequisite_subject_id));
            if ($missingPrereqs->isNotEmpty()) {
                $eligible = false;
                $codes = $missingPrereqs->map(fn ($p) => \App\Models\Subject::find($p->prerequisite_subject_id)?->code)->filter()->implode(', ');
                $reasons[] = 'Prerequisite not completed: '.($codes ?: 'required subject(s)');
            }

            // category rule notes (all are curriculum-assigned here, so programme/curriculum eligibility satisfied)
            $ruleNote = match ($cat) {
                'Programme Core' => 'Programme core subject in assigned curriculum.',
                'MPU' => 'MPU subject for assigned curriculum.',
                'English Core' => 'English subject required by curriculum.',
                'Elective' => 'Approved elective for assigned programme/curriculum.',
                default => 'Curriculum subject.',
            };

            $categorized[$cat][] = [
                'curriculum_subject_id' => $cs->id,
                'subject_id' => $subjectId,
                'subject_code' => $cs->subject?->code,
                'subject_name' => $cs->subject?->name,
                'credit_hours' => $cs->credit_hours,
                'semester' => $cs->semester_no,
                'category' => $cat,
                'is_compulsory' => $cs->is_compulsory,
                'is_elective' => $cs->is_elective,
                'is_one_time_requirement' => $cs->is_one_time_requirement,
                'eligible' => $eligible,
                'reasons' => $reasons,
                'rule_note' => $ruleNote,
                'enrolment_status' => $enrolledThisTerm?->enrolment_status,
                'enrolment_id' => $enrolledThisTerm?->id,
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

        return response()->json([
            'student' => $student,
            'context' => ['academic_session' => $academicSession, 'semester_no' => $semesterNo],
            'categories' => $categorized,
            'selected' => $selected,
            'total_credit_hours' => $selected->sum('credit_hours'),
            'summary' => [
                'total_available' => $curriculumSubjects->count(),
                'selected_count' => $selected->count(),
            ],
        ]);
    }

    public function add(Request $request, Student $student)
    {
        $data = $request->validate([
            'subject_id' => ['required', 'exists:subjects,id'],
            'academic_session' => ['required', 'string'],
            'semester_no' => ['required', 'integer', 'min:1', 'max:20'],
        ]);

        $cs = CurriculumSubject::with('subjectCategory', 'subject')
            ->where('curriculum_id', $student->curriculum_id)
            ->where('subject_id', $data['subject_id'])->first();
        if (!$cs) {
            return response()->json(['message' => 'Subject is not in the student\'s assigned programme/curriculum.', 'errors' => ['subject_id' => ['Not eligible for this student.']]], 422);
        }

        $history = StudentSubjectHistory::where('student_id', $student->id)->get();
        $passedOrExemptedIds = $history->whereIn('result_status', ['passed', 'exempted'])->pluck('subject_id');
        if ($passedOrExemptedIds->contains($data['subject_id'])) {
            return response()->json(['message' => 'Cannot enrol in a subject already completed/exempted.', 'errors' => ['subject_id' => ['Subject already completed or exempted.']]], 422);
        }

        $dup = Enrolment::where('student_id', $student->id)
            ->where('subject_id', $data['subject_id'])
            ->where('academic_session', $data['academic_session'])
            ->where('semester_no', $data['semester_no'])->exists();
        if ($dup) {
            return response()->json(['message' => 'Duplicate enrolment: subject already selected for this semester.', 'errors' => ['subject_id' => ['Duplicate enrolment in same semester.']]], 422);
        }

        // prerequisites
        $prereqs = SubjectPrerequisite::where('curriculum_id', $student->curriculum_id)->where('subject_id', $data['subject_id'])->get();
        foreach ($prereqs as $p) {
            if (!$passedOrExemptedIds->contains($p->prerequisite_subject_id)) {
                $code = \App\Models\Subject::find($p->prerequisite_subject_id)?->code;
                return response()->json(['message' => 'Prerequisite not completed.', 'errors' => ['subject_id' => ['Missing prerequisite: '.($code ?? $p->prerequisite_subject_id)]]], 422);
            }
        }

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

        return response()->json(['message' => 'Subject added to selection.', 'enrolment' => $enrolment->load('subject')], 201);
    }

    public function drop(Request $request, Student $student)
    {
        $data = $request->validate([
            'subject_id' => ['required', 'exists:subjects,id'],
            'academic_session' => ['required', 'string'],
            'semester_no' => ['required', 'integer', 'min:1', 'max:20'],
        ]);

        $deleted = Enrolment::where('student_id', $student->id)
            ->where('subject_id', $data['subject_id'])
            ->where('academic_session', $data['academic_session'])
            ->where('semester_no', $data['semester_no'])
            ->where('source', 'manual')
            ->delete();

        if (!$deleted) {
            return response()->json(['message' => 'No manual enrolment found to drop for this subject/semester.'], 422);
        }
        return response()->json(['message' => 'Subject removed from selection.']);
    }

    public function confirm(Request $request, Student $student)
    {
        $data = $request->validate([
            'academic_session' => ['required', 'string'],
            'semester_no' => ['required', 'integer', 'min:1', 'max:20'],
        ]);

        $updated = Enrolment::where('student_id', $student->id)
            ->where('academic_session', $data['academic_session'])
            ->where('semester_no', $data['semester_no'])
            ->where('source', 'manual')
            ->where('enrolment_status', 'Selected')
            ->update(['enrolment_status' => 'Enrolled']);

        return response()->json(['message' => "Selection confirmed. {$updated} subject(s) enrolled.", 'enrolled_count' => $updated]);
    }
}
