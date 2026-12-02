@extends('adminos.layout')

@section('title', 'Payout · ' . $pro->name)
@section('heading', $pro->name)

@section('content')
  <p class="sub apps-intro"><a href="{{ route('os.payouts.index') }}">← All payouts</a> · {{ $pro->title === 'rn' ? 'Registered nurse' : 'Caregiver' }}
    @if($pro->employment === 'agency') · paid by {{ $pro->agency_name ?: 'their agency' }}@endif</p>

  @if($errors->any())
    <div class="alert urgent" role="alert"><div class="alert-title">Not recorded</div>
      @foreach($errors->all() as $e)<p>{{ $e }}</p>@endforeach
    </div>
  @endif

  @if($pro->employment === 'agency')
    <div class="alert attn"><div class="alert-title">This caregiver is paid by their agency, not by CavalCare.</div></div>
  @else
    <section class="card card-pad" aria-labelledby="owed-h">
      <h2 id="owed-h" class="card-title">Owed visits</h2>
      @if($visits->isEmpty())
        <p class="muted flush">Nothing owed right now.</p>
      @else
        @can('finance.manage')
          <form method="POST" action="{{ route('os.payouts.store', $pro) }}">
            @csrf
            <div class="table-wrap">
              <table class="os-table cards">
                <thead><tr><th><span class="visually-hidden">Include</span></th><th>Date</th><th>Patient</th><th>Pay</th></tr></thead>
                <tbody>
                  @foreach($visits as $v)
                    <tr>
                      <td><input type="checkbox" class="pay-tick" name="visit_ids[]" value="{{ $v->id }}" data-kobo="{{ $v->pay_kobo }}" checked aria-label="Include the visit on {{ $v->scheduled_start->timezone('Africa/Lagos')->format('j M') }}"></td>
                      <td class="cell-main">{{ $v->scheduled_start->timezone('Africa/Lagos')->format('D j M, H:i') }}</td>
                      <td data-label="Patient">{{ $v->patient?->display_name ?: $v->patient?->full_name }} · {{ $v->patient?->area }}</td>
                      <td class="num" data-label="Pay">₦{{ number_format($v->pay_kobo / 100) }}</td>
                    </tr>
                  @endforeach
                </tbody>
              </table>
            </div>
            <p class="pay-total">Total for the ticked visits: <b id="payTotal">₦{{ number_format($visits->sum('pay_kobo') / 100) }}</b></p>

            <div class="field-row pay-fields">
              <div class="field"><label for="method">Paid by</label>
                <select id="method" name="method">@foreach(\App\Models\Care\Payout::METHODS as $k => $l)<option value="{{ $k }}" @selected(old('method', 'bank_transfer') === $k)>{{ $l }}</option>@endforeach</select></div>
              <div class="field"><label for="reference">Transfer reference</label>
                <input id="reference" name="reference" value="{{ old('reference') }}" maxlength="120" required placeholder="e.g. GTB-20261205-0042"></div>
              <div class="field"><label for="paid_on">Paid on</label>
                <input id="paid_on" name="paid_on" type="date" value="{{ old('paid_on', now('Africa/Lagos')->toDateString()) }}" max="{{ now('Africa/Lagos')->toDateString() }}" required></div>
            </div>
            <div class="field"><label for="note">Note <span class="muted">(optional)</span></label>
              <input id="note" name="note" value="{{ old('note') }}" maxlength="255"></div>
            <div class="apps-actions" style="margin-top:18px"><button type="submit" class="btn primary">Record payout</button></div>
          </form>
          <script>
            (function () {
              var ticks = document.querySelectorAll('.pay-tick'), out = document.getElementById('payTotal');
              function sum() { var t = 0; ticks.forEach(function (c) { if (c.checked) t += +c.dataset.kobo; }); out.textContent = '₦' + Math.round(t / 100).toLocaleString('en-NG'); }
              ticks.forEach(function (c) { c.addEventListener('change', sum); });
            })();
          </script>
        @else
          <p class="muted flush">₦{{ number_format($visits->sum('pay_kobo') / 100) }} owed for {{ $visits->count() }} {{ \Illuminate\Support\Str::plural('visit', $visits->count()) }}. Only Finance or a Super admin can record payouts.</p>
        @endcan
      @endif
    </section>
  @endif

  <section class="card" aria-labelledby="hist-h" style="margin-top:18px">
    <div class="card-head"><h2 id="hist-h">Payout history</h2></div>
    @forelse($payouts as $po)
      <div class="mini-row"><span><b>₦{{ number_format($po->amount_kobo / 100) }}</b><span class="sub"> · {{ $po->visits_count }} {{ \Illuminate\Support\Str::plural('visit', $po->visits_count) }} · {{ \App\Models\Care\Payout::METHODS[$po->method] ?? $po->method }} {{ $po->reference }} · recorded by {{ $po->recorder?->name }}</span></span>
        <span class="sub">{{ $po->paid_at->timezone('Africa/Lagos')->format('j M Y') }}</span></div>
    @empty
      <p class="empty">No payouts yet.</p>
    @endforelse
  </section>
@endsection
