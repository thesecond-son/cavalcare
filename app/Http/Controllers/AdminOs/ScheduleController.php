<?php

namespace App\Http\Controllers\AdminOs;

use App\Http\Controllers\Controller;
use App\Models\Care\CareBooking;
use App\Models\Care\Professional;
use App\Models\Care\Visit;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Schedule: one week of visits, day by day (Lagos time), the bookings
 * still looking for a caregiver, and which verified caregivers are free
 * each day (their weekly availability, minus days they already have a
 * visit). Offers are sent from the app booking page.
 */
class ScheduleController extends Controller
{
    public function __invoke(Request $request)
    {
        $tz = 'Africa/Lagos';
        try {
            $anchor = Carbon::parse((string) $request->query('week', now($tz)->toDateString()), $tz);
        } catch (\Throwable) {
            $anchor = now($tz);
        }
        $weekStart = $anchor->copy()->startOfWeek(Carbon::MONDAY)->startOfDay();
        $weekEnd = $weekStart->copy()->addWeek();
        $caregiver = $request->query('caregiver');

        $visits = Visit::with(['patient', 'professional.user', 'booking.careType'])
            ->whereBetween('scheduled_start', [$weekStart->copy()->utc(), $weekEnd->copy()->utc()])
            ->where('state', '!=', 'cancelled')
            ->when($caregiver, fn ($q) => $q->where('professional_id', $caregiver))
            ->orderBy('scheduled_start')->get();

        $days = collect(range(0, 6))->map(function ($i) use ($weekStart, $visits, $tz) {
            $date = $weekStart->copy()->addDays($i);

            return [
                'date'   => $date,
                'visits' => $visits->filter(fn ($v) => $v->scheduled_start->timezone($tz)->isSameDay($date))->values(),
            ];
        });

        // Bookings still looking for a caregiver that start before this week ends.
        $unfilled = CareBooking::with(['patient', 'careType', 'offers' => fn ($q) => $q->where('status', 'open')])
            ->whereIn('status', ['confirmed', 'matching'])->whereNotNull('paid_at')
            ->where('start_date', '<', $weekEnd->toDateString())
            ->orderBy('start_date')->get();

        // Free caregivers per day: active, fully verified, available that weekday, no visit that day.
        $pros = Professional::with(['user', 'credentials', 'availabilityRules'])->where('status', 'active')->get()
            ->filter->isFullyVerified()->values();
        $busy = Visit::whereBetween('scheduled_start', [$weekStart->copy()->utc(), $weekEnd->copy()->utc()])
            ->where('state', '!=', 'cancelled')->get(['professional_id', 'scheduled_start'])
            ->groupBy(fn ($v) => $v->scheduled_start->timezone($tz)->toDateString())
            ->map(fn ($g) => $g->pluck('professional_id')->unique()->all());

        $days = $days->map(function ($d) use ($pros, $busy) {
            $iso = $d['date']->dayOfWeekIso;
            $taken = $busy[$d['date']->toDateString()] ?? [];
            $d['free'] = $pros->filter(fn ($p) => ! in_array($p->id, $taken, true)
                && $p->availabilityRules->contains('weekday', $iso))->values();

            return $d;
        });

        return view('adminos.schedule', [
            'days'       => $days,
            'weekStart'  => $weekStart,
            'unfilled'   => $unfilled,
            'totals'     => [
                'visits'   => $visits->count(),
                'covered'  => $visits->whereNotNull('professional_id')->count(),
                'unfilled' => $unfilled->count(),
                'pros'     => $pros->count(),
            ],
            'caregivers' => $pros->sortBy(fn ($p) => $p->name)->values(),
            'caregiver'  => $caregiver,
            'today'      => now($tz)->toDateString(),
        ]);
    }
}
