<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password', 'phone', 'employee_code', 'department', 'designation', 'status', 'preferred_language', 'email_verified_at'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    public function scopeActive(Builder $query): void
    {
        $query->where('status', 'active');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function assignedTasks(): HasMany
    {
        return $this->hasMany(Task::class, 'assigned_to');
    }

    public function premises(): BelongsToMany
    {
        return $this->belongsToMany(Premises::class);
    }

    public function assignedServiceJobs(): HasMany
    {
        return $this->hasMany(ServiceJob::class, 'assigned_to');
    }

    public function employeeProfile(): HasOne
    {
        return $this->hasOne(EmployeeProfile::class);
    }

    public function leaveBalances(): HasMany
    {
        return $this->hasMany(LeaveBalance::class);
    }

    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }

    public function expenseVouchers(): HasMany
    {
        return $this->hasMany(ExpenseVoucher::class);
    }

    public function pushDevices(): HasMany
    {
        return $this->hasMany(PushDevice::class);
    }

    /**
     * Sections of the mobile app this user may open. Attendance is open to every employee.
     *
     * @return array{service_jobs: bool, complaints: bool, workflow: bool, attendance: bool, hr: bool, library: bool}
     */
    public function appAccess(): array
    {
        return [
            'service_jobs' => $this->canAny(['service_jobs.view_own', 'service_jobs.read']),
            'complaints' => $this->canAny(['complaints.view_own', 'complaints.read']),
            'workflow' => $this->canAny(['tasks.view_own', 'tasks.read']),
            'attendance' => true,
            'hr' => $this->can('app.hr'),
            'library' => $this->can('library.read'),
        ];
    }

    public function payrollEntries(): HasMany
    {
        return $this->hasMany(PayrollEntry::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'must_change_password' => 'boolean',
            'password_changed_at' => 'datetime',
            'dashboard_preferences' => 'array',
        ];
    }
}
