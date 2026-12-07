@extends('adminos.layout')

@section('title', 'Schedule')
@section('heading', 'Schedule')

@php
  $statePill = ['scheduled' => 'neutral', 'en_route' => 'stable', 'checked_in' => 'stable', 'checked_out' => 'done', 'missed' => 'urgent'];
  $prev = $weekStart->copy()->subWeek()->toDateString();
  $next = $weekStart->copy()->addWeek()->toDateString();
  $label = $weekStart->format('j M') . ' – ' . $weekStart->copy()->addDays(6)->format('j M Y');
  $keep = array_filter(['caregiver' => $caregiver]);
@endphp

@section('content')
  <div class="sched-bar">
    <nav class="sched-weeks" aria-label="Choose a week">
      <a class="btn" href="{{ route('os.schedule', ['week' => $prev] + $keep) }}" aria-label="Previous week">←</a>
      <span class="sched-label">{{ str_replace('–', 'to', $label) }}</span>
      <a class="btn" href="{{ route('os.schedule', ['week' => $next] + $keep) }}" aria-label="Next week">→</a>
      <a class="btn" href="{{ route('os.schedule', $keep) }}">This week</a>
    </nav>
    <form method="GET" action="{{ route('os.schedule') }}" class="inline-search">
      <input type="hidden" name="week" value="{{ $weekStart->toDateString() }}">
      <select name="caregiver" aria-label="Show one caregiver" onchange="this.form.submit()">
        <option value="">All caregivers</option>
        @foreach($caregivers as $p)<option value="{{ $p->id }}" @selected($caregiver === $p->id)>{{ $p->name }}</option>@endforeach
      </select>
    </form>
  </div>

  <div class="kpis">
    <div class="card kpi"><div class="kpi-label">Visits this week</div><div class="kpi-value">{{ $totals['visits'] }}</div><div class="kpi-sub">{{ $totals['covered'] }} with a caregiver</div></div>
    <div class="card kpi {{ $totals['unfilled'] ? 'attn' : '' }}"><div class="kpi-label">Still looking for a caregiver</div><div class="kpi-value">{{ $totals['unfilled'] }}</div><div class="kpi-sub">Paid bookings starting by {{ $weekStart->copy()->addDays(6)->format('j M') }}</div></div>
    <div class="card kpi"><div class="kpi-label">Verified caregivers</div><div class="kpi-value">{{ $totals['pros'] }}</div><div class="kpi-sub">Active and fully checked</div></div>
  </div>

  @if($unfilled->isNotEmpty())
    <section class="card" aria-labelledby="unf-h">
      <div class="card-head"><h2 id="unf-h">Shifts without a caregiver</h2></div>
      <div class="table-wrap">
        <table class="os-table cards">
          <thead><tr><th>Patient</th><th>Care</th><th>Starts</th><th>Offer</th><th></th></tr></thead>
          <tbody>
            @foreach($unfilled as $b)
              @php $open = $b->offers->first(); @endphp
              <tr>
                <td class="cell-main"><b>{{ $b->patient?->display_name ?: $b->patient?->full_name }}</b><small class="sub"> · {{ $b->patient?->area }}</small></td>
                <td data-label="Care">{{ $b->careType?->name }} · {{ $b->service_level === 'nursing' ? 'Licensed Nurse' : 'Caretaker' }}</td>
                <td data-label="Starts">{{ $b->start_date->format('D j M') }}@if($b->start_date->isPast()) <span class="pill urgent">Overdue</span>@endif</td>
                <td data-label="Offer">{{ $open ? ($open->source === 'open' ? 'Open to all caregivers' : 'Offered to ' . ($open->professional?->name ?? 'a caregiver')) : 'No offer out' }}</td>
                <td><a class="btn" href="{{ route('os.app-bookings.show', $b) }}">{{ auth()->user()->can('schedule.manage') ? 'Find a caregiver →' : 'Open →' }}</a></td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </section>
  @endif

  <div class="sched-week" role="list" aria-label="Visits by day">
    @foreach($days as $d)
      @php $isToday = $d['date']->toDateString() === $today; @endphp
      <section class="card sched-day {{ $isToday ? 'today' : '' }}" role="listitem" aria-label="{{ $d['date']->format('l j F') }}">
        <header class="sched-day-head">
          <b>{{ $d['date']->format('D') }}</b> <span>{{ $d['date']->format('j M') }}</span>
          @if($isToday)<span class="pill stable">Today</span>@endif
        </header>
        @forelse($d['visits'] as $v)
          <a class="sched-visit {{ $v->professional_id ? '' : 'nobody' }}" href="{{ route('os.visits.show', $v) }}">
            <span class="sched-time">{{ $v->scheduled_start->timezone('Africa/Lagos')->format('H:i') }}–{{ $v->scheduled_end->timezone('Africa/Lagos')->format('H:i') }}</span>
            <b>{{ $v->patient?->display_name ?: $v->patient?->full_name }}</b>
            <span class="sub">{{ $v->professional?->name ?? 'No caregiver' }}</span>
            <span class="pill {{ $statePill[$v->state] ?? 'neutral' }}">{{ \App\Models\Care\Visit::STATES[$v->state] ?? $v->state }}</span>
          </a>
        @empty
          <p class="sched-empty">No visits</p>
        @endforelse
        @unless($caregiver)
          <footer class="sched-free">
            @if($d['free']->isEmpty())
              <span class="sub">Nobody free</span>
            @else
              <span class="sub">Free: {{ $d['free']->take(4)->map(fn ($p) => $p->name)->join(', ') }}{{ $d['free']->count() > 4 ? ' and ' . ($d['free']->count() - 4) . ' more' : '' }}</span>
            @endif
          </footer>
        @endunless
      </section>
    @endforeach
  </div>
  <p class="sub" style="margin-top:12px">"Free" means the caregiver set this weekday as available in CavalPro and has no visit that day. To give a shift to someone, open the booking and send them an offer.</p>
@endsection
