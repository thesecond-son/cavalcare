<?php

namespace App\Services\Sms;

use App\Support\Phone;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Termii (Nigerian SMS). Set SMS_DRIVER=termii, TERMII_API_KEY and
 * SMS_SENDER_ID (a sender ID approved in the Termii dashboard).
 * TERMII_CHANNEL: "dnd" reaches numbers on Do-Not-Disturb (most Nigerian
 * lines; needs the sender ID approved for DND), "generic" for testing.
 */
class TermiiSmsSender implements SmsSender
{
    public function send(string $toE164, string $message): void
    {
        $key = (string) config('sms.termii.api_key');
        if ($key === '') {
            throw new RuntimeException('TERMII_API_KEY is not set.');
        }

        $res = Http::acceptJson()->timeout(15)
            ->post(rtrim((string) config('sms.termii.base_url'), '/') . '/api/sms/send', [
                'api_key' => $key,
                'to'      => ltrim($toE164, '+'),
                'from'    => config('sms.sender_id'),
                'sms'     => $message,
                'type'    => 'plain',
                'channel' => config('sms.termii.channel', 'dnd'),
            ]);

        if (! $res->successful()) {
            // Never log the message itself: it holds a sign-in code.
            Log::warning('[SMS:termii] send failed', ['to' => Phone::mask($toE164), 'status' => $res->status(), 'error' => $res->json('message')]);
            throw new RuntimeException('Termii send failed: HTTP ' . $res->status());
        }
    }

    public function delivers(): bool
    {
        return true;
    }
}
