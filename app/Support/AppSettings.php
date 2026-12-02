<?php

namespace App\Support;

use App\Support\AdminOs\Audit;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The Apps manager's switches for the Cavalcare (family) and CavalPro
 * (caregiver) apps. Set in Caval OS, read by the API on every request and
 * sent to the apps from GET /api/v1/app-config. The server enforces them,
 * so an old app build can't get around a switch.
 */
final class AppSettings
{
    public const APPS = ['cavalcare' => 'Cavalcare family app', 'cavalpro' => 'CavalPro caregiver app'];

    public const MAINTENANCE = ['off' => 'Off', 'banner' => 'Show a banner', 'block' => 'Close the app'];
    public const PAYMENT_MODES = ['live' => 'Live payments', 'test' => 'Test payments', 'off' => 'Payments paused'];

    /** key => default. Per-app keys are "<app>.<name>". */
    public const DEFAULTS = [
        'payments.mode'          => 'live',
        'cavalcare.messaging'    => true,
        'cavalcare.signups'      => true,
        'cavalcare.maintenance'  => 'off',
        'cavalcare.message'      => '',
        'cavalcare.min_version'  => '',
        'cavalpro.messaging'     => true,
        'cavalpro.signups'       => true,
        'cavalpro.maintenance'   => 'off',
        'cavalpro.message'       => '',
        'cavalpro.min_version'   => '',
        'support_phone'          => null,   // null: config('cavalcare.support_phone')
        // Care settings (Caval OS, Care settings page). null: the starting values in config/cavalcare.php.
        'care.pro_share_pct'     => null,
        'care.vital_ranges'      => null,
    ];

    /** Vital signs staff can set normal ranges for: key => [label, unit]. */
    public const VITALS = [
        'bp_sys' => ['Blood pressure, top number (systolic)', 'mmHg'],
        'bp_dia' => ['Blood pressure, bottom number (diastolic)', 'mmHg'],
        'pulse'  => ['Pulse', 'beats/min'],
        'sugar'  => ['Blood sugar', 'mg/dL'],
        'spo2'   => ['Oxygen level (SpO2)', '%'],
        'temp'   => ['Temperature', '°C'],
        'resp'   => ['Breathing rate', 'breaths/min'],
        'pain'   => ['Pain score', '0 to 10'],
    ];

    /** The caregiver's share of what the family pays, in percent. */
    public static function proSharePct(): float
    {
        return (float) (self::get('care.pro_share_pct') ?? config('cavalcare.default_professional_share_pct', 70));
    }

    /** Normal ranges used to flag readings: key => [low, high]. */
    public static function vitalRanges(): array
    {
        return array_merge(config('cavalcare.default_vital_ranges', []), self::get('care.vital_ranges') ?? []);
    }

    private const CACHE = 'app_settings:v1';

    public static function all(): array
    {
        $stored = Cache::remember(self::CACHE, 60, fn () => DB::table('app_settings')->pluck('value', 'key')
            ->map(fn ($v) => json_decode($v, true))->all());

        $all = array_merge(self::DEFAULTS, array_intersect_key($stored, self::DEFAULTS));
        $all['support_phone'] = $all['support_phone'] ?: config('cavalcare.support_phone');

        return $all;
    }

    public static function get(string $key): mixed
    {
        return self::all()[$key] ?? null;
    }

    public static function paymentMode(): string
    {
        return self::get('payments.mode');
    }

    /** Saves the changed values and writes one audit entry with before and after. */
    public static function update(array $values, int $actorId): array
    {
        $before = self::all();
        $changed = [];
        foreach (array_intersect_key($values, self::DEFAULTS) as $key => $value) {
            if ($before[$key] === $value) {
                continue;
            }
            DB::table('app_settings')->updateOrInsert(['key' => $key], [
                'value' => json_encode($value), 'updated_by' => $actorId, 'updated_at' => now(), 'created_at' => now(),
            ]);
            $changed[$key] = ['from' => $before[$key], 'to' => $value];
        }
        Cache::forget(self::CACHE);

        if ($changed) {
            Audit::log('apps.settings_changed', null, ['changes' => $changed], $actorId);
        }

        return $changed;
    }

    /** What an app needs to know at start-up (no secrets). */
    public static function forApp(string $app): array
    {
        $s = self::all();
        $mode = $s['payments.mode'];

        return [
            'app'         => $app,
            'maintenance' => ['mode' => $s["$app.maintenance"], 'message' => $s["$app.message"] ?: null],
            'min_version' => $s["$app.min_version"] ?: null,
            'features'    => array_filter([
                'messaging' => $s["$app.messaging"],
                'signups'   => $s["$app.signups"],
                'payments'  => $app === 'cavalcare' ? $mode !== 'off' : null,
            ], fn ($v) => $v !== null),
            'payments'    => $app === 'cavalcare' ? [
                'mode'       => $mode,
                'public_key' => $mode === 'off' ? null : PaystackKeys::publicKey($mode),
            ] : null,
            'support_phone' => $s['support_phone'],
        ];
    }
}
