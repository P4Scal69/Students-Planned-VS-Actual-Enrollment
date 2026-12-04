<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\IOFactory;

class GradeAnalysisController extends Controller
{
    public function preview(Request $request)
    {
        try {
            @set_time_limit(300);
            @ini_set('memory_limit', '1024M');
        } catch (\Throwable $e) {
        }

        try {
            $request->validate([
                'grade_files' => ['required', 'array', 'min:1'],
                'grade_files.*' => ['file', 'max:20480'],
            ]);

            $files = $request->file('grade_files');
            if (!is_array($files)) {
                $files = [$files];
            }

            $byMatric = [];
            $session = '';
            $program = '';

            foreach ($files as $file) {
                $parsed = $this->parseGradeFile($file->getRealPath(), $file->getClientOriginalName());
                if (!empty($parsed['error'])) {
                    return response()->json(['students' => [], 'summary' => [], 'error' => 'Grade file: ' . $parsed['error']], 400);
                }
                if ($session === '' && !empty($parsed['session'])) {
                    $session = $parsed['session'];
                }
                if ($program === '' && !empty($parsed['program'])) {
                    $program = $parsed['program'];
                }
                foreach ($parsed['students'] as $s) {
                    $m = $s['matrix_no'];
                    if (!isset($byMatric[$m])) {
                        $byMatric[$m] = [
                            'matrix_no' => $m,
                            'full_name' => $s['full_name'] ?? '',
                            'cgpa' => $s['cgpa'] ?? null,
                            'standing' => $s['standing'] ?? null,
                            'subjects' => [],
                        ];
                    } elseif (empty($byMatric[$m]['full_name']) && !empty($s['full_name'])) {
                        $byMatric[$m]['full_name'] = $s['full_name'];
                    }
                    if (empty($byMatric[$m]['cgpa']) && !empty($s['cgpa'])) {
                        $byMatric[$m]['cgpa'] = $s['cgpa'];
                    }
                    if (empty($byMatric[$m]['standing']) && !empty($s['standing'])) {
                        $byMatric[$m]['standing'] = $s['standing'];
                    }
                    $seen = [];
                    foreach ($byMatric[$m]['subjects'] as $existing) {
                        $seen[$existing['code']] = true;
                    }
                    foreach ($s['subjects'] as $sub) {
                        if (isset($seen[$sub['code']])) {
                            continue;
                        }
                        $seen[$sub['code']] = true;
                        $byMatric[$m]['subjects'][] = $sub;
                    }
                }
            }

            $students = array_values($byMatric);
            $subjectsTotal = 0;
            $failedStudents = 0;
            foreach ($students as $s) {
                $hasFail = false;
                foreach ($s['subjects'] as $sub) {
                    $subjectsTotal++;
                    if (!($sub['pass'] ?? true)) {
                        $hasFail = true;
                    }
                }
                if ($hasFail) {
                    $failedStudents++;
                }
            }

            return response()->json([
                'students' => $students,
                'summary' => [
                    'students' => count($students),
                    'subjects_total' => $subjectsTotal,
                    'failed_students' => $failedStudents,
                    'session' => $session,
                    'program' => $program,
                ],
            ]);
        } catch (\Throwable $e) {
            return response()->json(['students' => [], 'summary' => [], 'error' => 'Grade preview failed: ' . $e->getMessage()], 500);
        }
    }

    private function parseGradeFile(string $path, string $fileName): array
    {
        $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        $rows = [];

        if ($ext === 'csv' || $ext === 'txt') {
            $content = file_get_contents($path);
            if ($content === false) {
                return ['students' => [], 'error' => 'Unable to read grade CSV.'];
            }
            $lines = preg_split('/\r\n|\r|\n/', $content);
            foreach ($lines as $line) {
                $rows[] = str_getcsv($line);
            }
        } else {
            try {
                $spreadsheet = IOFactory::load($path);
                foreach ($spreadsheet->getAllSheets() as $sheet) {
                    $data = $sheet->toArray(null, true, false, false);
                    foreach ($data as $r) {
                        $rows[] = $r;
                    }
                }
            } catch (\Throwable $e) {
                return ['students' => [], 'error' => 'Unable to read grade workbook: ' . $e->getMessage()];
            }
        }

        return $this->parseGradeRows($rows);
    }

    private function parseGradeRows(array $rows): array
    {
        $subjectRegex = '/^[A-Z]{2,5}\s*\d{4}[A-Z0-9\-]*$/i';
        $matricRegex = '/^[A-Z]?\d+$/i';

        $students = [];
        $session = '';
        $program = '';
        $standing = null;

        $count = count($rows);
        for ($i = 0; $i < $count; $i++) {
            $cells = array_map(fn($v) => trim((string)$v), $rows[$i]);
            $joined = strtoupper(implode(' ', $cells));

            if (stripos($joined, 'END OF REPORT') !== false) {
                continue;
            }

            if ($session === '' && stripos($joined, 'SESSION') !== false) {
                foreach ($cells as $c) {
                    if (stripos($c, 'SESSION') !== false) {
                        $session = trim(preg_replace('/^.*?SESSION\s*:?\s*/i', '', $c));
                        break;
                    }
                }
                if ($session === '' && count($cells) > 2) {
                    $session = trim($cells[2] ?? '');
                }
            }
            if ($program === '' && stripos($joined, 'PROGRAM') !== false) {
                foreach ($cells as $c) {
                    if (stripos($c, 'PROGRAM') !== false) {
                        $program = trim(preg_replace('/^.*?PROGRAM\s*:?\s*/i', '', $c));
                        break;
                    }
                }
                if ($program === '' && count($cells) > 2) {
                    $program = trim($cells[2] ?? '');
                }
            }

            if (preg_match('/=+\s*(.+?)\s*=+/', (string)($cells[0] ?? ''), $m)) {
                $standing = trim($m[1]);
                continue;
            }

            $c0 = $cells[0] ?? '';
            $c1 = $cells[1] ?? '';
            if ($c0 === '' || !ctype_digit($c0) || $c1 === '') {
                continue;
            }
            if (stripos($c1, 'STUDENT NAME') !== false || stripos($c1, 'MATRICULATION') !== false) {
                continue;
            }

            $matricRow = $rows[$i + 1] ?? [];
            $matric = isset($matricRow[1]) ? strtoupper(preg_replace('/\s+/', '', trim((string)$matricRow[1]))) : '';
            if ($matric === '' || !preg_match($matricRegex, $matric)) {
                continue;
            }

            $cgpa = null;
            $subjects = [];
            $firstSubjectCol = null;
            foreach ($cells as $col => $val) {
                if ($val === '' || !preg_match($subjectRegex, $val)) {
                    continue;
                }
                if ($firstSubjectCol === null || $col < $firstSubjectCol) {
                    $firstSubjectCol = $col;
                }
                $code = strtoupper(preg_replace('/\s+/', '', $val));
                $gradeCell = isset($matricRow[$col]) ? trim((string)$matricRow[$col]) : '';
                $score = null;
                $letter = '';
                if (preg_match('/^([0-9]*\.?[0-9]+)\s+([A-Z][+\-]?)/i', $gradeCell, $gm)) {
                    $score = (float)$gm[1];
                    $letter = strtoupper($gm[2]);
                } elseif (preg_match('/([A-Z][+\-]?)/i', $gradeCell, $gm)) {
                    $letter = strtoupper($gm[1]);
                }
                if ($letter === '') {
                    continue;
                }
                // Pass/fail by grade LETTER only (score is reference only).
                // UG default: below C (C-, D, F) fails. PG handled on the frontend.
                $pass = !in_array($letter, ['C-', 'D', 'F'], true);
                $subjects[] = [
                    'code' => $code,
                    'score' => $score,
                    'grade' => $letter,
                    'pass' => $pass,
                ];
            }

            // CGPA = last numeric cell before the first subject column
            if ($firstSubjectCol !== null) {
                for ($c = $firstSubjectCol - 1; $c >= 0; $c--) {
                    if (isset($cells[$c]) && is_numeric(trim($cells[$c]))) {
                        $cgpa = (float)trim($cells[$c]);
                        break;
                    }
                }
            }

            if (empty($subjects)) {
                continue;
            }

            $students[] = [
                'matrix_no' => $matric,
                'full_name' => $c1,
                'cgpa' => $cgpa,
                'standing' => $standing,
                'subjects' => $subjects,
            ];
        }

        if (empty($students)) {
            return ['students' => [], 'error' => 'No student grade rows detected. Ensure the file is a TCMS Analysis of Student Grades export (3-row blocks: name, matric, split).'];
        }

        // Convert Excel date serial session (e.g. 46296) to a readable month
        if ($session !== '' && is_numeric($session)) {
            $serial = (float)$session;
            if ($serial > 40000 && $serial < 80000) {
                $session = date('M-y', (int)(($serial - 25569) * 86400));
            }
        }

        return [
            'students' => $students,
            'session' => $session,
            'program' => $program,
        ];
    }
}