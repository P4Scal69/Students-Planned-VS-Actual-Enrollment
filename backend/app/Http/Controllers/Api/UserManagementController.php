<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class UserManagementController extends Controller
{
    public function options()
    {
        return response()->json([
            'roles' => Role::orderBy('name')->get(['id','name']),
            'students' => Student::whereDoesntHave('user')->orderBy('student_code')->get(['id','student_code','full_name']),
            'statuses' => ['active', 'inactive'],
        ]);
    }

    public function index(Request $request)
    {
        $query = User::with(['role:id,name', 'student:id,student_code,full_name']);

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('username', 'like', "%{$search}%")
                  ->orWhere('name', 'like', "%{$search}%");
            });
        }
        if ($request->filled('role_id')) $query->where('role_id', $request->query('role_id'));
        if ($request->filled('status')) $query->where('status', $request->query('status'));

        $users = $query->orderBy('id')->paginate($request->integer('per_page', 15));

        return response()->json(['users' => $users]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'min:6'],
            'role_id' => ['required', 'exists:roles,id'],
            'status' => ['required', Rule::in(['active'])],
            'student_id' => ['nullable', 'exists:students,id'],
        ]);

        $role = Role::find($data['role_id']);
        
        // Singleton admin enforcement: only one admin can exist
        if ($role?->name === 'admin') {
            $existingAdmin = User::whereHas('role', function($q) { $q->where('name', 'admin'); })->first();
            if ($existingAdmin) {
                return response()->json(['message' => 'An admin account already exists. Only one admin account is allowed.', 'errors' => ['role_id' => ['Only one admin account is allowed.']]], 422);
            }
        }

        if ($role?->name === 'Programme Team') {
            if (empty($data['student_id'])) {
                return response()->json(['message' => 'Student users must be linked to a student profile.', 'errors' => ['student_id' => ['Select a student profile.']]], 422);
            }
            $linked = Student::where('id', $data['student_id'])->whereNotNull('user_id')->exists();
            if ($linked) {
                return response()->json(['message' => 'Selected student profile is already linked to a user.', 'errors' => ['student_id' => ['Student already has a user account.']]], 422);
            }
        } else {
            $data['student_id'] = null;
        }

        $user = User::create([
            'name' => $data['name'],
            'password' => Hash::make($data['password']),
            'role_id' => $data['role_id'],
            'status' => $data['status'],
        ]);

        if (!empty($data['student_id'])) {
            Student::where('id', $data['student_id'])->update(['user_id' => $user->id]);
        }

        return response()->json(['message' => 'User created successfully.', 'user' => $user->load(['role:id,name','student:id,student_code,full_name'])], 201);
    }

    public function update(Request $request, User $user)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'min:6'],
            'role_id' => ['required', 'exists:roles,id'],
            'status' => ['required', Rule::in(['active'])],
            'student_id' => ['nullable', 'exists:students,id'],
        ]);

        if ($request->user() && $request->user()->id === $user->id && $data['status'] !== 'active') {
            return response()->json(['message' => 'You cannot change your own account status.', 'errors' => ['status' => ['Cannot change the currently logged-in account status.']]], 422);
        }

        $role = Role::find($data['role_id']);
        $studentId = $data['student_id'] ?? null;
        
        // Singleton admin enforcement: only one admin can exist (exclude current user)
        if ($role?->name === 'admin') {
            $existingAdmin = User::whereHas('role', function($q) { $q->where('name', 'admin'); })->where('id', '!=', $user->id)->first();
            if ($existingAdmin) {
                return response()->json(['message' => 'An admin account already exists. Only one admin account is allowed.', 'errors' => ['role_id' => ['Only one admin account is allowed.']]], 422);
            }
        }

        if ($role?->name === 'Programme Team') {
            // allow keeping existing linked student
            $currentStudentId = $user->student?->id;
            if (!$studentId && $currentStudentId) $studentId = $currentStudentId;
            if (!$studentId) {
                return response()->json(['message' => 'Student users must be linked to a student profile.', 'errors' => ['student_id' => ['Select a student profile.']]], 422);
            }
            $linked = Student::where('id', $studentId)->whereNotNull('user_id')->where('user_id', '!=', $user->id)->exists();
            if ($linked) {
                return response()->json(['message' => 'Selected student profile is already linked to another user.', 'errors' => ['student_id' => ['Student already has a user account.']]], 422);
            }
        } else {
            $studentId = null;
        }

        $user->name = $data['name'];
        $user->role_id = $data['role_id'];
        $user->status = $data['status'];
        if (!empty($data['password'])) $user->password = Hash::make($data['password']);
        $user->save();

        // unlink previous if changed
        Student::where('user_id', $user->id)->when($studentId, fn($q)=>$q->where('id','!=',$studentId))->update(['user_id' => null]);
        if ($studentId) Student::where('id', $studentId)->update(['user_id' => $user->id]);

        AuditLog::log('user_updated', $request->user(), $user->username, [
            'role' => $role?->name,
            'status' => $data['status'],
            'student_id' => $studentId,
        ]);

        return response()->json(['message' => 'User updated successfully.', 'user' => $user->fresh()->load(['role:id,name','student:id,student_code,full_name'])]);
    }

    public function resetPassword(Request $request, User $user)
    {
        $validated = $request->validate([
            'password' => ['required', 'string', 'min:8', 'max:255'],
        ]);

        $user->update([
            'password' => Hash::make($validated['password']),
            'must_change_password' => true,
        ]);

        $user->tokens()->delete();

        AuditLog::log('password_reset', $request->user(), $user->username, [
            'must_change_password' => true,
        ]);

        return response()->json([
            'message' => "Password reset for {$user->username}. They will need to change it on their next login.",
        ]);
    }

    public function destroy(Request $request, User $user)
    {
        if ($request->user() && $request->user()->id === $user->id) {
            return response()->json(['message' => 'You cannot delete your own account.'], 422);
        }
        $username = $user->username;
        Student::where('user_id', $user->id)->update(['user_id' => null]);
        $user->tokens()->delete();
        $user->delete();

        AuditLog::log('user_deleted', $request->user(), $username, []);

        return response()->json(['message' => 'User deleted successfully.']);
    }

    public function toggleStatus(Request $request, User $user)
    {
        if ($request->user() && $request->user()->id === $user->id) {
            return response()->json(['message' => 'You cannot change status of your own account.'], 422);
        }
        $oldStatus = $user->status;
        $user->status = $user->status === 'active' ? 'inactive' : 'active';
        $user->save();

        AuditLog::log('user_status_changed', $request->user(), $user->username, [
            'old_status' => $oldStatus,
            'new_status' => $user->status,
        ]);

        return response()->json(['message' => 'User status updated.', 'user' => $user->fresh()->load(['role:id,name','student:id,student_code,full_name'])]);
    }
}
