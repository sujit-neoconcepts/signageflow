<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'login' => ['required_without:email', 'nullable', 'string', 'max:255'],
            'email' => ['required_without:login', 'nullable', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        $identifier = trim((string) ($credentials['login'] ?? $credentials['email'] ?? ''));
        $errorKey = $request->filled('login') ? 'login' : 'email';

        if ($identifier === '') {
            throw ValidationException::withMessages([
                $errorKey => ['Please enter your email, phone number, or employee ID.'],
            ]);
        }

        $user = $this->resolveLoginUser($identifier, $errorKey);

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages([
                $errorKey => ['The provided credentials are incorrect.'],
            ]);
        }

        $hasHrmsEmployee = class_exists(\SignageFlow\Hrms\Models\Employee::class)
            && \SignageFlow\Hrms\Models\Employee::active()->where('user_id', $user->id)->exists();

        if (! $user->can('task_MyTasksList') && ! $user->can('expense_list') && ! $hasHrmsEmployee && ! $user->can('hrmsAttendance_self') && ! $user->can('hrmsLeave_self')) {
            abort(403, 'You do not have mobile app access.');
        }

        $user->tokens()->where('name', 'mobile-app')->delete();
        $token = $user->createToken('mobile-app', ['mobile:tasks'])->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => $this->formatUser($user),
        ]);
    }

    protected function resolveLoginUser(string $identifier, string $errorKey): ?User
    {
        if (str_contains($identifier, '@')) {
            return User::whereRaw('LOWER(email) = ?', [mb_strtolower($identifier)])->first();
        }

        if (class_exists(\SignageFlow\Hrms\Models\Employee::class)) {
            $employee = \SignageFlow\Hrms\Models\Employee::active()
                ->whereNotNull('user_id')
                ->whereRaw('LOWER(emp_code) = ?', [mb_strtolower($identifier)])
                ->with('user')
                ->first();

            if ($employee?->user) {
                return $employee->user;
            }
        }

        $digits = preg_replace('/\D+/', '', $identifier);
        if ($digits === '' || strlen($digits) < 7) {
            return null;
        }

        $last10 = strlen($digits) >= 10 ? substr($digits, -10) : null;

        $candidates = User::query()
            ->whereNotNull('phone')
            ->where('phone', '!=', '')
            ->where(function ($query) use ($identifier, $digits, $last10) {
                $query->where('phone', $identifier)
                    ->orWhere('phone', $digits);

                if ($last10 !== null) {
                    $query->orWhere('phone', 'LIKE', '%'.$last10);
                }
            })
            ->get();

        $matches = $candidates->filter(function (User $candidate) use ($digits, $last10) {
            $candidateDigits = preg_replace('/\D+/', '', (string) $candidate->phone);
            if ($candidateDigits === '') {
                return false;
            }
            if ($candidateDigits === $digits) {
                return true;
            }
            if ($last10 !== null && strlen($candidateDigits) >= 10) {
                return substr($candidateDigits, -10) === $last10;
            }

            return false;
        })->values();

        if ($matches->count() > 1) {
            throw ValidationException::withMessages([
                $errorKey => ['Multiple accounts are associated with this phone number. Please sign in with your email or Employee ID.'],
            ]);
        }

        return $matches->first();
    }

    public function me(Request $request)
    {
        return response()->json([
            'user' => $this->formatUser($request->user()),
        ]);
    }

    protected function formatUser(User $user): array
    {
        $hrmsEmployee = class_exists(\SignageFlow\Hrms\Models\Employee::class)
            ? \SignageFlow\Hrms\Models\Employee::active()
                ->with(['department:id,name', 'designation:id,name', 'workLocation:id,name'])
                ->where('user_id', $user->id)
                ->first([
                    'id', 'emp_code', 'full_name', 'avatar_path', 'department_id', 'designation_id',
                    'work_location_id', 'date_of_joining', 'employment_status',
                    'profile_status', 'profile_rejection_reason',
                ])
            : null;
        $hasHrmsEmployee = $hrmsEmployee !== null;
        $fullName = trim((string) ($hrmsEmployee?->full_name ?? '')) ?: $user->name;
        $profileStatus = $hrmsEmployee?->profile_status ?? 'approved';
        $disk = config('hrms.storage_disk', 'local');
        $avatarUrl = ($hrmsEmployee?->avatar_path && Storage::disk($disk)->exists($hrmsEmployee->avatar_path))
            ? route('mobile.hrms.profile.document', ['type' => 'avatar'])
            : null;

        return [
            'id' => $user->id,
            'name' => $fullName,
            'full_name' => $fullName,
            'email' => $user->email,
            'phone' => $user->phone,
            'emp_code' => $hrmsEmployee?->emp_code,
            'avatar_url' => $avatarUrl,
            'profile_status' => $profileStatus,
            'profile_rejection_reason' => $hrmsEmployee?->profile_rejection_reason,
            'profile_completed' => in_array($profileStatus, ['submitted', 'approved'], true),
            'employee' => $hrmsEmployee ? [
                'emp_code' => $hrmsEmployee->emp_code,
                'department' => $hrmsEmployee->department?->name,
                'designation' => $hrmsEmployee->designation?->name,
                'work_location' => $hrmsEmployee->workLocation?->name,
                'date_of_joining' => $hrmsEmployee->date_of_joining?->format('d-m-Y'),
                'employment_status' => $hrmsEmployee->employment_status,
                'profile_status' => $profileStatus,
                'profile_rejection_reason' => $hrmsEmployee->profile_rejection_reason,
            ] : null,
            'permissions' => [
                'expense_back_date_entry' => $user->can('expense_back_date_entry'),
                'hrms_enabled' => $hasHrmsEmployee || $user->can('hrmsAttendance_self') || $user->can('hrmsLeave_self'),
                'hrms_attendance' => $hasHrmsEmployee || $user->can('hrmsAttendance_self'),
                'hrms_leave' => $hasHrmsEmployee || $user->can('hrmsLeave_self'),
                'hrms_payslips' => $hasHrmsEmployee || $user->can('hrmsPayroll_selfPayslip'),
            ],
        ];
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Logged out successfully.']);
    }
}
