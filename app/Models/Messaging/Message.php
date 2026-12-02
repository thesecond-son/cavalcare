<?php

namespace App\Models\Messaging;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Message extends Model
{
    use HasUuids;

    protected $table = 'messages';

    protected $guarded = ['id'];

    protected $casts = ['sent_at' => 'datetime'];

    public function thread()
    {
        return $this->belongsTo(Thread::class);
    }

    public function sender()
    {
        return $this->belongsTo(\App\Models\User::class, 'sender_id');
    }

    /** One message as both apps see it (the API list, the send reply and the live-chat event). */
    public function toApi(?int $viewerId): array
    {
        return [
            'id'             => $this->id,
            'thread_id'      => $this->thread_id,
            'client_id'      => $this->client_id,
            'sender_kind'    => $this->sender_kind,
            'sender_name'    => in_array($this->sender_kind, ['coordinator', 'support'], true) ? 'CavalCare' : $this->sender?->name,
            'is_mine'        => $viewerId !== null && $this->sender_id === $viewerId,
            'text'           => $this->text,
            'has_attachment' => (bool) $this->attachment_path,
            // A 30-minute link to the photo; ask for the messages again for a fresh one.
            'attachment_url' => \App\Support\SignedFile::url($this->attachment_path),
            'system_event'   => $this->system_event,
            'sent_at'        => $this->sent_at->toIso8601String(),
        ];
    }
}
