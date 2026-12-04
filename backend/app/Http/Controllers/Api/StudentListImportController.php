<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicSemester;
use App\Models\Curriculum;
use App\Models\Programme;
use App\Models\Role;
use App\Models\Student;
use App\Models\StudyPlan;
use App\Models\StudyPlanSubject;
use App\Models\StudentSubjectHistory;
use App\Models\CurriculumSubject;
use App\Models\Subject;
use App\Models\User;
use App\Services\StudyPlanRestructureService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class StudentListImportController extends Controller
{
    public function options()
    {
        return response()->json([
            'programmes' => Programme::with(['curriculums' => fn($q) => $q->where('status','active')->orderByDesc('version')])
                ->where('status','active')->orderBy('name')->get(['id','code','name','level']),
            'sessions' => AcademicSemester::select('academic_session')->distinct()->orderByDesc('academic_session')->pluck('academic_session'),
        ]);
    }

    public function template()
    {
        $csv = "No.,Student Name,,Matrix. No.,,Seq. YOS,Seq. Sem,Course / Section\n";
        $csv .= "1,STUDENT NAME EXAMPLE,,I24000001,,1,1,ABC1101E,10T1,,DEF1102E,10T1\n";
        return response($csv, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="student_list_template.csv"',
        ]);
    }

    public function preview(Request $request)
    {
        $request->validate(['file' => ['required','file','mimes:csv,txt','max:10240']]);
        $parsed = $this->parseReport($request->file('file')->getRealPath());
        if (!empty($parsed['fatal_error'])) {
            return response()->json($parsed, 422);
        }

        $rows = $parsed['students'];
        $existingCodes = Student::whereIn('student_code', collect($rows)->pluck('matrix_no')->filter()->all())->pluck('student_code')->flip();
        foreach ($rows as &$r) {
            $r['already_exists'] = isset($existingCodes[$r['matrix_no'] ?? '']);
        }
        unset($r);

        return response()->json([
            'meta' => $parsed['meta'] + ['rows_detected' => count($rows)],
            'students' => array_values($rows),
            'summary' => [
                'total' => count($rows),
                'existing' => collect($rows)->where('already_exists', true)->count(),
                'new' => collect($rows)->where('already_exists', false)->count(),
            ],
        ]);
    }

    public function import(Request $request)
    {
        $data = $request->validate([
            'file' => ['required','file','mimes:csv,txt','max:10240'],
            'programme_id' => ['required','exists:programmes,id'],
            'intake' => ['nullable','string','max:50'],
            'study_mode' => ['nullable', Rule::in(['full_time','part_time'])],
            'academic_status' => ['nullable','string','max:50'],
            'use_report_session_as_intake' => ['nullable','boolean'],
            'skip_existing' => ['nullable','boolean'],
        ]);

        $programme = Programme::find($data['programme_id']);
        $curriculum = Curriculum::where('programme_id', $programme->id)->where('status','active')->orderByDesc('version')->first();
        if (!$curriculum) {
            return response()->json(['message' => 'No active curriculum found for selected programme.', 'errors' => ['programme_id' => ['Programme has no active curriculum.']]], 422);
        }

        $parsed = $this->parseReport($request->file('file')->getRealPath());
        if (!empty($parsed['fatal_error'])) {
            return response()->json(['message' => $parsed['fatal_error']], 422);
        }

        $intake = $data['intake'] ?? null;
        if (!$intake && $request->boolean('use_report_session_as_intake', true)) {
            $intake = $parsed['meta']['session'] ?? null; // e.g. OCT2026
        }
        $studyMode = $data['study_mode'] ?? 'full_time';
        $academicStatus = $data['academic_status'] ?? 'active';
        $skipExisting = $request->boolean('skip_existing', true);

        $studentRole = Role::where('name','student')->first();
        if (!$studentRole) return response()->json(['message' => 'Student role is not configured.'], 422);

        $created = 0; $skipped = 0; $errors = [];
        DB::transaction(function () use ($parsed,$programme,$curriculum,$intake,$studyMode,$academicStatus,$skipExisting,$studentRole,$request,&$created,&$skipped,&$errors) {
            foreach ($parsed['students'] as $idx => $r) {
                $matrix = $r['matrix_no'];
                $name = trim($r['full_name']);
                if (!$matrix || !$name) { $errors[] = ['row'=>$idx+1,'matrix_no'=>$matrix,'error'=>'Missing matrix or name']; continue; }
                if (Student::where('student_code',$matrix)->exists()) {
                    if ($skipExisting) { $skipped++; continue; }
                    $errors[] = ['row'=>$idx+1,'matrix_no'=>$matrix,'error'=>'Student already exists'];
                    continue;
                }

                $emailLocal = strtolower(preg_replace('/[^a-z0-9]+/','', $matrix));
                $email = $emailLocal . '@newinti.edu.my';
                $suffix = 1;
                while (User::where('email',$email)->exists()) { $suffix++; $email = $emailLocal.$suffix.'@newinti.edu.my'; }

                $user = User::create([
                    'role_id' => $studentRole->id,
                    'name' => $name,
                    'email' => $email,
                    'password' => Hash::make('password'),
                    'status' => 'active',
                ]);

                $student = Student::create([
                    'user_id' => $user->id,
                    'student_code' => $matrix,
                    'full_name' => $name,
                    'email' => $email,
                    'contact_number' => null,
                    'programme_id' => $programme->id,
                    'intake' => $intake,
                    'curriculum_id' => $curriculum->id,
                    'current_semester' => max(1, (int)($r['seq_sem'] ?: $r['yos'] ?: 1)),
                    'study_mode' => $studyMode,
                    'academic_status' => $academicStatus,
                    'admission_date' => null,
                ]);

                // auto-generate study plan from active curriculum
                $plan = StudyPlan::create([
                    'student_id' => $student->id,
                    'curriculum_id' => $curriculum->id,
                    'generated_at' => now(),
                    'status' => 'active',
                    'generated_by' => $request->user()?->id,
                    'notes' => 'Auto-generated on student list import (' . ($parsed['meta']['session'] ?? 'report') . ')',
                ]);
                $rows = CurriculumSubject::where('curriculum_id', $curriculum->id)->get();
                foreach ($rows as $row) {
                    StudyPlanSubject::create([
                        'study_plan_id' => $plan->id,
                        'subject_id' => $row->subject_id,
                        'planned_semester_no' => $row->semester_no,
                        'subject_category_id' => $row->subject_category_id,
                        'credit_hours' => $row->credit_hours,
                        'status' => 'planned',
                        'source' => 'generated',
                    ]);
                }
                StudyPlanRestructureService::restructureActivePlanForStudent($student->id, $studyMode);
                $created++;
            }
        });

        return response()->json([
            'message' => "Student list import completed. {$created} student(s) created, {$skipped} skipped.",
            'summary' => ['created' => $created, 'skipped' => $skipped, 'errors' => count($errors)],
            'errors' => array_slice($errors, 0, 100),
            'meta' => $parsed['meta'],
        ], 201);
    }

    private function resolveProgramme(?string $programText, $programmeId = null): ?Programme
    {
        if ($programmeId) return Programme::with(['curriculums' => fn($q)=>$q->where('status','active')->orderByDesc('version')])->find($programmeId);
        if (!$programText) return null;
        $t = strtoupper(trim($programText));
        // try direct matches
        $p = Programme::where('status','active')->get()->first(function($p) use ($t) {
            $name = strtoupper($p->name); $code = strtoupper($p->code);
            return str_contains($t,$code) || str_contains($name,$t) || str_contains($t,strtoupper(preg_replace('/\s*\(.*\)$/','',$p->name))) || str_contains($t,'DIPLOMA IN BUSINESS') && str_contains($code,'DIB');
        });
        if ($p) $p->load(['curriculums' => fn($q)=>$q->where('status','active')->orderByDesc('version')]);
        return $p;
    }

    private function parseReport(string $path): array
    {
        $handle = fopen($path, 'r');
        if (!$handle) return ['fatal_error' => 'Unable to read CSV file.', 'meta' => [], 'students' => []];
        $rows = [];
        while (($data = fgetcsv($handle)) !== false) { $rows[] = $data; }
        fclose($handle);

        $headerFields = [
            'Date' => '',
            'Time' => '',
            'Session' => '',
            'Program' => '',
            'Major' => '',
            'Class Start/End Date' => '',
            'Section' => '',
            'Year of Study' => '',
            'Semester' => '',
            'Semester Type' => '',
            'Ethnic Group' => '',
            'Gender' => '',
            'Printed by' => '',
        ];
        $meta = $headerFields + ['session' => null, 'program' => null, 'semester_type' => null];

        foreach ($rows as $r) {
            $cells = array_map(fn($v)=>trim((string)$v), $r);
            $nonEmpty = array_values(array_filter($cells, fn($v)=>$v !== ''));
            if (count($nonEmpty) === 0) continue;
            $label = $nonEmpty[0] ?? '';
            $norm = strtolower(rtrim($label, " \t\n\r\0\x0B:"));
            $matchedKey = null;
            foreach ($headerFields as $key => $_) {
                if (strtolower($key) === $norm) { $matchedKey = $key; break; }
            }
            if ($matchedKey) {
                // value is the first non-empty cell after ':' marker, else last non-empty that isn't the label
                $value = '';
                $colonIdx = array_search(':', $cells, true);
                if ($colonIdx !== false) {
                    for ($i = $colonIdx + 1; $i < count($cells); $i++) {
                        if ($cells[$i] !== '') { $value = $cells[$i]; break; }
                    }
                }
                if ($value === '' && count($nonEmpty) >= 2) {
                    $value = $nonEmpty[count($nonEmpty)-1];
                }
                if ($value !== '' || $meta[$matchedKey] === '') {
                    $meta[$matchedKey] = $value;
                }
            }
            // stop scanning metadata once we reach the student table header/data area in first block
            $joinedUpper = strtoupper(implode(' ', $cells));
            if (in_array('No.', $cells, true) && in_array('Student Name', $cells, true)) break;
            if (str_contains($joinedUpper,'LIST OF STUDENTS')) continue;
        }

        // compatibility keys used elsewhere
        $meta['session'] = $meta['Session'] !== '' ? $meta['Session'] : null;
        $meta['program'] = $meta['Program'] !== '' ? $meta['Program'] : null;
        $meta['semester_type'] = $meta['Semester Type'] !== '' ? $meta['Semester Type'] : null;

        $students = [];
        $current = null;
        foreach ($rows as $r) {
            $line = implode('', array_map(fn($v)=>trim((string)$v), $r));
            if ($line === '' || stripos($line, 'End Of Report') !== false) continue;
            $cells = array_map(fn($v)=>trim((string)$v), $r);
            $joinedUpper = strtoupper(implode(' ', $cells));
            if (str_contains($joinedUpper,'LIST OF STUDENTS') || (in_array('No.', $cells, true) && in_array('Student Name', $cells, true)) || $joinedUpper === 'YOS SEM' || (isset($cells[5]) && strtoupper($cells[5])==='YOS' && isset($cells[6]) && strtoupper($cells[6])==='SEM')) {
                // header/separator lines - if we had a current with no courses maybe still keep; continue
                continue;
            }
            if (str_starts_with($joinedUpper,'DATE') || str_starts_with($joinedUpper,'TIME') || str_starts_with($joinedUpper,'SESSION') || str_starts_with($joinedUpper,'PROGRAM') || str_starts_with($joinedUpper,'MAJOR') || str_starts_with($joinedUpper,'CLASS') || str_starts_with($joinedUpper,'SECTION') || str_starts_with($joinedUpper,'YEAR OF STUDY') || str_starts_with($joinedUpper,'SEMESTER') || str_starts_with($joinedUpper,'ETHNIC') || str_starts_with($joinedUpper,'GENDER') || str_starts_with($joinedUpper,'PRINTED')) {
                continue;
            }
            $no = $cells[0] ?? '';
            $name = $cells[1] ?? '';
            $matrix = $cells[3] ?? '';
            $yos = $cells[5] ?? '';
            $sem = $cells[6] ?? '';

            $courses = $this->extractCourses($cells);
            $isNew = ($no !== '' && ctype_digit($no)) || ($matrix !== '' && preg_match('/^I?\d+/i', $matrix));
            if ($isNew) {
                if ($current) $students[] = $current;
                $current = [
                    'source_no' => $no,
                    'full_name' => preg_replace('/\s+/', ' ', trim($name)),
                    'matrix_no' => $matrix,
                    'yos' => $yos,
                    'seq_sem' => $sem,
                    'courses' => $courses,
                ];
            } elseif ($current) {
                // continuation row (name spill or extra courses) - only if seems related
                if ($name !== '' && $matrix === '' && $no === '') {
                    $current['full_name'] = preg_replace('/\s+/', ' ', trim($current['full_name'].' '.$name));
                }
                if (!empty($courses)) $current['courses'] = array_merge($current['courses'], $courses);
            }
        }
        if ($current) $students[] = $current;

        // dedupe by matrix
        $uniq = [];
        foreach ($students as $s) {
            $k = $s['matrix_no'] ?: ($s['source_no'].'|'.$s['full_name']);
            if (!isset($uniq[$k])) $uniq[$k] = $s; else { $uniq[$k]['courses'] = array_values(array_unique(array_merge($uniq[$k]['courses'], $s['courses']))); }
        }

        return ['meta' => $meta, 'students' => array_values($uniq)];
    }

    private function extractCourses(array $cells): array
    {
        $courses = [];
        $seen = [];
        $n = count($cells);
        // course/group values start around col 7 onward in report (header names/empty columns do not matter)
        for ($i = 7; $i < $n; $i++) {
            $v = trim((string)$cells[$i]);
            if ($v === '' || strtoupper($v) === 'XXX') continue;
            // looks like course code (e.g. ENL1113E, ENT2103E-1, MGT1107E-U)
            if (preg_match('/^[A-Z]{2,5}\d{2,4}[A-Z0-9\-]*$/i', $v)) {
                $code = strtoupper($v);
                $group = null;
                $j = $i + 1;
                while ($j < $n && trim((string)$cells[$j]) === '') $j++;
                if ($j < $n) {
                    $gv = trim((string)$cells[$j]);
                    $gvUpper = strtoupper($gv);
                    if ($gvUpper !== '' && $gvUpper !== 'XXX' && !preg_match('/^[A-Z]{2,5}\d{2,4}[A-Z0-9\-]*$/i', $gv)) {
                        $group = $gvUpper;
                        $i = $j; // skip consumed group cell
                    }
                }
                $key = $code . '|' . ($group ?? '');
                if (!isset($seen[$key])) {
                    $seen[$key] = true;
                    $courses[] = ['code' => $code, 'group' => $group];
                }
            }
        }
        return array_values($courses);
    }
}
