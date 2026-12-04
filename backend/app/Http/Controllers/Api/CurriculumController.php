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
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;

class CurriculumController extends Controller
{
    public function index(Request $request)
    {
        $query = Curriculum::with('programme:id,code,name')->withCount(['curriculumSubjects', 'students', 'studyPlans']);

        if ($request->filled('programme_id')) $query->where('programme_id', $request->query('programme_id'));
        if ($request->filled('status')) $query->where('status', $request->query('status'));
        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                  ->orWhere('version', 'like', "%{$search}%");
            });
        }

        $curriculums = $query->orderByDesc('id')->paginate($request->integer('per_page', 10));

        return response()->json([
            'curriculums' => $curriculums,
            'filters' => [
                'programmes' => Programme::orderBy('name')->get(['id', 'code', 'name']),
                'statuses' => ['active', 'inactive', 'draft'],
            ],
        ]);
    }

    public function options()
    {
        return response()->json([
            'programmes' => Programme::where('status', 'active')->orderBy('name')->get(['id', 'code', 'name']),
            'subjects' => Subject::where('status', 'active')->orderBy('code')->get(['id', 'code', 'name', 'default_credit_hours']),
            'categories' => SubjectCategory::orderBy('name')->get(['id', 'code', 'name']),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'programme_id' => ['required', 'exists:programmes,id'],
            'code' => ['required', 'string', 'max:50', 'unique:curriculums,code'],
            'version' => ['required', 'string', 'max:50', Rule::unique('curriculums')->where(fn ($q) => $q->where('programme_id', $request->programme_id))],
            'effective_intake' => ['nullable', 'string', 'max:50'],
            'total_semesters' => ['required', 'integer', 'min:1', 'max:20'],
            'status' => ['required', Rule::in(['active', 'inactive', 'draft'])],
        ]);
        $data['total_credit_hours'] = 0;

        $curriculum = Curriculum::create($data);
        return response()->json(['message' => 'Curriculum created successfully.', 'curriculum' => $curriculum->load('programme')], 201);
    }

    public function show(Curriculum $curriculum)
    {
        $curriculum->load([
            'programme',
            'curriculumSubjects.subject:id,code,name',
            'curriculumSubjects.subjectCategory:id,code,name',
            'subjectPrerequisites.subject:id,code,name',
            'subjectPrerequisites.prerequisiteSubject:id,code,name',
        ])->loadCount(['students', 'studyPlans', 'curriculumSubjects']);

        return response()->json(['curriculum' => $curriculum]);
    }

    public function update(Request $request, Curriculum $curriculum)
    {
        $data = $request->validate([
            'programme_id' => ['required', 'exists:programmes,id'],
            'code' => ['required', 'string', 'max:50', Rule::unique('curriculums', 'code')->ignore($curriculum->id)],
            'version' => ['required', 'string', 'max:50', Rule::unique('curriculums')->where(fn ($q) => $q->where('programme_id', $request->programme_id))->ignore($curriculum->id)],
            'effective_intake' => ['nullable', 'string', 'max:50'],
            'total_semesters' => ['required', 'integer', 'min:1', 'max:20'],
            'status' => ['required', Rule::in(['active', 'inactive', 'draft'])],
        ]);

        // Programme change allowed only if no students/study plans depend? safer to restrict if in use
        if ((int)$data['programme_id'] !== (int)$curriculum->programme_id && ($curriculum->students()->exists() || $curriculum->studyPlans()->exists())) {
            return response()->json(['message' => 'Cannot change programme for a curriculum already assigned to students or study plans.', 'errors' => ['programme_id' => ['Cannot change programme when curriculum is in use.']]], 422);
        }

        $curriculum->update($data);
        $this->recalculateTotals($curriculum);
        return response()->json(['message' => 'Curriculum updated successfully.', 'curriculum' => $curriculum->fresh('programme')]);
    }

    public function destroy(Curriculum $curriculum)
    {
        if ($curriculum->students()->exists() || $curriculum->studyPlans()->exists()) {
            return response()->json(['message' => 'Cannot delete a curriculum assigned to students or study plans. Deactivate it instead.'], 422);
        }
        $curriculum->delete();
        return response()->json(['message' => 'Curriculum deleted successfully.']);
    }

    public function deactivate(Curriculum $curriculum)
    {
        $curriculum->update(['status' => 'inactive']);
        return response()->json(['message' => 'Curriculum deactivated successfully.', 'curriculum' => $curriculum->fresh('programme')]);
    }

    public function addSubject(Request $request, Curriculum $curriculum)
    {
        $data = $request->validate([
            'subject_id' => ['required', 'exists:subjects,id'],
            'subject_category_id' => ['required', 'exists:subject_categories,id'],
            'semester_no' => ['required', 'integer', 'min:1', 'max:20'],
            'credit_hours' => ['required', 'integer', 'min:0', 'max:20'],
            'is_compulsory' => ['boolean'],
            'is_elective' => ['boolean'],
            'is_one_time_requirement' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        $exists = CurriculumSubject::where('curriculum_id', $curriculum->id)->where('subject_id', $data['subject_id'])->exists();
        if ($exists) {
            return response()->json(['message' => 'Subject is already assigned to this curriculum.', 'errors' => ['subject_id' => ['Subject already assigned.']]], 422);
        }

        $data['curriculum_id'] = $curriculum->id;
        $data['is_compulsory'] = $request->boolean('is_compulsory', true);
        $data['is_elective'] = $request->boolean('is_elective', false);
        $data['is_one_time_requirement'] = $request->boolean('is_one_time_requirement', false);
        $data['sort_order'] = $data['sort_order'] ?? 0;

        $cs = CurriculumSubject::create($data);
        $this->recalculateTotals($curriculum);

        return response()->json(['message' => 'Subject assigned successfully.', 'curriculum_subject' => $cs->load(['subject', 'subjectCategory'])], 201);
    }

    public function updateSubject(Request $request, Curriculum $curriculum, CurriculumSubject $curriculumSubject)
    {
        if ($curriculumSubject->curriculum_id !== $curriculum->id) abort(404);
        $data = $request->validate([
            'subject_category_id' => ['required', 'exists:subject_categories,id'],
            'semester_no' => ['required', 'integer', 'min:1', 'max:20'],
            'credit_hours' => ['required', 'integer', 'min:0', 'max:20'],
            'is_compulsory' => ['boolean'],
            'is_elective' => ['boolean'],
            'is_one_time_requirement' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);
        $data['is_compulsory'] = $request->boolean('is_compulsory', true);
        $data['is_elective'] = $request->boolean('is_elective', false);
        $data['is_one_time_requirement'] = $request->boolean('is_one_time_requirement', false);
        $data['sort_order'] = $data['sort_order'] ?? 0;

        $curriculumSubject->update($data);
        $this->recalculateTotals($curriculum);

        return response()->json(['message' => 'Curriculum subject updated successfully.', 'curriculum_subject' => $curriculumSubject->fresh(['subject', 'subjectCategory'])]);
    }

    public function removeSubject(Curriculum $curriculum, CurriculumSubject $curriculumSubject)
    {
        if ($curriculumSubject->curriculum_id !== $curriculum->id) abort(404);
        // Remove related prerequisites in this curriculum involving this subject? keep simple: also delete prereq rows referencing this subject
        SubjectPrerequisite::where('curriculum_id', $curriculum->id)
            ->where(function ($q) use ($curriculumSubject) {
                $q->where('subject_id', $curriculumSubject->subject_id)
                  ->orWhere('prerequisite_subject_id', $curriculumSubject->subject_id);
            })->delete();
        $curriculumSubject->delete();
        $this->recalculateTotals($curriculum);
        return response()->json(['message' => 'Subject removed from curriculum successfully.']);
    }

    public function addPrerequisite(Request $request, Curriculum $curriculum)
    {
        $data = $request->validate([
            'subject_id' => ['required', 'exists:subjects,id'],
            'prerequisite_subject_id' => ['required', 'exists:subjects,id', 'different:subject_id'],
        ]);
        // both must be in curriculum
        $subjectIds = CurriculumSubject::where('curriculum_id', $curriculum->id)->pluck('subject_id')->all();
        if (!in_array((int)$data['subject_id'], $subjectIds) || !in_array((int)$data['prerequisite_subject_id'], $subjectIds)) {
            return response()->json(['message' => 'Both subject and prerequisite must be assigned to this curriculum.', 'errors' => ['subject_id' => ['Both subjects must exist in this curriculum.']]], 422);
        }
        $exists = SubjectPrerequisite::where('curriculum_id', $curriculum->id)
            ->where('subject_id', $data['subject_id'])
            ->where('prerequisite_subject_id', $data['prerequisite_subject_id'])->exists();
        if ($exists) {
            return response()->json(['message' => 'Prerequisite already exists.', 'errors' => ['prerequisite_subject_id' => ['Prerequisite already exists.']]], 422);
        }
        $pr = SubjectPrerequisite::create([
            'curriculum_id' => $curriculum->id,
            'subject_id' => $data['subject_id'],
            'prerequisite_subject_id' => $data['prerequisite_subject_id'],
        ]);
        return response()->json(['message' => 'Prerequisite added successfully.', 'prerequisite' => $pr->load(['subject', 'prerequisiteSubject'])], 201);
    }

    public function removePrerequisite(Curriculum $curriculum, SubjectPrerequisite $prerequisite)
    {
        if ($prerequisite->curriculum_id !== $curriculum->id) abort(404);
        $prerequisite->delete();
        return response()->json(['message' => 'Prerequisite removed successfully.']);
    }

    private function recalculateTotals(Curriculum $curriculum): void
    {
        $totalCredits = (int) CurriculumSubject::where('curriculum_id', $curriculum->id)->sum('credit_hours');
        $curriculum->update(['total_credit_hours' => $totalCredits]);
    }
}
