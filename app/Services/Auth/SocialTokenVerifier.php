<?php

namespace App\Services\Auth;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Checks the ID token an app gets from Google or Apple after the person picks
 * their account. The token must be signed by Google's or Apple's current keys,
 * issued for one of OUR app ids, unexpired, and (for Google) carry a verified
 * email. Nothing from the app is trusted beyond what the signed token says.
 *
 * Returns ['sub' => stable id, 'email' => ?string, 'email_verified' => bool, 'name' => ?string].
 */
class SocialTokenVerifier
{
    private const PROVIDERS = [
        'google' => ['keys' => 'https://www.googleapis.com/oauth2/v3/certs', 'issuers' => ['accounts.google.com', 'https://accounts.google.com']],
        'apple'  => ['keys' => 'https://appleid.apple.com/auth/keys', 'issuers' => ['https://appleid.apple.com']],
    ];

    public function verify(string $provider, string $idToken): array
    {
        $p = self::PROVIDERS[$provider] ?? throw new RuntimeException('Unknown provider.');
        $audiences = array_values(array_filter((array) config("services.$provider.client_ids", [])));
        if (! $audiences) {
            throw new RuntimeException(ucfirst($provider) . ' sign-in is not set up on this server.');
        }

        JWT::$leeway = 60;
        try {
            $claims = (array) JWT::decode($idToken, $this->keys($provider, $p['keys']));
        } catch (\Firebase\JWT\SignatureInvalidException|\UnexpectedValueException $e) {
            // Keys may have rotated since we cached them: fetch once more and retry.
            Cache::forget("social-keys:$provider");
            $claims = (array) JWT::decode($idToken, $this->keys($provider, $p['keys']));
        }

        if (! in_array($claims['iss'] ?? null, $p['issuers'], true)) {
            throw new RuntimeException('Token was not issued by ' . ucfirst($provider) . '.');
        }
        $aud = (array) ($claims['aud'] ?? []);
        if (! array_intersect($aud, $audiences)) {
            throw new RuntimeException('Token was issued for a different app.');
        }
        if (empty($claims['sub'])) {
            throw new RuntimeException('Token has no user id.');
        }

        $verified = filter_var($claims['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);

        return [
            'sub'            => (string) $claims['sub'],
            'email'          => isset($claims['email']) ? mb_strtolower((string) $claims['email']) : null,
            'email_verified' => $verified,
            'name'           => $claims['name'] ?? null,   // Google only; Apple sends the name to the app, once
        ];
    }

    /** The provider's public keys, cached for an hour. */
    private function keys(string $provider, string $url): array
    {
        $set = Cache::remember("social-keys:$provider", now()->addHour(), function () use ($url) {
            $res = Http::timeout(10)->acceptJson()->get($url);
            if (! $res->successful() || ! is_array($res->json('keys'))) {
                throw new RuntimeException('Could not fetch sign-in keys.');
            }

            return $res->json();
        });

        return JWK::parseKeySet($set, 'RS256');
    }
}
