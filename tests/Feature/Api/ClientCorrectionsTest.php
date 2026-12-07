<?php

namespace Tests\Feature\Api;

use App\Models\Care\CareBooking;
use App\Models\Care\Patient;
use App\Models\Care\Professional;
use App\Models\CarePlan;
use App\Models\CareType;
use App\Models\Upload;
use App\Models\User;
use App\Services\Care\MatchingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** The four backend changes behind the client's corrections (Pro PR #3, User PR #7). */
class ClientCorrectionsTest extends TestCase
{
    use RefreshDatabase;

    private function pro(array $attrs = []): array
    {
        $u = User::factory()->create(['name' => 'Adaeze Okafor']);
        $p = Professional::create(array_merge(['user_id' => $u->id, 'title' => 'rn', 'home_area' => 'Lekki', 'status' => 'active'], $attrs));

        return [$p, $u, $u->createToken('t', ['app:cavalpro'])->plainTextToken];
    }

    private function upload(User $u, string $ext = 'pdf'): string
    {
        $path = 'uploads/2026/12/' . Str::uuid() . '.' . $ext;
        Storage::disk('local')->put($path, 'x');

        return Upload::create(['user_id' => $u->id, 'disk' => 'local', 'path' => $path, 'original_name' => 'letter.' . $ext, 'mime' => 'application/pdf', 'size_bytes' => 1])->id;
    }

    public function test_references_keep_two_letters_and_report_progress(): void
    {
        Storage::fake('local');
        [$pro, $u, $token] = $this->pro(['status' => 'applicant']);

        $item = fn ($res) => collect($res->json('data.items'))->firstWhere('type', 'reference');

        $r1 = $this->withToken($token)->postJson('/api/v1/pro/credentials', ['type' => 'reference', 'upload_id' => $this->upload($u)])->assertOk();
        $this->assertSame('1 of 2 letters received', $item($r1)['progress_text']);
        $this->assertSame(1, $item($r1)['documents_count']);

        $r2 = $this->withToken($token)->postJson('/api/v1/pro/credentials', ['type' => 'reference', 'upload_id' => $this->upload($u)])->assertOk();
        $this->assertSame('2 of 2 letters received', $item($r2)['progress_text']);
        $this->assertSame(1, collect($r2->json('data.items'))->where('type', 'reference')->count());   // still one item

        $cred = $pro->credentials()->where('type', 'reference')->first();
        $this->assertCount(2, $cred->documents());
        $first = $cred->documents()[0]['path'];

        // A third replaces the older letter; never more than two.
        $this->withToken($token)->postJson('/api/v1/pro/credentials', ['type' => 'reference', 'upload_id' => $this->upload($u)])->assertOk();
        $docs = $cred->fresh()->documents();
        $this->assertCount(2, $docs);
        $this->assertNotContains($first, array_column($docs, 'path'));

        // Other types still keep one document.
        $this->withToken($token)->postJson('/api/v1/pro/credentials', ['type' => 'nmcn', 'upload_id' => $this->upload($u)])->assertOk();
        $this->withToken($token)->postJson('/api/v1/pro/credentials', ['type' => 'nmcn', 'upload_id' => $this->upload($u)])->assertOk();
        $this->assertCount(1, $pro->credentials()->where('type', 'nmcn')->first()->documents());
    }

    public function test_word_documents_upload_and_other_types_are_refused(): void
    {
        Storage::fake('local');
        [, , $token] = $this->pro();

        // A real (minimal) .docx: a zip with word/document.xml.
        $docx = tempnam(sys_get_temp_dir(), 'docx');
        $zip = new \ZipArchive();
        $zip->open($docx, \ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<Types/>');
        $zip->addFromString('word/document.xml', '<w:document/>');
        $zip->close();

        $res = $this->withToken($token)->post('/api/v1/uploads', ['file' => new UploadedFile($docx, 'reference.docx', null, null, true)], ['Accept' => 'application/json'])
            ->assertCreated();
        $this->assertSame('application/vnd.openxmlformats-officedocument.wordprocessingml.document', $res->json('data.mime'));
        $this->assertStringEndsWith('.docx', Upload::find($res->json('data.upload_id'))->path);

        // A zip that is not a Word file, renamed .docx, is refused; so is plain text.
        $fake = tempnam(sys_get_temp_dir(), 'zip');
        $z = new \ZipArchive();
        $z->open($fake, \ZipArchive::OVERWRITE);
        $z->addFromString('evil.sh', 'echo hi');
        $z->close();
        $this->withToken($token)->post('/api/v1/uploads', ['file' => new UploadedFile($fake, 'reference.docx', null, null, true)], ['Accept' => 'application/json'])->assertStatus(422);
        $this->withToken($token)->post('/api/v1/uploads', ['file' => UploadedFile::fake()->createWithContent('notes.txt', 'hello')], ['Accept' => 'application/json'])->assertStatus(422);
    }

    public function test_specialties_set_care_types_and_matching_follows_them(): void
    {
        $elderly = CareType::create(['name' => 'Elderly Care']);
        $surgery = CareType::create(['name' => 'Post Surgery Recovery Care']);
        [$pro, , $token] = $this->pro();
        foreach ($pro->requiredCredentialTypes() as $t) {
            $pro->credentials()->create(['type' => $t, 'status' => 'verified']);
        }

        $this->withToken($token)->patchJson('/api/v1/pro/profile', ['specialties' => []])->assertStatus(422);
        $this->withToken($token)->patchJson('/api/v1/pro/profile', ['specialties' => ['Knitting']])->assertStatus(422);
        $this->withToken($token)->patchJson('/api/v1/pro/profile', ['specialties' => ['Post-surgery recovery']])->assertOk()
            ->assertJsonPath('data.specialties', ['Post-surgery recovery']);
        $this->assertSame([$surgery->id], $pro->fresh()->care_types);

        $family = User::factory()->create();
        $patient = Patient::create(['full_name' => 'Folake Adeyemi', 'area' => 'Lekki', 'source' => 'app']);
        $booking = function (CareType $type) use ($family, $patient) {
            $plan = CarePlan::create(['care_type_id' => $type->id, 'service_level' => 'nursing', 'name' => 'Day Care', 'price' => 25000, 'billing_cycle' => 'per_day']);

            return CareBooking::create([
                'patient_id' => $patient->id, 'booked_by' => $family->id, 'care_plan_id' => $plan->id, 'care_type_id' => $type->id,
                'service_level' => 'nursing', 'plan_name' => 'Day Care', 'billing_cycle' => 'per_day', 'start_date' => now()->addDays(5)->toDateString(),
                'units' => 1, 'price_per_unit_kobo' => 2500000, 'total_kobo' => 2500000, 'status' => 'matching', 'paid_at' => now(),
            ]);
        };
        $m = app(MatchingService::class);
        $this->assertTrue($m->qualifies($pro->fresh('credentials'), $booking($surgery)));
        $this->assertFalse($m->qualifies($pro->fresh('credentials'), $booking($elderly)));

        $pro->update(['care_types' => null]);
        $this->assertFalse($m->qualifies($pro->fresh('credentials'), $booking($surgery)));   // none picked: no bookings
    }

    public function test_schedule_shows_the_week_unfilled_shifts_and_free_caregivers(): void
    {
        $this->seed(\Database\Seeders\AdminRolesSeeder::class);
        $type = CareType::create(['name' => 'Elderly Care']);
        $plan = CarePlan::create(['care_type_id' => $type->id, 'service_level' => 'nursing', 'name' => 'Day Care', 'price' => 25000, 'billing_cycle' => 'per_day']);
        $family = User::factory()->create();
        $patient = Patient::create(['full_name' => 'Folake Adeyemi', 'area' => 'Lekki', 'source' => 'app']);
        $patient->members()->create(['user_id' => $family->id, 'role' => 'owner']);
        CareBooking::create([
            'patient_id' => $patient->id, 'booked_by' => $family->id, 'care_plan_id' => $plan->id, 'care_type_id' => $type->id,
            'service_level' => 'nursing', 'plan_name' => 'Day Care', 'billing_cycle' => 'per_day', 'start_date' => now('Africa/Lagos')->addDay()->toDateString(),
            'units' => 1, 'price_per_unit_kobo' => 2500000, 'total_kobo' => 2500000, 'status' => 'matching', 'paid_at' => now(),
        ]);
        [$pro] = $this->pro(['care_types' => [$type->id]]);
        foreach ($pro->requiredCredentialTypes() as $t) {
            $pro->credentials()->create(['type' => $t, 'status' => 'verified']);
        }
        $pro->availabilityRules()->create(['weekday' => now('Africa/Lagos')->dayOfWeekIso, 'start_time' => '08:00', 'end_time' => '18:00']);

        $sign = function (string $role) {
            $u = User::factory()->create(['password' => 'Correct-horse-9']);
            $u->assignRole($role);
            $u->forceFill(['two_factor_secret' => (new \PragmaRX\Google2FA\Google2FA())->generateSecretKey(32), 'two_factor_confirmed_at' => now()])->save();
            $this->post('/adminos/login', ['email' => $u->email, 'password' => 'Correct-horse-9']);
            $this->post('/adminos/two-factor', ['code' => (new \PragmaRX\Google2FA\Google2FA())->getCurrentOtp($u->two_factor_secret)]);
        };

        $sign('finance');
        $this->get('/adminos/schedule')->assertForbidden();
        $this->post('/adminos/logout');

        $sign('coordinator');
        $this->get('/adminos/schedule')->assertOk()
            ->assertSee('Shifts without a caregiver')->assertSee('Folake Adeyemi')->assertSee('Free: Adaeze Okafor', false);
        $this->get('/adminos/schedule?week=not-a-date')->assertOk();
        $this->get('/adminos/schedule?week=' . now()->addWeeks(2)->toDateString())->assertOk()->assertDontSee('Overdue');
    }

    public function test_offers_push_to_the_caregiver_and_assignment_tells_the_family(): void
    {
        $type = CareType::create(['name' => 'Elderly Care']);
        $plan = CarePlan::create(['care_type_id' => $type->id, 'service_level' => 'nursing', 'name' => 'Day Care', 'price' => 25000, 'billing_cycle' => 'per_day']);
        $family = User::factory()->create();
        $patient = Patient::create(['full_name' => 'Folake Adeyemi', 'area' => 'Lekki', 'source' => 'app']);
        $patient->members()->create(['user_id' => $family->id, 'role' => 'owner']);
        $booking = CareBooking::create([
            'patient_id' => $patient->id, 'booked_by' => $family->id, 'care_plan_id' => $plan->id, 'care_type_id' => $type->id,
            'service_level' => 'nursing', 'plan_name' => 'Day Care', 'billing_cycle' => 'per_day', 'start_date' => now()->addDays(5)->toDateString(),
            'units' => 1, 'price_per_unit_kobo' => 2500000, 'total_kobo' => 2500000, 'status' => 'matching', 'paid_at' => now(),
        ]);
        [$pro, $proUser] = $this->pro(['care_types' => [$type->id], 'specialties' => ['Elderly care']]);
        foreach ($pro->requiredCredentialTypes() as $t) {
            $pro->credentials()->create(['type' => $t, 'status' => 'verified']);
        }

        $offer = app(MatchingService::class)->offerTo($booking, $pro, User::factory()->create());
        $n = DB::table('notifications')->where('notifiable_id', $proUser->id)->where('type', 'shift_offered')->first();
        $this->assertNotNull($n);
        $data = json_decode($n->data, true);
        $this->assertSame('You have a new booking', $data['title']);
        $this->assertSame($booking->id, $data['booking_id']);
        $this->assertSame('cavalpro', $data['app']);

        app(MatchingService::class)->accept($offer, $pro->fresh(['credentials', 'availabilityRules']));
        $f = DB::table('notifications')->where('notifiable_id', $family->id)->where('type', 'professional_matched')->first();
        $this->assertSame('A caregiver has been assigned', json_decode($f->data, true)['title']);
        $this->assertSame($booking->id, json_decode($f->data, true)['booking_id']);
    }
}
