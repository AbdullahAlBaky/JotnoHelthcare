<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\DoctorProfile;
use App\Models\LocalPasswordReset;
use App\Models\MedicalHistory;
use App\Models\PatientProfile;
use App\Models\User;
use App\Services\ClinicalAccessService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'role' => ['required', Rule::in(['patient', 'caregiver', 'duty_doctor', 'specialist_doctor'])],
            'phone' => ['nullable', 'string', 'max:30'],
            // Optional patient fields
            'date_of_birth' => ['nullable', 'date'],
            'age' => ['nullable', 'integer', 'min:0', 'max:130'],
            'gender' => ['nullable', 'string', 'max:30'],
            // Optional doctor fields
            'department_id' => ['nullable', 'exists:departments,id'],
            'license_number' => ['nullable', 'string', 'max:80'],
            'qualification' => ['nullable', 'string', 'max:150'],
            'specialization' => ['nullable', 'string', 'max:150'],
        ]);

        $isDoctor = in_array($validated['role'], ['duty_doctor', 'specialist_doctor'], true);

        $user = User::create([
            'name' => $validated['name'],
            'email' => strtolower($validated['email']),
            'password' => Hash::make($validated['password']),
            'role' => $validated['role'],
            'phone' => $validated['phone'] ?? null,
            'is_active' => true,
            'is_verified' => ! $isDoctor,
        ]);

        if ($validated['role'] === 'patient') {
            $age = $validated['age'] ?? null;
            if (! $age && ! empty($validated['date_of_birth'])) {
                $age = \Carbon\Carbon::parse($validated['date_of_birth'])->age;
            }
            $defaultDutyDoctor = User::where('role', 'duty_doctor')
                ->whereHas('doctorProfile', fn ($q) => $q->where('verification_status', 'verified'))
                ->first();

            PatientProfile::create([
                'user_id' => $user->id,
                'date_of_birth' => $validated['date_of_birth'] ?? null,
                'age' => $age,
                'gender' => $validated['gender'] ?? null,
                'phone' => $validated['phone'] ?? null,
                'assigned_duty_doctor_id' => $defaultDutyDoctor?->id,
            ]);
            MedicalHistory::create(['patient_id' => $user->id, 'updated_by' => $user->id]);
        } elseif ($isDoctor) {
            $defaultDept = $validated['department_id'] ?? Department::where('name', 'General Medicine')->value('id');
            DoctorProfile::create([
                'user_id' => $user->id,
                'department_id' => $defaultDept,
                'doctor_type' => $validated['role'] === 'specialist_doctor' ? 'specialist' : 'duty',
                'license_number' => $validated['license_number'] ?? null,
                'qualification' => $validated['qualification'] ?? null,
                'specialization' => $validated['specialization'] ?? null,
                'verification_status' => 'pending',
            ]);
            // Notify administrators of pending doctor verification
            User::where('role', 'admin')->each(function ($admin) use ($user) {
                ClinicalAccessService::notify(
                    $admin->id,
                    'doctor_verification',
                    'New Doctor Registration Pending Verification',
                    "{$user->name} ({$user->role}) registered and requires credential verification.",
                    'high',
                    '/admin/dashboard'
                );
            });
        }

        $token = $user->createToken('jotno-web')->plainTextToken;
        ClinicalAccessService::log($user, 'auth.register', 'User', $user->id, ['role' => $user->role], $request);

        return response()->json([
            'message' => 'Registration successful.',
            'token' => $token,
            'user' => $this->formatUser($user->fresh(['patientProfile', 'doctorProfile.department'])),
        ], 201);
    }

    public function login(Request $request)
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', strtolower($validated['email']))->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            ClinicalAccessService::log(null, 'auth.login_failed', 'User', $user?->id, ['email' => $validated['email']], $request);
            return response()->json(['message' => 'Invalid email or password.'], 401);
        }

        if (! $user->is_active) {
            return response()->json(['message' => 'Your account has been deactivated. Contact an administrator.'], 403);
        }

        $token = $user->createToken('jotno-web')->plainTextToken;
        ClinicalAccessService::log($user, 'auth.login', 'User', $user->id, ['role' => $user->role], $request);

        return response()->json([
            'message' => 'Login successful.',
            'token' => $token,
            'user' => $this->formatUser($user->load(['patientProfile.assignedDutyDoctor', 'doctorProfile.department'])),
        ]);
    }

    public function logout(Request $request)
    {
        $user = $request->user();
        $request->user()->currentAccessToken()?->delete();
        ClinicalAccessService::log($user, 'auth.logout', 'User', $user->id, [], $request);

        return response()->json(['message' => 'Logged out successfully.']);
    }

    public function me(Request $request)
    {
        $user = $request->user()->load(['patientProfile.assignedDutyDoctor', 'doctorProfile.department']);
        return response()->json([
            'user' => $this->formatUser($user),
            'unread_notifications' => $user->userNotifications()->whereNull('read_at')->count(),
        ]);
    }

    public function updateAccount(Request $request)
    {
        $user = $request->user();
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'current_password' => ['nullable', 'string'],
            'new_password' => ['nullable', 'string', 'min:8', 'confirmed'],
        ]);

        if (! empty($validated['name'])) {
            $user->name = $validated['name'];
        }
        if (array_key_exists('phone', $validated)) {
            $user->phone = $validated['phone'];
        }
        if (! empty($validated['new_password'])) {
            if (empty($validated['current_password']) || ! Hash::check($validated['current_password'], $user->password)) {
                return response()->json(['message' => 'Current password is incorrect.'], 422);
            }
            $user->password = Hash::make($validated['new_password']);
        }
        $user->save();

        ClinicalAccessService::log($user, 'auth.account_updated', 'User', $user->id, [], $request);

        return response()->json([
            'message' => 'Account settings updated.',
            'user' => $this->formatUser($user->fresh(['patientProfile', 'doctorProfile.department'])),
        ]);
    }

    public function requestPasswordReset(Request $request)
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
        ]);

        $email = strtolower($validated['email']);
        $user = User::where('email', $email)->first();

        if (! $user) {
            return response()->json(['message' => 'No account found with that email address.'], 404);
        }

        $code = str_pad((string) random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
        LocalPasswordReset::create([
            'email' => $email,
            'reset_code' => $code,
            'expires_at' => now()->addMinutes(15),
        ]);

        ClinicalAccessService::log($user, 'auth.password_reset_requested', 'User', $user->id, [], $request);

        return response()->json([
            'message' => 'Local password reset code generated (valid for 15 minutes).',
            'local_reset_notice' => 'Because JotnoHealthcare operates locally without external email APIs, your one-time verification code is displayed below for local reset.',
            'reset_code' => $code,
            'expires_in_minutes' => 15,
        ]);
    }

    public function confirmPasswordReset(Request $request)
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'reset_code' => ['required', 'string', 'size:6'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $email = strtolower($validated['email']);
        $record = LocalPasswordReset::where('email', $email)
            ->where('reset_code', $validated['reset_code'])
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->latest()
            ->first();

        if (! $record) {
            return response()->json(['message' => 'Invalid or expired reset code.'], 422);
        }

        $user = User::where('email', $email)->firstOrFail();
        $user->password = Hash::make($validated['password']);
        $user->save();
        $user->tokens()->delete();

        $record->used_at = now();
        $record->save();

        ClinicalAccessService::log($user, 'auth.password_reset_completed', 'User', $user->id, [], $request);

        return response()->json(['message' => 'Password has been reset successfully. Please sign in with your new password.']);
    }

    private function formatUser(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'phone' => $user->phone,
            'is_active' => $user->is_active,
            'is_verified' => $user->is_verified,
            'patient_profile' => $user->patientProfile,
            'doctor_profile' => $user->doctorProfile,
        ];
    }
}
