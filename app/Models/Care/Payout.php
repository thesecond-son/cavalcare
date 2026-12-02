<?php

namespace App\Models\Care;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** One payment to a caregiver, covering one or more visits. */
class Payout extends Model
{
    use HasUuids;

    public const METHODS = ['bank_transfer' => 'Bank transfer', 'cash' => 'Cash', 'other' => 'Other'];

    protected $guarded = ['id'];

    protected $casts = ['paid_at' => 'datetime', 'amount_kobo' => 'integer', 'visits_count' => 'integer'];

    public function professional()
    {
        return $this->belongsTo(Professional::class);
    }

    public function visits()
    {
        return $this->hasMany(Visit::class);
    }

    public function recorder()
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
