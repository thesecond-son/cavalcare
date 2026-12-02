<?php

namespace App\Support;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\URL;

/**
 * Short-lived links to private files (chat photos, patient and caregiver
 * photos). The path is encrypted inside the link and the link is signed,
 * so it can't be guessed or edited, and it stops working after 30 minutes.
 * Apps can load it straight into an image view, with no token.
 */
final class SignedFile
{
    public const MINUTES = 30;

    public static function url(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        return URL::temporarySignedRoute('api.v1.files.show', now()->addMinutes(self::MINUTES), [
            'f' => Crypt::encryptString($path),
        ]);
    }
}
