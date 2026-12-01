<?php

namespace App\Http\Controllers\AdminOs;

use App\Http\Controllers\Controller;
use App\Support\AppSettings;
use App\Support\PaystackKeys;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * The Apps manager: switches for the Cavalcare and CavalPro apps.
 * Super admins only (settings.manage). Every change is audited.
 */
class AppsController extends Controller
{
    public function index()
    {
        $s = AppSettings::all();
        $last = DB::table('app_settings')->leftJoin('users', 'users.id', '=', 'app_settings.updated_by')
            ->orderByDesc('app_settings.updated_at')->first(['app_settings.updated_at', 'users.name']);

        return view('adminos.apps', [
            's'           => $s,
            'last'        => $last,
            'testKeys'    => PaystackKeys::testAvailable(),
            'liveKeys'    => str_starts_with(PaystackKeys::secret('live'), 'sk_live_'),
        ]);
    }

    public function update(Request $request)
    {
        $apps = array_keys(AppSettings::APPS);
        $rules = [
            'payments_mode' => ['required', Rule::in(array_keys(AppSettings::PAYMENT_MODES))],
            'support_phone' => ['required', 'string', 'max:30', 'regex:/^[0-9+ ()-]+$/'],
        ];
        foreach ($apps as $a) {
            $rules["{$a}_maintenance"] = ['required', Rule::in(array_keys(AppSettings::MAINTENANCE))];
            $rules["{$a}_message"]     = ['nullable', 'string', 'max:200'];
            $rules["{$a}_min_version"] = ['nullable', 'string', 'max:20', 'regex:/^\d+(\.\d+){0,2}$/'];
        }
        $data = $request->validate($rules, ['support_phone.regex' => 'Use digits, spaces, + and brackets only.', '*.regex' => 'Use a version like 1.4.0.']);

        // Test payments with live customers is risky: ask for a deliberate tick.
        if ($data['payments_mode'] === 'test' && AppSettings::paymentMode() !== 'test') {
            if (! $request->boolean('confirm_test')) {
                return back()->withInput()->withErrors(['confirm_test' => 'Tick the box to confirm: app payments will not take real money.']);
            }
            if (! PaystackKeys::testAvailable()) {
                return back()->withInput()->withErrors(['payments_mode' => 'No Paystack test keys are set on this server.']);
            }
        }

        $values = ['payments.mode' => $data['payments_mode'], 'support_phone' => trim($data['support_phone'])];
        foreach ($apps as $a) {
            $values["$a.messaging"]   = $request->boolean("{$a}_messaging");
            $values["$a.signups"]     = $request->boolean("{$a}_signups");
            $values["$a.maintenance"] = $data["{$a}_maintenance"];
            $values["$a.message"]     = trim((string) ($data["{$a}_message"] ?? ''));
            $values["$a.min_version"] = trim((string) ($data["{$a}_min_version"] ?? ''));
        }

        $changed = AppSettings::update($values, $request->user()->id);

        return redirect()->route('os.apps')->with('os_flash', ['stable', $changed
            ? 'Saved. ' . count($changed) . ' ' . str('change')->plural(count($changed)) . ' now apply to the apps.'
            : 'Nothing changed.']);
    }
}
