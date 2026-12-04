<?php

namespace App\Services;

use App\Models\StudyPlan;
use App\Models\StudyPlanSubject;

class StudyPlanRestructureService
{
    public static function subjectsPerTerm(string $mode): int
    {
        return $mode === 'part_time' ? 1 : 2;
    }

    public static function restructureActivePlanForStudent(int $studentId, string $mode): ?StudyPlan
    {
        $perTerm = self::subjectsPerTerm($mode);
        $plan = StudyPlan::with(['studyPlanSubjects'])
            ->where('student_id', $studentId)
            ->latest()
            ->first();
        if (!$plan) return null;

        $subjects = $plan->studyPlanSubjects->sortBy([
            ['planned_semester_no', 'asc'],
            ['id', 'asc'],
        ])->values();

        $fixedStatuses = ['completed', 'exempted', 'enrolled', 'selected'];
        $fixed = $subjects->filter(fn($s) => in_array($s->status, $fixedStatuses, true))->values();
        $flex = $subjects->reject(fn($s) => in_array($s->status, $fixedStatuses, true))->values();

        $semesterItems = [];
        foreach ($fixed as $s) {
            $sem = max(1, (int)$s->planned_semester_no);
            $semesterItems[$sem][] = $s;
        }

        // distribute flexible subjects into earliest semesters with capacity
        $sem = 1;
        foreach ($flex as $s) {
            while (true) {
                if (!isset($semesterItems[$sem])) $semesterItems[$sem] = [];
                $count = count($semesterItems[$sem]);
                if ($count < $perTerm) {
                    $semesterItems[$sem][] = $s;
                    break;
                }
                $sem++;
            }
        }

        ksort($semesterItems);
        $maxSem = empty($semesterItems) ? 0 : max(array_keys($semesterItems));
        for ($i = 1; $i <= $maxSem; $i++) {
            if (!isset($semesterItems[$i])) $semesterItems[$i] = [];
        }
        ksort($semesterItems);

        foreach ($semesterItems as $semNo => $items) {
            foreach ($items as $item) {
                if ((int)$item->planned_semester_no !== (int)$semNo) {
                    $item->planned_semester_no = (int)$semNo;
                }
                $item->save();
            }
        }

        $plan->notes = trim(($plan->notes ? $plan->notes.' ' : '') . '[Restructured for '.$mode.' mode '.now()->toDateTimeString().']');
        $plan->save();

        return $plan->fresh(['studyPlanSubjects.subject','studyPlanSubjects.subjectCategory']);
    }
}
