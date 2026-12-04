<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Models\StudyPlan;
use App\Models\StudyPlanSubject;
use App\Models\Subject;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StudyPlanImportController extends Controller
{
    public function preview(Request $request)
    {
        $request->validate(['file' => ['required','file','mimes:xlsx,xls','max:20480']]);
        $parsed = $this->parse($request->file('file')->getRealPath());
        return response()->json($parsed);
    }

    public function import(Request $request)
    {
        $request->validate(['file' => ['required','file','mimes:xlsx,xls','max:20480']]);
        $parsed = $this->parse($request->file('file')->getRealPath());

        $createdPlans = 0; $createdSubjects = 0; $skipped = 0;
        DB::transaction(function () use ($parsed, &$createdPlans, &$createdSubjects, &$skipped) {
            foreach ($parsed['students'] as $s) {
                $student = Student::where('student_code', $s['matrix_no'])->first();
                if (!$student) { $skipped++; continue; }
                $plan = StudyPlan::firstOrCreate(
                    ['student_id' => $student->id],
                    ['generated_at' => now(), 'status' => 'active', 'generated_by' => null, 'notes' => 'Imported from study plan XLSX']
                );
                if ($plan->wasRecentlyCreated) $createdPlans++;
                foreach ($s['planned'] as $p) {
                    $subject = Subject::where('code', $p['code'])->first();
                    if (!$subject) { $skipped++; continue; }
                    $exists = StudyPlanSubject::where('study_plan_id', $plan->id)->where('subject_id', $subject->id)->exists();
                    if ($exists) continue;
                    StudyPlanSubject::create([
                        'study_plan_id' => $plan->id,
                        'subject_id' => $subject->id,
                        'planned_semester_no' => $p['semester_no'],
                        'status' => 'planned',
                        'source' => 'import',
                    ]);
                    $createdSubjects++;
                }
            }
        });

        return response()->json([
            'message' => "Imported {$createdPlans} study plans and {$createdSubjects} planned subjects. Skipped {$skipped} (student/subject not found).",
            'summary' => ['plans' => $createdPlans, 'subjects' => $createdSubjects, 'skipped' => $skipped],
        ]);
    }

    private function parse(string $path): array
    {
        $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path);
        $students = [];
        $unknownSubjects = [];
        foreach ($spreadsheet->getAllSheets() as $sheet) {
            $highestRow = $sheet->getHighestRow();
            // header row is row 4
            $headerRow = 4;
            $cols = [];
            $maxCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($sheet->getHighestColumn());
            for ($c = 1; $c <= $maxCol; $c++) {
                $col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c);
                $val = trim((string)$sheet->getCell($col . $headerRow)->getValue());
                if ($val !== '' && !in_array($val, ['No','Matriculation No.','Status','Intake'])) {
                    $cols[$c] = $val;
                }
            }
            for ($r = $headerRow + 1; $r <= $highestRow; $r++) {
                $matric = trim((string)$sheet->getCell('B' . $r)->getValue());
                if ($matric === '' || !preg_match('/^[A-Z]\d+$/i', $matric)) continue;
                if (!isset($students[$matric])) {
                    $students[$matric] = ['matrix_no' => $matric, 'planned' => []];
                }
                foreach ($cols as $c => $code) {
                    $col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c);
                    $cell = trim((string)$sheet->getCell($col . $r)->getValue());
                    if ($cell === '') continue;
                    // parse marker like 8/24 -> semester 8
                    $semNo = null;
                    if (preg_match('/^(\d+)/', $cell, $m)) $semNo = (int)$m[1];
                    $students[$matric]['planned'][] = ['code' => $code, 'marker' => $cell, 'semester_no' => $semNo];
                }
            }
        }
        // unique planned by code
        foreach ($students as &$s) {
            $seen = [];
            $uniq = [];
            foreach ($s['planned'] as $p) {
                if (isset($seen[$p['code']])) continue;
                $seen[$p['code']] = true;
                $uniq[] = $p;
            }
            $s['planned'] = $uniq;
        }
        unset($s);

        return [
            'sheets' => count($spreadsheet->getAllSheets()),
            'students' => array_values($students),
            'summary' => ['students' => count($students)],
        ];
    }
}
