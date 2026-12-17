<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Models\Subject;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\IOFactory;

class PlanActualCompareController extends Controller
{
    public function previewPlan(Request $request)
    {
        try {
            @set_time_limit(300);
            @ini_set('memory_limit', '1024M');
        } catch (\Throwable $e) {
        }
        try {
            $request->validate([
                'plan_files' => ['required', 'array', 'min:1'],
                'plan_files.*' => ['file', 'max:20480'],
            ]);
            $files = $request->file('plan_files');
            if (!is_array($files)) {
                $files = [$files];
            }
            $parsed = $this->mergePlanFiles($files);
            return response()->json($parsed);
        } catch (\Throwable $e) {
            return response()->json(['students' => [], 'summary' => [], 'error' => 'Preview failed: ' . $e->getMessage()], 500);
        }
    }

    public function previewActual(Request $request)
    {
        try {
            @set_time_limit(300);
            @ini_set('memory_limit', '1024M');
        } catch (\Throwable $e) {
        }
        try {
            $request->validate([
                'actual_file' => ['required', 'file', 'max:20480'],
            ]);
            $parsed = $this->parseActualFile($request->file('actual_file')->getRealPath(), $request->file('actual_file')->getClientOriginalName());
            return response()->json($parsed);
        } catch (\Throwable $e) {
            return response()->json(['students' => [], 'summary' => [], 'error' => 'Preview failed: ' . $e->getMessage()], 500);
        }
    }

    public function compare(Request $request)
    {
        try {
            @set_time_limit(300);
            @ini_set('memory_limit', '1024M');
        } catch (\Throwable $e) {
            // set_time_limit/ini_set may be restricted in some environments
        }
        try {
            $request->validate([
                'plan_files' => ['required', 'array', 'min:1'],
                'plan_files.*' => ['file', 'max:20480'],
                'actual_file' => ['required', 'file', 'max:20480'],
            ]);

            $planFiles = $request->file('plan_files');
            if (!is_array($planFiles)) {
                $planFiles = [$planFiles];
            }
            $plan = $this->mergePlanFiles($planFiles);
            $actual = $this->parseActualFile($request->file('actual_file')->getRealPath(), $request->file('actual_file')->getClientOriginalName());

            if (!empty($plan['error'])) {
                return response()->json(['students' => [], 'summary' => [], 'error' => 'Plan file: ' . $plan['error']], 400);
            }
            if (!empty($actual['error'])) {
                return response()->json(['students' => [], 'summary' => [], 'error' => 'Actual file: ' . $actual['error']], 400);
            }

            $comparison = $this->computeComparison($plan['students'], $actual['students'], $plan['subjects_meta'] ?? []);

            return response()->json(array_merge($comparison, [
                'plan_summary' => $plan['summary'],
                'actual_summary' => $actual['summary'],
                'subjects_meta' => $plan['subjects_meta'] ?? [],
            ]));
        } catch (\Throwable $e) {
            return response()->json(['students' => [], 'summary' => [], 'error' => 'Comparison failed: ' . $e->getMessage()], 500);
        }
    }

    private function mergePlanFiles(array $files): array
    {
        $byMatric = [];
        $metaByCode = [];
        $metaOrder = [];
        foreach ($files as $file) {
            $parsed = $this->parsePlanFile($file->getRealPath(), $file->getClientOriginalName());
            if (!empty($parsed['error'])) {
                return [
                    'students' => [],
                    'summary' => ['students' => 0, 'planned_total' => 0],
                    'error' => $parsed['error'],
                ];
            }
            foreach ($parsed['students'] as $s) {
                $m = $s['matrix_no'];
                if (!isset($byMatric[$m])) {
                    $byMatric[$m] = ['matrix_no' => $m, 'full_name' => $s['full_name'] ?? '', 'planned' => []];
                } elseif (empty($byMatric[$m]['full_name']) && !empty($s['full_name'])) {
                    $byMatric[$m]['full_name'] = $s['full_name'];
                }
                foreach ($s['planned'] as $p) {
                    $byMatric[$m]['planned'][] = $p;
                }
            }
            foreach (($parsed['subjects_meta'] ?? []) as $sm) {
                $c = $sm['code'] ?? '';
                if ($c === '') continue;
                if (!isset($metaByCode[$c])) {
                    $metaByCode[$c] = ['code' => $c, 'credits' => $sm['credits'] ?? null, 'prereq' => $sm['prereq'] ?? ''];
                    $metaOrder[] = $c;
                } else {
                    if ($metaByCode[$c]['credits'] === null && ($sm['credits'] ?? null) !== null) $metaByCode[$c]['credits'] = $sm['credits'];
                    if (trim((string) $metaByCode[$c]['prereq']) === '' && trim((string) ($sm['prereq'] ?? '')) !== '') $metaByCode[$c]['prereq'] = $sm['prereq'];
                }
            }
        }

        $plannedTotal = 0;
        foreach ($byMatric as &$s) {
            $seen = [];
            $uniq = [];
            foreach ($s['planned'] as $p) {
                $key = $p['code'];
                if (isset($seen[$key])) continue;
                $seen[$key] = true;
                $uniq[] = $p;
                $plannedTotal++;
            }
            $s['planned'] = $uniq;
        }
        unset($s);

        if (empty($byMatric)) {
            return ['students' => [], 'summary' => ['students' => 0, 'planned_total' => 0], 'subjects_meta' => [], 'error' => 'No active students with dated-marker subjects detected in plan files. Check that the files are study-plan format (Matriculation No. column + subject columns with markers like 8/26).'];
        }

        return [
            'students' => array_values($byMatric),
            'summary' => ['students' => count($byMatric), 'planned_total' => $plannedTotal],
            'subjects_meta' => array_map(fn ($c) => $metaByCode[$c], $metaOrder),
        ];
    }

    private function parsePlanFile(string $path, string $fileName): array
    {
        $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

        if ($ext === 'csv') {
            try {
                return $this->parsePlanCsv($path);
            } catch (\Throwable $e) {
                return ['students' => [], 'summary' => ['students' => 0, 'planned_total' => 0], 'error' => $e->getMessage()];
            }
        }

        // XLSX / XLS files — try XLSX parsing first, fall back to CSV (e.g. .csv.xlsx)
        try {
            $spreadsheet = IOFactory::load($path);
        } catch (\Throwable $e) {
            $msg = $e->getMessage();
            if (stripos($msg, 'encrypt') !== false || stripos($msg, 'password') !== false) {
                return ['students' => [], 'summary' => ['students' => 0, 'planned_total' => 0], 'error' => 'File is password-protected. Please remove the password and re-upload, or save as CSV.'];
            }
            // Not a real XLSX — fall back to CSV parsing
            try {
                return $this->parsePlanCsv($path);
            } catch (\Throwable $e2) {
                return ['students' => [], 'summary' => ['students' => 0, 'planned_total' => 0], 'error' => $e2->getMessage()];
            }
        }

        try {
            $students = [];
            $subjectsMetaAll = [];
            foreach ($spreadsheet->getAllSheets() as $sheet) {
                $data = $sheet->toArray(null, true, false, false);
                if (empty($data)) continue;

                $keys = array_keys($data);
                $headerRow = null;
                foreach (array_slice($keys, 0, 10) as $r) {
                    $row = $data[$r] ?? [];
                    $joined = strtolower(implode(' ', array_map(fn($v) => trim((string)$v), $row)));
                    if (stripos($joined, 'matric') !== false || stripos($joined, 'matrix') !== false) {
                        $headerRow = $r;
                        break;
                    }
                }
                if ($headerRow === null) continue;

                $header = $data[$headerRow] ?? [];
                $matricCol = null;
                $nameCol = null;
                $statusCol = null;
                $subjectCols = [];
                foreach ($header as $colIdx => $h) {
                    $val = strtolower(trim((string)$h));
                    if ($val === '') continue;
                    if (str_contains($val, 'matric') || str_contains($val, 'matrix')) {
                        $matricCol = $colIdx;
                        continue;
                    }
                    if (str_contains($val, 'name')) {
                        $nameCol = $colIdx;
                        continue;
                    }
                    if ($val === 'status') { $statusCol = $colIdx; continue; }
                    if (preg_match('/[a-z]{2,5}\s*\d{3,4}/i', $val)) {
                        $subjectCols[$colIdx] = strtoupper(preg_replace('/\s+/', '', $val));
                    }
                }
                if ($matricCol === null) $matricCol = 3;

                // Credit-hours / prerequisite rows above the header row (aligned by subject column)
                $creditsRow = null;
                $prereqRow = null;
                for ($r = $headerRow - 1; $r >= max(0, $headerRow - 4); $r--) {
                    $joinedRow = strtolower(implode(' ', array_map(fn($v) => trim((string)$v), $data[$r] ?? [])));
                    if ($creditsRow === null && str_contains($joinedRow, 'credit')) $creditsRow = $r;
                    if ($prereqRow === null && str_contains($joinedRow, 'prereq')) $prereqRow = $r;
                }
                foreach ($subjectCols as $colIdx => $code) {
                    $creditsVal = $creditsRow !== null ? trim((string)($data[$creditsRow][$colIdx] ?? '')) : '';
                    $prereqVal = $prereqRow !== null ? trim((string)($data[$prereqRow][$colIdx] ?? '')) : '';
                    $subjectsMetaAll[] = [
                        'code' => $code,
                        'credits' => is_numeric($creditsVal) ? (int) $creditsVal : null,
                        'prereq' => $prereqVal,
                    ];
                }

                foreach ($keys as $r) {
                    if ($r <= $headerRow) continue;
                    $row = $data[$r] ?? [];
                    $matric = trim((string)($row[$matricCol] ?? ''));
                    if ($matric === '' || !preg_match('/^[A-Z]?\d+$/i', $matric)) continue;
                    $matric = strtoupper(preg_replace('/\s+/', '', $matric));
                    if ($statusCol !== null) {
                        $statusVal = strtolower(trim((string)($row[$statusCol] ?? '')));
                        if (preg_match('/graduat|withdraw|defer/i', $statusVal)) continue;
                    }
                    if (!isset($students[$matric])) {
                        $name = $nameCol !== null ? trim((string)($row[$nameCol] ?? '')) : '';
                        $students[$matric] = ['matrix_no' => $matric, 'full_name' => $name, 'planned' => []];
                    }
                    foreach ($subjectCols as $colIdx => $code) {
                        $cell = trim((string)($row[$colIdx] ?? ''));
                        if ($cell === '' || strtoupper($cell) === 'XXX') continue;
                        $students[$matric]['planned'][] = [
                            'code' => $code,
                            'marker' => $cell,
                            'semester_no' => $this->extractSemesterNo($cell),
                        ];
                    }
                }
            }

            $plannedTotal = 0;
            foreach ($students as &$s) {
                $seen = [];
                $uniq = [];
                foreach ($s['planned'] as $p) {
                    $key = $p['code'];
                    if (isset($seen[$key])) continue;
                    $seen[$key] = true;
                    $uniq[] = $p;
                    $plannedTotal++;
                }
                $s['planned'] = $uniq;
            }
            unset($s);

            if (!empty($students)) {
                return [
                    'students' => array_values($students),
                    'summary' => ['students' => count($students), 'planned_total' => $plannedTotal],
                    'subjects_meta' => $subjectsMetaAll,
                ];
            }
            // XLSX found no students — fall back to CSV parsing
            try {
                return $this->parsePlanCsv($path);
            } catch (\Throwable $e2) {
                return ['students' => [], 'summary' => ['students' => 0, 'planned_total' => 0], 'error' => 'No students detected in plan file. Ensure it has a Matriculation No. column and subject columns with markers (e.g. 8/24).'];
            }
        } catch (\Throwable $e) {
            $msg = $e->getMessage();
            if (stripos($msg, 'encrypt') !== false || stripos($msg, 'password') !== false) {
                return ['students' => [], 'summary' => ['students' => 0, 'planned_total' => 0], 'error' => 'File is password-protected. Please remove the password and re-upload, or save as CSV.'];
            }
            return ['students' => [], 'summary' => ['students' => 0, 'planned_total' => 0], 'error' => $e->getMessage()];
        }
    }

    private function parsePlanCsv(string $path): array
    {
        try {
            $students = [];
            $plannedTotal = 0;

            $content = file_get_contents($path);
            if ($content === false) {
                return ['students' => [], 'summary' => ['students' => 0, 'planned_total' => 0], 'error' => 'Unable to read plan CSV.'];
            }
            if (!mb_check_encoding($content, 'UTF-8')) {
                $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
            }
            // Strip BOM if present
            $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
            // Split by any line ending pattern (\r\n, \n, \r)
            $rawLines = preg_split('/\r\n|\r|\n/', $content);
            $allLines = [];
            foreach ($rawLines as $rawLine) {
                $allLines[] = str_getcsv($rawLine);
            }

            if (empty($allLines)) {
                return ['students' => [], 'summary' => ['students' => 0, 'planned_total' => 0], 'error' => 'Empty plan CSV.'];
            }

            $headerRowIdx = null;
            $detectedHeader = '';
            foreach ($allLines as $i => $line) {
                $joined = strtolower(implode(' ', array_map(fn($v) => trim(preg_replace('/^\xEF\xBB\xBF/', '', (string)$v)), $line)));
                if (str_contains($joined, 'matriculation') || str_contains($joined, 'matric') || str_contains($joined, 'matrix') || str_contains($joined, 'student id')) {
                    $headerRowIdx = $i;
                    $detectedHeader = implode(' | ', array_slice($line, 0, 5));
                    break;
                }
            }
            // Fallback: scan for a row where column 1 (index 1) looks like a matric number (e.g. I24028369).
            // The row immediately before it is the header row.
            if ($headerRowIdx === null) {
                foreach ($allLines as $i => $line) {
                    $v2 = trim((string)($line[1] ?? ''));
                    if ($v2 !== '' && preg_match('/^[A-Z]?\d{5,}$/i', $v2)) {
                        $headerRowIdx = max(0, $i - 1);
                        $detectedHeader = implode(' | ', array_slice($allLines[$headerRowIdx] ?? [], 0, 5));
                        break;
                    }
                }
            }
            // Fallback: scan for a header row where multiple columns look like subject codes (e.g. MAT 1105, ICT 1100)
            if ($headerRowIdx === null) {
                foreach ($allLines as $i => $line) {
                    $subjectCount = 0;
                    foreach ($line as $cell) {
                        $c = trim((string)$cell);
                        if (preg_match('/^[A-Z]{2,5}\d{2,4}[A-Z0-9\-]*$/i', $c)) $subjectCount++;
                    }
                    if ($subjectCount >= 3) {
                        $headerRowIdx = $i;
                        $detectedHeader = implode(' | ', array_slice($line, 0, 5));
                        break;
                    }
                }
            }
            // Last resort: treat first row as header
            if ($headerRowIdx === null) {
                $headerRowIdx = 0;
                $detectedHeader = implode(' | ', array_slice($allLines[0] ?? [], 0, 5));
            }

            if (empty($allLines) || ($headerRowIdx >= count($allLines))) {
                return ['students' => [], 'summary' => ['students' => 0, 'planned_total' => 0], 'error' => 'No valid data rows in plan CSV. Lines found: ' . count($allLines) . '. Header detected at row ' . $headerRowIdx . ': ' . $detectedHeader];
            }

            $header = array_map(fn($h) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string)$h))), $allLines[$headerRowIdx]);
            $matricIdx = null;
            $nameIdx = null;
            $statusIdx = null;
            $subjectCols = [];
            foreach ($header as $i => $h) {
                if ($h === '') continue;
                if (str_contains($h, 'matric') || str_contains($h, 'matrix')) {
                    $matricIdx = $i;
                    continue;
                }
                if (str_contains($h, 'name')) {
                    $nameIdx = $i;
                    continue;
                }
                if ($h === 'status') { $statusIdx = $i; continue; }
                if (preg_match('/[a-z]{2,5}\s*\d{3,4}/i', $h)) {
                    $subjectCols[$i] = strtoupper(preg_replace('/\s+/', '', $h));
                }
            }

            // Credit-hours / prerequisite rows above the header row (aligned by subject column)
            $creditsRowIdx = null;
            $prereqRowIdx = null;
            for ($r = $headerRowIdx - 1; $r >= max(0, $headerRowIdx - 4); $r--) {
                $joinedRow = strtolower(implode(' ', array_map(fn($v) => trim((string)$v), $allLines[$r] ?? [])));
                if ($creditsRowIdx === null && str_contains($joinedRow, 'credit')) $creditsRowIdx = $r;
                if ($prereqRowIdx === null && str_contains($joinedRow, 'prereq')) $prereqRowIdx = $r;
            }
            $subjectsMeta = [];
            foreach ($subjectCols as $colIdx => $code) {
                $creditsVal = $creditsRowIdx !== null ? trim((string)($allLines[$creditsRowIdx][$colIdx] ?? '')) : '';
                $prereqVal = $prereqRowIdx !== null ? trim((string)($allLines[$prereqRowIdx][$colIdx] ?? '')) : '';
                $subjectsMeta[] = [
                    'code' => $code,
                    'credits' => is_numeric($creditsVal) ? (int) $creditsVal : null,
                    'prereq' => $prereqVal,
                ];
            }

            for ($i = $headerRowIdx + 1; $i < count($allLines); $i++) {
                $data = $allLines[$i];
                if (count(array_filter($data, fn($v) => trim((string)$v) !== '')) === 0) continue;
                $matric = $matricIdx !== null ? trim((string)($data[$matricIdx] ?? '')) : trim((string)($data[0] ?? ''));
                if ($matric === '' || !preg_match('/^[A-Z]?\d+$/i', $matric)) continue;
                $matric = strtoupper(preg_replace('/\s+/', '', $matric));
                if ($statusIdx !== null) {
                    $statusVal = strtolower(trim((string)($data[$statusIdx] ?? '')));
                    if (preg_match('/graduat|withdraw|defer/i', $statusVal)) continue;
                }
                if (!isset($students[$matric])) {
                    $name = $nameIdx !== null ? trim((string)($data[$nameIdx] ?? '')) : '';
                    $students[$matric] = ['matrix_no' => $matric, 'full_name' => $name, 'planned' => []];
                }
                foreach ($subjectCols as $colIdx => $code) {
                    $cell = trim((string)($data[$colIdx] ?? ''));
                    if ($cell === '' || strtoupper($cell) === 'XXX') continue;
                    $students[$matric]['planned'][] = [
                        'code' => $code,
                        'marker' => $cell,
                        'semester_no' => $this->extractSemesterNo($cell),
                    ];
                }
            }

            foreach ($students as &$s) {
                $seen = [];
                $uniq = [];
                foreach ($s['planned'] as $p) {
                    $key = $p['code'];
                    if (isset($seen[$key])) continue;
                    $seen[$key] = true;
                    $uniq[] = $p;
                    $plannedTotal++;
                }
                $s['planned'] = $uniq;
            }
            unset($s);

            if (empty($students)) {
                return ['students' => [], 'summary' => ['students' => 0, 'planned_total' => 0], 'error' => 'No students detected. Header row: ' . $detectedHeader . '. Total lines: ' . count($allLines) . '. Ensure the file has a Matriculation No. column and subject columns with markers (e.g. 8/24).'];
            }

            return [
                'students' => array_values($students),
                'summary' => ['students' => count($students), 'planned_total' => $plannedTotal],
                'subjects_meta' => $subjectsMeta,
            ];
        } catch (\Throwable $e) {
            return ['students' => [], 'summary' => ['students' => 0, 'planned_total' => 0], 'error' => $e->getMessage()];
        }
    }

    private function parseActualFile(string $path, string $fileName): array
    {
        // Try CSV parsing first — works for CSV content regardless of extension
        $csvResult = $this->parseActualCsv($path);
        if (!empty($csvResult['students'])) {
            return $csvResult;
        }

        $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        if ($ext === 'csv') {
            return $csvResult;
        }

        try {
            $spreadsheet = IOFactory::load($path);
        } catch (\Throwable $e) {
            $msg = $e->getMessage();
            if (stripos($msg, 'encrypt') !== false || stripos($msg, 'password') !== false) {
                return ['students' => [], 'summary' => ['students' => 0, 'taken_total' => 0], 'error' => 'File is password-protected. Please remove the password and re-upload, or save as CSV.'];
            }
            return $csvResult;
        }

        try {
            $students = [];
            foreach ($spreadsheet->getAllSheets() as $sheet) {
                $data = $sheet->toArray(null, true, false, false);
                if (empty($data)) continue;

                $keys = array_keys($data);
                $headerRow = null;
                foreach (array_slice($keys, 0, 10) as $r) {
                    $row = $data[$r] ?? [];
                    $lower = strtolower(implode(' ', array_map(fn($v) => trim((string)$v), $row)));
                    if ((str_contains($lower, 'student_id') && str_contains($lower, 'subject_code')) ||
                        (str_contains($lower, 'matric') && str_contains($lower, 'name'))) {
                        $headerRow = $r;
                        break;
                    }
                }
                if ($headerRow === null) continue;

                $header = $data[$headerRow] ?? [];
                $cols = [];
                foreach ($header as $colIdx => $val) {
                    $v = strtolower(trim((string)$val));
                    if ($v !== '') $cols[$colIdx] = $v;
                }

                $normalized = in_array('student_id', $cols, true) && in_array('subject_code', $cols, true);
                $colByName = array_flip($cols);

                foreach ($keys as $r) {
                    if ($r <= $headerRow) continue;
                    $row = $data[$r] ?? [];
                    if ($normalized) {
                        $sid = strtoupper(preg_replace('/\s+/', '', trim((string)($row[$colByName['student_id'] ?? 'A'] ?? ''))));
                        $code = $this->normalizeSubjectCode(trim((string)($row[$colByName['subject_code'] ?? 'B'] ?? '')));
                        $semester = trim((string)($row[$colByName['semester'] ?? 'C'] ?? ''));
                        $session = trim((string)($row[$colByName['academic_session'] ?? 'D'] ?? ''));
                        $status = trim((string)($row[$colByName['enrolment_status'] ?? 'E'] ?? '')) ?: 'Enrolled';
                        if ($sid === '' || $code === '') continue;
                        if (!isset($students[$sid])) {
                            $students[$sid] = ['matrix_no' => $sid, 'taken' => []];
                        }
                        $students[$sid]['taken'][] = [
                            'code' => $code,
                            'semester_no' => $semester !== '' ? (int)$semester : null,
                            'academic_session' => $session,
                            'status' => $status,
                        ];
                    } else {
                        $matric = trim((string)($row['A'] ?? ''));
                        if ($matric === '' || !preg_match('/^[A-Z]?\d+$/i', $matric)) continue;
                        $matric = strtoupper(preg_replace('/\s+/', '', $matric));
                        if (!isset($students[$matric])) {
                            $students[$matric] = ['matrix_no' => $matric, 'taken' => []];
                        }
                        foreach ($cols as $colIdx => $colName) {
                            if (str_contains($colName, 'matric') || str_contains($colName, 'name') || str_contains($colName, 'yos') || str_contains($colName, 'sem') || str_contains($colName, 'no')) continue;
                            $cell = trim((string)($row[$colIdx] ?? ''));
                            if ($cell === '' || strtoupper($cell) === 'XXX') continue;
                            if (preg_match('/^[A-Z]{2,5}\d{2,4}[A-Z0-9\-]*$/i', $cell)) {
                                $students[$matric]['taken'][] = [
                                    'code' => $this->normalizeSubjectCode($colName),
                                    'marker' => $cell,
                                    'semester_no' => $this->extractSemesterNo($cell),
                                    'academic_session' => null,
                                    'status' => 'Enrolled',
                                ];
                            }
                        }
                    }
                }
            }

            $takenTotal = 0;
            foreach ($students as &$s) {
                $seen = [];
                $uniq = [];
                foreach ($s['taken'] as $t) {
                    $key = $t['code'] . '|' . ($t['semester_no'] ?? '');
                    if (isset($seen[$key])) continue;
                    $seen[$key] = true;
                    $uniq[] = $t;
                    $takenTotal++;
                }
                $s['taken'] = $uniq;
            }
            unset($s);

            if (!empty($students)) {
                return [
                    'students' => array_values($students),
                    'summary' => ['students' => count($students), 'taken_total' => $takenTotal],
                ];
            }
            return $csvResult;
        } catch (\Throwable $e) {
            $msg = $e->getMessage();
            if (stripos($msg, 'encrypt') !== false || stripos($msg, 'password') !== false) {
                return ['students' => [], 'summary' => ['students' => 0, 'taken_total' => 0], 'error' => 'File is password-protected. Please remove the password and re-upload, or save as CSV.'];
            }
            return $csvResult;
        }
    }

    private function parseActualCsv(string $path): array
    {
        $students = [];
        $takenTotal = 0;

        $content = file_get_contents($path);
        if ($content === false) {
            return ['students' => [], 'summary' => ['students' => 0, 'taken_total' => 0], 'error' => 'Unable to read actual CSV.'];
        }
        if (!mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }
        // Strip BOM if present
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        // Split by any line ending pattern (\r\n, \n, \r)
        $rawLines = preg_split('/\r\n|\r|\n/', $content);
        $allLines = [];
        foreach ($rawLines as $rawLine) {
            $allLines[] = str_getcsv($rawLine);
        }

        if (empty($allLines)) {
            return ['students' => [], 'summary' => ['students' => 0, 'taken_total' => 0], 'error' => 'Empty actual CSV.'];
        }

        // Try normalized format first: header row containing both student_id and subject_code
        $normalizedHeaderIdx = null;
        foreach ($allLines as $i => $line) {
            $lower = strtolower(implode(' ', array_map(fn($v) => trim(preg_replace('/^\xEF\xBB\xBF/', '', (string)$v)), $line)));
            if (str_contains($lower, 'student_id') && str_contains($lower, 'subject_code')) {
                $normalizedHeaderIdx = $i;
                break;
            }
        }

        if ($normalizedHeaderIdx !== null) {
            $header = array_map(fn($h) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string)$h))), $allLines[$normalizedHeaderIdx]);
            $idx = array_flip($header);
            $get = fn($k) => isset($idx[$k], $data[$idx[$k]]) ? trim((string)$data[$idx[$k]]) : '';
            for ($r = $normalizedHeaderIdx + 1; $r < count($allLines); $r++) {
                $data = $allLines[$r];
                if (count(array_filter($data, fn($v) => trim((string)$v) !== '')) === 0) continue;
                $sid = strtoupper(preg_replace('/\s+/', '', $get('student_id')));
                $code = $this->normalizeSubjectCode($get('subject_code'));
                $semester = $get('semester');
                $session = $get('academic_session');
                $status = $get('enrolment_status') ?: 'Enrolled';
                if ($sid === '' || $code === '') continue;
                if (!isset($students[$sid])) {
                    $students[$sid] = ['matrix_no' => $sid, 'taken' => []];
                }
                $students[$sid]['taken'][] = [
                    'code' => $code,
                    'semester_no' => $semester !== '' ? (int)$semester : null,
                    'academic_session' => $session,
                    'status' => $status,
                ];
            }
        } else {
            // Report format: find header row containing "No." and "Student Name" or "Matriculation"
            $headerRowIdx = null;
            foreach ($allLines as $i => $line) {
                $joinedUpper = strtoupper(implode(' ', array_map(fn($v) => trim((string)$v), $line)));
                if ((str_contains($joinedUpper, 'NO.') && str_contains($joinedUpper, 'STUDENT NAME')) || str_contains($joinedUpper, 'MATRICULATION')) {
                    $headerRowIdx = $i;
                    break;
                }
            }
            if ($headerRowIdx === null) {
                return ['students' => [], 'summary' => ['students' => 0, 'taken_total' => 0], 'error' => 'No header row found in actual CSV.'];
            }

            $header = array_map(fn($h) => strtolower(trim((string)$h)), $allLines[$headerRowIdx]);
            $matricIdx = null;
            $nameIdx = null;
            $yosIdx = null;
            $semIdx = null;
            foreach ($header as $i => $h) {
                if (str_contains($h, 'matric') || str_contains($h, 'matrix')) $matricIdx = $i;
                if (str_contains($h, 'name')) $nameIdx = $i;
                if (str_contains($h, 'yos') || str_contains($h, 'year of sequence')) $yosIdx = $i;
                if (str_contains($h, 'sem')) $semIdx = $i;
            }
            if ($matricIdx === null) $matricIdx = 3;

            $courseStart = 7;
            $current = null;
            for ($r = $headerRowIdx + 1; $r < count($allLines); $r++) {
                $data = $allLines[$r];
                $line = implode('', array_map(fn($v) => trim((string)$v), $data));
                if ($line === '' || stripos($line, 'End Of Report') !== false) continue;
                $cells = array_map(fn($v) => trim((string)$v), $data);
                $joinedUpper = strtoupper(implode(' ', $cells));
                if (str_contains($joinedUpper, 'LIST OF STUDENTS') || (str_contains($joinedUpper, 'NO.') && str_contains($joinedUpper, 'STUDENT NAME'))) continue;
                if (str_starts_with($joinedUpper, 'DATE') || str_starts_with($joinedUpper, 'TIME') || str_starts_with($joinedUpper, 'SESSION') || str_starts_with($joinedUpper, 'PROGRAM') || str_starts_with($joinedUpper, 'MAJOR') || str_starts_with($joinedUpper, 'CLASS') || str_starts_with($joinedUpper, 'SECTION') || str_starts_with($joinedUpper, 'YEAR OF STUDY') || str_starts_with($joinedUpper, 'SEMESTER') || str_starts_with($joinedUpper, 'ETHNIC') || str_starts_with($joinedUpper, 'GENDER') || str_starts_with($joinedUpper, 'PRINTED')) continue;

                $matric = $cells[$matricIdx] ?? '';
                if ($matric === '' || !preg_match('/^[A-Z]?\d+$/i', $matric)) {
                    if ($current && isset($cells[$nameIdx]) && $cells[$nameIdx] !== '' && isset($cells[$matricIdx]) && $cells[$matricIdx] === '') {
                        $current['full_name'] = preg_replace('/\s+/', ' ', trim($current['full_name'] . ' ' . $cells[$nameIdx]));
                    }
                    continue;
                }
                $matric = strtoupper(preg_replace('/\s+/', '', $matric));
                if ($current) $students[$current['matrix_no']] = $current;
                $current = [
                    'matrix_no' => $matric,
                    'full_name' => $cells[$nameIdx] ?? '',
                    'yos' => $cells[$yosIdx] ?? '',
                    'seq_sem' => $cells[$semIdx] ?? '',
                    'taken' => [],
                ];
                $n = count($cells);
                for ($i = $courseStart; $i < $n; $i++) {
                    $v = $cells[$i] ?? '';
                    if ($v === '' || strtoupper($v) === 'XXX') continue;
                    if (preg_match('/^[A-Z]{2,5}\d{2,4}[A-Z0-9\-]*$/i', $v)) {
                        $code = strtoupper($v);
                        $group = null;
                        $j = $i + 1;
                        while ($j < $n && trim((string)($cells[$j] ?? '')) === '') $j++;
                        if ($j < $n) {
                            $gv = strtoupper(trim((string)($cells[$j] ?? '')));
                            if ($gv !== '' && $gv !== 'XXX' && !preg_match('/^[A-Z]{2,5}\d{2,4}[A-Z0-9\-]*$/i', $gv)) {
                                $group = $gv;
                                $i = $j;
                            }
                        }
                        $current['taken'][] = [
                            'code' => $this->normalizeSubjectCode($code),
                            'group' => $group,
                            'semester_no' => $current['seq_sem'] !== '' ? (int)$current['seq_sem'] : null,
                            'academic_session' => null,
                            'status' => 'Enrolled',
                        ];
                    }
                }
            }
            if ($current) $students[$current['matrix_no']] = $current;
        }

        foreach ($students as &$s) {
            $seen = [];
            $uniq = [];
            foreach ($s['taken'] as $t) {
                $key = $t['code'] . '|' . ($t['semester_no'] ?? '');
                if (isset($seen[$key])) continue;
                $seen[$key] = true;
                $uniq[] = $t;
                $takenTotal++;
            }
            $s['taken'] = $uniq;
        }
        unset($s);

        if (empty($students)) {
            return ['students' => [], 'summary' => ['students' => 0, 'taken_total' => 0], 'error' => 'No students detected. Ensure the file has a Matriculation No. column and subject columns.'];
        }

        return [
            'students' => array_values($students),
            'summary' => ['students' => count($students), 'taken_total' => $takenTotal],
        ];
    }

    private function computeComparison(array $planStudents, array $actualStudents, array $subjectsMeta = []): array
    {
        // Build credit lookup from subjects_meta
        $creditByCode = [];
        foreach ($subjectsMeta as $sm) {
            $code = $sm['code'] ?? '';
            if ($code !== '' && isset($sm['credits']) && $sm['credits'] !== null) {
                $creditByCode[strtoupper(preg_replace('/\s+/', '', $code))] = (int)$sm['credits'];
            }
        }
        $planById = [];
        foreach ($planStudents as $s) {
            $planById[$s['matrix_no']] = $s;
        }
        $actualById = [];
        foreach ($actualStudents as $s) {
            $actualById[$s['matrix_no']] = $s;
        }

        $allIds = array_unique(array_merge(array_keys($planById), array_keys($actualById)));
        sort($allIds);

        $rows = [];
        $summary = [
            'students_in_plan' => 0,
            'students_in_actual' => 0,
            'matched_both' => 0,
            'plan_only' => 0,
            'actual_only' => 0,
            'total_subjects_planned' => 0,
            'total_subjects_taken' => 0,
            'subjects_matched' => 0,
            'planned_not_taken' => 0,
            'taken_not_planned' => 0,
            'session_mismatch' => 0,
        ];

        foreach ($allIds as $id) {
            $p = $planById[$id] ?? null;
            $a = $actualById[$id] ?? null;

            $plannedCodes = $p ? array_column($p['planned'], 'code') : [];
            $takenCodes = $a ? array_column($a['taken'], 'code') : [];

            $plannedSet = array_flip($plannedCodes);
            $takenSet = array_flip($takenCodes);

            $matched = array_intersect($plannedCodes, $takenCodes);
            $plannedNotTaken = array_diff($plannedCodes, $takenCodes);
            $takenNotPlanned = array_diff($takenCodes, $plannedCodes);

            // Hide only students with no planned subjects AND no taken subjects (empty on both sides).
            // Keep every other case: plan-only => not enrolled, actual-only => extra, both => enrolled/partial.
            if (empty($plannedCodes) && empty($takenCodes)) {
                continue;
            }

            if ($p) $summary['students_in_plan']++;
            if ($a) $summary['students_in_actual']++;

            if ($p && $a) $summary['matched_both']++;
            elseif ($p) $summary['plan_only']++;
            elseif ($a) $summary['actual_only']++;

            $summary['total_subjects_planned'] += count($plannedCodes);
            $summary['total_subjects_taken'] += count($takenCodes);
            $summary['subjects_matched'] += count($matched);
            $summary['planned_not_taken'] += count($plannedNotTaken);
            $summary['taken_not_planned'] += count($takenNotPlanned);

            foreach ($matched as $code) {
                $pItem = $p ? array_values(array_filter($p['planned'], fn($x) => $x['code'] === $code))[0] ?? null : null;
                $aItem = $a ? array_values(array_filter($a['taken'], fn($x) => $x['code'] === $code))[0] ?? null : null;
                if ($pItem && $aItem && $pItem['semester_no'] && $aItem['semester_no'] && (int)$pItem['semester_no'] !== (int)$aItem['semester_no']) {
                    $summary['session_mismatch']++;
                }
            }

            $plannedWithCredits = array_map(function ($subj) use ($creditByCode) {
                $normCode = strtoupper(preg_replace('/\s+/', '', $subj['code']));
                return array_merge($subj, [
                    'credits' => $creditByCode[$normCode] ?? 0,
                ]);
            }, $p ? $p['planned'] : []);

            $rows[] = [
                'student_id' => $id,
                'student_name' => ($a ? ($a['full_name'] ?? '') : ($p ? ($p['full_name'] ?? '') : '')),
                'in_plan' => $p !== null,
                'in_actual' => $a !== null,
                'planned' => array_values($plannedWithCredits),
                'taken' => array_values($a ? $a['taken'] : []),
                'matched' => array_values($matched),
                'planned_not_taken' => array_values($plannedNotTaken),
                'taken_not_planned' => array_values($takenNotPlanned),
            ];
        }

        usort($rows, function ($a, $b) {
            return strcmp($a['student_id'], $b['student_id']);
        });

        return [
            'rows' => $rows,
            'summary' => $summary,
        ];
    }

    private function normalizeSubjectCode(string $code): string
    {
        return strtoupper(preg_replace('/\s+/', '', $code));
    }

    private function extractSemesterNo(string $marker): ?int
    {
        if ($marker === '' || strtoupper($marker) === 'XXX') return null;
        if (preg_match('/^(\d+)/', $marker, $m)) {
            return (int)$m[1];
        }
        return null;
    }
}
