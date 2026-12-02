<?php

namespace App\Http\Controllers;

use App\Models\PayrollEntry;
use App\Models\PayrollRun;
use App\Notifications\GeneralNotification;
use App\Services\PayrollService;
use App\Support\Notifier;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;

class PayrollController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->can('payroll.read'), 403);
        $selectedRun = $request->filled('run')
            ? PayrollRun::query()->with(['entries.user.employeeProfile', 'generator', 'approver'])->findOrFail($request->integer('run'))
            : PayrollRun::query()->with(['entries.user.employeeProfile', 'generator', 'approver'])->latest('payroll_month')->first();
        $selectedRun?->entries->each(fn (PayrollEntry $entry) => $entry->setAttribute(
            'salary_slip_url',
            URL::temporarySignedRoute('salary-slips.download', now()->addHour(), ['payrollEntry' => $entry]),
        ));

        return view('payroll.index', [
            'runs' => PayrollRun::query()->withCount('entries')->withSum('entries', 'net_amount')->latest('payroll_month')->get(),
            'selectedRun' => $selectedRun,
        ]);
    }

    public function generate(Request $request, PayrollService $payroll): RedirectResponse
    {
        abort_unless($request->user()->can('payroll.create'), 403);
        $validated = $request->validate(['month' => ['required', 'date_format:Y-m'], 'notes' => ['nullable', 'string', 'max:2000']]);
        $run = $payroll->generate($validated['month'], $request->user(), $validated['notes'] ?? null);

        return redirect()->route('payroll.index', ['run' => $run])->with('success', 'Payroll calculated successfully.');
    }

    public function approve(Request $request, PayrollRun $payrollRun): RedirectResponse
    {
        abort_unless($request->user()->can('payroll.approve'), 403);
        abort_unless($payrollRun->status === 'draft', 422, 'Only draft payroll can be approved.');
        abort_if($payrollRun->entries()->doesntExist(), 422, 'Generate payroll entries before approval.');
        DB::transaction(function () use ($request, $payrollRun): void {
            $payrollRun->update(['status' => 'approved', 'approved_by' => $request->user()->id, 'approved_at' => now()]);
            $payrollRun->entries()->update(['status' => 'approved']);
        });

        $monthLabel = CarbonImmutable::createFromFormat('Y-m-d', $payrollRun->payroll_month.'-01')->format('F Y');
        $payrollRun->entries()->with('user')->get()->each(fn (PayrollEntry $entry) => Notifier::user($entry->user, new GeneralNotification(
            'Salary slip ready',
            'Your salary slip for '.$monthLabel.' is available. Net pay ₹'.number_format((float) $entry->net_amount, 2).'.',
            'payroll',
            ['payroll_entry_id' => $entry->id],
            'wallet-cards',
        )));

        return back()->with('success', 'Payroll approved and released. Employees have been notified.');
    }

    /**
     * Corrects one payslip while the run is still a draft: any earning or deduction line can be
     * changed and extra lines added. Totals are recalculated; approval locks the slip.
     */
    public function adjust(Request $request, PayrollEntry $payrollEntry): RedirectResponse
    {
        abort_unless($request->user()->can('payroll.update') || $request->user()->can('payroll.create'), 403);
        abort_unless($payrollEntry->payrollRun->status === 'draft', 422, 'This payroll is already approved. Payslips can only be changed before release.');
        $amount = ['nullable', 'numeric', 'min:0', 'max:10000000', 'decimal:0,2'];
        $validated = $request->validate([
            'earnings' => ['required', 'array', 'max:20'],
            'earnings.*' => $amount,
            'deductions' => ['required', 'array', 'max:20'],
            'deductions.*' => $amount,
            'extra' => ['nullable', 'array', 'max:6'],
            'extra.*.kind' => ['required_with:extra.*.label', Rule::in(['earning', 'deduction'])],
            'extra.*.label' => ['nullable', 'string', 'max:60', 'regex:/^[\pL\pN][\pL\pN\s().\/&-]*$/u'],
            'extra.*.amount' => ['nullable', 'required_with:extra.*.label', 'numeric', 'gt:0', 'max:10000000', 'decimal:0,2'],
            'adjustment_remark' => ['required', 'string', 'max:500'],
        ], [
            'adjustment_remark.required' => 'Write a short reason for changing this payslip.',
            'extra.*.label.regex' => 'Line names can contain letters, numbers, spaces and . ( ) / & -',
        ]);

        $lines = fn (string $kind): array => collect($validated[$kind])
            ->filter(fn ($value, $key): bool => is_string($key) && preg_match('/^[a-z0-9_]{1,60}$/', $key) === 1)
            ->map(fn ($value): float => round((float) $value, 2))
            ->all();
        $earnings = $lines('earnings');
        $deductions = $lines('deductions');
        foreach ($validated['extra'] ?? [] as $extra) {
            if (blank($extra['label'] ?? null)) {
                continue;
            }
            $key = str($extra['label'])->snake()->replaceMatches('/[^a-z0-9_]+/', '_')->trim('_')->limit(60, '')->toString() ?: 'adjustment';
            if ($extra['kind'] === 'earning') {
                $earnings[$key] = round(($earnings[$key] ?? 0) + (float) $extra['amount'], 2);
            } else {
                $deductions[$key] = round(($deductions[$key] ?? 0) + (float) $extra['amount'], 2);
            }
        }
        $gross = round(array_sum($earnings), 2);
        $deducted = round(array_sum($deductions), 2);
        abort_if($deducted > $gross, 422, 'Deductions cannot be more than the gross earnings.');

        $payrollEntry->update([
            'earnings' => $earnings,
            'deductions' => $deductions,
            'gross_amount' => $gross,
            'deduction_amount' => $deducted,
            'net_amount' => round($gross - $deducted, 2),
            'manually_adjusted' => true,
            'adjustment_remark' => $validated['adjustment_remark'],
            'adjusted_by' => $request->user()->id,
        ]);

        return back()->with('success', 'Payslip for '.$payrollEntry->user->name.' updated.');
    }

    public function markPaid(Request $request, PayrollEntry $payrollEntry): RedirectResponse
    {
        abort_unless($request->user()->can('payroll.update'), 403);
        $validated = $request->validate(['status' => ['required', Rule::in(['paid', 'on_hold'])]]);
        abort_unless($payrollEntry->payrollRun->status === 'approved', 422, 'Approve the payroll run first.');
        $payrollEntry->update(['status' => $validated['status'], 'paid_at' => $validated['status'] === 'paid' ? now() : null]);

        return back()->with('success', 'Salary payment status updated.');
    }
}
