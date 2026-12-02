<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;

/**
 * GET /api/v1/files?f=…&expires=…&signature=… (from SignedFile::url)
 * Serves one private file while the link is valid. No token needed.
 */
class FileController extends Controller
{
    public function __invoke(Request $request)
    {
        abort_unless($request->hasValidSignature(), 403);

        try {
            $path = Crypt::decryptString((string) $request->query('f'));
        } catch (DecryptException) {
            abort(404);
        }

        // Only app uploads and profile photos, never anything else on the disk.
        abort_unless(preg_match('#^(uploads|photos)/[A-Za-z0-9/_.-]+$#', $path) && ! str_contains($path, '..'), 404);
        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, [
            'Cache-Control'          => 'private, max-age=1800',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
