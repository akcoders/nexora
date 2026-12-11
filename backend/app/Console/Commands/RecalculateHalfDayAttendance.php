<?php

namespace App\Console\Commands;

use App\Models\Attendance;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

#[Signature('attendance:fix-half-days {--from= : Only include attendance on or after this date (YYYY-MM-DD)} {--to= : Only include attendance on or before this date (YYYY-MM-DD)} {--employee-code= : Only include this employee code} {--apply : Save qualifying corrections (default is preview only)}')]
#[Description('Preview or correct half-day records using their premises shift and grace periods')]
class RecalculateHalfDayAttendance extends Command
{
    public function handle(): int
    {
        try {
            $from = $this->option('from') ? Carbon::parse((string) $this->option('from'))->toDateString() : null;
            $to = $this->option('to') ? Carbon::parse((string) $this->option('to'))->toDateString() : null;
        } catch (\Throwable) {
            $this->error('Dates must be valid dates in YYYY-MM-DD format.');

            return self::FAILURE;
        }

        if ($from !== null && $to !== null && $from > $to) {
            $this->error('The --from date must be on or before the --to date.');

            return self::FAILURE;
        }

        $checkInGraceMinutes = (int) Setting::valueFor('attendance_check_in_grace_minutes', 15);
        $checkoutGraceMinutes = (int) Setting::valueFor('attendance_checkout_grace_minutes', 15);
        $apply = (bool) $this->option('apply');
        $correctedCount = 0;

        $attendances = Attendance::query()
            ->with(['premises', 'user'])
            ->where('day_status', 'half_day')
            ->whereNotNull('checked_in_at')
            ->where('status', '!=', 'rejected')
            ->when($from, fn (Builder $query) => $query->whereDate('attendance_date', '>=', $from))
            ->when($to, fn (Builder $query) => $query->whereDate('attendance_date', '<=', $to))
            ->when($this->option('employee-code'), function (Builder $query): void {
                $employeeCode = (string) $this->option('employee-code');
                $query->whereHas('user', fn (Builder $userQuery) => $userQuery->where('employee_code', $employeeCode));
            });

        $attendances->chunkById(200, function ($records) use ($apply, $checkInGraceMinutes, $checkoutGraceMinutes, &$correctedCount): void {
            foreach ($records as $attendance) {
                $premises = $attendance->premises;
                if ($premises === null || $attendance->user === null) {
                    continue;
                }

                $checkInDeadline = $attendance->checked_in_at->copy()
                    ->startOfDay()
                    ->setTimeFromTimeString($premises->shift_start ?: '09:00')
                    ->addMinutes($checkInGraceMinutes);
                if ($attendance->checked_in_at->gt($checkInDeadline)) {
                    continue;
                }

                if ($attendance->checked_out_at !== null) {
                    $earliestFullDayCheckout = $attendance->checked_out_at->copy()
                        ->startOfDay()
                        ->setTimeFromTimeString($premises->shift_end ?: '18:00')
                        ->subMinutes($checkoutGraceMinutes);

                    if ($attendance->checked_out_at->lt($earliestFullDayCheckout)) {
                        continue;
                    }
                }

                $checkoutTime = $attendance->checked_out_at?->format('h:i A') ?? 'Not checked out';

                $this->line(sprintf(
                    '%s | %s (%s) | %s | %s → %s | half_day → full_day',
                    $attendance->attendance_date->toDateString(),
                    $attendance->user->name,
                    $attendance->user->employee_code,
                    $premises->name,
                    $attendance->checked_in_at->format('h:i A'),
                    $checkoutTime,
                ));

                if ($apply) {
                    $attendance->forceFill(['day_status' => 'full_day'])->save();
                }

                $correctedCount++;
            }
        });

        if (! $apply) {
            $this->info("Preview only: {$correctedCount} record(s) qualify. Add --apply to save these corrections.");

            return self::SUCCESS;
        }

        $this->info("Updated {$correctedCount} attendance record(s) to full day.");

        return self::SUCCESS;
    }
}
