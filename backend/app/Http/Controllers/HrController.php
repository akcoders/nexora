<?php

namespace App\Http\Controllers;

use App\Models\ExpenseVoucher;
use App\Models\Holiday;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use App\Notifications\GeneralNotification;
use App\Support\Notifier;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class HrController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->can('hr.read'), 403);

        return view('hr.index', [
            'holidays' => Holiday::query()->whereYear('holiday_date', $request->integer('year', now()->year))->orderBy('holiday_date')->get(),
            'leaveTypes' => LeaveType::query()->orderBy('name')->get(),
            'leaveRequests' => LeaveRequest::query()->with(['user', 'leaveType', 'reviewer'])->latest()->limit(2000)->get(),
            'vouchers' => ExpenseVoucher::query()->with(['user', 'reviewer'])->latest()->limit(2000)->get(),
            'metrics' => [
                'pending_leaves' => LeaveRequest::where('status', 'pending')->count(),
                'pending_vouchers' => ExpenseVoucher::where('status', 'pending')->count(),
                'voucher_value' => ExpenseVoucher::where('status', 'pending')->sum('amount'),
                'holidays' => Holiday::whereYear('holiday_date', now()->year)->count(),
            ],
        ]);
    }

    public function storeHoliday(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('hr.update'), 403);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'holiday_date' => ['required', 'date', 'unique:holidays,holiday_date'],
            'type' => ['required', Rule::in(['company', 'national', 'regional', 'restricted'])],
            'optional' => ['nullable', 'boolean'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);
        $validated['optional'] = $request->boolean('optional');
        Holiday::create($validated);

        return back()->with('success', 'Holiday added.');
    }

    public function storeLeaveType(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('hr.update'), 403);
        $validated = $request->validate([
            'code' => ['required', 'alpha_dash', 'max:30', 'unique:leave_types,code'],
            'name' => ['required', 'string', 'max:100'],
            'annual_quota' => ['required', 'numeric', 'min:0', 'max:365'],
            'color' => ['required', Rule::in(['primary', 'success', 'warning', 'danger', 'secondary'])],
            'paid' => ['nullable', 'boolean'],
            'requires_document' => ['nullable', 'boolean'],
        ]);
        $validated['paid'] = $request->boolean('paid');
        $validated['requires_document'] = $request->boolean('requires_document');
        $validated['active'] = true;
        $leaveType = LeaveType::create($validated);
        User::query()->where('status', 'active')->each(function (User $user) use ($leaveType): void {
            LeaveBalance::firstOrCreate(
                ['user_id' => $user->id, 'leave_type_id' => $leaveType->id, 'year' => now()->year],
                ['allocated' => $leaveType->annual_quota],
            );
        });

        return back()->with('success', 'Leave type created.');
    }

    public function reviewLeave(Request $request, LeaveRequest $leaveRequest): RedirectResponse
    {
        abort_unless($request->user()->can('leaves.approve'), 403);
        abort_unless($leaveRequest->status === 'pending', 422, 'This leave request is already reviewed.');
        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'review_remark' => ['nullable', 'required_if:decision,rejected', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($request, $leaveRequest, $validated): void {
            $balance = LeaveBalance::query()->firstOrCreate(
                ['user_id' => $leaveRequest->user_id, 'leave_type_id' => $leaveRequest->leave_type_id, 'year' => $leaveRequest->from_date->year],
                ['allocated' => $leaveRequest->leaveType?->annual_quota ?? 0],
            );
            $balance = LeaveBalance::query()->whereKey($balance->id)->lockForUpdate()->firstOrFail();
            $balance->update([
                'pending' => max(0, (float) $balance->pending - (float) $leaveRequest->total_days),
                'used' => (float) $balance->used + ($validated['decision'] === 'approved' ? (float) $leaveRequest->total_days : 0),
            ]);
            $leaveRequest->update([
                'status' => $validated['decision'],
                'reviewed_by' => $request->user()->id,
                'review_remark' => $validated['review_remark'] ?? null,
                'reviewed_at' => now(),
            ]);
        });
        Notifier::user($leaveRequest->user, new GeneralNotification('Leave request '.$validated['decision'], $leaveRequest->from_date->format('d M').' – '.$leaveRequest->to_date->format('d M Y').(filled($validated['review_remark'] ?? null) ? ' · '.$validated['review_remark'] : ''), 'leave', ['leave_request_id' => $leaveRequest->id], $validated['decision'] === 'approved' ? 'calendar-check' : 'calendar-x'));

        return back()->with('success', 'Leave request reviewed.');
    }

    public function reviewVoucher(Request $request, ExpenseVoucher $expenseVoucher): RedirectResponse
    {
        abort_unless($request->user()->can('vouchers.approve'), 403);
        abort_unless($expenseVoucher->status === 'pending', 422, 'This voucher is already reviewed.');
        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'review_remark' => ['nullable', 'required_if:decision,rejected', 'string', 'max:2000'],
        ]);
        $expenseVoucher->update([
            'status' => $validated['decision'],
            'reviewed_by' => $request->user()->id,
            'review_remark' => $validated['review_remark'] ?? null,
            'reviewed_at' => now(),
        ]);
        Notifier::user($expenseVoucher->user, new GeneralNotification('Expense voucher '.$validated['decision'], $expenseVoucher->voucher_no.' · ₹'.number_format((float) $expenseVoucher->amount, 2).(filled($validated['review_remark'] ?? null) ? ' · '.$validated['review_remark'] : ''), 'expense', ['expense_voucher_id' => $expenseVoucher->id], 'receipt'));

        return back()->with('success', 'Expense voucher reviewed.');
    }
}
