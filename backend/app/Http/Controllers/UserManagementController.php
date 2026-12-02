<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\User;
use App\Services\UserPasswordService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Role;

class UserManagementController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->can('users.read'), 403);

        return view('users.index', ['users' => User::with('roles')->latest()->get(), 'roles' => Role::orderBy('name')->get()]);
    }

    public function store(Request $request, UserPasswordService $passwords): RedirectResponse
    {
        abort_unless($request->user()->can('users.create'), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:20'],
            'employee_code' => ['nullable', 'string', 'max:30', 'unique:users,employee_code'],
            'department' => ['nullable', 'string', 'max:100'],
            'designation' => ['nullable', 'string', 'max:100'],
            'password' => ['nullable', Password::defaults()],
            'role' => ['required', 'exists:roles,name'],
        ]);
        $role = $data['role'];
        $this->ensureRoleCanBeAssigned($request, $role);
        unset($data['role']);
        $usesDefault = blank($data['password'] ?? null);
        $data['password'] = Hash::make($usesDefault ? $passwords->defaultPassword() : $data['password']);
        $user = User::create($data);
        $user->forceFill(['must_change_password' => true])->save();
        $user->assignRole($role);

        return back()->with('success', 'User created successfully.'.($usesDefault ? ' They sign in with the default password and must change it at first sign-in.' : ''));
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()->can('users.update'), 403);
        $data = $request->validate(['status' => ['required', 'in:active,inactive'], 'role' => ['required', 'exists:roles,name']]);

        if ($user->is($request->user())) {
            return back()->with('error', 'You cannot change your own role or account status. Ask another administrator.');
        }
        $this->ensureRoleCanBeAssigned($request, $data['role']);
        if ($user->hasRole('Super Admin') && ! $request->user()->hasRole('Super Admin')) {
            return back()->with('error', 'Only a Super Admin can change another Super Admin account.');
        }
        $user->update(['status' => $data['status']]);
        $user->syncRoles([$data['role']]);

        return back()->with('success', 'User access updated.');
    }

    /**
     * HR / admin sets a new password for a user: the default one or one they type.
     * The user is asked to choose their own at the next sign-in.
     */
    public function resetPassword(Request $request, User $user, UserPasswordService $passwords): RedirectResponse
    {
        abort_unless($request->user()->can('users.update') || $request->user()->can('employees.update'), 403);
        abort_if($user->hasRole('Super Admin') && ! $request->user()->hasRole('Super Admin'), 403, 'Only a Super Admin can change another Super Admin password.');
        // HR (employees.update) may reset staff passwords, but not take over an administrator account.
        abort_if($user->hasRole('Admin') && ! $request->user()->can('users.update'), 403, 'Only a user administrator can change an Admin password.');
        if ($user->is($request->user())) {
            return back()->with('error', 'Change your own password from My account.');
        }
        $data = $request->validateWithBag('resetPassword', [
            'mode' => ['required', 'in:default,custom'],
            'password' => ['nullable', 'required_if:mode,custom', 'confirmed', Password::defaults()],
        ], ['password.required_if' => 'Enter the new password.']);

        $passwords->setByAdmin($user, $data['mode'] === 'custom' ? $data['password'] : null);
        ActivityLog::create(['user_id' => $request->user()->id, 'event' => 'user.password_reset', 'subject_type' => User::class, 'subject_id' => $user->id, 'properties' => ['mode' => $data['mode']], 'ip_address' => $request->ip()]);

        return back()->with('success', $data['mode'] === 'custom'
            ? 'Password changed for '.$user->name.'. Share it securely; they must choose their own at next sign-in.'
            : 'Password for '.$user->name.' reset to the default password. They must choose their own at next sign-in.');
    }

    private function ensureRoleCanBeAssigned(Request $request, string $role): void
    {
        abort_if($role === 'Super Admin' && ! $request->user()->hasRole('Super Admin'), 403, 'Only a Super Admin can grant the Super Admin role.');
    }
}
