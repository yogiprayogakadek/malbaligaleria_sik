<?php

namespace App\Http\Controllers;

use App\Models\LoadingPermit;
use App\Models\PermitNotification;
use App\Models\WorkPermit;
use App\Notifications\LoadingPermitApplicantMail;
use App\Services\PermitAssignmentService;
use App\Services\PermitPdfService;
use App\Services\SensitiveDocumentResponse;
use App\Services\WhatsappNotificationDispatcher;
use App\Services\WorkPermitWorkflowNotifier;
use App\Support\StaffNotificationWorkspace;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;

class TRController extends Controller
{
    /**
     * Dashboard TR : daftar permohonan loading yang masuk.
     */
    public function index(Request $request)
    {
        $status = $request->query('status', 'pending');
        $validStatuses = ['all', 'pending', 'revision_required', 'approved', 'rejected'];
        if (! in_array($status, $validStatuses)) {
            $status = 'pending';
        }

        $allowedPerPage = [5, 10, 20, 50, 100];
        $perPageRaw = $request->query('per_page', 10);
        $showAll = ($perPageRaw === 'all');
        $perPage = in_array((int) $perPageRaw, $allowedPerPage) ? (int) $perPageRaw : 10;

        $query = LoadingPermit::with('user')->slaPriority();
        if ($status !== 'all') {
            $query->where('status', $status);
        }

        $permits = $showAll
            ? (clone $query)->paginate((clone $query)->count() ?: 1)->withQueryString()
            : $query->paginate($perPage)->withQueryString();

        $counts = [
            'all' => LoadingPermit::count(),
            'pending' => LoadingPermit::where('status', 'pending')->count(),
            'revision_required' => LoadingPermit::where('status', 'revision_required')->count(),
            'approved' => LoadingPermit::where('status', 'approved')->count(),
            'rejected' => LoadingPermit::where('status', 'rejected')->count(),
        ];

        $workStatus = match ($status) {
            'pending' => 'tr_review',
            'revision_required' => 'revision_required',
            'approved' => 'approved',
            'rejected' => 'rejected',
            default => 'all',
        };
        $workQuery = WorkPermit::query()
            ->where('assigned_division', 'TR')
            ->withCount('workers')
            ->slaPriority();
        if ($workStatus !== 'all') {
            $workQuery->where('status', $workStatus);
        }
        $workPermits = $workQuery->paginate(10, ['*'], 'work_page')->withQueryString();
        $workPermitCounts = [
            'all' => WorkPermit::where('assigned_division', 'TR')->count(),
            'tr_review' => WorkPermit::needsTrAction()->count(),
            'revision_required' => WorkPermit::where('assigned_division', 'TR')->where('status', 'revision_required')->count(),
            'approved' => WorkPermit::where('assigned_division', 'TR')->where('status', 'approved')->count(),
            'rejected' => WorkPermit::where('assigned_division', 'TR')->where('status', 'rejected')->count(),
        ];

        return view('tr.index', compact('permits', 'status', 'counts', 'perPageRaw', 'workPermits', 'workPermitCounts', 'workStatus'));
    }

    /**
     * Detail permohonan untuk di-review.
     */
    public function show(string $permitNumber)
    {
        $permit = LoadingPermit::where('permit_number', $permitNumber)
            ->with('user', 'reviewer', 'revisions', 'revoker')
            ->firstOrFail();
        $nextPermit = LoadingPermit::query()
            ->whereKeyNot($permit->getKey())
            ->where('status', 'pending')
            ->slaPriority()
            ->first(['permit_number']);

        return view('tr.show', compact('permit', 'nextPermit'));
    }

    public function workPermits(Request $request)
    {
        $status = in_array($request->query('status'), ['all', 'tr_review', 'revision_required', 'approved', 'rejected'], true)
            ? $request->query('status')
            : 'tr_review';

        $query = WorkPermit::query()
            ->where('assigned_division', 'TR')
            ->withCount('workers')
            ->slaPriority();
        if ($status !== 'all') {
            $query->where('status', $status);
        }

        $perPageRaw = $request->query('per_page', 10);
        $perPage = $perPageRaw === 'all'
            ? max(1, WorkPermit::where('assigned_division', 'TR')->count())
            : (in_array((int) $perPageRaw, [5, 10, 20, 50, 100], true) ? (int) $perPageRaw : 10);

        return view('tr.work-permits.index', [
            'permits' => $query->paginate($perPage)->withQueryString(),
            'perPageRaw' => $perPageRaw === 'all' ? 'all' : $perPage,
            'status' => $status,
            'counts' => [
                'all' => WorkPermit::where('assigned_division', 'TR')->count(),
                'tr_review' => WorkPermit::needsTrAction()->count(),
                'revision_required' => WorkPermit::where('assigned_division', 'TR')->where('status', 'revision_required')->count(),
                'approved' => WorkPermit::where('assigned_division', 'TR')->where('status', 'approved')->count(),
                'rejected' => WorkPermit::where('assigned_division', 'TR')->where('status', 'rejected')->count(),
            ],
        ]);
    }

    public function reviewWorkPermit(Request $request, string $token, WorkPermitWorkflowNotifier $notifier, PermitAssignmentService $assignments, PermitPdfService $pdf)
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'review_notes' => [
                $request->input('decision') === 'rejected' ? 'required' : 'nullable',
                'string',
                'max:1000',
            ],
            'division_needs_notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'review_notes.required' => 'Alasan penolakan wajib diisi.',
        ]);

        $permit = DB::transaction(function () use ($request, $token, $data, $assignments, $pdf): WorkPermit {
            $permit = WorkPermit::where('public_token', $token)->lockForUpdate()->firstOrFail();
            abort_unless($permit->assigned_division === 'TR' && $permit->status === 'tr_review', 409, 'Permohonan sudah diproses atau bukan kewenangan TR.');
            $assignments->ensureWorkAssignee($permit, $request->user());

            $allowsDivisionNotes = in_array($permit->work_category, ['stock_opname', 'general_cleaning'], true);
            $permit->update([
                'status' => $data['decision'],
                'review_notes' => $data['review_notes'] ?? null,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'deposit_required' => false,
                'security_deposit' => false,
                'division_needs_notes' => $data['decision'] === 'approved' && $allowsDivisionNotes ? ($data['division_needs_notes'] ?? null) : null,
            ]);
            $permit->statusLogs()->create([
                'actor_id' => $request->user()->id,
                'from_status' => 'tr_review',
                'to_status' => $data['decision'],
                'action' => 'tr_decision',
                'notes' => $data['review_notes'] ?? null,
            ]);

            if ($permit->status === 'approved') {
                $pdf->sealWorkPermit($permit);
            }

            return $permit;
        });

        $notifier->notifyApplicant(
            $permit,
            $permit->status === 'approved' ? 'Permohonan Izin Kerja Disetujui' : 'Permohonan Izin Kerja Ditolak',
            $permit->status === 'approved'
                ? 'Divisi TR telah menyetujui permohonan izin kerja Anda.'
                : ($permit->review_notes ?: 'Permohonan belum dapat disetujui.'),
            true,
        );

        return redirect()->route('tr.work-permits.index')->with(
            $permit->status === 'approved' ? 'success' : 'info',
            "Permohonan {$permit->permit_number} telah {$permit->status_label}.",
        );
    }

    public function readNotification(PermitNotification $notification)
    {
        StaffNotificationWorkspace::authorizeRead(request(), $notification);

        if ($notification->workPermit) {
            $workspace = request()->user()->workspaceForWorkPermit($notification->workPermit);
            abort_unless($workspace, 403);
            $notification->markRead();

            return redirect()->route('staff.work-permits.show', request()->user()->workPermitRouteParameters($notification->workPermit));
        }

        $notification->markRead();
        $permit = $notification->permit;

        if ($notification->type === 'gate_evidence_uploaded' && $permit) {
            return redirect()->route('tr.loading-evidence.index', ['q' => $permit->permit_number]);
        }

        return $permit
            ? redirect()->route('tr.show', $permit->permit_number)
            : redirect()->route('tr.index');
    }

    /**
     * Approve permohonan loading.
     */
    public function approve(Request $request, string $permitNumber, PermitAssignmentService $assignments, PermitPdfService $pdf)
    {
        $request->validate([
            'review_notes' => ['nullable', 'string', 'max:500'],
        ]);

        $permit = DB::transaction(function () use ($request, $permitNumber, $assignments, $pdf): LoadingPermit {
            $permit = LoadingPermit::where('permit_number', $permitNumber)->lockForUpdate()->firstOrFail();
            abort_unless($permit->status === 'pending', 409, 'Permohonan sudah diproses oleh validator lain.');
            $assignments->ensureLoadingAssignee($permit, $request->user());

            $permit->update([
                'status' => 'approved',
                'reviewed_by' => Auth::id(),
                'review_notes' => $request->input('review_notes'),
                'reviewed_at' => now(),
            ]);
            $permit->generateBarcodeToken();
            $pdf->sealLoadingPermit($permit);

            if ($permit->user_id) {
                PermitNotification::create([
                    'user_id' => $permit->user_id,
                    'permit_id' => $permit->id,
                    'type' => 'approved',
                    'title' => 'Permohonan Disetujui',
                    'body' => "Permohonan loading #{$permit->permit_number} ({$permit->direction_label}) telah disetujui. Silakan unduh surat izin Anda.",
                ]);
            }

            return $permit;
        });

        $this->notifyApplicant($permit, LoadingPermitApplicantMail::APPROVED);

        return redirect()->route('tr.index')
            ->with('success', "Permohonan {$permit->permit_number} berhasil disetujui.");
    }

    /**
     * Tolak permohonan loading.
     */
    public function reject(Request $request, string $permitNumber, PermitAssignmentService $assignments)
    {
        $request->validate([
            'review_notes' => ['required', 'string', 'min:10', 'max:500'],
        ], [
            'review_notes.required' => 'Alasan penolakan wajib diisi.',
            'review_notes.min' => 'Alasan penolakan minimal 10 karakter.',
        ]);

        $permit = DB::transaction(function () use ($request, $permitNumber, $assignments): LoadingPermit {
            $permit = LoadingPermit::where('permit_number', $permitNumber)->lockForUpdate()->firstOrFail();
            abort_unless($permit->status === 'pending', 409, 'Permohonan sudah diproses oleh validator lain.');
            $assignments->ensureLoadingAssignee($permit, $request->user());

            $permit->update([
                'status' => 'rejected',
                'reviewed_by' => Auth::id(),
                'review_notes' => $request->input('review_notes'),
                'reviewed_at' => now(),
            ]);

            if ($permit->user_id) {
                PermitNotification::create([
                    'user_id' => $permit->user_id,
                    'permit_id' => $permit->id,
                    'type' => 'rejected',
                    'title' => 'Permohonan Ditolak',
                    'body' => "Permohonan loading #{$permit->permit_number} ditolak. Alasan: {$request->input('review_notes')}",
                ]);
            }

            return $permit;
        });

        $this->notifyApplicant($permit, LoadingPermitApplicantMail::REJECTED);

        return redirect()->route('tr.index')
            ->with('info', "Permohonan {$permit->permit_number} telah ditolak.");
    }

    /**
     * Tampilkan atau unduh dokumen identitas yang diupload pemohon.
     */
    public function viewIdDoc(Request $request, string $documentToken, SensitiveDocumentResponse $documents): Response
    {
        $permit = LoadingPermit::where('document_token', $documentToken)->firstOrFail();

        if (! $permit->id_doc_path || ! Storage::disk('local')->exists($permit->id_doc_path)) {
            abort(404, 'Dokumen identitas tidak ditemukan.');
        }

        return $documents->make($permit->id_doc_path, $request->user(), $permit, 'identity');
    }

    public function previewIdDoc(string $documentToken): View
    {
        $permit = LoadingPermit::where('document_token', $documentToken)->firstOrFail();
        abort_unless($permit->id_doc_path && Storage::disk('local')->exists($permit->id_doc_path), 404);

        return view('documents.preview', [
            'title' => 'Dokumen Identitas Tenant',
            'reference' => $permit->permit_number,
            'sourceUrl' => URL::temporarySignedRoute('tr.id-doc', now()->addMinutes(5), [
                'documentToken' => $permit->document_token,
            ]),
            'downloadUrl' => null,
            'backUrl' => route('tr.show', $permit->permit_number),
            'isImage' => str_starts_with((string) Storage::disk('local')->mimeType($permit->id_doc_path), 'image/'),
        ]);
    }

    public function viewInstructionLetter(Request $request, string $documentToken, SensitiveDocumentResponse $documents): Response
    {
        $permit = LoadingPermit::where('document_token', $documentToken)->firstOrFail();
        abort_unless($permit->instruction_letter_path && Storage::disk('local')->exists($permit->instruction_letter_path), 404);

        $response = $documents->make($permit->instruction_letter_path, $request->user(), $permit, 'instruction_letter');
        if ($request->boolean('download')) {
            $extension = match ($response->headers->get('Content-Type')) {
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
                default => 'pdf',
            };
            $response->headers->set('Content-Disposition', "attachment; filename=\"surat-izin-perintah-terlindungi.{$extension}\"");
        }

        return $response;
    }

    public function previewInstructionLetter(string $documentToken): View
    {
        $permit = LoadingPermit::where('document_token', $documentToken)->firstOrFail();
        abort_unless($permit->instruction_letter_path && Storage::disk('local')->exists($permit->instruction_letter_path), 404);
        $isImage = str_starts_with((string) Storage::disk('local')->mimeType($permit->instruction_letter_path), 'image/');
        $sourceUrl = URL::temporarySignedRoute('tr.instruction-letter', now()->addMinutes(5), [
            'documentToken' => $permit->document_token,
        ]);
        $downloadUrl = ! $isImage
            ? URL::temporarySignedRoute('tr.instruction-letter', now()->addMinutes(5), [
                'documentToken' => $permit->document_token,
                'download' => 1,
            ])
            : null;

        return view('documents.preview', [
            'title' => 'Surat Izin atau Surat Perintah',
            'reference' => $permit->permit_number,
            'sourceUrl' => $sourceUrl,
            'openUrl' => ! $isImage ? $sourceUrl : null,
            'downloadUrl' => $downloadUrl,
            'backUrl' => route('tr.show', $permit->permit_number),
            'isImage' => $isImage,
        ]);
    }

    private function notifyApplicant(LoadingPermit $permit, string $type): void
    {
        if ($permit->applicant_email) {
            Notification::route('mail', [$permit->applicant_email => $permit->applicant_name])
                ->notify(new LoadingPermitApplicantMail($permit, $type));
        }

        $title = $type === LoadingPermitApplicantMail::APPROVED
            ? 'Permohonan Loading / Unloading Disetujui'
            : 'Permohonan Loading / Unloading Ditolak';
        $body = $type === LoadingPermitApplicantMail::APPROVED
            ? 'Permohonan telah disetujui oleh divisi TR. Surat izin tersedia pada halaman status.'
            : ($permit->review_notes ?: 'Permohonan belum dapat disetujui oleh divisi TR.');

        app(WhatsappNotificationDispatcher::class)->loadingApplicant(
            $permit,
            $type,
            $title,
            $body,
        );
    }
}
