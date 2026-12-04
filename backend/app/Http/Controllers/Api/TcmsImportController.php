<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicSemester;
use App\Models\Enrolment;
use App\Models\EnrolmentImport;
use App\Models\Student;
use App\Models\Subject;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TcmsImportController extends Controller
{
    private array $required = ['student_id', 'subject_code', 'semester', 'academic_session', 'enrolment_status'];

    public function index()
    {
        $imports = EnrolmentImport::with('uploader:id,name')
            ->orderByDesc('id')->paginate(10);
        return response()->json(['imports' => $imports]);
    }

    public function template()
    {
        $csv = "student_id,subject_code,semester,academic_session,enrolment_status\n";
        $csv .= "INTI001,BIT101,1,2026/2027,Enrolled\n";
        $csv .= "INTI001,BIT102,1,2026/2027,Enrolled\n";
        $csv .= "INTI001,ENG101,1,2026/2027,Enrolled\n";
        return response($csv, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="tcms_enrolment_template.csv"',
        ]);
    }

    public function preview(Request $request)
    {
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:5120']]);
        $result = $this->parseAndValidate($request->file('file')->getRealPath());
        return response()->json($result);
    }

    public function import(Request $request)
    {
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:5120']]);
        $path = $request->file('file')->getRealPath();
        $originalName = $request->file('file')->getClientOriginalName();
        $result = $this->parseAndValidate($path);

        if (($result['summary']['valid'] ?? 0) === 0) {
            return response()->json([
                'message' => 'No valid rows found to import.',
                'summary' => $result['summary'],
                'errors' => $result['invalid_rows'],
                'duplicates' => $result['duplicate_rows'],
            ], 422);
        }

        return DB::transaction(function () use ($request, $result, $originalName) {
            $batch = EnrolmentImport::create([
                'uploaded_by' => $request->user()?->id,
                'file_name' => $originalName,
                'file_path' => null,
                'academic_session' => $result['detected_session'] ?? null,
                'status' => 'completed',
                'total_rows' => $result['summary']['total'],
                'valid_rows' => 0,
                'invalid_rows' => $result['summary']['invalid'],
                'duplicate_rows' => $result['summary']['duplicates'],
                'imported_at' => now(),
            ]);

            $created = 0;
            foreach ($result['valid_rows'] as $row) {
                $student = Student::where('student_code', $row['student_id'])->first();
                $subject = Subject::where('code', $row['subject_code'])->first();
                if (!$student || !$subject) continue;
                $sem = AcademicSemester::where('academic_session', $row['academic_session'])
                    ->where('semester_no', (int)$row['semester'])->first();
                Enrolment::create([
                    'student_id' => $student->id,
                    'subject_id' => $subject->id,
                    'academic_semester_id' => $sem?->id,
                    'enrolment_import_id' => $batch->id,
                    'academic_session' => $row['academic_session'],
                    'semester_no' => (int)$row['semester'],
                    'enrolment_status' => $row['enrolment_status'] ?: 'Enrolled',
                    'source' => 'import',
                ]);
                $created++;
            }

            $batch->update(['valid_rows' => $created, 'status' => 'completed']);

            return response()->json([
                'message' => "Import completed. {$created} record(s) imported. Plan vs Actual comparison can now be refreshed.",
                'import' => $batch->fresh('uploader:id,name'),
                'summary' => array_merge($result['summary'], ['imported' => $created]),
                'errors' => $result['invalid_rows'],
                'duplicates' => $result['duplicate_rows'],
            ], 201);
        });
    }

    private function parseAndValidate(string $path): array
    {
        $handle = fopen($path, 'r');
        if (!$handle) {
            return ['summary' => ['total' => 0, 'valid' => 0, 'invalid' => 1, 'duplicates' => 0], 'valid_rows' => [], 'invalid_rows' => [['row' => 0, 'errors' => ['Unable to read CSV file.']]], 'duplicate_rows' => [], 'detected_session' => null];
        }

        $header = fgetcsv($handle);
        if (!$header) { fclose($handle); return ['summary' => ['total'=>0,'valid'=>0,'invalid'=>1,'duplicates'=>0], 'valid_rows'=>[], 'invalid_rows'=>[['row'=>1,'errors'=>['Empty or unreadable CSV header.']]], 'duplicate_rows'=>[], 'detected_session'=>null]; }
        $header = array_map(fn ($h) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string)$h))), $header);

        $missingCols = array_values(array_diff($this->required, $header));
        if ($missingCols) {
            fclose($handle);
            return ['summary' => ['total'=>0,'valid'=>0,'invalid'=>1,'duplicates'=>0], 'valid_rows'=>[], 'invalid_rows'=>[['row'=>1,'errors'=>['Missing required columns: '.implode(', ', $missingCols)]]], 'duplicate_rows'=>[], 'detected_session'=>null];
        }

        $idx = array_flip($header);
        $valid = []; $invalid = []; $dups = [];
        $seen = [];
        $rowNum = 1; $detectedSession = null;

        while (($data = fgetcsv($handle)) !== false) {
            $rowNum++;
            if (count(array_filter($data, fn($v)=>trim((string)$v)!=='')) === 0) continue;
            $get = fn($k) => isset($idx[$k], $data[$idx[$k]]) ? trim((string)$data[$idx[$k]]) : '';
            $row = [
                'student_id' => $get('student_id'),
                'subject_code' => $get('subject_code'),
                'semester' => $get('semester'),
                'academic_session' => $get('academic_session'),
                'enrolment_status' => $get('enrolment_status') ?: 'Enrolled',
            ];
            $errors = [];
            foreach (['student_id','subject_code','semester','academic_session'] as $col) {
                if ($row[$col] === '') $errors[] = "Missing {$col}.";
            }
            $student = $row['student_id'] ? Student::where('student_code', $row['student_id'])->first() : null;
            $subject = $row['subject_code'] ? Subject::where('code', $row['subject_code'])->first() : null;
            if ($row['student_id'] && !$student) $errors[] = "Unknown student_id '{$row['student_id']}'.";
            if ($row['subject_code'] && !$subject) $errors[] = "Unknown subject_code '{$row['subject_code']}'.";
            if ($row['semester'] !== '' && !ctype_digit((string)$row['semester'])) $errors[] = 'Semester must be a number.';
            $key = strtolower($row['student_id'].'|'.$row['subject_code'].'|'.$row['academic_session'].'|'.$row['semester']);

            if ($errors) {
                $invalid[] = ['row' => $rowNum, 'data' => $row, 'errors' => $errors];
                continue;
            }
            if (isset($seen[$key])) {
                $dups[] = ['row' => $rowNum, 'data' => $row, 'reason' => 'Duplicate row in CSV file.'];
                continue;
            }
            $seen[$key] = true;
            $exists = Enrolment::whereHas('student', fn($q)=>$q->where('student_code',$row['student_id']))
                ->whereHas('subject', fn($q)=>$q->where('code',$row['subject_code']))
                ->where('academic_session', $row['academic_session'])
                ->where('semester_no', (int)$row['semester'])->exists();
            if ($exists) {
                $dups[] = ['row' => $rowNum, 'data' => $row, 'reason' => 'Record already exists in database (student/subject/session/semester).'];
                continue;
            }
            if (!$detectedSession && $row['academic_session']) $detectedSession = $row['academic_session'];
            $valid[] = array_merge($row, ['_row' => $rowNum]);
        }
        fclose($handle);

        $total = count($valid) + count($invalid) + count($dups);
        return [
            'summary' => ['total' => $total, 'valid' => count($valid), 'invalid' => count($invalid), 'duplicates' => count($dups)],
            'valid_rows' => $valid,
            'invalid_rows' => $invalid,
            'duplicate_rows' => $dups,
            'detected_session' => $detectedSession,
        ];
    }
}
