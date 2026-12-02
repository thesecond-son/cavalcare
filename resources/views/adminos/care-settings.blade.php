@extends('adminos.layout')

@section('title', 'Care settings')
@section('heading', 'Care settings')

@section('content')
  <p class="sub apps-intro">The figures below started as typical averages. Change them when CavalCare agrees new ones. Every change is recorded in the audit log.</p>

  @if($errors->any())
    <div class="alert urgent" role="alert"><div class="alert-title">Not saved</div>
      @foreach($errors->all() as $e)<p>{{ $e }}</p>@endforeach
    </div>
  @endif

  <form method="POST" action="{{ route('os.care-settings.update') }}" class="apps-form">
    @csrf

    <section class="card card-pad" aria-labelledby="share-h">
      <h2 id="share-h" class="card-title">Caregiver pay share</h2>
      <p class="sub">The part of what the family pays that goes to the caregiver, per visit. CavalCare keeps the rest. Agency caregivers are paid by their agency and never see this figure.</p>
      <div class="field" style="max-width:260px">
        <label for="pro_share_pct">Caregiver share (%)</label>
        <input id="pro_share_pct" name="pro_share_pct" type="number" step="0.5" min="30" max="95" value="{{ old('pro_share_pct', $share) }}" @disabled(! $canPay) required>
      </div>
      <p class="sub" style="margin-top:10px">Example: a ₦25,000 visit pays the caregiver <b>₦{{ number_format(round(25000 * $share / 100, -2)) }}</b>. New shift offers use the new share; offers already sent keep their pay.</p>
      @unless($canPay)<p class="muted flush" style="margin-top:8px">Only Finance or a Super admin can change this.</p>@endunless
    </section>

    <section class="card card-pad" aria-labelledby="ranges-h">
      <h2 id="ranges-h" class="card-title">Normal ranges for vital signs</h2>
      <p class="sub">A reading outside these ranges is flagged to the caregiver and turns the visit to Attention. These apply to every patient.</p>
      <div class="table-wrap">
        <table class="os-table cards">
          <thead><tr><th>Reading</th><th>Low</th><th>High</th><th>Unit</th></tr></thead>
          <tbody>
            @foreach(\App\Support\AppSettings::VITALS as $k => [$label, $unit])
              <tr>
                <td class="cell-main"><b>{{ $label }}</b></td>
                <td data-label="Low"><input class="range-input" aria-label="{{ $label }}, low" name="ranges[{{ $k }}][low]" type="number" step="any" value="{{ old("ranges.$k.low", $ranges[$k][0] ?? '') }}" @disabled(! $canRanges) required></td>
                <td data-label="High"><input class="range-input" aria-label="{{ $label }}, high" name="ranges[{{ $k }}][high]" type="number" step="any" value="{{ old("ranges.$k.high", $ranges[$k][1] ?? '') }}" @disabled(! $canRanges) required></td>
                <td data-label="Unit" class="muted">{{ $unit }}</td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
      @unless($canRanges)<p class="muted flush" style="margin-top:8px">Only a Clinical lead or a Super admin can change these.</p>@endunless
    </section>

    <div class="apps-actions"><button type="submit" class="btn primary">Save changes</button></div>
  </form>
@endsection
