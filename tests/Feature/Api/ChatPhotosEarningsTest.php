<?php

namespace Tests\Feature\Api;

use App\Events\MessageSent;
use App\Models\Care\CareBooking;
use App\Models\Care\Patient;
use App\Models\Care\Professional;
use App\Models\Care\Visit;
use App\Models\CarePlan;
use App\Models\CareType;
use App\Models\Messaging\Thread;
use App\Models\Upload;
use App\Models\User;
use App\Services\Care\MatchingService;
use App\Services\Care\VisitRecorder;
use App\Services\Sms\SmsSender;
use App\Support\AppSettings;
use Database\Seeders\AdminRolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class ChatPhotosEarningsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private string $ownerToken;
    private Professional $nurse;
    private string $nurseToken;
    private Patient $patient;
    private CareBooking $booking;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AdminRolesSeeder::class);
        Storage::fake('local');

        $type = CareType::create(['name' => 'Elderly Care']);
        $plan = CarePlan::create(['care_type_id' => $type->id, 'service_level' => 'nursing', 'name' => 'Day Care', 'price' => 25000, 'billing_cycle' => 'per_day', 'meta' => ['daily_hours' => 9]]);

        $this->owner = User::factory()->create(['name' => 'Tolu Adeyemi']);
        $this->ownerToken = $this->owner->createToken('t', ['app:cavalcare'])->plainTextToken;
        $this->patient = Patient::create(['full_name' => 'Folake Adeyemi', 'address_as' => 'Mama', 'lat' => 6.447, 'lng' => 3.472, 'source' => 'app']);
        $this->patient->members()->create(['user_id' => $this->owner->id, 'role' => 'owner']);

        $nurseUser = User::factory()->create(['name' => 'Adaeze Okafor']);
        $this->nurse = Professional::create(['user_id' => $nurseUser->id, 'title' => 'rn', 'status' => 'active', 'lat' => 6.50, 'lng' => 3.47]);
        foreach ($this->nurse->requiredCredentialTypes() as $t) {
            $this->nurse->credentials()->create(['type' => $t, 'status' => 'verified']);
        }
        $this->nurseToken = $nurseUser->createToken('t', ['app:cavalpro'])->plainTextToken;

        $this->booking = CareBooking::create([
            'patient_id' => $this->patient->id, 'booked_by' => $this->owner->id, 'care_plan_id' => $plan->id, 'care_type_id' => $type->id,
            'service_level' => 'nursing', 'plan_name' => 'Day Care', 'billing_cycle' => 'per_day', 'start_date' => now('Africa/Lagos')->toDateString(),
            'start_hour' => (int) now('Africa/Lagos')->format('G'), 'units' => 3, 'end_date' => now('Africa/Lagos')->addDays(2)->toDateString(),
            'price_per_unit_kobo' => 2500000, 'total_kobo' => 7500000, 'status' => 'matching', 'paid_at' => now(),
        ]);
        $offer = app(MatchingService::class)->offerTo($this->booking, $this->nurse);
        app(MatchingService::class)->accept($offer, $this->nurse->fresh(['credentials', 'availabilityRules']));
    }

    private function as(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    private function image(User $user): string
    {
        $path = 'uploads/2026/12/' . Str::uuid() . '.jpg';
        Storage::disk('local')->put($path, 'jpeg-bytes');

        return Upload::create(['user_id' => $user->id, 'disk' => 'local', 'path' => $path, 'original_name' => 'p.jpg', 'mime' => 'image/jpeg', 'size_bytes' => 10])->id;
    }

    public function test_patient_photo_gives_a_short_lived_signed_link(): void
    {
        $url = $this->as($this->ownerToken)->putJson("/api/v1/family/patients/{$this->patient->id}/photo", ['upload_id' => $this->image($this->owner)])
            ->assertOk()->json('data.photo_url');
        $this->assertNotNull($url);

        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => ''])->get($url)->assertOk();
        $this->get(str_replace('signature=', 'signature=x', $url))->assertForbidden();      // edited link
        $this->travel(31)->minutes();
        $this->get($url)->assertForbidden();                                                 // expired

        // The caregiver sees the photo in the brief once the visit is theirs.
        $this->travelBack();
        $visit = Visit::where('care_booking_id', $this->booking->id)->orderBy('scheduled_start')->first();
        $this->as($this->nurseToken)->getJson("/api/v1/pro/visits/{$visit->id}/brief")->assertOk()->assertJsonPath('data.patient.photo_url', fn ($u) => is_string($u));
    }

    public function test_viewers_cannot_change_the_photo_and_pdfs_are_refused(): void
    {
        $viewer = User::factory()->create();
        $this->patient->members()->create(['user_id' => $viewer->id, 'role' => 'viewer']);
        $this->as($viewer->createToken('t', ['app:cavalcare'])->plainTextToken)
            ->putJson("/api/v1/family/patients/{$this->patient->id}/photo", ['upload_id' => $this->image($viewer)])->assertForbidden();

        $pdf = Upload::create(['user_id' => $this->owner->id, 'disk' => 'local', 'path' => 'uploads/x.pdf', 'original_name' => 'x.pdf', 'mime' => 'application/pdf', 'size_bytes' => 10]);
        $this->as($this->ownerToken)->putJson("/api/v1/family/patients/{$this->patient->id}/photo", ['upload_id' => $pdf->id])->assertStatus(422);
    }

    public function test_chat_photos_come_with_a_link_and_messages_go_out_live(): void
    {
        Event::fake([MessageSent::class]);
        $thread = Thread::whereHas('participants', fn ($q) => $q->where('user_id', $this->owner->id))->firstOrFail();

        $sent = $this->as($this->ownerToken)->postJson("/api/v1/threads/{$thread->id}/messages", ['client_id' => (string) Str::uuid(), 'upload_id' => $this->image($this->owner)])
            ->assertCreated();
        $this->assertTrue($sent->json('data.has_attachment'));
        $this->assertStringContainsString('/api/v1/files', $sent->json('data.attachment_url'));

        $list = $this->as($this->nurseToken)->getJson("/api/v1/threads/{$thread->id}/messages")->assertOk();
        $this->assertNotNull(collect($list->json('data'))->firstWhere('has_attachment', true)['attachment_url']);

        Event::assertDispatched(MessageSent::class, function (MessageSent $e) use ($thread) {
            $names = collect($e->broadcastOn())->map->name;
            return $e->message->thread_id === $thread->id && $names->contains('private-thread.' . $thread->id)
                && $names->contains('private-user.' . $this->nurse->user_id) && $e->broadcastAs() === 'message.sent';
        });
    }

    public function test_only_participants_can_listen_to_a_thread(): void
    {
        config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.key' => 'k', 'broadcasting.connections.reverb.secret' => 's', 'broadcasting.connections.reverb.app_id' => '1']);
        app(\Illuminate\Broadcasting\BroadcastManager::class)->forgetDrivers();
        require base_path('routes/channels.php');   // register the channels on the Reverb driver
        $thread = Thread::whereHas('participants', fn ($q) => $q->where('user_id', $this->owner->id))->firstOrFail();
        $stranger = User::factory()->create()->createToken('t', ['app:cavalcare'])->plainTextToken;

        $this->as($this->ownerToken)->postJson('/api/v1/broadcasting/auth', ['socket_id' => '123.456', 'channel_name' => 'private-thread.' . $thread->id])
            ->assertOk()->assertJsonStructure(['auth']);
        $this->as($stranger)->postJson('/api/v1/broadcasting/auth', ['socket_id' => '123.456', 'channel_name' => 'private-thread.' . $thread->id])
            ->assertForbidden();
        $this->as($stranger)->postJson('/api/v1/broadcasting/auth', ['socket_id' => '123.456', 'channel_name' => 'private-user.' . $this->owner->id])
            ->assertForbidden();
    }

    public function test_visit_cards_carry_distance_submitted_time_and_agency_name(): void
    {
        $this->nurse->update(['employment' => 'agency', 'agency_name' => 'Lagos Care Partners']);
        $card = $this->as($this->nurseToken)->getJson('/api/v1/pro/visits')->assertOk()->json('data.0');
        $this->assertEqualsWithDelta(5.9, $card['distance_km'], 0.3);
        $this->assertArrayHasKey('report_submitted_at', $card);
        $this->assertNull($card['pay_kobo']);
        $this->assertSame('Lagos Care Partners', $card['paid_via']);

        $this->as($this->nurseToken)->patchJson('/api/v1/pro/profile', ['employment' => 'agency'])->assertStatus(422);   // name needed
        $this->as($this->nurseToken)->patchJson('/api/v1/pro/profile', ['employment' => 'caval'])->assertOk()->assertJsonPath('data.agency_name', null);

        $list = $this->as($this->ownerToken)->getJson("/api/v1/family/professionals?patient_id={$this->patient->id}")->assertOk()->json('data.0');
        $this->assertNotNull($list['distance_km']);
        $this->assertArrayHasKey('photo_url', $list);
    }

    public function test_earnings_split_owed_paid_and_on_hold(): void
    {
        $visits = Visit::where('care_booking_id', $this->booking->id)->orderBy('scheduled_start')->get();
        $pay = $visits[0]->pay_kobo;
        $visits[0]->update(['state' => 'checked_out', 'pay_state' => 'ready', 'report_submitted_at' => now()]);
        $visits[1]->update(['state' => 'checked_out', 'pay_state' => 'paid', 'report_submitted_at' => now(), 'scheduled_start' => now()]);
        $visits[2]->update(['state' => 'checked_in', 'pay_state' => 'on_hold', 'scheduled_start' => now()]);

        $data = $this->as($this->nurseToken)->getJson('/api/v1/pro/earnings?period=all')->assertOk()->json('data');
        $this->assertSame(3, $data['visits_count']);
        $this->assertSame(['earned' => 3 * $pay, 'owed' => $pay, 'paid' => $pay, 'on_hold' => $pay], $data['totals_kobo']);
        $this->assertSame('Submit the visit report to get paid.', collect($data['visits'])->firstWhere('pay_state', 'on_hold')['hold_reason']);

        $this->nurse->update(['employment' => 'agency', 'agency_name' => 'Lagos Care Partners']);
        $agency = $this->as($this->nurseToken)->getJson('/api/v1/pro/earnings')->assertOk()->json('data');
        $this->assertNull($agency['totals_kobo']);
        $this->assertSame('Lagos Care Partners', $agency['paid_via']);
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

    private function rangesForm(array $over = []): array
    {
        $r = [];
        foreach (AppSettings::vitalRanges() as $k => [$lo, $hi]) {
            $r[$k] = ['low' => $lo, 'high' => $hi];
        }

        return array_replace_recursive($r, $over);
    }

    public function test_care_settings_are_editable_by_the_right_roles_and_used(): void
    {
        $this->signInAs('coordinator');
        $this->get('/adminos/care-settings')->assertForbidden();
        $this->post('/adminos/logout');

        $this->signInAs('finance');
        $this->get('/adminos/care-settings')->assertOk()->assertSee('Caregiver pay share');
        $this->post('/adminos/care-settings', ['pro_share_pct' => 75, 'ranges' => $this->rangesForm(['pulse' => ['low' => 1]])])->assertSessionHasNoErrors();
        $this->assertSame(75.0, AppSettings::proSharePct());
        $this->assertSame([60, 100], AppSettings::vitalRanges()['pulse']);   // Finance can't change ranges
        $this->post('/adminos/logout');

        $this->signInAs('clinical_lead');
        $this->post('/adminos/care-settings', ['pro_share_pct' => 90, 'ranges' => $this->rangesForm(['pulse' => ['low' => 55, 'high' => 105]])])->assertSessionHasNoErrors();
        $this->assertSame(75.0, AppSettings::proSharePct());                 // clinical can't change pay
        $this->assertSame([55, 105], AppSettings::vitalRanges()['pulse']);
        $this->assertFalse(app(VisitRecorder::class)->outOfRange('pulse', '58'));
        $this->assertTrue(app(VisitRecorder::class)->outOfRange('pulse', '50'));

        $this->post('/adminos/care-settings', ['ranges' => $this->rangesForm(['pulse' => ['low' => 100, 'high' => 90]])])->assertSessionHasErrors();
        $this->assertDatabaseHas('os_audit_logs', ['action' => 'apps.settings_changed']);
    }

    public function test_finance_records_a_payout_and_the_caregiver_sees_it_paid(): void
    {
        $visits = Visit::where('care_booking_id', $this->booking->id)->orderBy('scheduled_start')->get();
        foreach ($visits->take(2) as $v) {
            $v->update(['state' => 'checked_out', 'pay_state' => 'ready', 'report_submitted_at' => now()]);
        }
        $pay = $visits[0]->pay_kobo;

        $this->signInAs('coordinator');
        $this->get('/adminos/payouts')->assertForbidden();
        $this->post('/adminos/logout');

        $this->signInAs('finance');
        $this->get('/adminos/payouts')->assertOk()->assertSee('Adaeze Okafor')->assertSee(number_format(2 * $pay / 100));
        $this->post("/adminos/payouts/{$this->nurse->id}", ['visit_ids' => [$visits[0]->id], 'method' => 'bank_transfer', 'paid_on' => now()->toDateString()])
            ->assertSessionHasErrors('reference');
        $this->post("/adminos/payouts/{$this->nurse->id}", ['visit_ids' => [$visits[0]->id], 'method' => 'bank_transfer', 'reference' => 'GTB-0042', 'paid_on' => now()->toDateString()])
            ->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame('paid', $visits[0]->fresh()->pay_state);
        $this->assertSame('ready', $visits[1]->fresh()->pay_state);
        $this->assertDatabaseHas('os_audit_logs', ['action' => 'payouts.recorded']);

        // Paying the same visit twice is refused.
        $this->post("/adminos/payouts/{$this->nurse->id}", ['visit_ids' => [$visits[0]->id], 'method' => 'bank_transfer', 'reference' => 'GTB-0043', 'paid_on' => now()->toDateString()])
            ->assertSessionHasErrors('visit_ids');
        $this->assertDatabaseCount('payouts', 1);
        $this->post('/adminos/logout');

        $data =$this->as($this->nurseToken)->getJson('/api/v1/pro/earnings?period=all')->assertOk()->json('data');
        $this->assertSame($pay, $data['totals_kobo']['paid']);
        $this->assertSame($pay, $data['totals_kobo']['owed']);
        $this->assertSame('GTB-0042', $data['payouts'][0]['reference']);
    }

    public function test_termii_driver_sends_through_the_termii_api(): void
    {
        config(['sms.driver' => 'termii', 'sms.termii.api_key' => 'TL_TEST', 'sms.sender_id' => 'Cavalcare']);
        Http::fake(['v3.api.termii.com/*' => Http::response(['message_id' => '1', 'message' => 'Successfully Sent'])]);

        $sms = app(SmsSender::class);
        $this->assertTrue($sms->delivers());
        $sms->send('+2348031234567', '123456 is your Cavalcare code.');

        Http::assertSent(fn ($r) => $r->url() === 'https://v3.api.termii.com/api/sms/send'
            && $r['to'] === '2348031234567' && $r['api_key'] === 'TL_TEST' && $r['channel'] === 'dnd');
    }
}
