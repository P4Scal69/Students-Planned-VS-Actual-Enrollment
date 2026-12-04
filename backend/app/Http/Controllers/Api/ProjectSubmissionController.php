<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ProjectSubmission;
use App\Models\Student;
use Illuminate\Http\Request;

class ProjectSubmissionController extends Controller
{
    private function student(Request $request): Student
    {
        $student = Student::where('user_id', $request->user()->id)->first();
        abort_unless($student, 404, 'Student profile not found.');
        return $student;
    }

    public function studentShow(Request $request)
    {
        $student = $this->student($request);
        $submission = ProjectSubmission::where('student_id', $student->id)->first();
        return response()->json([
            'submission' => $submission,
            'student' => $student->load('programme:id,code,name')->only(['id','student_code','full_name','email','intake','programme_id','programme']),
        ]);
    }

    public function studentStore(Request $request)
    {
        $student = $this->student($request);
        $data = $request->validate([
            'project_title' => ['required', 'string', 'max:255'],
            'supervisor_preference_1' => ['nullable', 'string', 'max:255'],
            'supervisor_preference_2' => ['nullable', 'string', 'max:255'],
            'supervisor_preference_3' => ['nullable', 'string', 'max:255'],
        ]);

        $existing = ProjectSubmission::where('student_id', $student->id)->first();
        $submission = ProjectSubmission::updateOrCreate(
            ['student_id' => $student->id],
            $data + ['status' => $existing->status ?? 'submitted']
        );

        return response()->json([
            'message' => $existing ? 'Project submission updated.' : 'Project submission submitted.',
            'submission' => $submission->fresh(),
        ]);
    }

    public function adminIndex(Request $request)
    {
        $query = ProjectSubmission::with(['student:id,student_code,full_name,email,intake,programme_id,current_semester,study_mode', 'student.programme:id,code,name']);
        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('project_title', 'like', "%{$search}%")
                  ->orWhere('supervisor_preference_1', 'like', "%{$search}%")
                  ->orWhere('supervisor_preference_2', 'like', "%{$search}%")
                  ->orWhere('supervisor_preference_3', 'like', "%{$search}%")
                  ->orWhereHas('student', fn($s) => $s->where('student_code','like',"%{$search}%")->orWhere('full_name','like',"%{$search}%"));
            });
        }
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        $submissions = $query->orderByDesc('updated_at')->paginate($request->integer('per_page', 15));
        return response()->json(['submissions' => $submissions]);
    }

    public function adminUpdate(Request $request, ProjectSubmission $projectSubmission)
    {
        $data = $request->validate([
            'status' => ['nullable', 'string', 'in:submitted,reviewed,approved,rejected'],
            'admin_notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $filtered = [];
        foreach ($data as $k => $v) { if ($v !== null) $filtered[$k] = $v; }
        $projectSubmission->update($filtered);
        return response()->json([
            'message' => 'Project submission updated.',
            'submission' => $projectSubmission->fresh(['student:id,student_code,full_name,email,intake,programme_id,current_semester,study_mode','student.programme:id,code,name']),
        ]);
    }
}
