<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        $validated = $request->validate([
            'username' => ['required', 'string', 'unique:users,username', 'max:50'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'name' => ['required', 'string', 'max:100'],
        ]);

        $studentRole = Role::where('name', 'Programme Team')->first();
        if (! $studentRole) {
            $studentRole = Role::firstOrCreate(['name' => 'Programme Team']);
        }

        $user = User::create([
            'role_id' => $studentRole->id,
            'username' => $validated['username'],
            'name' => $validated['name'],
            'password' => Hash::make($validated['password']),
            'status' => 'active',
        ]);

        $token = $user->createToken('sapems-spa')->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => $this->userPayload($user),
            'message' => 'Account created successfully.',
        ], 201);
    }

    public function login(Request $request)
    {
        $validated = $request->validate([
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $user = User::with(['role', 'student'])->where('username', $validated['username'])->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            AuditLog::log('login_failed', null, $validated['username'], ['reason' => 'invalid_credentials']);

            throw ValidationException::withMessages([
                'username' => ['The provided credentials are incorrect.'],
            ]);
        }

        $user->tokens()->delete();
        $token = $user->createToken('sapems-spa')->plainTextToken;

        AuditLog::log('login', $user, $user->username, []);

        return response()->json([
            'token' => $token,
            'user' => $this->userPayload($user),
        ]);
    }

    public function changePassword(Request $request)
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = $request->user();

        if (! Hash::check($validated['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['Current password is incorrect.'],
            ]);
        }

        $user->update([
            'password' => Hash::make($validated['password']),
            'must_change_password' => false,
        ]);

        $currentTokenId = $request->user()->currentAccessToken()?->id;
        $revokedCount = $currentTokenId
            ? $request->user()->tokens()->where('id', '!=', $currentTokenId)->delete()
            : $request->user()->tokens()->delete();

        AuditLog::log('password_changed', $user, $user->username, [
            'other_sessions_revoked' => $revokedCount,
        ]);

        return response()->json(['message' => 'Password changed successfully.']);
    }

    public function listUsers(Request $request)
    {
        $this->authorize('role:admin');

        $query = User::with('role');

        if ($search = $request->string('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('username', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%");
            });
        }

        $users = $query->orderBy('created_at', 'desc')->get(['id', 'username', 'name', 'status', 'role_id', 'created_at']);

        return response()->json(['users' => $users]);
    }

    public function resetUserPassword(Request $request, User $user)
    {
        $this->authorize('role:admin');

        $validated = $request->validate([
            'password' => ['required', 'string', 'min:8'],
        ]);

        $user->update(['password' => Hash::make($validated['password'])]);

        return response()->json(['message' => 'Password reset successfully.']);
    }

    public function me(Request $request)
    {
        $user = $request->user()->load(['role', 'student']);
        return response()->json(['user' => $this->userPayload($user)]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();
        return response()->json(['message' => 'Logged out successfully.']);
    }

    private function userPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'username' => $user->username,
            'name' => $user->name,
            'status' => $user->status,
            'must_change_password' => $user->must_change_password,
            'role' => $user->role?->name,
            'student_id' => $user->student?->id,
            'student_code' => $user->student?->student_code,
        ];
    }
}
