<?php

namespace Tests\Feature\Api;

use App\Models\User;
use App\Support\AppSettings;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Sign in with Google and Apple: tokens checked against the provider's keys. */
class SocialSignInTest extends TestCase
{
    use RefreshDatabase;

    private string $private;
    private array $jwks;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.google.client_ids' => ['ios-client.apps.googleusercontent.com'], 'services.apple.client_ids' => ['com.usecavalcare.app']]);

        // A stand-in for Google's and Apple's signing key.
        // Test-only keys (tests/Fixtures), never used anywhere real.
        $this->private = file_get_contents(base_path('tests/Fixtures/jwt-test-key.pem'));
        $d = openssl_pkey_get_details(openssl_pkey_get_private($this->private));
        $b64 = fn ($v) => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
        $this->jwks = ['keys' => [['kty' => 'RSA', 'kid' => 'k1', 'alg' => 'RS256', 'use' => 'sig', 'n' => $b64($d['rsa']['n']), 'e' => $b64($d['rsa']['e'])]]];

        Http::fake([
            'www.googleapis.com/oauth2/v3/certs' => Http::response($this->jwks),
            'appleid.apple.com/auth/keys'        => Http::response($this->jwks),
        ]);
    }

    private function token(array $claims, ?string $key = null): string
    {
        return JWT::encode($claims + ['iat' => time(), 'exp' => time() + 600], $key ?? $this->private, 'RS256', 'k1');
    }

    private function google(array $over = []): string
    {
        return $this->token(array_merge(['iss' => 'https://accounts.google.com', 'aud' => 'ios-client.apps.googleusercontent.com',
            'sub' => 'g-123', 'email' => 'Tolu@Example.com', 'email_verified' => true, 'name' => 'Tolu Adeyemi'], $over));
    }

    public function test_google_creates_a_family_account_then_signs_the_same_person_in(): void
    {
        $res = $this->postJson('/api/v1/auth/google', ['id_token' => $this->google()], ['X-App' => 'cavalcare'])->assertOk();
        $this->assertTrue($res->json('data.is_new'));
        $user = User::where('google_id', 'g-123')->firstOrFail();
        $this->assertSame('tolu@example.com', $user->email);
        $this->assertSame('Tolu Adeyemi', $user->name);
        $this->assertNotNull($user->email_verified_at);

        $again = $this->postJson('/api/v1/auth/google', ['id_token' => $this->google()], ['X-App' => 'cavalcare'])->assertOk();
        $this->assertFalse($again->json('data.is_new'));
        $this->assertSame(1, User::count());
    }

    public function test_google_joins_an_existing_email_account_instead_of_making_a_second(): void
    {
        $existing = User::factory()->create(['email' => 'tolu@example.com', 'name' => 'Tolu A']);
        $this->postJson('/api/v1/auth/google', ['id_token' => $this->google()], ['X-App' => 'cavalcare'])->assertOk()->assertJsonPath('data.is_new', false);
        $this->assertSame('g-123', $existing->fresh()->google_id);
        $this->assertSame(1, User::count());
    }

    public function test_bad_tokens_are_refused(): void
    {
        $otherKey = file_get_contents(base_path('tests/Fixtures/jwt-other-key.pem'));

        $cases = [
            'forged signature' => $this->token(['iss' => 'https://accounts.google.com', 'aud' => 'ios-client.apps.googleusercontent.com', 'sub' => 'x', 'email' => 'a@b.c', 'email_verified' => true], $otherKey),
            'another app'      => $this->google(['aud' => 'someone-elses-app']),
            'wrong issuer'     => $this->google(['iss' => 'https://evil.example']),
            'expired'          => $this->token(['iss' => 'https://accounts.google.com', 'aud' => 'ios-client.apps.googleusercontent.com', 'sub' => 'x', 'email' => 'a@b.c', 'email_verified' => true, 'iat' => time() - 7200, 'exp' => time() - 3600]),
        ];
        foreach ($cases as $why => $t) {
            $this->postJson('/api/v1/auth/google', ['id_token' => $t])->assertStatus(401)->assertJsonPath('error.code', 'social_token_invalid');
        }
        $this->assertSame(0, User::count());
    }

    public function test_unverified_google_email_does_not_create_or_claim_an_account(): void
    {
        User::factory()->create(['email' => 'tolu@example.com']);
        $this->postJson('/api/v1/auth/google', ['id_token' => $this->google(['email_verified' => false, 'sub' => 'g-999'])])
            ->assertStatus(422)->assertJsonPath('error.code', 'email_required');
        $this->assertNull(User::where('google_id', 'g-999')->first());
    }

    public function test_apple_uses_the_name_from_the_app_and_recognises_the_person_without_email_later(): void
    {
        $first = $this->token(['iss' => 'https://appleid.apple.com', 'aud' => 'com.usecavalcare.app', 'sub' => 'a-1', 'email' => 'x7k@privaterelay.appleid.com', 'email_verified' => 'true']);
        $this->postJson('/api/v1/auth/apple', ['id_token' => $first, 'name' => 'Ngozi Eze'], ['X-App' => 'cavalcare'])->assertOk()->assertJsonPath('data.is_new', true);
        $this->assertSame('Ngozi Eze', User::where('apple_id', 'a-1')->value('name'));

        // Later sign-ins: Apple sends no email, only the same id.
        $later = $this->token(['iss' => 'https://appleid.apple.com', 'aud' => 'com.usecavalcare.app', 'sub' => 'a-1']);
        $this->postJson('/api/v1/auth/apple', ['id_token' => $later], ['X-App' => 'cavalcare'])->assertOk()->assertJsonPath('data.is_new', false);
        $this->assertSame(1, User::count());
    }

    public function test_signups_switch_and_unconfigured_server_are_respected(): void
    {
        AppSettings::update(['cavalcare.signups' => false], User::factory()->create()->id);
        $this->postJson('/api/v1/auth/google', ['id_token' => $this->google(['sub' => 'g-new', 'email' => 'new@example.com'])], ['X-App' => 'cavalcare'])
            ->assertStatus(403)->assertJsonPath('error.code', 'signups_closed');

        config(['services.google.client_ids' => []]);
        $this->postJson('/api/v1/auth/google', ['id_token' => $this->google()])->assertStatus(401);
    }
}
