@extends('adminos.layout')

@section('title', 'Website bookings')
@section('heading', 'Website bookings')

@php
  $tabs = [
    null              => ['Paid', ($counts['paid'] ?? 0) + ($counts['converted'] ?? 0)],
    'paid'            => ['Waiting for care details', $counts['paid'] ?? 0],
    'converted'       => ['Care details received', $counts['converted'] ?? 0],
    'pending_payment' => ['Never paid', ($counts['pending_payment'] ?? 0) + ($counts['pending'] ?? 0)],
    'failed'          => ['Payment failed', $counts['failed'] ?? 0],
  ];
@endphp

@section('content')
  <section class="card">
    <div class="card-head" style="flex-wrap:wrap">
      <nav class="tabs" aria-label="Filter by status">
        @foreach($tabs as $key => [$label, $n])
          <a href="{{ route('os.bookings.index', array_filter(['status' => $key, 'q' => $search])) }}"
             class="{{ ($status ?: null) === ($key ?: null) ? 'on' : '' }}">{{ $label }} {{ $n }}</a>
        @endforeach
      </nav>
      @if($search !== '')
        <span class="muted">Results for “{{ $search }}” · <a href="{{ route('os.bookings.index', array_filter(['status' => $status])) }}">Clear</a></span>
      @endif
    </div>

    @if($bookings->isEmpty())
      <p class="empty">{{ $search !== '' ? 'No bookings match your search.' : 'No bookings here.' }}</p>
    @else
      <div class="table-wrap">
        <table class="os-table cards">
          <thead>
            <tr><th>Booked by</th><th>Care</th><th>Amount</th><th>Booked</th><th>Status</th></tr>
          </thead>
          <tbody>
            @foreach($bookings as $pb)
              @php $name = $pb->booker_details['name'] ?? 'Unknown'; @endphp
              <tr class="row-link" data-href="{{ route('os.bookings.show', $pb->reference) }}">
                <td class="cell-main">
                  <div class="who">
                    <div class="avatar">{{ mb_strtoupper(mb_substr($name, 0, 1)) }}</div>
                    <div>
                      <a href="{{ route('os.bookings.show', $pb->reference) }}"><b>{{ $name }}</b></a>
                      <small>{{ $pb->booker_details['email'] ?? '' }}</small>
                    </div>
                  </div>
                </td>
                <td data-label="Care">
                  <div>
                    {{ $pb->carePlan?->display_name ?? 'Plan removed' }}
                    <div class="sub">{{ $pb->careType?->name }} · {{ $pb->reference }}</div>
                  </div>
                </td>
                <td class="num" data-label="Amount">{{ $pb->amount_paid ? '₦' . number_format($pb->amount_paid / 100) : '–' }}</td>
                <td class="num muted" data-label="Booked">{{ $pb->created_at->timezone('Africa/Lagos')->format('j M Y, H:i') }}</td>
                <td data-label="Status">@include('adminos.partials.status-pill', ['status' => $pb->status])</td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
      <div class="pager">
        <span class="muted">{{ $bookings->firstItem() }}–{{ $bookings->lastItem() }} of {{ $bookings->total() }}</span>
        @if($bookings->previousPageUrl()) <a class="btn" href="{{ $bookings->previousPageUrl() }}">Previous</a> @endif
        @if($bookings->nextPageUrl()) <a class="btn" href="{{ $bookings->nextPageUrl() }}">Next</a> @endif
      </div>
    @endif
  </section>
@endsection
