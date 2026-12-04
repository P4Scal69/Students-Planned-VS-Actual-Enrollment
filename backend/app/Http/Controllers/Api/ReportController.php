<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicSemester;
use App\Models\CurriculumSubject;
use App\Models\Enrolment;
use App\Models\Programme;
use App\Models\Student;
use App\Models\StudentSubjectHistory;
use App\Models\StudyPlan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportController extends Controller
{
    public function studentOptions()
    {
        return response()->json([
            'students' => Student::with(['programme:id,code,name', 'curriculum:id,code,version'])
                ->orderBy('student_code')->get(['id','student_code','full_name','programme_id','curriculum_id','intake','current_semester','academic_status']),
            'semesters' => AcademicSemester::orderByDesc('academic_session')->orderBy('semester_no')->get(['id','academic_session','semester_no','label']),
        ]);
    }

    public function studentReport(Request $request, Student $student)
    {
        $student->load(['programme:id,code,name', 'curriculum:id,code,version']);
        $plan = StudyPlan::with([
            'curriculum:id,code,version',
            'studyPlanSubjects.subject:id,code,name',
            'studyPlanSubjects.subjectCategory:id,code,name',
        ])->where('student_id', $student->id)->latest()->first();

        $history = StudentSubjectHistory::with(['subject:id,code,name', 'academicSemester:id,academic_session,semester_no,label'])
            ->where('student_id', $student->id)->orderByDesc('id')->get();
        $enrolments = Enrolment::with(['subject:id,code,name'])
            ->where('student_id', $student->id)->orderByDesc('id')->get();

        $planned = collect($plan?->studyPlanSubjects ?? []);
        $completedIds = $history->whereIn('result_status', ['passed','exempted'])->pluck('subject_id')->unique();
        $outstanding = $planned->filter(fn($s) => !in_array($s->status, ['completed','exempted'], true) && !$completedIds->contains($s->subject_id))->values();
        $completed = $planned->filter(fn($s) => in_array($s->status, ['completed','exempted'], true) || $completedIds->contains($s->subject_id))->values();

        $bySemester = $planned->groupBy('planned_semester_no')->map(function ($items, $sem) use ($completedIds) {
            $total = $items->count();
            $done = $items->filter(fn($s) => in_array($s->status, ['completed','exempted'], true) || $completedIds->contains($s->subject_id))->count();
            return ['semester' => (int)$sem, 'planned' => $total, 'completed' => $done, 'outstanding' => max(0, $total - $done)];
        })->sortBy('semester')->values();

        $creditsEarned = (int) $history->whereIn('result_status', ['passed','exempted'])->sum('credit_hours_earned');
        $summary = [
            'planned_subjects' => $planned->count(),
            'completed_subjects' => $completed->count(),
            'outstanding_subjects' => $outstanding->count(),
            'credits_earned' => $creditsEarned,
            'total_enrolments' => $enrolments->count(),
            'deviations_hint' => max(0, $outstanding->count()),
        ];

        return response()->json([
            'student' => $student,
            'plan' => $plan ? ['id'=>$plan->id,'status'=>$plan->status,'generated_at'=>$plan->generated_at,'curriculum'=>$plan->curriculum] : null,
            'summary' => $summary,
            'semester_progress' => $bySemester,
            'planned_subjects' => $planned->map(fn($s)=>[
                'subject_code'=>$s->subject?->code,'subject_name'=>$s->subject?->name,'category'=>$s->subjectCategory?->name,
                'planned_semester_no'=>$s->planned_semester_no,'credit_hours'=>$s->credit_hours,'status'=>$s->status,
            ])->values(),
            'completed_history' => $history->whereIn('result_status',['passed','exempted'])->values()->map(fn($h)=>[
                'subject_code'=>$h->subject?->code,'subject_name'=>$h->subject?->name,'grade'=>$h->grade,
                'result_status'=>$h->result_status,'credits'=>$h->credit_hours_earned,'semester'=>$h->academicSemester?->label,
            ])->values(),
            'outstanding_subjects' => $outstanding->map(fn($s)=>[
                'subject_code'=>$s->subject?->code,'subject_name'=>$s->subject?->name,'category'=>$s->subjectCategory?->name,
                'planned_semester_no'=>$s->planned_semester_no,'credit_hours'=>$s->credit_hours,'status'=>$s->status,
            ])->values(),
            'enrolments' => $enrolments->take(50)->map(fn($e)=>[
                'subject_code'=>$e->subject?->code,'subject_name'=>$e->subject?->name,'academic_session'=>$e->academic_session,
                'semester_no'=>$e->semester_no,'status'=>$e->enrolment_status,'source'=>$e->source,
            ])->values(),
        ]);
    }

    public function programmeOptions()
    {
        return response()->json([
            'programmes' => Programme::orderBy('name')->get(['id','code','name','level']),
            'intakes' => Student::select('intake')->whereNotNull('intake')->distinct()->orderBy('intake')->pluck('intake'),
            'semesters' => AcademicSemester::orderByDesc('academic_session')->orderBy('semester_no')->get(['id','academic_session','semester_no','label']),
        ]);
    }

    public function programmeReport(Request $request)
    {
        $programmeId = $request->query('programme_id');
        $intake = $request->query('intake');
        $session = $request->query('academic_session');
        $semesterNo = $request->query('semester_no');

        $studentsQuery = Student::query()->with('programme:id,code,name');
        if ($programmeId) $studentsQuery->where('programme_id', $programmeId);
        if ($intake) $studentsQuery->where('intake', $intake);
        $students = $studentsQuery->get();
        $studentIds = $students->pluck('id');

        $enrolments = Enrolment::with(['student.programme:id,code,name','subject:id,code,name'])
            ->whereIn('student_id', $studentIds);
        if ($session) $enrolments->where('academic_session', $session);
        if ($semesterNo) $enrolments->where('semester_no', $semesterNo);
        $enrolments = $enrolments->get();

        $statusCounts = $enrolments->groupBy('enrolment_status')->map->count();
        $byProgramme = $students->groupBy(fn($s)=>$s->programme?->code ?? 'N/A')->map(function($group,$code){
            $ids = $group->pluck('id');
            return [
                'programme'=>$code,
                'students'=>$group->count(),
                'active'=>$group->where('academic_status','active')->count(),
                'enrolments'=>Enrolment::whereIn('student_id',$ids)->count(),
            ];
        })->values();

        $subjectDemand = $enrolments->groupBy('subject_id')->map(function($group){
            $e = $group->first();
            return ['code'=>$e->subject?->code,'name'=>$e->subject?->name,'count'=>$group->count()];
        })->sortByDesc('count')->take(10)->values();

        $bySemester = Enrolment::whereIn('student_id',$studentIds)
            ->select('academic_session','semester_no', DB::raw('count(*) as total'))
            ->groupBy('academic_session','semester_no')->orderBy('academic_session')->orderBy('semester_no')->get();

        $plannedTotal = DB::table('study_plan_subjects as sps')
            ->join('study_plans as sp','sp.id','=','sps.study_plan_id')
            ->whereIn('sp.student_id',$studentIds)->where('sp.status','active')->count();
        $actualTotal = Enrolment::whereIn('student_id',$studentIds)->count();

        $studentsWithIssues = $students->map(function($s){
            $plan = StudyPlan::where('student_id',$s->id)->latest()->with('studyPlanSubjects')->first();
            $plannedIds = collect($plan?->studyPlanSubjects ?? [])->pluck('subject_id')->unique();
            $completedIds = StudentSubjectHistory::where('student_id',$s->id)->whereIn('result_status',['passed','exempted'])->pluck('subject_id')->unique();
            $actualIds = Enrolment::where('student_id',$s->id)->pluck('subject_id')->unique();
            $missing = $plannedIds->diff($completedIds)->diff($actualIds)->count();
            return ['student_code'=>$s->student_code,'full_name'=>$s->full_name,'programme'=>$s->programme?->code,'intake'=>$s->intake,'outstanding'=>$missing];
        })->filter(fn($r)=>$r['outstanding']>0)->sortByDesc('outstanding')->take(10)->values();

        return response()->json([
            'filters_applied' => ['programme_id'=>$programmeId,'intake'=>$intake,'academic_session'=>$session,'semester_no'=>$semesterNo],
            'summary' => [
                'students' => $students->count(),
                'active_students' => $students->where('academic_status','active')->count(),
                'total_enrolments' => $enrolments->count(),
                'planned_subjects' => $plannedTotal,
                'actual_subjects' => $actualTotal,
                'students_with_outstanding' => $studentsWithIssues->count(),
            ],
            'charts' => [
                'enrolment_status' => $statusCounts->map(fn($v,$k)=>['status'=>$k,'total'=>$v])->values(),
                'by_programme' => $byProgramme,
                'subject_demand' => $subjectDemand,
                'by_semester' => $bySemester,
                'planned_vs_actual' => ['planned'=>$plannedTotal,'actual'=>$actualTotal],
            ],
            'students_with_outstanding' => $studentsWithIssues,
        ]);
    }

    public function studentSelfReport(Request $request)
    {
        $user = $request->user()->load('student');
        $student = $user?->student;
        if (!$student) return response()->json(['message' => 'No student profile linked to this account.'], 404);
        return $this->studentReport($request, $student);
    }
}
