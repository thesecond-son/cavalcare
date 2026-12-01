<?php

namespace App\Support;

/**
 * Paystack keys for a mode. "live" is PAYSTACK_SECRET_KEY / PAYSTACK_PUBLIC_KEY
 * (what the website uses); "test" is PAYSTACK_TEST_SECRET_KEY / _PUBLIC_KEY.
 * If no test keys are set, test falls back to the main keys, so a server that
 * only has test keys (staging) keeps working.
 */
final class PaystackKeys
{
    public static function secret(string $mode = 'live'): string
    {
        return (string) ($mode === 'test' ? (config('services.paystack.test_secret_key') ?: config('services.paystack.secret_key')) : config('services.paystack.secret_key'));
    }

    public static function publicKey(string $mode = 'live'): string
    {
        return (string) ($mode === 'test' ? (config('services.paystack.test_public_key') ?: config('services.paystack.public_key')) : config('services.paystack.public_key'));
    }

    public static function testAvailable(): bool
    {
        return filled(config('services.paystack.test_secret_key')) || str_starts_with((string) config('services.paystack.secret_key'), 'sk_test_');
    }
}
