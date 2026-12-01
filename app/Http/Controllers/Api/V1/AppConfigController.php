<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Middleware\AppGate;
use App\Support\AppSettings;
use Illuminate\Http\Request;

/**
 * GET /api/v1/app-config (header X-App: cavalcare | cavalpro)
 *
 * What the app should do right now, from the Apps manager in Caval OS:
 * closed or showing a banner, minimum version, which features are on, and
 * for the family app the Paystack mode and public key. Call at start-up and
 * whenever the app comes back to the foreground. Never contains secrets.
 */
class AppConfigController extends Controller
{
    public function __invoke(Request $request)
    {
        return response()->json(['data' => AppSettings::forApp(AppGate::app($request))])
            ->header('Cache-Control', 'no-store');
    }
}
