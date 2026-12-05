<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Upload;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * POST /uploads (both apps): multipart "file", JPEG/PNG/WebP image, PDF or
 * Word document (.doc, .docx), max 15 MB. Returns upload_id to use in the
 * next call. Word files are for credentials; chat and profile photos still
 * need an image.
 *
 * Photos are re-encoded, which drops EXIF data (including GPS location)
 * before anything is stored (spec 13.1).
 */
class UploadController extends Controller
{
    private const WORD = [
        'doc'  => ['application/msword', 'application/vnd.ms-office', 'application/CDFV2', 'application/x-ole-storage'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
    ];

    public function store(Request $request)
    {
        $request->validate(['file' => ['required', 'file', 'max:15360']]);

        $file = $request->file('file');
        $mime = (string) $file->getMimeType();   // from the file's content, not its name
        $ext  = strtolower($file->getClientOriginalExtension());
        $dir  = 'uploads/' . now()->format('Y/m');
        $name = Str::uuid()->toString();

        $word = isset(self::WORD[$ext]) && in_array($mime, self::WORD[$ext], true)
            && ($ext !== 'docx' || $this->isDocx($file->getRealPath()));
        if (! $word && ! in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'], true)) {
            return \App\Support\ApiError::make('validation_failed', 'Some details need checking.', 422,
                ['file' => ['Upload a PDF, Word document (.doc or .docx), JPG or PNG.']]);
        }

        if ($word) {
            $path = $file->storeAs($dir, $name . '.' . $ext, 'local');
            $mime = $ext === 'docx' ? self::WORD['docx'][0] : 'application/msword';
        } elseif ($mime === 'application/pdf') {
            $path = $file->storeAs($dir, $name . '.pdf', 'local');
        } else {
            if (! function_exists('imagecreatefromjpeg')) {
                report(new \RuntimeException('GD extension missing: image uploads cannot be cleaned.'));
                return \App\Support\ApiError::make('upload_unavailable', 'Photo uploads aren\'t available right now. Please upload a PDF instead.', 503);
            }
            $path = $dir . '/' . $name . '.jpg';
            Storage::disk('local')->put($path, $this->stripMetadata($file->getRealPath(), $mime));
            $mime = 'image/jpeg';
        }

        $upload = Upload::create([
            'user_id'       => $request->user()->id,
            'disk'          => 'local',
            'path'          => $path,
            'original_name' => Str::limit($file->getClientOriginalName(), 200, ''),
            'mime'          => $mime,
            'size_bytes'    => Storage::disk('local')->size($path),
        ]);

        return response()->json(['data' => [
            'upload_id'  => $upload->id,
            'mime'       => $upload->mime,
            'size_bytes' => $upload->size_bytes,
        ]], 201);
    }

    /** A real .docx is a zip holding word/document.xml (not just any zip renamed). */
    private function isDocx(string $path): bool
    {
        if (! class_exists(\ZipArchive::class)) {
            return true;   // can't look inside; the content type already said zip/docx
        }
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            return false;
        }
        $ok = $zip->locateName('word/document.xml') !== false;
        $zip->close();

        return $ok;
    }

    /** Re-encodes an image as JPEG (quality 88), dropping all metadata. */
    private function stripMetadata(string $path, string $mime): string
    {
        $image = match ($mime) {
            'image/png'  => imagecreatefrompng($path),
            'image/webp' => imagecreatefromwebp($path),
            default      => imagecreatefromjpeg($path),
        };
        abort_unless($image, 422, 'That image could not be read.');

        // Flatten transparency onto white so PNG screenshots stay readable.
        $canvas = imagecreatetruecolor(imagesx($image), imagesy($image));
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopy($canvas, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));

        ob_start();
        imagejpeg($canvas, null, 88);
        $bytes = ob_get_clean();
        imagedestroy($image);
        imagedestroy($canvas);

        return $bytes;
    }
}
