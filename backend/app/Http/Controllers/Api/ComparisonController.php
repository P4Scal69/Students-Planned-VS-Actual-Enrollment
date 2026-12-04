<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicSemester;
use App\Models\Enrolment;
use App\Models\Student;
use App\Models\StudentSubjectHistory;
use App\Models\StudyPlan;
use Illuminate\Http\Request;

class ComparisonController extends Controller
{
    public function options()
    {
        return response()->json([
            'students' => Student::with(['programme:id,code,name', 'curriculum:id,code,version'])
                ->orderBy('student_code')->get(['id','student_code','full_name','programme_id','curriculum_id','intake','current_semester']),
            'semesters' => AcademicSemester::orderByDesc('academic_session')->orderBy('semester_no')->get(['id','academic_session','semester_no','label']),
            'default_semester' => AcademicSemester::orderByDesc('academic_session')->orderByDesc('semester_no')->first(['id','academic_session','semester_no','label']),
        ]);
    }

    public function show(Request $request, Student $student)
    {
        $student->load(['programme:id,code,name', 'curriculum:id,code,version']);
        $default = AcademicSemester::orderByDesc('academic_session')->orderByDesc('semester_no')->first();
        $academicSession = $request->query('academic_session');
        $semesterNo = $request->filled('semester_no') ? (int) $request->query('semester_no') : null;
        if (!$academicSession && !$semesterNo && $default) {
            $academicSession = $default->academic_session;
            $semesterNo = $default->semester_no;
        }

        $plan = StudyPlan::with([
            'curriculum:id,code,version',
            'studyPlanSubjects.subject:id,code,name',
            'studyPlanSubjects.subjectCategory:id,code,name',
            'studyPlanSubjects.academicSemester:id,academic_session,semester_no,label',
        ])->where('student_id', $student->id)->latest()->first();

        $history = StudentSubjectHistory::with('subject:id,code,name')
            ->where('student_id', $student->id)->get();
        $historyBySubject = $history->groupBy('subject_id');

        $enrolmentsQuery = Enrolment::with(['subject:id,code,name', 'academicSemester:id,academic_session,semester_no,label'])
            ->where('student_id', $student->id);
        if ($academicSession) $enrolmentsQuery->where('academic_session', $academicSession);
        if ($semesterNo) $enrolmentsQuery->where('semester_no', $semesterNo);
        $enrolments = $enrolmentsQuery->get();
        $enrolmentsBySubject = $enrolments->groupBy('subject_id');

        $plannedSubjects = collect($plan?->studyPlanSubjects ?? []);
        if ($semesterNo) $plannedSubjects = $plannedSubjects->where('planned_semester_no', $semesterNo);
        $plannedSubjects = $plannedSubjects->values();

        $rows = [];
        $matchedActualSubjectIds = [];
        foreach ($plannedSubjects as $ps) {
            $subjectId = $ps->subject_id;
            $actual = $enrolmentsBySubject->get($subjectId, collect())->first();
            $hist = $historyBySubject->get($subjectId, collect())->sortByDesc('id')->first();
            $actualStatus = $actual?->enrolment_status;
            $actualSession = $actual?->academic_session;
            $actualSem = $actual?->semester_no;
            $histStatus = $hist?->result_status;
            $deviation = $this->deviation($ps->status, $actualStatus, $histStatus, $actual !== null, $ps->planned_semester_no, $actualSem);
            if ($actual) $matchedActualSubjectIds[$subjectId] = true;

            $rows[] = [
                'type' => 'planned',
                'subject_id' => $subjectId,
                'subject_code' => $ps->subject?->code,
                'subject_name' => $ps->subject?->name,
                'category' => $ps->subjectCategory?->name,
                'planned_semester_no' => $ps->planned_semester_no,
                'planned_status' => $ps->status,
                'credit_hours' => $ps->credit_hours,
                'actual_status' => $actualStatus,
                'actual_session' => $actualSession,
                'actual_semester_no' => $actualSem,
                'actual_source' => $actual?->source,
                'history_status' => $histStatus,
                'history_grade' => $hist?->grade,
                'deviation' => $deviation['label'],
                'deviation_type' => $deviation['type'],
                'note' => $deviation['note'],
            ];
        }

        // Extra actual enrolments not in planned set for selected context
        foreach ($enrolments as $e) {
            $sid = $e->subject_id;
            $isPlannedInContext = $plannedSubjects->contains(fn ($ps) => $ps->subject_id === $sid);
            if ($isPlannedInContext) continue;
            $hist = $historyBySubject->get($sid, collect())->sortByDesc('id')->first();
            $rows[] = [
                'type' => 'extra',
                'subject_id' => $sid,
                'subject_code' => $e->subject?->code,
                'subject_name' => $e->subject?->name,
                'category' => null,
                'planned_semester_no' => null,
                'planned_status' => null,
                'credit_hours' => null,
                'actual_status' => $e->enrolment_status,
                'actual_session' => $e->academic_session,
                'actual_semester_no' => $e->semester_no,
                'actual_source' => $e->source,
                'history_status' => $hist?->result_status,
                'history_grade' => $hist?->grade,
                'deviation' => 'Unplanned enrolment',
                'deviation_type' => 'extra',
                'note' => 'Actual enrolment exists but subject is not in the study plan for the selected context.',
            ];
        }

        usort($rows, function ($a, $b) {
            if (($a['type'] === 'planned') !== ($b['type'] === 'planned')) {
                return $a['type'] === 'planned' ? -1 : 1;
            }
            if ($a['type'] === 'planned') {
                $sa = $a['planned_semester_no'] ?? 999;
                $sb = $b['planned_semester_no'] ?? 999;
                if ($sa !== $sb) return $sa <=> $sb;
            } else {
                $sa = $a['actual_semester_no'] ?? 999;
                $sb = $b['actual_semester_no'] ?? 999;
                if ($sa !== $sb) return $sa <=> $sb;
            }
            return strcmp($a['subject_code'] ?? '', $b['subject_code'] ?? '');
        });

        $summary = [
            'planned' => $plannedSubjects->count(),
            'matched' => collect($rows)->where('type', 'planned')->whereIn('deviation_type', ['on_track','completed'])->count(),
            'deviations' => collect($rows)->whereNotIn('deviation_type', ['on_track','completed','none'])->count(),
            'extra_actual' => collect($rows)->where('type', 'extra')->count(),
            'missing_actual' => collect($rows)->where('deviation_type', 'missing')->count(),
            'completed' => collect($rows)->where('deviation_type', 'completed')->count(),
        ];

        return response()->json([
            'student' => $student,
            'plan' => $plan ? ['id'=>$plan->id,'status'=>$plan->status,'generated_at'=>$plan->generated_at,'curriculum'=>$plan->curriculum] : null,
            'context' => ['academic_session' => $academicSession, 'semester_no' => $semesterNo],
            'rows' => $rows,
            'summary' => $summary,
        ]);
    }

    private function deviation(?string $plannedStatus, ?string $actualStatus, ?string $historyStatus, bool $hasActual, ?int $plannedSemester = null, ?int $actualSemester = null): array
    {
        if (in_array($historyStatus, ['passed','exempted'], true) || $plannedStatus === 'completed' || $plannedStatus === 'exempted') {
            return ['label' => 'Completed/Exempted', 'type' => 'completed', 'note' => 'Requirement satisfied in history or plan.'];
        }
        if ($hasActual && in_array($actualStatus, ['Selected','Enrolled'], true)) {
            if ($plannedSemester && $actualSemester && (int)$plannedSemester !== (int)$actualSemester) {
                $direction = $actualSemester < $plannedSemester ? 'ahead of plan' : 'later than planned';
                return [
                    'label' => 'Out of sequence',
                    'type' => 'out_of_sequence',
                    'note' => "Enrolled in semester {$actualSemester} but planned for semester {$plannedSemester} ({$direction}).",
                ];
            }
            return ['label' => 'On track', 'type' => 'on_track', 'note' => 'Actual enrolment matches planned subject.'];
        }
        if ($hasActual && $actualStatus === 'Dropped') {
            return ['label' => 'Dropped', 'type' => 'dropped', 'note' => 'Planned subject was dropped in actual records.'];
        }
        if ($plannedStatus === 'outstanding' || $plannedStatus === 'repeated' || $historyStatus === 'failed') {
            return ['label' => 'Outstanding/Repeat', 'type' => 'outstanding', 'note' => 'Subject requires attention (outstanding/repeat/failed).'];
        }
        if (!$hasActual) {
            return ['label' => 'Missing enrolment', 'type' => 'missing', 'note' => 'Planned subject has no actual enrolment in selected context.'];
        }
        return ['label' => 'Review', 'type' => 'review', 'note' => 'Review planned vs actual status.'];
    }
}
