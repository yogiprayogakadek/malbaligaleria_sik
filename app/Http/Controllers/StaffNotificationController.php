<?php

namespace App\Http\Controllers;

use App\Models\PermitNotification;
use App\Support\StaffNotificationWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class StaffNotificationController extends Controller
{
    public function clear(Request $request): RedirectResponse
    {
        $user = $request->user();
        $workspaceDivision = StaffNotificationWorkspace::resolve($request, $user);

        PermitNotification::query()
            ->visibleToWorkspace($user, $workspaceDivision)
            ->delete();

        return back()->with('success', 'Semua notifikasi telah dihapus.');
    }
}
