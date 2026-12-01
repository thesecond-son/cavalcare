<?php

namespace Tests\Feature;

use App\Models\Care\CareBooking;
use App\Models\Care\Payment;
use App\Models\CarePlan;
use App\Models\CareType;
use App\Models\User;
use App\Mail\OtpCodeMail;
use App\Support\AppSettings;
use Database\Seeders\AdminRolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class AppsManagerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AdminRolesSeeder::class);
        config([
            'services.paystack.secret_key' => 'sk_live_LIVE', 'services.paystack.public_key' => 'pk_live_LIVE',
            'services.paystack.test_secret_key' => 'sk_test_TEST', 'services.paystack.test_public_key' => 'pk_test_TEST',
        ]);
    }

    private function signInAs(string $role): User
    {
        $user = User::factory()->create(['password' => 'Correct-horse-9']);
        $user->assignRole($role);
        $user->forceFill(['two_factor_secret' => (new Google2FA())->generateSecretKey(32), 'two_factor_confirmed_at' => now()])->save();
        $this->post('/adminos/login', ['email' => $user->email, 'password' => 'Correct-horse-9']);
        $this->post('/adminos/two-factor', ['code' => (new Google2FA())->getCurrentOtp($user->two_factor_secret)]);

        return $user;
    }

    private function form(array $over = []): array
    {
        return array_merge([
            'payments_mode' => 'live', 'support_phone' => '+234 706 311 2134',
            'cavalcare_messaging' => '1', 'cavalcare_signups' => '1', 'cavalcare_maintenance' => 'off',
            'cavalpro_messaging' => '1', 'cavalpro_signups' => '1', 'cavalpro_maintenance' => 'off',
        ], $over);
    }

    private function bookingRequest(): array
    {
        $type = CareType::create(['name' => 'Elderly Care']);
        $plan = CarePlan::create(['care_type_id' => $type->id, 'service_level' => 'caretaker', 'name' => 'Day Care', 'price' => 15000, 'billing_cycle' => 'per_day']);
        $u = User::factory()->create(['email' => 'tolu@example.com']);
        $token = $u->createToken('t', ['app:cavalcare'])->plainTextToken;
        $pid = $this->withToken($token)->postJson('/api/v1/family/patients', [
            'full_name' => 'Folake Adeyemi', 'sex' => 'female', 'age' => 78, 'address_line' => '12 Admiralty Way',
            'area' => 'Lekki', 'city' => 'Lagos', 'relationship' => 'daughter',
        ])->assertCreated()->json('data.id');
        $this->app['auth']->forgetGuards();

        return [$token, ['patient_id' => $pid, 'care_plan_id' => $plan->id, 'start_date' => now()->addDay()->toDateString()]];
    }

    public function test_only_super_admins_open_the_apps_manager(): void
    {
        $this->signInAs('coordinator');
        $this->get('/adminos/apps')->assertForbidden();
        $this->post('/adminos/apps', $this->form(['cavalcare_messaging' => null]))->assertForbidden();
        $this->assertTrue(AppSettings::get('cavalcare.messaging'));
    }

    public function test_changes_are_saved_audited_and_sent_to_the_apps(): void
    {
        $admin = $this->signInAs('super_admin');
        $this->get('/adminos/apps')->assertOk()->assertSee('Apps manager');

        $this->post('/adminos/apps', $this->form([
            'cavalpro_messaging' => null, 'cavalcare_maintenance' => 'banner', 'cavalcare_message' => 'Back by 6pm', 'cavalpro_min_version' => '1.2.0',
        ]))->assertSessionHasNoErrors()->assertRedirect('/adminos/apps');

        $this->assertDatabaseHas('os_audit_logs', ['action' => 'apps.settings_changed', 'actor_id' => $admin->id]);

        $this->getJson('/api/v1/app-config', ['X-App' => 'cavalcare'])->assertOk()
            ->assertJsonPath('data.maintenance.mode', 'banner')->assertJsonPath('data.maintenance.message', 'Back by 6pm')
            ->assertJsonPath('data.payments.mode', 'live')->assertJsonPath('data.payments.public_key', 'pk_live_LIVE')
            ->assertJsonMissingPath('data.payments.secret_key');
        $this->getJson('/api/v1/app-config', ['X-App' => 'cavalpro'])->assertOk()
            ->assertJsonPath('data.features.messaging', false)->assertJsonPath('data.min_version', '1.2.0')->assertJsonPath('data.payments', null);
    }

    public function test_switching_to_test_payments_needs_a_deliberate_confirmation(): void
    {
        $this->signInAs('super_admin');
        $this->post('/adminos/apps', $this->form(['payments_mode' => 'test']))->assertSessionHasErrors('confirm_test');
        $this->assertSame('live', AppSettings::paymentMode());

        $this->post('/adminos/apps', $this->form(['payments_mode' => 'test', 'confirm_test' => '1']))->assertRedirect();
        $this->assertSame('test', AppSettings::paymentMode());
        $this->get('/adminos')->assertSee('App payments are in TEST mode');
    }

    public function test_test_mode_uses_test_keys_and_is_kept_out_of_revenue(): void
    {
        AppSettings::update(['payments.mode' => 'test'], User::factory()->create()->id);
        [$token, $req] = $this->bookingRequest();
        Http::fake([
            'api.paystack.co/transaction/initialize' => Http::response(['status' => true, 'data' => ['authorization_url' => 'u', 'access_code' => 'a', 'reference' => 'x']]),
            'api.paystack.co/transaction/verify/*'   => Http::response(['status' => true, 'data' => ['status' => 'success', 'amount' => 1500000, 'currency' => 'NGN']]),
        ]);

        $res = $this->withToken($token)->postJson('/api/v1/family/bookings', $req)->assertCreated()
            ->assertJsonPath('data.payment.public_key', 'pk_test_TEST')->assertJsonPath('data.payment.mode', 'test');
        Http::assertSent(fn ($r) => str_contains($r->url(), 'initialize') && $r->hasHeader('Authorization', 'Bearer sk_test_TEST'));

        $id = $res->json('data.booking.id');
        $this->withToken($token)->postJson("/api/v1/family/bookings/{$id}/verify-payment")->assertOk();
        Http::assertSent(fn ($r) => str_contains($r->url(), 'verify') && $r->hasHeader('Authorization', 'Bearer sk_test_TEST'));

        $booking = CareBooking::find($id);
        $this->assertTrue($booking->is_test);
        $this->assertNotNull($booking->paid_at);
        $this->assertSame('test', Payment::where('care_booking_id', $id)->value('mode'));

        // A webhook signed with the test secret is accepted too.
        $body = json_encode(['event' => 'charge.success', 'data' => ['reference' => 'CVLP-NOPE']]);
        $this->call('POST', '/api/v1/webhooks/paystack', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYSTACK_SIGNATURE' => hash_hmac('sha512', $body, 'sk_test_TEST')], $body)->assertOk();
    }

    public function test_paused_payments_messaging_off_and_closed_app_are_enforced_by_the_server(): void
    {
        [$token, $req] = $this->bookingRequest();
        $admin = User::factory()->create();

        AppSettings::update(['payments.mode' => 'off'], $admin->id);
        $this->withToken($token)->postJson('/api/v1/family/bookings', $req)->assertStatus(503)->assertJsonPath('error.code', 'payments_paused');
        $this->app['auth']->forgetGuards();

        AppSettings::update(['cavalcare.messaging' => false], $admin->id);
        $this->withToken($token)->postJson('/api/v1/threads', ['kind' => 'support', 'text' => 'Hello'])->assertStatus(503)->assertJsonPath('error.code', 'feature_off');
        $this->withToken($token)->getJson('/api/v1/threads')->assertOk();   // old messages stay readable
        $this->app['auth']->forgetGuards();

        AppSettings::update(['cavalcare.maintenance' => 'block', 'cavalcare.message' => 'Back at 6pm'], $admin->id);
        $this->withToken($token)->getJson('/api/v1/me')->assertStatus(503)->assertJsonPath('error.message', 'Back at 6pm');
        $this->getJson('/api/v1/app-config', ['X-App' => 'cavalcare'])->assertOk();   // still tells the app why
        $this->app['auth']->forgetGuards();

        AppSettings::update(['cavalcare.maintenance' => 'off', 'cavalcare.min_version' => '2.0.0'], $admin->id);
        $this->withToken($token)->withHeader('X-App-Version', '1.9.3')->getJson('/api/v1/me')->assertStatus(426)->assertJsonPath('error.code', 'update_required');
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->withHeader('X-App-Version', '2.0.0')->getJson('/api/v1/me')->assertOk();
    }

    public function test_sign_ups_off_blocks_new_accounts_but_not_existing_ones(): void
    {
        Mail::fake();
        User::factory()->create(['email' => 'old.nurse@example.com']);
        AppSettings::update(['cavalpro.signups' => false], User::factory()->create()->id);

        $codeFor = function (string $email) {
            $this->postJson('/api/v1/auth/otp', ['email' => $email], ['X-App' => 'cavalpro'])->assertSuccessful();
            $code = null;
            Mail::assertSent(OtpCodeMail::class, function (OtpCodeMail $m) use ($email, &$code) {
                return $m->hasTo($email) && ($code = $m->code);
            });

            return $code;
        };

        $this->postJson('/api/v1/auth/verify', ['email' => 'new.nurse@example.com', 'code' => $codeFor('new.nurse@example.com')], ['X-App' => 'cavalpro'])
            ->assertStatus(403)->assertJsonPath('error.code', 'signups_closed');
        $this->assertDatabaseMissing('users', ['email' => 'new.nurse@example.com']);

        $this->postJson('/api/v1/auth/verify', ['email' => 'old.nurse@example.com', 'code' => $codeFor('old.nurse@example.com')], ['X-App' => 'cavalpro'])
            ->assertOk();
    }
}
