<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Attendance;
use App\Models\Premises;
use App\Notifications\GeneralNotification;
use App\Services\AttendancePolicy;
use App\Support\Notifier;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AttendanceController extends Controller
{
    public function index(Request $request, AttendancePolicy $policy): JsonResponse
    {
        $month = $request->validate(['month' => ['nullable', 'date_format:Y-m']])['month'] ?? now()->format('Y-m');
        $start = Carbon::createFromFormat('Y-m-d', $month.'-01')->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $attendances = $request->user()->attendances()
            ->with('premises')
            ->whereBetween('attendance_date', [$start->toDateString(), $end->toDateString()])
            ->latest('attendance_date')
            ->get()
            ->each(fn (Attendance $attendance) => $attendance->setAttribute('display_status', $policy->displayStatus($attendance)));

        return response()->json([
            'data' => $attendances,
            'month' => $month,
            'today' => today()->toDateString(),
            'rules' => $policy->rules(),
        ]);
    }

    public function today(Request $request, AttendancePolicy $policy): JsonResponse
    {
        $attendance = $request->user()->attendances()->with('premises')->whereDate('attendance_date', today())->first();
        $attendance?->setAttribute('display_status', $policy->displayStatus($attendance));

        return response()->json(['attendance' => $attendance, 'rules' => $policy->rules()]);
    }

    public function checkIn(Request $request, AttendancePolicy $policy): JsonResponse
    {
        $validated = $request->validate([
            'premises_id' => ['nullable', 'exists:premises,id'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'selfie' => ['required', 'image', 'max:5120'],
            'remark' => ['nullable', 'string', 'max:1000'],
        ]);

        abort_if(Attendance::where('user_id', $request->user()->id)->whereDate('attendance_date', today())->exists(), 422, 'Attendance is already marked today.');

        [$premises, $distance] = $this->nearestPremises($request, (float) $validated['latitude'], (float) $validated['longitude']);
        $inside = $distance <= $premises->radius_meters;
        abort_if(! $inside && blank($validated['remark'] ?? null), 422, 'A remark is required outside the premises.');

        $checkedInAt = now();
        $attendance = Attendance::create([
            'user_id' => $request->user()->id,
            'premises_id' => $premises->id,
            'attendance_date' => today(),
            'checked_in_at' => $checkedInAt,
            'check_in_latitude' => $validated['latitude'],
            'check_in_longitude' => $validated['longitude'],
            'distance_meters' => round($distance),
            'inside_premises' => $inside,
            'selfie_path' => $request->file('selfie')->store('attendance/'.today()->format('Y/m'), 'public'),
            'remark' => $validated['remark'] ?? null,
            'status' => $inside ? 'approved' : 'pending',
            'day_status' => $policy->checkInDayStatus($checkedInAt, $premises),
        ]);

        ActivityLog::create(['user_id' => $request->user()->id, 'event' => 'attendance.checked_in', 'subject_type' => Attendance::class, 'subject_id' => $attendance->id, 'properties' => ['inside' => $inside, 'distance' => round($distance)], 'ip_address' => $request->ip()]);

        $attendance->setAttribute('display_status', $policy->displayStatus($attendance));
        if (! $inside) {
            Notifier::holdersOf('attendance.approve', new GeneralNotification('Attendance to review', $request->user()->name.' checked in '.round($distance).' m outside '.$premises->name.'.', 'attendance_review', ['attendance_id' => $attendance->id], 'map-pin-x', route('attendance.index')), $request->user());
        }

        return response()->json(['message' => 'Check-in recorded.', 'attendance' => $attendance->load('premises')], 201);
    }

    public function checkOut(Request $request, AttendancePolicy $policy): JsonResponse
    {
        $validated = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'selfie' => ['nullable', 'image', 'max:5120'],
            'remark' => ['nullable', 'string', 'max:1000'],
        ]);
        $attendance = Attendance::with('premises')->where('user_id', $request->user()->id)->whereDate('attendance_date', today())->first();
        abort_unless($attendance, 422, 'Check in before checking out.');
        abort_if($attendance->checked_out_at, 422, 'Already checked out.');
        [$premises, $distance] = $this->nearestPremises($request, (float) $validated['latitude'], (float) $validated['longitude']);
        $inside = $distance <= $premises->radius_meters;
        abort_if(! $inside && blank($validated['remark'] ?? null), 422, 'A remark is required outside the premises.');
        $checkedOutAt = now();
        $attendance->update([
            'checked_out_at' => $checkedOutAt,
            'check_out_latitude' => $validated['latitude'],
            'check_out_longitude' => $validated['longitude'],
            'checkout_premises_id' => $premises->id,
            'checkout_distance_meters' => round($distance),
            'checkout_inside_premises' => $inside,
            'checkout_selfie_path' => $request->file('selfie')?->store('attendance/'.today()->format('Y/m'), 'public'),
            'remark' => filled($validated['remark'] ?? null) ? trim(($attendance->remark ? $attendance->remark."\n" : '').'Checkout: '.$validated['remark']) : $attendance->remark,
            'status' => $inside ? $attendance->status : 'pending',
            'day_status' => $policy->checkoutDayStatus($attendance, $checkedOutAt),
        ]);
        $attendance = $attendance->fresh();
        $attendance->setAttribute('display_status', $policy->displayStatus($attendance));

        ActivityLog::create(['user_id' => $request->user()->id, 'event' => 'attendance.checked_out', 'subject_type' => Attendance::class, 'subject_id' => $attendance->id, 'properties' => ['inside' => $inside, 'distance' => round($distance)], 'ip_address' => $request->ip()]);

        return response()->json(['message' => 'Checkout recorded.', 'attendance' => $attendance->load(['premises', 'checkoutPremises'])]);
    }

    /** @return array{0: Premises, 1: float} */
    private function nearestPremises(Request $request, float $latitude, float $longitude): array
    {
        // Staff without an assigned location (office staff, new joiners) are matched to the nearest active premises.
        $assigned = $request->user()->premises()->where('active', true)->get();
        $nearest = ($assigned->isNotEmpty() ? $assigned : Premises::query()->where('active', true)->get())->map(function (Premises $premises) use ($latitude, $longitude): array {
            return ['premises' => $premises, 'distance' => $this->distanceInMeters($latitude, $longitude, (float) $premises->latitude, (float) $premises->longitude)];
        })->sortBy('distance')->first();
        abort_if($nearest === null, 422, 'No active premises is set up yet. Ask your administrator to add one.');

        return [$nearest['premises'], $nearest['distance']];
    }

    private function distanceInMeters(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earth = 6371000;
        $latDelta = deg2rad($lat2 - $lat1);
        $lonDelta = deg2rad($lon2 - $lon1);
        $a = sin($latDelta / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($lonDelta / 2) ** 2;

        return $earth * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}
