<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Says only that a room changed. The channel is public, so each browser asks the
 * server for its own view instead of receiving data here.
 */
class RoomUpdated implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(public readonly string $code) {}

    public function broadcastOn(): Channel
    {
        return new Channel("room.{$this->code}");
    }

    public function broadcastAs(): string
    {
        return 'updated';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return [];
    }
}
