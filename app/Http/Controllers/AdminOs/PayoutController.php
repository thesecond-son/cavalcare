<?php

namespace App\Http\Controllers\AdminOs;

use App\Http\Controllers\Controller;
use App\Models\Care\Payout;
use App\Models\Care\Professional;
use App\Models\Care\Visit;
use App\Support\AdminOs\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Billing & payouts: what CavalCare owes each caregiver, and recording a
 * payout once Finance has paid them (by bank transfer for now). Recording
 * moves those visits from "owed" to "paid" in the caregiver's app.
 * Agency caregivers are paid by their agency and never appear here.
 */
class PayoutController extends Controller
{
    public function index()
    {
        $owed = Visit::query()
            ->join('professionals', 'professionals.id', '=', 'visits.professional_id')
            ->where('visits.pay_state', 'ready')->where('professionals.employment', '!=', 'agency')
            ->groupBy('visits.professional_id')
            ->selectRaw('visits.professional_id, COUNT(*) as visits_count, SUM(visits.pay_kobo) as amount_kobo, MIN(visits.scheduled_start) as oldest')
            ->orderBy('oldest')->get();
        $pros = Professional::with('user')->whereIn('id', $owed->pluck('professional_id'))->get()->keyBy('id');

        $onHold = Visit::where('pay_state', 'on_hold')->whereIn('state', ['checked_in', 'checked_out'])
            ->whereHas('professional', fn ($q) => $q->where('employment', '!=', 'agency'))->count();

        $recent = Payout::with(['professional.user', 'recorder'])->latest('paid_at')->limit(30)->get();

        return view('adminos.payouts.index', [
            'owed'      => $owed,
            'pros'      => $pros,
            'totalOwed' => (int) $owed->sum('amount_kobo'),
            'onHold'    => $onHold,
            'recent'    => $recent,
        ]);
    }

    public function show(Professional $professional)
    {
        $professional->load('user');
        $visits = Visit::with('patient')->where('professional_id', $professional->id)->where('pay_state', 'ready')
            ->orderBy('scheduled_start')->get();
        $payouts = Payout::with('recorder')->where('professional_id', $professional->id)->latest('paid_at')->limit(20)->get();

        return view('adminos.payouts.show', ['pro' => $professional, 'visits' => $visits, 'payouts' => $payouts]);
    }

    /** Records a payout for the ticked owed visits of one caregiver. */
    public function store(Request $request, Professional $professional)
    {
        abort_if($professional->employment === 'agency', 422, 'Agency caregivers are paid by their agency.');

        $data = $request->validate([
            'visit_ids'   => ['required', 'array', 'min:1'],
            'visit_ids.*' => ['uuid'],
            'method'      => ['required', Rule::in(array_keys(Payout::METHODS))],
            'reference'   => ['required', 'string', 'max:120'],
            'paid_on'     => ['required', 'date', 'before_or_equal:today'],
            'note'        => ['nullable', 'string', 'max:255'],
        ], ['visit_ids.required' => 'Tick at least one visit.', 'reference.required' => 'Add the transfer reference so the payment can be traced.']);

        $payout = DB::transaction(function () use ($data, $professional, $request) {
            // Lock the visits so two people can't pay the same visit twice.
            $visits = Visit::whereIn('id', $data['visit_ids'])->where('professional_id', $professional->id)
                ->where('pay_state', 'ready')->lockForUpdate()->get();
            if ($visits->count() !== count(array_unique($data['visit_ids']))) {
                abort(back()->withErrors(['visit_ids' => 'Some of those visits were already paid or are no longer owed. Reload and try again.']));
            }

            $payout = Payout::create([
                'professional_id' => $professional->id,
                'amount_kobo'     => (int) $visits->sum('pay_kobo'),
                'visits_count'    => $visits->count(),
                'method'          => $data['method'],
                'reference'       => trim($data['reference']),
                'note'            => $data['note'] ?? null,
                'paid_at'         => \Illuminate\Support\Carbon::parse($data['paid_on'], 'Africa/Lagos')->setTimeFrom(now('Africa/Lagos')),
                'recorded_by'     => $request->user()->id,
            ]);
            Visit::whereIn('id', $visits->pluck('id'))->update(['pay_state' => 'paid', 'payout_id' => $payout->id]);

            return $payout;
        });

        Audit::log('payouts.recorded', $payout, [
            'professional_id' => $professional->id, 'amount_kobo' => $payout->amount_kobo,
            'visits' => $payout->visits_count, 'method' => $payout->method, 'reference' => $payout->reference,
        ]);

        return redirect()->route('os.payouts.show', $professional)
            ->with('os_flash', ['stable', 'Recorded ₦' . number_format($payout->amount_kobo / 100) . ' for ' . $payout->visits_count . ' ' . str('visit')->plural($payout->visits_count) . '. ' . $professional->name . ' now sees them as paid.']);
    }
}
