<?php

namespace App\Events\Notification;

use App\Models\Status;
use App\Transformer\Api\StatusTransformer;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class NewPublicPost implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    protected $status;

    /**
     * Create a new event instance.
     *
     * @return void
     */
    public function __construct(Status $status)
    {
        $this->status = $status;
    }

    public function broadcastAs()
    {
        return 'status';
    }

    public function broadcastOn()
    {
        return new Channel('firehost.public');
    }

    public function broadcastWith(): array
    {
        return [
            'entity' => [
                'data' => (new StatusTransformer)->transform($this->status),
            ],
        ];
    }

    public function via()
    {
        return 'broadcast';
    }
}
