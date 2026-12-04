<?php

namespace App\Http\Controllers;

use App\Contracts\MalwareScanner;
use App\Models\DepositInvoiceSetting;
use App\Models\PermitNotification;
use App\Models\WorkPermit;
use App\Services\DepositInvoiceService;
use App\Services\PermitAssignmentService;
use App\Services\WorkPermitWorkflowNotifier;
use App\Support\StaffNotificationWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class FinanceController extends Controller
{
    public function index(Request $request)
    {
        $status = in_array($request->query('status'), ['all', 'action', 'awaiting_invoice', 'payment_review', 'payment_revision', 'refund_processing', 'verified'], true)
            ? $request->query('status')
            : 'action';

        $query = WorkPermit::query()->where('assigned_division', 'MEP')->where('deposit_required', true)->slaPriority();
        if ($status === 'verified') {
            $query->whereNotNull('payment_verified_at');
        } elseif ($status === 'action') {
            $query->needsFinanceAction();
        } elseif ($status !== 'all') {
            $query->where('status', $status);
        }

        $perPageRaw = $request->query('per_page', 10);
        $perPage = $perPageRaw === 'all'
            ? max(1, WorkPermit::where('assigned_division', 'MEP')->where('deposit_required', true)->count())
            : (in_array((int) $perPageRaw, [5, 10, 20, 50, 100], true) ? (int) $perPageRaw : 10);

        return view('finance.index', [
            'permits' => $query->paginate($perPage)->withQueryString(),
            'perPageRaw' => $perPageRaw === 'all' ? 'all' : $perPage,
            'status' => $status,
        ]);
    }

    public function uploadInvoice(
        Request $request,
        string $token,
        WorkPermitWorkflowNotifier $notifier,
        PermitAssignmentService $assignments,
        MalwareScanner $malwareScanner,
        DepositInvoiceService $invoices,
    ): RedirectResponse {
        abort_if(
            $request->hasAny([
                'deposit_invoice_recipient_name',
                'deposit_invoice_recipient_address',
                'deposit_invoice_recipient_source',
                'deposit_invoice_recipient_mode',
            ]),
            403,
            'Finance tidak dapat mengubah tujuan penagihan invoice deposit.',
        );

        $request->validate([
            'deposit_invoice' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:8192'],
        ], [
            'deposit_invoice.uploaded' => 'Invoice gagal diunggah. Gunakan file yang lebih kecil lalu coba kembali.',
            'deposit_invoice.mimes' => 'Invoice harus berupa PDF, JPG, PNG, atau WebP.',
            'deposit_invoice.max' => 'Ukuran invoice maksimal 8 MB.',
        ]);

        $invoice = $request->file('deposit_invoice');
        $malwareScanner->scan($invoice, 'deposit_invoice');
        $path = $invoice->store('permits/work/deposit-invoices', 'local');
        $oldPath = null;

        try {
            [$permit, $replaced] = DB::transaction(function () use ($request, $token, $invoice, $path, $assignments, $invoices, &$oldPath): array {
                $setting = DepositInvoiceSetting::lockForIssuance();
                $permit = WorkPermit::where('public_token', $token)->lockForUpdate()->firstOrFail();
                abort_unless(
                    $permit->assigned_division === 'MEP'
                    && $permit->deposit_required
                    && in_array($permit->status, ['awaiting_invoice', 'awaiting_payment'], true),
                    409,
                    'Invoice tidak dapat diubah pada tahap ini.',
                );
                $assignments->ensureWorkAssignee($permit, $request->user());
                $oldPath = $permit->deposit_invoice_path;
                $from = $permit->status;
                $replaced = filled($oldPath);
                $invoices->registerUpload($permit, $setting, $path, $invoice->getMimeType(), $request->user()->id);
                $permit->refresh();
                $permit->statusLogs()->create([
                    'actor_id' => $request->user()->id,
                    'from_status' => $from,
                    'to_status' => 'awaiting_payment',
                    'action' => $replaced ? 'deposit_invoice_replaced' : 'deposit_invoice_uploaded',
                    'metadata' => ['deposit_amount' => $permit->deposit_amount, 'invoice_number' => $permit->deposit_invoice_number],
                ]);

                return [$permit->fresh(), $replaced];
            }, 3);
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        if ($oldPath && $oldPath !== $path) {
            Storage::disk('local')->delete($oldPath);
        }

        $notifier->notifyApplicant(
            $permit,
            $replaced ? 'Invoice Security Deposit Diperbarui' : 'Invoice Security Deposit Tersedia',
            'Invoice security deposit sebesar Rp '.number_format((float) $permit->deposit_amount, 0, ',', '.').' tersedia pada halaman status. Periksa invoice lalu unggah bukti pembayaran setelah melakukan pembayaran.',
        );

        return back()->with('success', $replaced ? 'Invoice berhasil diganti dan pemohon telah diberi tahu.' : 'Invoice berhasil dikirim dan pemohon telah diberi tahu.');
    }

    public function verify(
        Request $request,
        string $token,
        WorkPermitWorkflowNotifier $notifier,
        PermitAssignmentService $assignments,
    ): RedirectResponse {
        abort_if(
            $request->hasAny([
                'deposit_invoice_recipient_name',
                'deposit_invoice_recipient_address',
                'deposit_invoice_recipient_source',
                'deposit_invoice_recipient_mode',
            ]),
            403,
            'Finance tidak dapat mengubah tujuan penagihan invoice deposit.',
        );

        $data = $request->validate([
            'decision' => ['required', 'in:verified,revision'],
            'notes' => [
                ...($request->input('decision') === 'revision' ? ['required', 'min:10'] : ['nullable']),
                'string',
                'max:1000',
            ],
        ]);

        $permit = DB::transaction(function () use ($request, $token, $data, $assignments): WorkPermit {
            $permit = WorkPermit::where('public_token', $token)->lockForUpdate()->firstOrFail();
            abort_unless($permit->assigned_division === 'MEP' && $permit->status === 'payment_review', 409, 'Bukti pembayaran sudah diproses.');
            $assignments->ensureWorkAssignee($permit, $request->user());

            $from = $permit->status;
            $verified = $data['decision'] === 'verified';
            $permit->update([
                'status' => $verified ? 'mep_final_review' : 'payment_revision',
                'payment_verified_by' => $verified ? $request->user()->id : null,
                'payment_verified_at' => $verified ? now() : null,
                'finance_notes' => $data['notes'] ?? null,
            ]);
            $permit->statusLogs()->create([
                'actor_id' => $request->user()->id,
                'from_status' => $from,
                'to_status' => $permit->status,
                'action' => $verified ? 'payment_verified' : 'payment_revision_requested',
                'notes' => $data['notes'] ?? null,
            ]);

            return $permit->fresh();
        }, 3);

        if ($data['decision'] === 'verified') {
            $notifier->notifyMepAfterPaymentVerification($permit, 'Finance');
        } else {
            $notifier->notifyApplicant($permit, 'Bukti Pembayaran Perlu Diperbaiki', $data['notes']);
        }

        return redirect()->route('finance.index')->with('success', 'Status pembayaran berhasil diperbarui.');
    }

    public function finishRefund(Request $request, string $token, WorkPermitWorkflowNotifier $notifier, MalwareScanner $malwareScanner): RedirectResponse
    {
        $permit = WorkPermit::where('public_token', $token)->firstOrFail();
        $this->ensureRefundPending($permit, $request);

        if ($request->has('refund_amount')) {
            $request->merge([
                'refund_amount' => WorkPermit::normalizeRupiahAmount($request->input('refund_amount')),
            ]);
        }

        $data = $request->validate([
            'refund_amount' => ['required', 'numeric', 'min:1', 'max:999999999999.99'],
            'refund_proof' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'refund_notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $malwareScanner->scan($request->file('refund_proof'), 'refund_proof');
        $path = $request->file('refund_proof')->store('permits/work/refund-proofs', 'local');
        if ($path === false) {
            throw new \RuntimeException('Bukti pengembalian gagal disimpan.');
        }

        try {
            $permit = DB::transaction(function () use ($request, $token, $data, $path): WorkPermit {
                $permit = WorkPermit::where('public_token', $token)->lockForUpdate()->firstOrFail();
                $this->ensureRefundPending($permit, $request);
                abort_if((float) $data['refund_amount'] > (float) $permit->deposit_amount, 422, 'Nominal pengembalian melebihi deposit.');
                $permit->update([
                    'status' => 'refunded',
                    'refund_amount' => $data['refund_amount'],
                    'refund_proof_path' => $path,
                    'refund_proof_type' => $request->file('refund_proof')->getMimeType(),
                    'refund_notes' => $data['refund_notes'] ?? null,
                    'refund_processed_by' => $request->user()->id,
                    'refund_processed_at' => now(),
                ]);
                $permit->statusLogs()->create([
                    'actor_id' => $request->user()->id,
                    'from_status' => 'refund_processing',
                    'to_status' => 'refunded',
                    'action' => 'refund_completed',
                    'notes' => $data['refund_notes'] ?? null,
                    'metadata' => ['refund_amount' => $data['refund_amount']],
                ]);

                return $permit;
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        $notifier->notifyApplicant($permit, 'Security Deposit Dikembalikan', 'Finance telah mencatat pengembalian deposit. Bukti transfer tersedia pada halaman status.', true);

        return back()->with('success', 'Pengembalian deposit berhasil dicatat.');
    }

    private function ensureRefundPending(WorkPermit $permit, Request $request): void
    {
        abort_unless($request->user()->canValidateDivision('FIN'), 403);
        abort_unless($permit->permit_kind === 'work' && $permit->assigned_division === 'MEP'
            && $permit->deposit_required && $permit->payment_verified_at
            && $permit->status === 'refund_processing', 409, 'Pengembalian deposit belum siap dicatat atau sudah selesai.');
    }

    public function readNotification(PermitNotification $notification): RedirectResponse
    {
        StaffNotificationWorkspace::authorizeRead(request(), $notification);
        abort_unless($notification->work_permit_id !== null, 404);
        $workspace = request()->user()->workspaceForWorkPermit($notification->workPermit);
        abort_unless($workspace, 403);
        $notification->markRead();

        return redirect()->route('staff.work-permits.show', [
            'token' => $notification->workPermit->public_token,
            'workspace' => 'FIN',
        ]);
    }
}
