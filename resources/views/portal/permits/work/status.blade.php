@extends('layouts.portal')

@section('title', 'Status ' . $permit->permit_number . ' : Mal Bali Galeria')
@section('page-title', 'Status Surat Izin Kerja')

@php
  $isIssued = !$permit->revoked_at && in_array($permit->status, ['approved', 'completed', 'refund_processing', 'refunded'], true);
  $inactivePassLabel = match (true) {
    $permit->status !== 'approved' => 'PEKERJAAN SELESAI',
    now()->isAfter($permit->end_date->copy()->endOfDay()) => 'MASA BERLAKU BERAKHIR',
    default => null,
  };
  $actionLabels = [
    'submitted' => 'Permohonan diajukan oleh pemohon',
    'resubmitted' => 'Perbaikan data dikirim oleh pemohon',
    'tr_approved' => 'Disetujui oleh Divisi Tenant Relationship (TR)',
    'tr_rejected' => 'Ditolak oleh Divisi Tenant Relationship (TR)',
    'mep_approved' => 'Pemeriksaan teknis Engineering (MEP) selesai',
    'mep_rejected' => 'Ditolak oleh Divisi Engineering (MEP)',
    'ep_approved' => 'Disetujui oleh Divisi Event Promotion (EP)',
    'ep_rejected' => 'Ditolak oleh Divisi Event Promotion (EP)',
    'revision_requested' => 'Validator meminta perbaikan data',
    'deposit_determined' => 'Management menetapkan ketentuan security deposit',
    'deposit_invoice_issued' => 'Finance menerbitkan invoice security deposit',
    'payment_proof_uploaded' => 'Bukti pembayaran deposit dikirim ke Finance',
    'payment_verified' => 'Pembayaran deposit diverifikasi oleh Finance',
    'admin_emergency_payment_verified' => 'Admin memverifikasi pembayaran deposit melalui validasi darurat',
    'mep_final_decision' => 'Engineering memberikan keputusan akhir',
    'payment_revision_requested' => 'Finance meminta upload ulang bukti pembayaran',
    'work_completed' => 'Pekerjaan dinyatakan selesai',
    'completion_report_uploaded' => 'Pemohon mengirim bukti penyelesaian pekerjaan',
    'completion_report_approved' => 'Engineering menyetujui penyelesaian pekerjaan',
    'completion_report_revision' => 'Engineering meminta bukti pekerjaan ulang',
    'refund_started' => 'Pengembalian deposit diteruskan ke Finance',
    'refund_completed' => 'Finance mencatat pengembalian deposit',
    'refund_requested' => 'Permintaan pengembalian deposit diajukan',
    'refunded' => 'Security deposit dikembalikan',
    'revoked' => 'Surat izin dicabut',
  ];
@endphp

@section('content')
<div class="page-wrap">
  <div class="page-header">
    <div>
      <div class="page-breadcrumb">
        <a href="{{ route('portal.dashboard') }}">Beranda</a>
        <svg width="14" height="14"><use href="#i-chevron-right"/></svg>
        <span>Status Izin Kerja</span>
      </div>
      <h1 class="page-title">{{ $permit->permit_number }}</h1>
      <p class="page-subtitle">{{ $permit->tenant_name ?: $permit->contractor_name }} &middot; {{ $permit->work_location }}</p>
    </div>
    @if($isIssued)
      <div class="page-actions">
        <x-permit-letter-link :href="$letterPreviewUrl ?? route('work-permits.letter.preview', $permit->applicant_token)" />
      </div>
    @endif
  </div>

  @if(session('success'))<div class="permit-alert permit-alert--success" role="alert"><svg><use href="#i-check"/></svg><span>{{ session('success') }}</span></div>@endif
  @if($errors->any())<div class="permit-alert permit-alert--error" role="alert"><svg><use href="#i-info"/></svg><div><strong>Upload belum berhasil:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div></div>@endif
  @if($permit->revoked_at)<div class="permit-alert permit-alert--error" role="alert"><svg><use href="#i-info"/></svg><span><strong>Surat izin telah dicabut dan tidak lagi berlaku.</strong> Alasan: {{ $permit->revocation_reason }}</span></div>@endif

  <x-applicant-lifecycle-stepper type="work" :permit="$permit" />

  {{-- Priority Action Slot (appears at top when tenant action or Finance attention is required) --}}
  @if(in_array($permit->status, ['awaiting_payment', 'payment_revision'], true))
    <section class="priority-action-card" aria-labelledby="uploadPaymentTitle">
      <div class="priority-action-head">
        <div>
          <h2 id="uploadPaymentTitle">Upload Bukti Pembayaran Security Deposit</h2>
          <p class="page-subtitle" style="margin-top: 2px;">Transfer sesuai nominal pada invoice. Setelah Finance memverifikasi pembayaran, Engineering akan mengambil keputusan akhir atas izin kerja.</p>
        </div>
        @if($permit->deposit_invoice_path)
          <a href="{{ URL::temporarySignedRoute('work-permits.deposit-invoice.preview', now()->addMinutes(10), ['token' => $permit->applicant_token]) }}" class="btn-secondary">
            <svg width="16" height="16"><use href="#i-file"/></svg>
            <span>Lihat Invoice Deposit</span>
          </a>
        @endif
      </div>
      <form action="{{ route('work-permits.payment-proof.store', $permit->applicant_token) }}" method="POST" enctype="multipart/form-data" class="tr-decision-form">
        @csrf
        <div class="pf">
          <label for="payment_proof">Bukti Transfer <span class="req">*</span></label>
          <input id="payment_proof" name="payment_proof" type="file" accept="image/jpeg,image/jpg,image/png,image/webp,application/pdf" data-upload-error="{{ $errors->has('payment_proof') ? 'true' : 'false' }}" required>
          <span class="pf-hint">Pilih PDF atau foto dari kamera/galeri. Maksimal 8 MB; foto besar dioptimalkan otomatis.</span>
          <span class="pf-hint" id="paymentProofStatus" aria-live="polite"></span>
          @error('payment_proof')<span class="pf-error">{{ $message }}</span>@enderror
        </div>
        <button type="submit" class="btn-primary"><svg><use href="#i-file"/></svg>{{ $permit->status === 'payment_revision' ? 'Upload Ulang Bukti' : 'Kirim Bukti ke Finance' }}</button>
      </form>
    </section>
  @elseif($permit->status === 'awaiting_invoice')
    <div class="permit-alert permit-alert--info" style="margin-bottom: 18px;" role="status"><svg><use href="#i-clock"/></svg><span>Finance sedang menyiapkan invoice security deposit. Form bukti pembayaran akan tersedia setelah invoice diterbitkan.</span></div>
  @elseif($permit->status === 'payment_review')
    <div class="permit-alert permit-alert--info" style="margin-bottom: 18px;" role="status"><svg><use href="#i-clock"/></svg><span>Bukti pembayaran telah diterima dan sedang diverifikasi oleh Finance.</span></div>
  @elseif($permit->status === 'mep_final_review' && $permit->payment_verified_at)
    <div class="permit-alert permit-alert--info" style="margin-bottom: 18px;" role="status"><svg><use href="#i-clock"/></svg><span>Pembayaran deposit telah diverifikasi. Surat izin terbit setelah Engineering memberikan persetujuan akhir.</span></div>
  @elseif($permit->status === 'rejected' && $permit->deposit_required && $permit->payment_verified_at)
    <div class="permit-alert permit-alert--info" style="margin-bottom: 18px;" role="status"><svg><use href="#i-info"/></svg><span>Hubungi pengelola Mal Bali Galeria untuk pengembalian deposit secara manual.</span></div>
  @endif

  @if($permit->status === 'approved' && $permit->deposit_required && $permit->payment_verified_at && !$permit->revoked_at)
    @php $report = $permit->latestCompletionReport; @endphp
    <section class="detail-card" aria-labelledby="completion-report-heading">
      <h2 class="detail-card-title" id="completion-report-heading">Lapor Pekerjaan Selesai</h2>
      @if($report?->status === 'pending')
        <p role="status">Engineering sedang memeriksa bukti pekerjaan Anda.</p>
      @elseif($permit->acceptsCompletionReport())
        @if($report?->status === 'revision')
          <p role="status">Engineering meminta bukti baru. {{ $report->review_notes }}</p>
        @else
          <p>Setelah pekerjaan selesai, kirim foto hasil pekerjaan atau berita acara. Engineering akan memeriksanya sebelum Finance memproses pengembalian deposit.</p>
        @endif
        <form action="{{ $completionReportUrl }}" method="POST" enctype="multipart/form-data" class="tr-decision-form">
          @csrf
          <div class="pf">
            <label for="completion_attachments">Bukti Penyelesaian Pekerjaan</label>
            <input id="completion_attachments" name="attachments[]" type="file" accept="image/jpeg,image/png,application/pdf" multiple required aria-describedby="completion-attachments-help completion-attachments-feedback{{ $errors->has('attachments') || $errors->has('attachments.*') ? ' completion-attachments-error' : '' }}" @if($errors->has('attachments') || $errors->has('attachments.*')) aria-invalid="true" @endif>
            <span id="completion-attachments-help" class="pf-hint">Pilih 1 sampai 5 file JPG, PNG, atau PDF. Maksimal 5 MB per file.</span>
            @if($attachmentError = $errors->first('attachments') ?: $errors->first('attachments.*'))
              <span id="completion-attachments-error" class="pf-error">{{ $attachmentError }}</span>
            @endif
            <span id="completion-attachments-feedback" class="pf-error" aria-live="polite"></span>
          </div>
          <div class="pf">
            <label for="completion_notes">Catatan Pekerjaan (Opsional)</label>
            <textarea id="completion_notes" name="completion_notes" rows="3" maxlength="1000">{{ old('completion_notes') }}</textarea>
            @error('completion_notes')<span class="pf-error">{{ $message }}</span>@enderror
          </div>
          <button type="submit" class="btn-primary">{{ $report?->status === 'revision' ? 'Kirim Bukti Ulang' : 'Kirim Bukti Pekerjaan' }}</button>
        </form>
      @else
        <p>Form bukti pekerjaan tersedia mulai {{ $permit->start_date->format('d M Y') }}.</p>
      @endif
    </section>
  @elseif($permit->status === 'refund_processing')
    <div class="permit-alert permit-alert--info" role="status"><svg aria-hidden="true"><use href="#i-clock"/></svg><span>Finance sedang menangani pengembalian deposit. Bukti transfer akan tersedia di halaman ini setelah pengembalian tercatat.</span></div>
  @endif

  <x-active-permit-revisions :permit="$permit" :action-url="route('work-permits.revision.edit', $permit->applicant_token)" />
  @if($permit->revisions->whereNull('resolved_at')->contains('field_key', 'other_mep_coordination'))
    <div class="permit-alert permit-alert--warning" style="margin-bottom: 18px;"><svg><use href="#i-info"/></svg><span>Permohonan menunggu koordinasi dengan Office Management. Silakan hubungi Office Management untuk berkoordinasi dengan MEP (Crismadita) melalui WhatsApp 0878 6081 0438.</span></div>
  @endif

  <div class="tenant-status-grid">
    <div>
      <section class="detail-card">
        <div class="detail-card-header">
          <h2 class="detail-card-title">Rincian Surat Izin Kerja</h2>
          <span class="badge-status badge-status--{{ $permit->revoked_at ? 'revoked' : $permit->status }}">{{ $permit->status_label }}</span>
        </div>
        <dl class="detail-dl">
          <dt>Penanggung Jawab</dt><dd>{{ $permit->applicant_name }}</dd>
          <dt>Kontraktor / Vendor</dt><dd>{{ $permit->contractor_name }}</dd>
          <dt>Tenant</dt><dd>{{ $permit->tenant_name ?: '-' }}</dd>
          <dt>Kategori</dt><dd>{{ $permit->work_category_label }}</dd>
          <dt>Uraian Pekerjaan</dt><dd>{{ $permit->work_type }}</dd>
          @if($permit->work_category === 'other')
            <dt>Rincian Pekerjaan</dt><dd>{{ $permit->other_work_type_label ?: '-' }}</dd>
            <dt>Aktivitas Loading / Unloading</dt><dd>{{ $permit->includes_loading_material ? 'Ya, tercakup dalam Surat Izin Kerja' : 'Tidak' }}</dd>
          @endif
          <dt>Divisi Pemeriksa</dt><dd>{{ $permit->assigned_division === 'MEP' ? 'Engineering' : $permit->assigned_division }}</dd>
          <dt>Periode</dt><dd>{{ $permit->start_date->format('d M Y') }} s.d. {{ $permit->end_date->format('d M Y') }}</dd>
          @if($permit->assigned_division === 'MEP')
            <dt>Security Deposit</dt><dd>{{ $permit->deposit_required === null ? 'Belum ditentukan Management' : ($permit->deposit_required ? 'Diperlukan' : 'Tidak diperlukan') }}</dd>
          @endif
          @if($permit->assigned_division === 'MEP' && $permit->deposit_required)
            <dt>Nominal Deposit</dt><dd><strong>Rp {{ number_format((float) $permit->deposit_amount, 0, ',', '.') }}</strong></dd>
            <dt>Catatan Management</dt><dd>{{ $permit->deposit_notes ?: '-' }}</dd>
          @endif
          @if($permit->finance_notes)<dt>Catatan Finance</dt><dd>{{ $permit->finance_notes }}</dd>@endif
          @if($permit->refund_amount)<dt>Nominal Dikembalikan</dt><dd><strong>Rp {{ number_format((float) $permit->refund_amount, 0, ',', '.') }}</strong></dd>@endif
        </dl>
      </section>

      @if($permit->deposit_invoice_path && !in_array($permit->status, ['awaiting_payment', 'payment_revision'], true))
        <section class="detail-card">
          <h2 class="detail-card-title">Invoice Security Deposit</h2>
          <p class="page-subtitle" style="margin-bottom: 14px;">{{ $permit->deposit_invoice_number }}@if($permit->deposit_invoice_due_date) &middot; jatuh tempo {{ $permit->deposit_invoice_due_date->format('d M Y') }}@endif.</p>
          <a href="{{ URL::temporarySignedRoute('work-permits.deposit-invoice.preview', now()->addMinutes(10), ['token' => $permit->applicant_token]) }}" class="btn-secondary"><svg><use href="#i-file"/></svg>Lihat Invoice Deposit</a>
        </section>
      @endif

      @if($permit->status === 'refunded' && $permit->refund_proof_path)
        <section class="detail-card">
          <h2 class="detail-card-title">Pengembalian Deposit</h2>
          <p class="page-subtitle" style="margin-bottom: 14px;">Pengembalian security deposit telah tercatat.</p>
          <a href="{{ \Illuminate\Support\Facades\URL::temporarySignedRoute('work-permits.refund-proof.preview', now()->addMinutes(10), ['token' => $permit->applicant_token]) }}" class="btn-secondary"><svg><use href="#i-file"/></svg>Lihat Bukti Pengembalian</a>
        </section>
      @endif

      <section class="detail-card">
        <h2 class="detail-card-title">Riwayat Status</h2>
        <ol class="human-timeline">
          @forelse($permit->statusLogs as $log)
            <li>
              <time>{{ $log->created_at->format('d M Y, H:i') }} WITA</time>
              <strong>{{ $actionLabels[$log->action] ?? ucfirst(str_replace('_', ' ', $log->action)) }}</strong>
              @if($log->notes)<p>{{ $log->notes }}</p>@endif
            </li>
          @empty
            <li>
              <time>{{ $permit->created_at->format('d M Y, H:i') }} WITA</time>
              <strong>Permohonan diajukan oleh pemohon</strong>
            </li>
          @endforelse
        </ol>
      </section>
    </div>

    <div class="tenant-status-pass-col">
      @if($isIssued)
        <x-applicant-gate-pass
          :permit="$permit"
          :qr-token="$permit->official_scan_token ?: $permit->public_token"
          :preview-url="$letterPreviewUrl ?? route('work-permits.letter.preview', $permit->applicant_token)"
          :download-url="route('work-permits.letter', $permit->applicant_token)"
          :inactive-label="$inactivePassLabel"
          :schedule-text="$permit->work_schedule_label" />
      @else
        <aside class="detail-card" aria-label="Status penerbitan surat">
          <h2 class="detail-card-title">Kartu Pas &amp; PDF Resmi</h2>
          <p class="text-muted">{{ $permit->status === 'rejected' ? 'Permohonan ditolak. Kartu pas dan surat izin resmi tidak tersedia.' : 'Kartu pas digital berisi QR verifikasi Security dan tombol unduh surat izin resmi A4 akan tersedia otomatis setelah seluruh tahapan persetujuan selesai.' }}</p>
        </aside>
      @endif
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('form-image.js') }}?v={{ filemtime(public_path('form-image.js')) }}"></script>
<script nonce="{{ request()->attributes->get('csp_nonce') }}">
(() => {
  const input = document.getElementById('payment_proof');
  const status = document.getElementById('paymentProofStatus');
  input?.addEventListener('change', async () => {
    const file = input.files?.[0];
    if (!file) return;
    if (file.type.startsWith('image/') || /\.(jpe?g|png|webp)$/i.test(file.name)) {
      try {
        await window.prepareUploadImage(input);
      } catch (error) {
        input.value = '';
        status.textContent = error.message || 'Foto tidak dapat diproses. Pilih foto lain.';
        return;
      }
    }
    const prepared = input.files?.[0];
    status.textContent = prepared ? `${prepared.name} siap diunggah.` : '';
  });
})();

(() => {
  const input = document.getElementById('completion_attachments');
  const feedback = document.getElementById('completion-attachments-feedback');

  input?.form.addEventListener('change', event => {
    if (event.target !== input) return;

    const files = [...input.files];
    const oversized = files.findIndex(file => file.size > 5 * 1024 * 1024);
    let message = '';
    if (files.length > 5) {
      message = 'Pilih maksimal lima lampiran.';
    } else if (oversized !== -1) {
      message = `Lampiran ke-${oversized + 1} melebihi batas 5 MB. Pilih file yang lebih kecil.`;
    }
    input.setCustomValidity(message);
    if (message) input.setAttribute('aria-invalid', 'true');
    else input.removeAttribute('aria-invalid');
    const serverError = document.getElementById('completion-attachments-error');
    if (serverError) serverError.textContent = '';
    feedback.textContent = message;
  });
})();
</script>
@endpush
