<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;

class StaffNotificationWorkspace
{
    public static function resolve(Request $request, User $user, ?string $activeDivision = null): ?string
    {
        if (! $user->isValidator()) {
            return null;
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
}
