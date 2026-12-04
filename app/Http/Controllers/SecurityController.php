<?php

namespace App\Http\Controllers;

use App\Models\LoadingPermit;
use App\Models\PermitNotification;
use App\Models\SecurityGateEvent;
use App\Models\WorkPermit;
use App\Services\PermitPdfService;
use App\Services\SensitiveDocumentResponse;
use App\Support\StaffNotificationWorkspace;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;

class SecurityController extends Controller
{
    private const WORK_LETTER_STATUSES = ['approved', 'completed', 'refund_processing', 'refunded'];

    private const USAGE_LABELS = [
        'today' => 'Bisa digunakan hari ini',
        'upcoming' => 'Akan berlaku',
        'completed' => 'Selesai',
        'expired' => 'Kedaluwarsa',
        'all' => 'Semua surat',
    ];

    private const PERMIT_TYPES = [
        'loading' => 'Loading / Unloading',
        'work' => 'Izin Kerja',
        'event' => 'Izin Event',
    ];

    public function index(Request $request): View
    {
        $today = today('Asia/Makassar')->toDateString();
        $status = $request->query('status');
        $status = is_string($status) && isset(self::USAGE_LABELS[$status]) ? $status : 'today';
        $type = $request->query('type');
        $type = is_string($type) && isset(self::PERMIT_TYPES[$type]) ? $type : 'all';
        $query = $this->searchTerm($request);
        $perPage = in_array((int) $request->query('per_page'), [10, 20, 50], true)
            ? (int) $request->query('per_page')
            : 20;

        $permits = $this->permitQuery($today)
            ->when($type !== 'all', fn (Builder $permits) => $permits->where('permit_type', $type))
            ->when($status !== 'all', fn (Builder $permits) => $permits->where('usage_status', $status))
            ->when($query !== '', function (Builder $permits) use ($query): void {
                $this->applySearch($permits, $query, ['permit_number', 'entity_name', 'work_summary', 'work_location']);
            })
            ->orderByDesc('reviewed_at')
            ->orderByDesc('created_at')
            ->orderBy('permit_type')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->appends(['status' => $status, 'type' => $type, 'q' => $query, 'per_page' => $perPage]);

        $workMeta = WorkPermit::query()->whereIn('id', $permits->getCollection()
            ->whereIn('permit_type', ['work', 'event'])->pluck('id'))->get()->keyBy('id');
        foreach ($permits as $permit) {
            $work = $permit->permit_type === 'loading' ? null : $workMeta->get($permit->id);
            $permit->work_details = $work ? collect([
                ! $work->isEventPermit() && $work->work_category === 'other' ? $work->other_work_type_label : null,
                filled($work->notes) ? trim((string) $work->notes) : null,
            ])->filter()->unique()->implode(' · ') : null;
            $permit->status_label = $permit->usage_status === 'unavailable'
                ? 'Kode verifikasi belum tersedia'
                : self::USAGE_LABELS[$permit->usage_status];
            $permit->identity_preview_url = $permit->id_doc_path && Storage::disk('local')->exists($permit->id_doc_path)
                ? URL::temporarySignedRoute('security.permits.identity', now()->addMinutes(3), [
                    'type' => $permit->permit_type === 'loading' ? 'loading' : 'work',
                    'permitId' => $permit->id,
                    'viewer' => $request->user()->id,
                ])
                : null;
            unset($permit->id_doc_path);
        }

        $movementToday = SecurityGateEvent::query()->whereDate('occurred_at', $today)
            ->where('is_supplemental', false)->selectRaw('event, COUNT(*) AS total')->groupBy('event')->pluck('total', 'event');

        return view('security.index', [
            'permits' => $permits,
            'status' => $status,
            'type' => $type,
            'query' => $query,
            'perPage' => $perPage,
            'usageLabels' => self::USAGE_LABELS,
            'permitTypes' => self::PERMIT_TYPES,
            'gateEvents' => $this->gateHistoryQuery()->limit(5)->get(),
            'checkedInCount' => $movementToday->get('check_in', 0),
            'checkedOutCount' => $movementToday->get('check_out', 0),
        ]);
    }

    private function permitQuery(string $today): Builder
    {
        $gateSummary = DB::table('security_gate_events')
            ->where('permit_type', 'loading')
            ->groupBy('permit_id')
            ->select('permit_id')
            ->selectRaw("SUM(CASE WHEN event = 'check_out' THEN COALESCE(item_quantity, 0) ELSE 0 END) AS outbound_total")
            ->selectRaw("MAX(CASE WHEN event = 'check_out' AND item_quantity IS NULL THEN 1 ELSE 0 END) AS legacy_outbound")
            ->selectRaw("MAX(CASE WHEN event = 'check_in' AND evidence_path IS NOT NULL AND TRIM(evidence_path) <> '' THEN 1 ELSE 0 END) AS has_inbound_photo");

        $loadingQuery = DB::table('loading_permits')
            ->leftJoinSub($gateSummary, 'gate_summary', 'gate_summary.permit_id', '=', 'loading_permits.id')
            ->select([
                'id',
                DB::raw("'loading' as permit_type"),
                'permit_number',
                DB::raw('tenant_name as entity_name'),
                DB::raw('item_description as work_summary'),
                DB::raw('NULL as work_location'),
                'start_date',
                'end_date',
                DB::raw('barcode_token as scan_token'),
                'reviewed_at',
                'created_at',
                'id_doc_path',
            ])
            ->selectRaw("CASE WHEN direction IN ('out', 'both')
                AND (COALESCE(legacy_outbound, 0) = 1 OR COALESCE(outbound_total, 0) >= item_count) THEN 1 ELSE 0 END AS is_completed")
            ->selectRaw("CASE WHEN direction = 'both' AND COALESCE(has_inbound_photo, 0) = 0 THEN 1 ELSE 0 END AS inbound_photo_missing")
            ->selectRaw("CASE WHEN barcode_token IS NOT NULL AND barcode_token <> '' AND barcode_expires_at IS NOT NULL THEN 1 ELSE 0 END AS has_scan_code")
            ->where('status', 'approved')
            ->whereNull('revoked_at');
        $workQuery = DB::table('work_permits')
            ->select([
                'id',
                DB::raw("CASE WHEN permit_kind = 'event' THEN 'event' ELSE 'work' END as permit_type"),
                'permit_number',
                DB::raw('contractor_name as entity_name'),
                DB::raw('work_type as work_summary'),
                'work_location',
                'start_date',
                'end_date',
                DB::raw('COALESCE(official_scan_token, public_token) as scan_token'),
                'reviewed_at',
                'created_at',
                'id_doc_path',
            ])
            ->selectRaw("CASE WHEN status <> 'approved' THEN 1 ELSE 0 END AS is_completed")
            ->selectRaw('0 AS inbound_photo_missing')
            ->selectRaw("CASE WHEN COALESCE(official_scan_token, public_token, '') <> '' THEN 1 ELSE 0 END AS has_scan_code")
            ->whereIn('status', self::WORK_LETTER_STATUSES)
            ->whereNull('revoked_at');

        $classified = DB::query()
            ->fromSub($loadingQuery->unionAll($workQuery), 'validated_permits')
            ->select('validated_permits.*')
            ->selectRaw("CASE
                WHEN is_completed = 1 THEN 'completed'
                WHEN DATE(end_date) < ? THEN 'expired'
                WHEN DATE(start_date) > ? THEN 'upcoming'
                WHEN has_scan_code = 0 THEN 'unavailable'
                ELSE 'today' END AS usage_status", [$today, $today])
            ->selectRaw('CASE WHEN is_completed = 1 AND inbound_photo_missing = 1
                AND has_scan_code = 1 AND DATE(start_date) <= ? AND DATE(end_date) >= ? THEN 1 ELSE 0 END AS can_add_inbound_photo', [$today, $today]);

        return DB::query()->fromSub($classified, 'security_permits');
    }

    public function gateHistory(Request $request): View
    {
        $query = $this->searchTerm($request);
        $events = $this->gateHistoryQuery();
        if ($query !== '') {
            $this->applySearch($events->getQuery(), $query, ['loading_permits.permit_number', 'work_permits.permit_number', 'loading_permits.tenant_name', 'work_permits.tenant_name', 'work_permits.contractor_name']);
        }

        return view('security.gate-history', [
            'query' => $query,
            'gateEvents' => $events->paginate(20)->appends(['q' => $query]),
        ]);
    }

    private function gateHistoryQuery(): EloquentBuilder
    {
        return SecurityGateEvent::query()
            ->with(['securityOfficer:id,name', 'user:id,name'])
            ->leftJoin('loading_permits', fn ($join) => $join
                ->on('loading_permits.id', '=', 'security_gate_events.permit_id')->where('security_gate_events.permit_type', 'loading'))
            ->leftJoin('work_permits', fn ($join) => $join
                ->on('work_permits.id', '=', 'security_gate_events.permit_id')->whereIn('security_gate_events.permit_type', ['work', 'event']))
            ->select('security_gate_events.*', 'loading_permits.item_unit')
            ->selectRaw('COALESCE(loading_permits.permit_number, work_permits.permit_number) AS display_reference')
            ->selectRaw("COALESCE(loading_permits.tenant_name, NULLIF(work_permits.tenant_name, ''), work_permits.contractor_name) AS entity_name")
            ->latest('security_gate_events.occurred_at')
            ->orderByDesc('security_gate_events.id');
    }

    private function searchTerm(Request $request): string
    {
        $query = $request->query('q');

        return is_string($query) ? mb_substr(trim($query), 0, 100) : '';
    }

    private function applySearch(Builder $query, string $term, array $columns): void
    {
        $needle = '%'.mb_strtolower($term).'%';
        $query->where(function (Builder $search) use ($columns, $needle): void {
            foreach ($columns as $column) {
                $search->orWhereRaw("LOWER({$column}) LIKE ?", [$needle]);
            }
        });
    }

    public function downloadLoadingPermit(LoadingPermit $permit, PermitPdfService $pdf): Response
    {
        abort_if($permit->revoked_at, 404);
        abort_unless($permit->status === 'approved', 404);
        if (! $permit->barcode_token) {
            $permit->generateBarcodeToken();
        }

        return $pdf->loadingPermit($permit);
    }

    public function downloadWorkPermit(WorkPermit $permit, PermitPdfService $pdf): Response
    {
        abort_if($permit->revoked_at, 404);
        abort_unless(in_array($permit->status, self::WORK_LETTER_STATUSES, true), 404);

        return $pdf->workPermit($permit);
    }

    public function viewIdentity(Request $request, string $type, int $permitId, SensitiveDocumentResponse $documents): Response
    {
        abort_unless((string) $request->query('viewer') === (string) $request->user()->id, 403);

        $permit = $type === 'loading'
            ? LoadingPermit::query()->where('status', 'approved')->whereNull('revoked_at')->findOrFail($permitId)
            : WorkPermit::query()->whereIn('status', self::WORK_LETTER_STATUSES)->whereNull('revoked_at')->findOrFail($permitId);
        abort_unless($permit->id_doc_path && Storage::disk('local')->exists($permit->id_doc_path), 404);

        return $documents->make($permit->id_doc_path, $request->user(), $permit, 'identity', imageOnly: true);
    }

    public function readNotification(Request $request, PermitNotification $notification): RedirectResponse
    {
        StaffNotificationWorkspace::authorizeRead($request, $notification);
        $notification->markRead();

        return redirect()->route('security.index');
    }
}
