<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\View\View;

class AttendanceDayStatusRepairController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorizeAttendanceRepair($request);
        $filters = $this->validatedFilters($request);
        Artisan::call('attendance:fix-half-days', $this->commandOptions($filters));
        $preview = trim(Artisan::output());

        return view('attendance.fix-half-days', [
            'filters' => $filters,
            'preview' => $preview,
            'hasMatches' => preg_match('/Preview only: [1-9]\d* record/', $preview) === 1,
        ]);
    }

    public function apply(Request $request): RedirectResponse
    {
        $this->authorizeAttendanceRepair($request);
        $filters = $this->validatedFilters($request);
        Artisan::call('attendance:fix-half-days', $this->commandOptions($filters) + ['--apply' => true]);

        return redirect()
            ->route('attendance.half-day-fix', $filters)
            ->with('repairResult', trim(Artisan::output()));
    }

    /** @return array{from: string, to: string, employee_code?: string|null} */
    private function validatedFilters(Request $request): array
    {
        return $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'employee_code' => ['nullable', 'string', 'max:100'],
        ]);
    }

    /** @param array{from: string, to: string, employee_code?: string|null} $filters
     * @return array<string, string>
     */
    private function commandOptions(array $filters): array
    {
        $options = [
            '--from' => $filters['from'],
            '--to' => $filters['to'],
        ];

        if (filled($filters['employee_code'] ?? null)) {
            $options['--employee-code'] = $filters['employee_code'];
        }

        return $options;
    }

    private function authorizeAttendanceRepair(Request $request): void
    {
        $user = $request->user();
        abort_unless(
            $user->hasAnyRole(['Admin', 'Super Admin']) && $user->can('attendance.approve'),
            403,
        );
    }
}
