<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LoadHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LoadHistoryController extends Controller
{
    public function index(Request $request)
    {
        $histories = LoadHistory::forUser(Auth::id())
            ->orderByDesc('updated_at')
            ->get(['id', 'name', 'grade_file_name', 'plan_file_name', 'selected_programme', 'notes', 'created_at', 'updated_at']);

        return response()->json(['histories' => $histories]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'grade_file_name' => ['nullable', 'string', 'max:255'],
            'plan_file_name' => ['nullable', 'string', 'max:255'],
            'selected_programme' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string'],
            'compare_results' => ['required', 'array'],
            'grade_preview' => ['nullable', 'array'],
            'intake_overrides' => ['nullable', 'array'],
        ]);

        $history = LoadHistory::create([
            'user_id' => Auth::id(),
            'name' => $validated['name'],
            'grade_file_name' => $validated['grade_file_name'] ?? null,
            'plan_file_name' => $validated['plan_file_name'] ?? null,
            'selected_programme' => $validated['selected_programme'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'compare_results' => $validated['compare_results'],
            'grade_preview' => $validated['grade_preview'] ?? null,
            'intake_overrides' => $validated['intake_overrides'] ?? null,
        ]);

        return response()->json([
            'message' => 'Comparison saved to load history.',
            'history' => $history->load('user:id,username,name'),
        ], 201);
    }

    public function show(LoadHistory $loadHistory)
    {
        if ($loadHistory->user_id !== Auth::id()) {
            return response()->json(['message' => 'Not found.'], 404);
        }

        return response()->json(['history' => $loadHistory->load('user:id,username,name')]);
    }

    public function update(Request $request, LoadHistory $loadHistory)
    {
        if ($loadHistory->user_id !== Auth::id()) {
            return response()->json(['message' => 'Not found.'], 404);
        }

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'notes' => ['sometimes', 'string'],
        ]);

        if (isset($validated['name'])) {
            $loadHistory->name = $validated['name'];
        }
        if (isset($validated['notes'])) {
            $loadHistory->notes = $validated['notes'];
        }

        if ($loadHistory->isDirty()) {
            $loadHistory->save();
        }

        return response()->json([
            'message' => 'Load history updated.',
            'history' => $loadHistory->fresh(),
        ]);
    }

    public function destroy(LoadHistory $loadHistory)
    {
        if ($loadHistory->user_id !== Auth::id()) {
            return response()->json(['message' => 'Not found.'], 404);
        }

        $loadHistory->delete();

        return response()->json(['message' => 'Load history deleted.']);
    }
}