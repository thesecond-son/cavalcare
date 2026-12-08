<?php

namespace App\Services\Notify;

use App\Models\Device;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Sends push notifications through Firebase Cloud Messaging (HTTP v1).
 *
 * Driver "log" (default) writes them to the log instead, until Firebase is
 * set up: FCM_DRIVER=fcm, FIREBASE_PROJECT_ID and FIREBASE_CREDENTIALS (path
 * to the service-account JSON, kept outside the web root, never in git).
 *
 * Sent straight away (no queue). Payloads carry an id and a short message
 * only, never health data (spec 9.3). The app fetches details after it opens.
 */
class PushSender
{
    private const TOKEN_CACHE = 'fcm:access_token:v2';

    /** Sends one push. Returns Firebase's answer: ['ok' => bool, 'status' => int, 'error' => ?string]. */
    public function send(Device $device, string $title, string $body, array $data = [], bool $urgent = false, bool $dryRun = false): array
    {
        if (config('push.driver') !== 'fcm') {
            if (! app()->environment('production')) {
                Log::info('[Push:log] ' . $device->app . ' ' . $device->platform . ': ' . $title . ' | ' . $body, $data);
            }
            return ['ok' => true, 'status' => 0, 'error' => 'log driver'];
        }

        $message = [
            'token'        => $device->fcm_token,
            // "notification" makes iOS and Android show a banner even when the app is closed.
            'notification' => ['title' => $title, 'body' => $body],
            'data'         => array_map('strval', $data),
            'android'      => ['priority' => $urgent ? 'HIGH' : 'NORMAL', 'notification' => ['sound' => 'default']],
            // Alerts on iOS: push type "alert" and priority 10 (5 lets Apple hold them back).
            'apns'         => [
                'headers' => ['apns-push-type' => 'alert', 'apns-priority' => '10'],
                'payload' => ['aps' => ['sound' => 'default']],
            ],
        ];

        $res = $this->post($message, $dryRun);
        if ($res && in_array($res->status(), [401, 403], true)) {
            // A stale or bad access token: get a fresh one and try once more.
            Cache::forget(self::TOKEN_CACHE);
            $res = $this->post($message, $dryRun);
        }
        if (! $res) {
            return ['ok' => false, 'status' => 0, 'error' => 'No access token from Google (see the log).'];
        }

        $error = $res->json('error.details.0.errorCode') ?: $res->json('error.status');
        // The app was removed or the token replaced: forget this device.
        if (! $dryRun && ($error === 'UNREGISTERED' || ($res->status() === 404 && str_contains((string) $res->body(), 'UNREGISTERED')))) {
            $device->delete();
            return ['ok' => false, 'status' => $res->status(), 'error' => 'UNREGISTERED: device removed'];
        }
        if (! $res->successful()) {
            Log::warning('[Push] FCM send failed', [
                'status' => $res->status(), 'error' => $error, 'message' => mb_substr((string) $res->json('error.message'), 0, 300),
                'device' => $device->id, 'app' => $device->app, 'platform' => $device->platform,
            ]);
        }

        return ['ok' => $res->successful(), 'status' => $res->status(), 'error' => $res->successful() ? null : trim($error . ': ' . $res->json('error.message'))];
    }

    private function post(array $message, bool $dryRun): ?\Illuminate\Http\Client\Response
    {
        $token = $this->accessToken();
        if ($token === '') {
            return null;
        }

        return Http::withToken($token)->timeout(10)
            ->post('https://fcm.googleapis.com/v1/projects/' . config('push.firebase.project_id') . '/messages:send',
                array_filter(['message' => $message, 'validate_only' => $dryRun ?: null]));
    }

    /** OAuth access token from the service account (signed JWT), cached for 50 minutes. Never caches a failure. */
    private function accessToken(): string
    {
        $cached = Cache::get(self::TOKEN_CACHE);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $path = (string) config('push.firebase.credentials');
        $sa = is_readable($path) ? json_decode((string) file_get_contents($path), true) : null;
        if (! is_array($sa) || empty($sa['client_email']) || empty($sa['private_key'])) {
            Log::error('[Push] Firebase key file missing or unreadable', ['path' => $path, 'readable' => is_readable($path)]);
            return '';
        }

        $now = time();
        $b64 = fn ($v) => rtrim(strtr(base64_encode(is_string($v) ? $v : json_encode($v)), '+/', '-_'), '=');
        $unsigned = $b64(['alg' => 'RS256', 'typ' => 'JWT']) . '.' . $b64([
            'iss'   => $sa['client_email'],
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud'   => 'https://oauth2.googleapis.com/token',
            'iat'   => $now,
            'exp'   => $now + 3600,
        ]);
        if (! openssl_sign($unsigned, $sig, $sa['private_key'], 'sha256WithRSAEncryption')) {
            Log::error('[Push] Could not sign the Firebase token request');
            return '';
        }

        $res = Http::asForm()->timeout(10)->post('https://oauth2.googleapis.com/token', [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion'  => $unsigned . '.' . $b64($sig),
        ]);
        $token = (string) $res->json('access_token');
        if ($token === '') {
            Log::error('[Push] Google refused the Firebase token request', ['status' => $res->status(), 'error' => $res->json('error'), 'description' => $res->json('error_description')]);
            return '';
        }

        Cache::put(self::TOKEN_CACHE, $token, now()->addMinutes(50));

        return $token;
    }
}
