<?php

namespace App\Http\Middleware;

use App\Support\ApiError;
use App\Support\AppSettings;
use Closure;
use Illuminate\Http\Request;

/**
 * Enforces the Apps manager on the API, so a switch works even on old builds.
 *
 *   app.gate              closed app (maintenance "block") and minimum version
 *   app.gate:messaging    also needs messaging switched on for that app
 *
 * The app is read from the token's ability when signed in, else the X-App
 * header ("cavalpro" or "cavalcare"). Apps send X-App-Version: 1.4.0.
 */
class AppGate
{
    public function handle(Request $request, Closure $next, ?string $feature = null)
    {
        $app = self::app($request);
        $s = AppSettings::all();

        if ($s["$app.maintenance"] === 'block') {
            return ApiError::make('app_closed', $s["$app.message"] ?: 'The app is closed for a short while. Please try again later.', 503);
        }

        $min = $s["$app.min_version"];
        $version = (string) $request->header('X-App-Version');
        if ($min && $version !== '' && version_compare($version, $min, '<')) {
            return ApiError::make('update_required', 'Please update the app to keep using it.', 426);
        }

        if ($feature && ! ($s["$app.$feature"] ?? true)) {
            return ApiError::make('feature_off', $feature === 'messaging'
                ? 'Messaging is switched off for now. Please call CavalCare on ' . $s['support_phone'] . '.'
                : 'This is switched off for now.', 503);
        }

        return $next($request);
    }

    public static function app(Request $request): string
    {
        $token = $request->user()?->currentAccessToken();
        if ($token && method_exists($token, 'can')) {
            return $token->can('app:cavalpro') && ! $token->can('app:cavalcare') ? 'cavalpro' : 'cavalcare';
        }

        return $request->header('X-App') === 'cavalpro' ? 'cavalpro' : 'cavalcare';
    }
}
