<?php

namespace App\Http\Controllers\Api\V1\Family;

use App\Http\Controllers\Controller;
use App\Models\Care\Patient;
use App\Models\Care\Professional;
use App\Support\SignedFile;
use Illuminate\Http\Request;

/**
 * Booking step 4, "I'll choose myself" (spec 7.4): verified caregivers only.
 * Never shows pay rates, phone numbers or exact locations.
 */
class ProfessionalController extends Controller
{
    /** GET /family/professionals?level=nursing|caretaker&sex=&language=&care_type_id=&patient_id= (patient_id adds distance_km and sorts nearest first among equals) */
    public function index(Request $request)
    {
        $level = $request->query('level');
        $sex = $request->query('sex');
        $language = mb_strtolower((string) $request->query('language', ''));
        $careType = $request->query('care_type_id');
        $this->near = $this->patientFor($request);

        $pros = Professional::with(['user', 'credentials'])
            ->where('status', 'active')
            ->when($level === 'nursing', fn ($q) => $q->where('title', 'rn'))
            ->when(in_array($sex, ['female', 'male'], true), fn ($q) => $q->where('sex', $sex))
            ->get()
            ->filter(fn (Professional $p) => $p->isFullyVerified())
            ->filter(fn (Professional $p) => $language === '' || in_array($language, array_map('mb_strtolower', $p->languages ?? []), true))
            ->filter(fn (Professional $p) => ! $careType || empty($p->care_types) || in_array((int) $careType, array_map('intval', $p->care_types), true))
            ->sortBy(fn (Professional $p) => [-($p->rating_avg ?? 0), $this->km($p) ?? 999, -$p->visits_count])
            ->values();

        return response()->json(['data' => $pros->map(fn ($p) => $this->card($p))]);
    }

    /** GET /family/professionals/{id}: profile with licence and background-check status. */
    public function show(Request $request, string $id)
    {
        $this->near = $this->patientFor($request);
        $p = Professional::with(['user', 'credentials'])->where('status', 'active')->find($id);
        abort_unless($p && $p->isFullyVerified(), 404);

        $checks = $p->credentials->keyBy('type');

        return response()->json(['data' => $this->card($p) + [
            'bio'          => $p->bio,
            'specialties'  => $p->specialties ?? [],
            'checks'       => [
                'licence'    => $p->title === 'rn' ? ($checks->get('nmcn')?->countsAsVerified() ?? false) : null,
                'id_checked' => $p->title === 'carer' ? ($checks->get('nin')?->countsAsVerified() ?? false) : null,
                'background' => $checks->get('background')?->countsAsVerified() ?? false,
                'training'   => $checks->get('training')?->countsAsVerified() ?? false,
                'bls'        => $checks->get('bls')?->countsAsVerified() ?? false,
            ],
        ]]);
    }

    private function card(Professional $p): array
    {
        return [
            'id'               => $p->id,
            'name'             => $p->user?->name,
            'title'            => $p->title,
            'title_label'      => $p->title === 'rn' ? 'Registered nurse' : 'Caregiver',
            'sex'              => $p->sex,
            'years_experience' => $p->years_experience,
            'languages'        => $p->languages ?? [],
            'skills'           => $p->skills ?? [],
            'area'             => $p->home_area,
            'rating'           => $p->rating_avg,
            'reviews_count'    => $p->reviews_count,
            'visits_count'     => $p->visits_count,
            'photo_url'        => SignedFile::url($p->photo_path),
            'distance_km'      => $this->km($p),   // from the patient, when patient_id is given
        ];
    }

    private ?Patient $near = null;

    /** The patient named by ?patient_id, only if the caller is in its family circle. */
    private function patientFor(Request $request): ?Patient
    {
        $id = $request->query('patient_id');
        if (! $id || ! is_string($id)) {
            return null;
        }

        return Patient::whereKey($id)->whereHas('members', fn ($q) => $q->where('user_id', $request->user()->id))->first();
    }

    private function km(Professional $p): ?float
    {
        $a = $this->near;
        if (! $a || $a->lat === null || $a->lng === null || $p->lat === null || $p->lng === null) {
            return null;
        }
        $dLat = deg2rad($p->lat - $a->lat); $dLng = deg2rad($p->lng - $a->lng);
        $h = sin($dLat / 2) ** 2 + cos(deg2rad($a->lat)) * cos(deg2rad($p->lat)) * sin($dLng / 2) ** 2;

        return round(6371.0 * 2 * atan2(sqrt($h), sqrt(1 - $h)), 1);
    }
}
