<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Curriculum;
use App\Models\CurriculumSubject;
use App\Models\Programme;
use App\Models\Subject;
use App\Models\SubjectCategory;
use App\Models\SubjectPrerequisite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ProgrammeController extends Controller
{
    public function index(Request $request)
    {
        $query = Programme::withCount('curriculums as curriculum_count')
            ->withCount('students');

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%");
            });
        }

        $programmes = $query->orderBy('code')->get([
            'id', 'code', 'name', 'level', 'status', 'created_at',
        ]);

        return response()->json(['programmes' => $programmes]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:50', 'unique:programmes,code'],
            'name' => ['required', 'string', 'max:255'],
            'level' => ['required', Rule::in(['UG', 'PG'])],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        $programme = Programme::create($data);

        return response()->json([
            'message' => 'Programme created successfully.',
            'programme' => $programme,
        ], 201);
    }

    public function update(Request $request, Programme $programme)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'level' => ['required', Rule::in(['UG', 'PG'])],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        $programme->update($data);

        return response()->json([
            'message' => 'Programme updated successfully.',
            'programme' => $programme->fresh(),
        ]);
    }

    public function destroy(Request $request, Programme $programme)
    {
        if ($programme->students()->exists()) {
            return response()->json([
                'message' => 'Cannot delete programme with enrolled students.',
            ], 422);
        }

        $programme->delete();

        return response()->json(['message' => 'Programme deleted successfully.']);
    }

    public function structure(Request $request, Programme $programme)
    {
        $curriculum = $programme->curriculums()->where('status', 'active')->orderByDesc('version')->first();

        if (!$curriculum) {
            return response()->json([
                'programme' => $programme,
                'curriculum' => null,
                'subjects' => [],
                'prerequisites' => [],
            ]);
        }

        $subjects = $curriculum->curriculumSubjects()->with('subject')->orderBy('semester_no')->orderBy('sort_order')->get()->map(function ($cs) {
            return [
                'id' => $cs->id,
                'code' => $cs->subject->code,
                'name' => $cs->subject->name,
                'credits' => $cs->credit_hours,
                'semester_no' => $cs->semester_no,
                'is_compulsory' => $cs->is_compulsory,
                'sort_order' => $cs->sort_order,
            ];
        });

        $prerequisites = $curriculum->subjectPrerequisites()->with(['subject', 'prerequisiteSubject'])->get()->map(function ($pr) {
            return [
                'subject_code' => $pr->subject->code,
                'prerequisite_code' => $pr->prerequisite_subject->code,
            ];
        });

        return response()->json([
            'programme' => $programme,
            'curriculum' => $curriculum,
            'subjects' => $subjects,
            'prerequisites' => $prerequisites,
        ]);
    }

    public function updateStructure(Request $request, Programme $programme)
    {
        $data = $request->validate([
            'subjects' => ['required', 'array'],
            'subjects.*.code' => ['required', 'string', 'max:50'],
            'subjects.*.name' => ['required', 'string', 'max:255'],
            'subjects.*.credits' => ['required', 'integer', 'min:1', 'max:99'],
            'subjects.*.semester_no' => ['required', 'integer', 'min:1', 'max:20'],
            'subjects.*.is_compulsory' => ['sometimes', 'boolean'],
            'prerequisites' => ['sometimes', 'array'],
            'prerequisites.*.subject_code' => ['required', 'string', 'max:50'],
            'prerequisites.*.prerequisite_code' => ['required', 'string', 'max:50'],
        ]);

        DB::transaction(function () use ($programme, $data) {
            $curriculum = $programme->curriculums()->where('status', 'active')->orderByDesc('version')->first();

            if (!$curriculum) {
                $curriculum = Curriculum::create([
                    'programme_id' => $programme->id,
                    'code' => $programme->code . '-CUR-' . date('Y'),
                    'version' => date('Y'),
                    'effective_intake' => date('Y') . '/01',
                    'total_semesters' => max(array_column($data['subjects'], 'semester_no')),
                    'total_credit_hours' => array_sum(array_column($data['subjects'], 'credits')),
                    'status' => 'active',
                ]);
            } else {
                $curriculum->update([
                    'total_semesters' => max(array_column($data['subjects'], 'semester_no')),
                    'total_credit_hours' => array_sum(array_column($data['subjects'], 'credits')),
                ]);
            }

            // Replace all curriculum subjects
            CurriculumSubject::where('curriculum_id', $curriculum->id)->delete();
            SubjectPrerequisite::where('curriculum_id', $curriculum->id)->delete();

            $subjectMap = [];
            $sort = 1;
            foreach ($data['subjects'] as $s) {
                $subject = Subject::updateOrCreate(
                    ['code' => $s['code']],
                    [
                        'name' => $s['name'],
                        'default_credit_hours' => $s['credits'],
                        'status' => 'active',
                    ]
                );
                $subjectMap[$s['code']] = $subject->id;

                CurriculumSubject::create([
                    'curriculum_id' => $curriculum->id,
                    'subject_id' => $subject->id,
                    'subject_category_id' => SubjectCategory::where('code', 'CORE')->first()->id,
                    'semester_no' => $s['semester_no'],
                    'credit_hours' => $s['credits'],
                    'is_compulsory' => $s['is_compulsory'] ?? true,
                    'is_elective' => false,
                    'is_one_time_requirement' => false,
                    'sort_order' => $sort++,
                ]);
            }

            // Create prerequisites
            foreach (($data['prerequisites'] ?? []) as $pr) {
                if (isset($subjectMap[$pr['subject_code']]) && isset($subjectMap[$pr['prerequisite_code']])) {
                    SubjectPrerequisite::create([
                        'curriculum_id' => $curriculum->id,
                        'subject_id' => $subjectMap[$pr['subject_code']],
                        'prerequisite_subject_id' => $subjectMap[$pr['prerequisite_code']],
                    ]);
                }
            }
        });

        return response()->json(['message' => 'Programme structure updated successfully.']);
    }
}