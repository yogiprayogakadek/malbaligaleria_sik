<?php

namespace App\Support;

use App\Models\PermitNotification;
use App\Models\User;
use Illuminate\Http\Request;

class StaffNotificationWorkspace
{
    public static function resolve(Request $request, User $user, ?string $activeDivision = null): ?string
    {
        if (! $user->isValidator()) {
            return null;
        }

        if ($request->routeIs('security.*')) {
            return 'SEC';
        }

        $routeDivision = match (true) {
            $request->routeIs('mep.*') => 'MEP',
            $request->routeIs('finance.*') => 'FIN',
            $request->routeIs('ep.*') => 'EP',
            $request->routeIs('tr.*') => 'TR',
            default => null,
        };
        $requestedDivision = strtoupper((string) $request->query('workspace'));
        $candidateDivision = $activeDivision ?: $routeDivision ?: $requestedDivision;

        return $candidateDivision !== '' && $user->canValidateDivision($candidateDivision)
            ? $candidateDivision
            : $user->division;
    }

    public static function authorizeRead(Request $request, PermitNotification $notification): void
    {
        $user = $request->user();

        abort_unless(PermitNotification::query()
            ->visibleToWorkspace($user, self::resolve($request, $user))
            ->whereKey($notification->getKey())
            ->exists(), 403);
    }
}
