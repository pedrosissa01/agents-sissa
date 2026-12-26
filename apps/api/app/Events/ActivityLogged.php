<?php

namespace App\Events;

use App\Http\Resources\ActivityLogResource;
use App\Models\ActivityLog;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ActivityLogged implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public ActivityLog $activity) {}

    /** @return array<int, PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('organization.'.$this->activity->organization_id)];
    }

    public function broadcastAs(): string
    {
        return 'activity.logged';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return ['activity' => (new ActivityLogResource($this->activity->loadMissing('actorUser')))->resolve()];
    }

    public function broadcastWhen(): bool
    {
        // Falhas de login não são transmitidas: um anônimo não deve conseguir
        // injetar eventos em tempo real no feed de uma organização.
        return $this->activity->organization_id !== null
            && $this->activity->event !== 'auth.login_failed';
    }
}
