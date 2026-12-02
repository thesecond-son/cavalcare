<?php

namespace App\Http\Controllers\AdminOs;

use App\Http\Controllers\Controller;
use App\Support\AppSettings;
use Illuminate\Http\Request;

/**
 * Care settings: the caregivers' pay share (Finance) and the normal ranges
 * that flag a vital-sign reading (Clinical lead). Super admins can change
 * both. Starts from the values in config/cavalcare.php; every change is
 * audited. A new pay share applies to shifts offered after the change:
 * offers already sent keep the pay they showed.
 */
class CareSettingsController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()->can('finance.manage') || $request->user()->can('clinical.manage'), 403);

        return view('adminos.care-settings', [
            'share'     => AppSettings::proSharePct(),
            'ranges'    => AppSettings::vitalRanges(),
            'canPay'    => $request->user()->can('finance.manage'),
            'canRanges' => $request->user()->can('clinical.manage'),
        ]);
    }

    public function update(Request $request)
    {
        $canPay = $request->user()->can('finance.manage');
        $canRanges = $request->user()->can('clinical.manage');
        abort_unless($canPay || $canRanges, 403);

        $rules = [];
        if ($canPay) {
            $rules['pro_share_pct'] = ['required', 'numeric', 'min:30', 'max:95'];
        }
        if ($canRanges) {
            foreach (array_keys(AppSettings::VITALS) as $k) {
                $rules["ranges.$k.low"]  = ['required', 'numeric', 'min:0', 'max:500'];
                $rules["ranges.$k.high"] = ['required', 'numeric', 'min:0', 'max:500', "gt:ranges.$k.low"];
            }
        }
        $data = $request->validate($rules, [
            'ranges.*.high.gt' => 'The high value must be above the low value.',
            'pro_share_pct.min' => 'The share must be between 30% and 95%.',
            'pro_share_pct.max' => 'The share must be between 30% and 95%.',
        ]);

        $values = [];
        if ($canPay) {
            $values['care.pro_share_pct'] = round((float) $data['pro_share_pct'], 1);
        }
        if ($canRanges) {
            $values['care.vital_ranges'] = collect($data['ranges'])
                ->map(fn ($r) => [$this->num($r['low']), $this->num($r['high'])])->all();
        }

        $changed = AppSettings::update($values, $request->user()->id);

        return redirect()->route('os.care-settings')->with('os_flash', ['stable', $changed ? 'Saved. New readings and new shift offers use these values.' : 'Nothing changed.']);
    }

    private function num($v): int|float
    {
        $f = (float) $v;

        return floor($f) == $f ? (int) $f : $f;
    }
}
