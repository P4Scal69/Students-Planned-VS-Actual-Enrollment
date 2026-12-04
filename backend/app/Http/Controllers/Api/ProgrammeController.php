<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Programme;
use App\Models\Curriculum;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Carbon\Carbon;

class ProgrammeController extends Controller
{
    public function index(Request $request)
    {
        $query = Programme::withCount(['curriculums', 'students']);

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                  ->orWhere('name', 'like', "%{$search}%");
            });
        }
        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        $programmes = $query->orderBy('code')->paginate($request->integer('per_page', 10));

        return response()->json([
            'programmes' => $programmes,
            'filters' => [
                'statuses' => ['active', 'inactive'],
            ],
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', 'unique:programmes,code'],
            'name' => ['required', 'string', 'max:255'],
            'level' => ['nullable', 'string', 'max:100'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        $programme = Programme::create($data);

        // Auto-create default curriculum
        $year = Carbon::now()->year;
        $intakeMonth = Carbon::now()->month < 6 ? '01' : '07';
        
        Curriculum::create([
            'programme_id' => $programme->id,
            'code' => "{$programme->code}-CUR-{$year}",
            'version' => (string) $year,
            'effective_intake' => "{$year}/{$intakeMonth}",
            'total_semesters' => 12,
            'total_credit_hours' => 0,
            'status' => 'active',
        ]);

        return response()->json([
            'message' => 'Programme created successfully with default curriculum.',
            'programme' => $programme->fresh()->loadCount(['curriculums', 'students']),
        ], 201);
    }

    public function show(Programme $programme)
    {
        $programme->loadCount(['students', 'curriculums']);

        return response()->json(['programme' => $programme]);
    }

    public function update(Request $request, Programme $programme)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', Rule::unique('programmes', 'code')->ignore($programme->id)],
            'name' => ['required', 'string', 'max:255'],
            'level' => ['nullable', 'string', 'max:100'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        $programme->update($data);
        return response()->json([
            'message' => 'Programme updated successfully.',
            'programme' => $programme->fresh()->loadCount(['curriculums', 'students']),
        ]);
    }

    public function destroy(Programme $programme)
    {
        $programme->load(['students', 'curriculums.students', 'curriculums.studyPlans']);

        if ($programme->students->count() > 0) {
            return response()->json([
                'message' => 'Cannot delete a programme that has linked students. Deactivate it instead.',
            ], 422);
        }

        // Delete curriculums that have no students/study plans
        foreach ($programme->curriculums as $curriculum) {
            if ($curriculum->students->count() > 0 || $curriculum->studyPlans->count() > 0) {
                return response()->json([
                    'message' => 'Cannot delete programme: curriculum "'.$curriculum->code.'" has linked students or study plans.',
                ], 422);
            }
            $curriculum->delete();
        }

        $programme->delete();
        return response()->json(['message' => 'Programme deleted successfully.']);
    }

    public function deactivate(Programme $programme)
    {
        $programme->update(['status' => 'inactive']);
        return response()->json([
            'message' => 'Programme deactivated successfully.',
            'programme' => $programme->fresh()->loadCount(['curriculums', 'students']),
        ]);
    }
}
