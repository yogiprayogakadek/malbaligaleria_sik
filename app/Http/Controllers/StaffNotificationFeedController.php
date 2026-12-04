<?php

namespace App\Http\Controllers;

use App\Models\LoadingPermit;
use App\Models\PermitNotification;
use App\Models\WorkPermit;
use App\Support\StaffNotificationWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StaffNotificationFeedController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'after_id' => ['nullable', 'integer', 'min:0'],
            'category' => ['nullable', 'in:all,loading,work,finance'],
        ]);
        $afterId = (int) ($validated['after_id'] ?? 0);
        $user = $request->user();
        $workspaceDivision = StaffNotificationWorkspace::resolve($request, $user);
        $readRoute = match (true) {
            $user->isAdmin() => 'admin.notifications.read',
            $user->isSecretary() => 'secretary.notifications.read',
            $workspaceDivision === 'MEP' => 'mep.notifications.read',
            $workspaceDivision === 'FIN' => 'finance.notifications.read',
            $workspaceDivision === 'EP' => 'ep.notifications.read',
            $workspaceDivision === 'SEC' => 'security.notifications.read',
            default => 'tr.notifications.read',
        };
        $unread = PermitNotification::query()
            ->visibleToWorkspace($user, $workspaceDivision)
            ->whereNull('read_at');
        $notifications = (clone $unread)
            ->where('id', '>', $afterId)
            ->orderBy('id')
            ->limit(20)
            ->get();

        return response()->json([
            'latest_id' => $notifications->max('id') ?? $afterId,
            'pending_count' => match (true) {
                $user->isSecretary(), $workspaceDivision === 'SEC' => $unread->count(),
                $workspaceDivision === 'MEP' => WorkPermit::needsMepAction()->count(),
                $workspaceDivision === 'FIN' => WorkPermit::needsFinanceAction()->count(),
                $workspaceDivision === 'EP' => WorkPermit::needsEpAction()->count(),
                $workspaceDivision === 'TR' && ($validated['category'] ?? null) === 'work' => WorkPermit::needsTrAction()->count(),
                default => LoadingPermit::where('status', 'pending')->count(),
            },
            'notifications' => $notifications->map(fn (PermitNotification $notification): array => [
                'id' => $notification->id,
                'title' => $notification->title,
                'body' => $notification->body,
                'workspace_division' => $notification->workspace_division,
                'read_url' => route($readRoute, $notification),
                'category' => $notification->work_permit_id ? 'work' : 'loading',
            ])->values(),
        ]);
    }
}
