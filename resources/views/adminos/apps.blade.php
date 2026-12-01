@extends('adminos.layout')

@section('title', 'Apps manager')
@section('heading', 'Apps manager')

@section('content')
  <p class="sub apps-intro">Switch features on and off in the Cavalcare family app and the CavalPro caregiver app. Changes reach the apps within a minute, and the server enforces them even on older app versions. Every change is recorded in the audit log.
    @if($last && $last->updated_at) Last change {{ \Illuminate\Support\Carbon::parse($last->updated_at)->timezone('Africa/Lagos')->format('j M, H:i') }}{{ $last->name ? ' by ' . $last->name : '' }}.@endif
  </p>

  @if($errors->any())
    <div class="alert urgent" role="alert"><div class="alert-title">Not saved</div>
      @foreach($errors->all() as $e)<p>{{ $e }}</p>@endforeach
    </div>
  @endif

  <form method="POST" action="{{ route('os.apps.update') }}" class="apps-form">
    @csrf

    <section class="card card-pad" aria-labelledby="pay-h">
      <div class="section-head">
        <h2 id="pay-h" class="card-title">Payments in the family app</h2>
        @php $mode = old('payments_mode', $s['payments.mode']); @endphp
        <span class="pill {{ ['live' => 'stable', 'test' => 'attn', 'off' => 'urgent'][$s['payments.mode']] }}">{{ \App\Support\AppSettings::PAYMENT_MODES[$s['payments.mode']] }}</span>
      </div>
      <fieldset class="choice-row">
        <legend class="visually-hidden">Payment mode</legend>
        @foreach(\App\Support\AppSettings::PAYMENT_MODES as $value => $label)
          <label class="choice">
            <input type="radio" name="payments_mode" value="{{ $value }}" @checked($mode === $value) @disabled($value === 'test' && ! $testKeys)>
            <span><b>{{ $label }}</b>
              <small>{{ ['live' => 'Real card and bank payments through Paystack.', 'test' => $testKeys ? 'Paystack test mode for trying the app. No real money moves.' : 'No Paystack test keys on this server.', 'off' => 'Families can browse but can\'t pay. The app says payments are paused.'][$value] }}</small>
            </span>
          </label>
        @endforeach
      </fieldset>
      @unless($liveKeys)<p class="muted" style="margin:12px 0 0">This server has no live Paystack key, so "Live payments" still uses test keys here.</p>@endunless
      <label class="check confirm-test">
        <input type="checkbox" name="confirm_test" value="1" @checked(old('confirm_test'))>
        <span>I understand that in test mode, app bookings are not paid for with real money. They are marked as test and left out of revenue.</span>
      </label>
      <p class="sub">Website payments are not affected: the website always takes live payments.</p>
    </section>

    <div class="apps-grid">
      @foreach(\App\Support\AppSettings::APPS as $app => $appLabel)
        <section class="card card-pad" aria-labelledby="{{ $app }}-h">
          <div class="section-head">
            <h2 id="{{ $app }}-h" class="card-title">{{ $appLabel }}</h2>
            @php $m = $s["$app.maintenance"]; @endphp
            <span class="pill {{ ['off' => 'stable', 'banner' => 'attn', 'block' => 'urgent'][$m] }}">{{ $m === 'off' ? 'Open' : ($m === 'banner' ? 'Showing a banner' : 'Closed') }}</span>
          </div>

          <label class="switch-row">
            <input type="checkbox" name="{{ $app }}_messaging" value="1" @checked(old() ? old("{$app}_messaging") : $s["$app.messaging"])>
            <span><b>Messaging</b><small>{{ $app === 'cavalcare' ? 'Families can message the CavalCare team.' : 'Caregivers can message the CavalCare team.' }} Off: they can read old messages but not send.</small></span>
          </label>
          <label class="switch-row">
            <input type="checkbox" name="{{ $app }}_signups" value="1" @checked(old() ? old("{$app}_signups") : $s["$app.signups"])>
            <span><b>New sign-ups</b><small>{{ $app === 'cavalcare' ? 'New families can create an account. Website customers can always bring their booking in.' : 'New nurses and caregivers can sign up.' }} Existing users can always sign in.</small></span>
          </label>

          <div class="field">
            <label for="{{ $app }}_maintenance">Maintenance</label>
            <select id="{{ $app }}_maintenance" name="{{ $app }}_maintenance">
              @foreach(\App\Support\AppSettings::MAINTENANCE as $v => $l)
                <option value="{{ $v }}" @selected(old("{$app}_maintenance", $m) === $v)>{{ $l }}</option>
              @endforeach
            </select>
          </div>
          <div class="field">
            <label for="{{ $app }}_message">Message shown in the app <span class="muted">(optional, used for the banner or closed screen)</span></label>
            <textarea id="{{ $app }}_message" name="{{ $app }}_message" rows="2" maxlength="200" placeholder="We are updating the app. Back by 6pm.">{{ old("{$app}_message", $s["$app.message"]) }}</textarea>
          </div>
          <div class="field">
            <label for="{{ $app }}_min_version">Oldest app version allowed <span class="muted">(optional)</span></label>
            <input id="{{ $app }}_min_version" name="{{ $app }}_min_version" value="{{ old("{$app}_min_version", $s["$app.min_version"]) }}" placeholder="e.g. 1.2.0" inputmode="decimal">
            <small class="muted">Older versions are asked to update before they can continue.</small>
          </div>
        </section>
      @endforeach
    </div>

    <section class="card card-pad" aria-labelledby="sup-h">
      <h2 id="sup-h" class="card-title">Support</h2>
      <div class="field">
        <label for="support_phone">Support phone shown in both apps</label>
        <input id="support_phone" name="support_phone" value="{{ old('support_phone', $s['support_phone']) }}" required>
      </div>
    </section>

    <div class="apps-actions">
      <button type="submit" class="btn primary">Save changes</button>
    </div>
  </form>
@endsection
