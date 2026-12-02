<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Upload extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected $casts = ['attached_at' => 'datetime', 'size_bytes' => 'integer'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** Marks the user's own, unused image upload as used and returns its path (null if not found or not an image). */
    public static function takeImage(int $userId, string $uploadId): ?string
    {
        $upload = static::where('id', $uploadId)->where('user_id', $userId)->whereNull('attached_at')
            ->where('mime', 'like', 'image/%')->first();
        if (! $upload) {
            return null;
        }
        $upload->update(['attached_at' => now()]);

        return $upload->path;
    }
}
