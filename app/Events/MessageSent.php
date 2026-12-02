<?php

namespace App\Events;

use App\Models\Messaging\Message;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Queue\SerializesModels;

/**
 * Live chat: a new message, sent straight away over Reverb (no queue).
 * Event name in the app: "message.sent".
 */
class MessageSent implements ShouldBroadcastNow
{
    use SerializesModels;

    /** @param int[] $userIds everyone in the thread (for their inbox channel) */
    public function __construct(public Message $message, public array $userIds)
    {
    }

    public function broadcastOn(): array
    {
        return array_merge(
            [new PrivateChannel('thread.' . $this->message->thread_id)],
            array_map(fn ($id) => new PrivateChannel('user.' . $id), $this->userIds),
        );
    }

    public function broadcastAs(): string
    {
        return 'message.sent';
    }

    public function broadcastWith(): array
    {
        // is_mine is false here: compare sender_user_id (or client_id) with your own.
        return $this->message->loadMissing('sender')->toApi(null) + ['sender_user_id' => $this->message->sender_id];
    }
}
