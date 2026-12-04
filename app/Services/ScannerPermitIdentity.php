<?php

namespace App\Services;

use App\Models\LoadingPermit;
use App\Models\WorkPermit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

class ScannerPermitIdentity
{
    public function __construct(private readonly ScannerOfficerSession $officerSession) {}

    /** @return array{identity_preview_url?: string|null} */
    public function result(Request $request, LoadingPermit|WorkPermit $permit, ?bool $loadingCompleted = null): array
    {
        if (! $this->isAvailableForPermit($permit, $loadingCompleted)) {
            return [];
        }

        return ['identity_preview_url' => $this->documentPath($permit) === null ? null : URL::temporarySignedRoute(
            'scanner.permits.identity',
            now()->addMinutes(3),
            [
                'type' => $permit instanceof LoadingPermit ? 'loading' : 'work',
                'permitId' => $permit->getKey(),
                'shift' => $this->officerSession->shiftSignature($request, initialize: true),
            ],
        )];
    }

    public function isAvailableForPermit(LoadingPermit|WorkPermit $permit, ?bool $loadingCompleted = null): bool
    {
        $today = today('Asia/Makassar')->toDateString();
        if ($permit->revoked_at || $permit->status !== 'approved'
            || ! $permit->start_date || ! $permit->end_date
            || $permit->start_date->toDateString() > $today || $permit->end_date->toDateString() < $today) {
            return false;
        }

        return ! ($permit instanceof LoadingPermit
            && ($permit->isExpired() || ($loadingCompleted ?? ($permit->outboundProgress()['completed'] ?? false))));
    }

    public function documentPath(LoadingPermit|WorkPermit $permit): ?string
    {
        $path = $permit->id_doc_path;

        return $path && Storage::disk('local')->exists($path) ? $path : null;
    }

    public function matchesShift(Request $request): bool
    {
        $shift = $request->query('shift');
        $expected = $this->officerSession->shiftSignature($request);

        return $expected !== null && is_string($shift) && hash_equals($expected, $shift);
    }
}
