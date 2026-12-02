<?php

use App\Models\Messaging\ThreadParticipant;
use Illuminate\Support\Facades\Broadcast;

/*
| Live chat channels (Laravel Reverb, Pusher protocol). The apps authorise
| with their API token at POST /api/v1/broadcasting/auth.
|
|   private-thread.{threadId}  new messages in one conversation (participants only)
|   private-user.{userId}      "something new in one of your conversations" (that user only)
*/

Broadcast::channel('thread.{threadId}', function ($user, string $threadId) {
    return ThreadParticipant::where('thread_id', $threadId)->where('user_id', $user->id)->exists();
});

Broadcast::channel('user.{userId}', function ($user, $userId) {
    return (int) $user->id === (int) $userId;
});
