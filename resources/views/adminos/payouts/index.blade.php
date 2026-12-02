@extends('adminos.layout')

@section('title', 'Billing & payouts')
@section('heading', 'Caregiver payouts')

@section('content')
  <div class="kpis">
    <div class="card kpi {{ $totalOwed ? 'attn' : '' }}">
      <div class="kpi-label">Owed to caregivers</div>
      <div class="kpi-value">₦{{ number_format($totalOwed / 100) }}</div>
      <div class="kpi-sub">{{ $owed->sum('visits_count') }} {{ \Illuminate\Support\Str::plural('visit', $owed->sum('visits_count')) }} · {{ $owed->count() }} {{ \Illuminate\Support\Str::plural('caregiver', $owed->count()) }}</div>
    </div>
    <div class="card kpi">
      <div class="kpi-label">On hold</div>
      <div class="kpi-value">{{ $onHold }}</div>
      <div class="kpi-sub">Visits waiting for a report or a coordinator</div>
    </div>
    <div class="card kpi">
      <div class="kpi-label">Paid this month</div>
      <div class="kpi-value">₦{{ number_format($recent->where('paid_at', '>=', now('Africa/Lagos')->startOfMonth())->sum('amount_kobo') / 100) }}</div>
      <div class="kpi-sub">Recorded in Caval OS</div>
    </div>
  </div>

  <section class="card" aria-labelledby="owed-h">
    <div class="card-head"><h2 id="owed-h">Who is owed</h2></div>
    <p class="sub" style="padding:0 24px">Pay each caregiver by bank transfer, then open them and record the payout. Their app then shows those visits as paid. Agency caregivers are paid by their agency and are not listed.</p>
    @if($owed->isEmpty())
      <p class="empty">Nobody is owed anything right now.</p>
    @else
      <div class="table-wrap">
        <table class="os-table cards">
          <thead><tr><th>Caregiver</th><th>Visits</th><th>Owed</th><th>Oldest visit</th><th></th></tr></thead>
          <tbody>
            @foreach($owed as $row)
              @php $p = $pros[$row->professional_id] ?? null; @endphp
              <tr class="row-link" data-href="{{ route('os.payouts.show', $row->professional_id) }}">
                <td class="cell-main"><a href="{{ route('os.payouts.show', $row->professional_id) }}"><b>{{ $p?->name ?? 'Unknown' }}</b></a><small class="sub"> · {{ $p?->title === 'rn' ? 'Nurse' : 'Carer' }}</small></td>
                <td class="num" data-label="Visits">{{ $row->visits_count }}</td>
                <td class="num" data-label="Owed"><b>₦{{ number_format($row->amount_kobo / 100) }}</b></td>
                <td data-label="Oldest visit">{{ \Illuminate\Support\Carbon::parse($row->oldest)->timezone('Africa/Lagos')->format('j M') }}</td>
                <td><a class="btn" href="{{ route('os.payouts.show', $row->professional_id) }}">Pay →</a></td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    @endif
  </section>

  <section class="card" aria-labelledby="hist-h" style="margin-top:18px">
    <div class="card-head"><h2 id="hist-h">Recent payouts</h2></div>
    @if($recent->isEmpty())
      <p class="empty">No payouts recorded yet.</p>
    @else
      <div class="table-wrap">
        <table class="os-table cards">
          <thead><tr><th>Paid on</th><th>Caregiver</th><th>Amount</th><th>Visits</th><th>Reference</th><th>Recorded by</th></tr></thead>
          <tbody>
            @foreach($recent as $po)
              <tr>
                <td class="cell-main">{{ $po->paid_at->timezone('Africa/Lagos')->format('j M Y') }}</td>
                <td data-label="Caregiver"><a href="{{ route('os.payouts.show', $po->professional_id) }}">{{ $po->professional?->name }}</a></td>
                <td class="num" data-label="Amount">₦{{ number_format($po->amount_kobo / 100) }}</td>
                <td class="num" data-label="Visits">{{ $po->visits_count }}</td>
                <td data-label="Reference">{{ \App\Models\Care\Payout::METHODS[$po->method] ?? $po->method }} · {{ $po->reference }}</td>
                <td data-label="Recorded by">{{ $po->recorder?->name }}</td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    @endif
  </section>
@endsection
