<?php

namespace App\Events;

use App\Models\PermitNotification;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class WorkPermitWorkflowUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly PermitNotification $notification,
        public readonly string $category,
        public readonly int $pendingCount,
    ) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel("validators.{$this->notification->user_id}")];
    }

    public function broadcastAs(): string
    {
        return 'work-permit.workflow-updated';
    }

    public function broadcastWith(): array
    {
        $user = $this->notification->user;
        $workspaceDivision = $this->notification->workspace_division;
        $readRoute = match (true) {
            $user?->isAdmin() => 'admin.notifications.read',
            $workspaceDivision === 'FIN' => 'finance.notifications.read',
            $workspaceDivision === 'TR' => 'tr.notifications.read',
            $workspaceDivision === 'EP' => 'ep.notifications.read',
            default => 'mep.notifications.read',
        };

        return [
            'category' => $this->category,
            'notification' => [
                'id' => $this->notification->id,
                'title' => $this->notification->title,
                'body' => $this->notification->body,
                'workspace_division' => $this->notification->workspace_division,
                'read_url' => route($readRoute, $this->notification),
            ],
            'pending_count' => $this->pendingCount,
        ];
    }
}
