@extends('layouts.validator')

@section('title', 'Pemeriksaan ' . $permit->permit_number . ' : Dashboard TR')
@section('page-title', 'Pemeriksaan Permohonan')
@section('page-description', $permit->tenant_name . ' : ' . $permit->permit_number)

@section('content')
<div class="page-wrap">

  <div class="page-header">
    <div>
      <nav class="page-breadcrumb" aria-label="Breadcrumb">
        <a href="{{ route('tr.index') }}">Dashboard TR</a>
        <svg width="14" height="14" aria-hidden="true"><use href="#i-chevron-right"/></svg>
        <span>Pemeriksaan Permohonan</span>
      </nav>
      <div style="display:flex; flex-wrap:wrap; align-items:center; gap:10px;">
        <h1 class="page-title mono-code">{{ $permit->permit_number }}</h1>
        <span class="badge-status badge-status--{{ $permit->revoked_at ? 'revoked' : $permit->status }}">{{ $permit->status_label }}</span>
      </div>
    </div>
    <div class="page-actions">
      @if($nextPermit)
        <a href="{{ route('tr.show', $nextPermit->permit_number) }}" class="btn-secondary">Permohonan berikutnya<svg aria-hidden="true"><use href="#i-arrow-right"/></svg></a>
      @endif
      @if($permit->status === 'approved' && !$permit->revoked_at)
        <x-permit-letter-link :href="route('loading.letter.preview', $permit->permit_number)" />
      @endif
      <a href="{{ route('tr.loading-evidence.index', ['q' => $permit->permit_number]) }}" class="btn-secondary"><svg aria-hidden="true"><use href="#i-gallery"/></svg>Bukti akses</a>
      <a href="{{ route('tr.index', ['status' => 'pending']) }}" class="validator-back-link">
        <svg aria-hidden="true"><use href="#i-arrow-left"/></svg>
        Kembali ke antrean
      </a>
    </div>
  </div>

  @if($permit->status !== 'pending')
    <div class="permit-alert {{ $permit->status === 'approved' ? 'permit-alert--success' : 'permit-alert--error' }}" role="alert">
      <svg aria-hidden="true"><use href="#i-{{ $permit->status === 'approved' ? 'check' : 'info' }}"/></svg>
      <span>
        Permohonan ini sudah <strong>{{ $permit->status_label }}</strong> pada
        {{ $permit->reviewed_at?->format('d M Y, H:i') }} WITA
        oleh {{ $permit->reviewer?->name ?? 'Validator TR' }}.
        @if($permit->review_notes) Catatan: {{ $permit->review_notes }} @endif
      </span>
    </div>
  @endif

  @if(session('success'))<div class="permit-alert permit-alert--success" role="status"><svg aria-hidden="true"><use href="#i-check"/></svg><span>{{ session('success') }}</span></div>@endif
  @if(session('info'))<div class="permit-alert permit-alert--info" role="status"><svg aria-hidden="true"><use href="#i-info"/></svg><span>{{ session('info') }}</span></div>@endif
  @if($errors->any())<div class="permit-alert permit-alert--error" role="alert"><svg aria-hidden="true"><use href="#i-info"/></svg><span>{{ $errors->first() }}</span></div>@endif
  @if($permit->revoked_at)
    <div class="permit-alert permit-alert--error" role="alert"><svg aria-hidden="true"><use href="#i-info"/></svg><span><strong>Surat izin telah dicabut.</strong> {{ $permit->revocation_reason }} Dicabut {{ $permit->revoked_at->format('d M Y, H:i') }} WITA oleh {{ $permit->revoker?->name ?? 'petugas' }}.</span></div>
  @endif
  <x-active-permit-revisions :permit="$permit" />

  <div class="split-inspector">
    <div class="split-inspector-main">
      <div class="detail-card">
        <h2 class="detail-card-title">Detail Permohonan Loading</h2>
        <dl class="detail-dl">
          <dt>Nomor Surat</dt><dd><strong class="mono-code">{{ $permit->permit_number }}</strong></dd>
          <dt>Tenant</dt><dd>{{ $permit->tenant_name }}</dd>
          <dt>PIC</dt><dd>{{ $permit->applicant_name }}</dd>
          <dt>HP PIC</dt><dd>{{ $permit->applicant_phone }}</dd>
          @if($permit->applicant_email)
            <dt>Email PIC</dt><dd>{{ $permit->applicant_email }}</dd>
          @endif
          <dt>Bentuk Perizinan</dt>
          <dd><span class="dir-badge dir-badge--{{ $permit->direction }}">{{ $permit->direction_label }}</span></dd>
          <dt>Tanggal Mulai</dt><dd>{{ $permit->start_date->format('d F Y') }}</dd>
          <dt>Tanggal Selesai</dt><dd>{{ $permit->end_date->format('d F Y') }}</dd>
          <dt>{{ $permit->movement_time_field_label }}</dt><dd>{{ $permit->movement_time_label }}</dd>
          <dt>Jumlah Barang</dt><dd>{{ $permit->item_count }} {{ $permit->item_unit ?? 'pcs' }}</dd>
          <dt>Keterangan Barang</dt><dd>{{ $permit->item_description ?: '-' }}</dd>
          @if($permit->vehicle_plate)
            <dt>No. Kendaraan</dt><dd>{{ $permit->vehicle_plate }}</dd>
          @endif
          <dt>Diajukan</dt><dd>{{ $permit->created_at->format('d F Y, H:i') }} WITA</dd>
          <dt>Jenis Dokumen ID</dt><dd>{{ strtoupper($permit->id_doc_type) }}</dd>
          @if($permit->official_document_id)
            <dt>ID Dokumen Resmi</dt><dd><code>{{ $permit->official_document_id }}</code></dd>
            <dt>Sidik SHA-256</dt><dd><code>{{ substr($permit->official_document_sha256, 0, 16) }}...</code></dd>
          @endif
        </dl>

        <div style="margin-top:18px; padding-top:14px; border-top:1px solid var(--c-border);">
          <h3 style="margin:0 0 10px; font-size:var(--text-sm); font-weight:700; color:var(--c-text-1);">Dokumen Terlampir (Terproteksi Watermark)</h3>
          <div class="doc-evidence-grid">
            <div class="tr-id-doc-preview">
              <div class="tr-id-doc-label">Dokumen Identitas ({{ strtoupper($permit->id_doc_type) }})</div>
              <a href="{{ \Illuminate\Support\Facades\URL::temporarySignedRoute('tr.id-doc.preview', now()->addMinutes(5), ['documentToken' => $permit->document_token]) }}" class="tr-id-doc-link">
                <svg aria-hidden="true"><use href="#i-shield-check"/></svg>
                Lihat Dokumen Identitas Terlampir
              </a>
            </div>
            @if($permit->instruction_letter_path)
              <div class="tr-id-doc-preview">
                <div class="tr-id-doc-label">Surat Izin / Perintah</div>
                <a href="{{ \Illuminate\Support\Facades\URL::temporarySignedRoute('tr.instruction-letter.preview', now()->addMinutes(5), ['documentToken' => $permit->document_token]) }}" class="tr-id-doc-link"><svg aria-hidden="true"><use href="#i-file"/></svg>Surat izin/perintah</a>
              </div>
            @endif
          </div>
        </div>
      </div>
    </div>

    <aside class="split-inspector-rail" aria-label="Panel Keputusan TR">
      @if($permit->status === 'pending')
        <div class="tr-decision-panel detail-card">
          <h2 class="detail-card-title">Keputusan Verifikasi</h2>
          <p class="tr-decision-note">
            Periksa kelengkapan data dan dokumen identitas pemohon sebelum membuat keputusan.
          </p>

          <form action="{{ route('tr.approve', $permit->permit_number) }}" method="POST"
                id="approveForm" class="tr-decision-form" data-confirm="Setujui permohonan ini? Barcode token surat akan diterbitkan dan notifikasi dikirimkan ke tenant." data-staff-action-progress="Menyetujui permohonan">
            @csrf
            <div class="pf">
              <label for="approve_notes">Catatan Persetujuan <small>(opsional)</small></label>
              <textarea id="approve_notes" name="review_notes" rows="3"
                        placeholder="Contoh: Dokumen lengkap, data valid. Disetujui."></textarea>
            </div>
            <button type="submit" class="btn-primary" id="approveBtn" style="width:100%;">
              <svg aria-hidden="true"><use href="#i-check"/></svg>
              Setujui Permohonan
            </button>
          </form>

          <div class="tr-decision-divider">atau</div>

          <x-permit-revision-request :permit="$permit" />

          <div class="tr-decision-divider">atau</div>

          <form action="{{ route('tr.reject', $permit->permit_number) }}" method="POST"
                id="rejectForm" class="tr-decision-form" data-staff-action-progress="Menolak permohonan">
            @csrf
            <div class="pf">
              <label for="reject_notes">Alasan Penolakan <span class="req">*</span></label>
              <textarea id="reject_notes" name="review_notes" rows="3" required minlength="10"
                        placeholder="Wajib diisi. Contoh: Foto dokumen identitas tidak jelas atau masa berlaku sudah habis."></textarea>
              @error('review_notes')
                <span class="pf-error">{{ $message }}</span>
              @enderror
            </div>
            <button type="submit" class="btn-danger-outline" id="rejectBtn" style="width:100%;">
              <svg aria-hidden="true"><use href="#i-trash"/></svg>
              Tolak Permohonan
            </button>
          </form>
        </div>
      @else
        <div class="tr-decision-panel detail-card">
          <h2 class="detail-card-title">Hasil Verifikasi</h2>
          <div class="tr-verdict {{ $permit->status === 'approved' && !$permit->revoked_at ? 'tr-verdict--approved' : 'tr-verdict--rejected' }}">
            <svg width="24" height="24" aria-hidden="true"><use href="#i-{{ $permit->status === 'approved' && !$permit->revoked_at ? 'check' : 'info' }}"/></svg>
            <strong>{{ $permit->status_label }}</strong>
          </div>
          @if($permit->review_notes)
            <div class="tr-verdict-notes">{{ $permit->review_notes }}</div>
          @endif
        </div>
      @endif

      @if($permit->status === 'approved' && !$permit->revoked_at)
        <section class="permit-revoke-panel permit-revoke-panel--tr-loading detail-card" aria-labelledby="revokeLoadingTitle">
          <div><h2 id="revokeLoadingTitle" class="detail-card-title">Cabut surat izin</h2><p class="page-subtitle">QR dan unduhan surat akan langsung dinonaktifkan. Tindakan ini tetap tercatat dalam audit.</p></div>
          <form action="{{ route('staff.permit-revocations.loading', $permit->permit_number) }}" method="POST" data-confirm="Cabut surat izin ini? QR dan dokumen resmi tidak dapat digunakan lagi." data-staff-action-progress="Mencabut surat izin">
            @csrf
            <div class="pf">
              <label for="revocation_reason">Alasan pencabutan <span class="req">*</span></label>
              <textarea id="revocation_reason" name="revocation_reason" rows="3" minlength="10" maxlength="1000" required placeholder="Jelaskan alasan operasional atau keamanan secara spesifik.">{{ old('revocation_reason') }}</textarea>
            </div>
            <button type="submit" class="btn-danger-outline"><svg aria-hidden="true"><use href="#i-lock"/></svg>Cabut surat</button>
          </form>
        </section>
      @endif
    </aside>
  </div>

</div>
@endsection

@push('scripts')
<script nonce="{{ request()->attributes->get('csp_nonce') }}">
document.getElementById('rejectForm')?.addEventListener('submit', e => {
  const notes = document.getElementById('reject_notes')?.value.trim();
  if (!notes || notes.length < 10) {
    e.preventDefault();
    document.getElementById('reject_notes')?.focus();
    if (window.showToast) window.showToast('Alasan penolakan wajib diisi minimal 10 karakter.');
    else alert('Alasan penolakan wajib diisi minimal 10 karakter.');
    return;
  }
  if (!confirm('Tolak permohonan ini? Keputusan ini akan dicatat dan dikirimkan ke tenant.')) {
    e.preventDefault();
    return;
  }
});
</script>
@endpush
