<?php

namespace App\Http\Controllers\Api\V1\Pro;

use App\Http\Controllers\Controller;
use App\Models\Care\Professional;
use App\Models\Care\Visit;
use App\Support\ApiError;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * GET /pro/earnings?period=week|month|all (default month)
 *
 * What the caregiver has earned, from their visits (each visit keeps the pay
 * it was offered at). How payouts are made is not decided yet, so this only
 * reports: "owed" is ready to pay (report submitted, nothing held),
 * "on_hold" waits for the report or a coordinator, "paid" is settled.
 * Agency caregivers are paid by their agency: they get visit counts, no money.
 */
class EarningsController extends Controller
{
    public function index(Request $request)
    {
        $pro = Professional::where('user_id', $request->user()->id)->first();
        if (! $pro) {
            return ApiError::make('profile_missing', 'Finish "About you" first.', 404);
        }
        $agency = $pro->employment === 'agency';

        $period = in_array($request->query('period'), ['week', 'month', 'all'], true) ? $request->query('period') : 'month';
        $now = now('Africa/Lagos');
        $from = match ($period) {
            'week'  => $now->copy()->startOfWeek()->utc(),
            'month' => $now->copy()->startOfMonth()->utc(),
            'all'   => null,
        };

        $visits = Visit::with('patient')->where('professional_id', $pro->id)
            ->whereIn('state', ['checked_in', 'checked_out'])
            ->when($from, fn ($q) => $q->where('scheduled_start', '>=', $from))
            ->orderByDesc('scheduled_start')->get();

        $sum = fn (string $state) => (int) $visits->where('pay_state', $state)->sum('pay_kobo');
        $money = fn ($v) => $agency ? null : $v;

        return response()->json(['data' => [
            'period'          => $period,
            'from'            => $from?->toIso8601String(),
            'paid_via'        => $agency ? ($pro->agency_name ?: 'Your agency') : 'CavalCare',
            'visits_count'    => $visits->count(),
            'totals_kobo'     => $agency ? null : [
                'earned'  => (int) $visits->sum('pay_kobo'),
                'owed'    => $sum('ready'),
                'paid'    => $sum('paid'),
                'on_hold' => $sum('on_hold'),
            ],
            // Proposed weekly payout day (Friday); final once CavalCare decides how payouts work.
            'next_payout_on'  => $agency ? null : $now->copy()->next(Carbon::FRIDAY)->toDateString(),
            // Payouts CavalCare has recorded (newest first).
            'payouts'         => $agency ? [] : \App\Models\Care\Payout::where('professional_id', $pro->id)->latest('paid_at')->limit(20)->get()
                ->map(fn ($po) => [
                    'id' => $po->id, 'paid_on' => $po->paid_at->timezone('Africa/Lagos')->toDateString(), 'amount_kobo' => $po->amount_kobo,
                    'visits_count' => $po->visits_count, 'method' => $po->method, 'reference' => $po->reference,
                ])->values(),
            'visits'          => $visits->take(100)->map(fn (Visit $v) => [
                'id'              => $v->id,
                'date'            => $v->scheduled_start->timezone('Africa/Lagos')->toDateString(),
                'patient_name'    => $v->patient?->display_name ?: $v->patient?->full_name,
                'area'            => $v->patient?->area,
                'pay_kobo'        => $money($v->pay_kobo),
                'pay_state'       => $v->pay_state,            // on_hold | ready | paid
                'payout_id'       => $agency ? null : $v->payout_id,
                'hold_reason'     => $v->pay_state === 'on_hold' ? ($v->pay_hold_reason ?: ($v->isSubmitted() ? null : 'Submit the visit report to get paid.')) : null,
            ])->values(),
        ]]);
    }
}
