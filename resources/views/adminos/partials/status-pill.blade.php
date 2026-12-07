@php
  $value = $status instanceof \BackedEnum ? $status->value : (string) $status;
  [$class, $label] = match ($value) {
      'paid'            => ['attn', 'Paid · waiting for care details'],
      'converted'       => ['stable', 'Care details received'],
      'pending_payment', 'pending' => ['neutral', 'Never paid'],
      'failed'          => ['urgent', 'Payment failed'],
      default           => ['neutral', ucfirst(str_replace('_', ' ', $value))],
  };
@endphp
<span class="pill {{ $class }}">{{ $label }}</span>
