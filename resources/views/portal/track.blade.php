@extends('layouts.portal')

@section('title', 'Cek Status Izin : Mal Bali Galeria')
@section('page-title', 'Cek Status')

@section('content')
<section class="view active" id="view-track" aria-labelledby="trackTitle">
  <div class="page-wrap">
    <div class="page-header">
      <div>
        <h1 id="trackTitle" class="page-title">Cek Status Izin</h1>
        <p class="page-subtitle">Sistem pelacakan aman dilindungi verifikasi ganda. Masukkan nomor surat dan nomor WhatsApp penanggung jawab (PIC) yang terdaftar.</p>
      </div>
    </div>

    <div class="detail-card" style="margin-bottom: 24px;">
      <form id="trackForm" class="track-form" action="{{ route('portal.track') }}" method="GET" novalidate>
        <div class="pf-row">
          <div class="form-group" style="margin-bottom: 0;">
            <label for="trackPermitNumber">Nomor Surat Izin <span class="req">*</span></label>
            <input id="trackPermitNumber"
                   name="permit_number"
                   type="text"
                   value="{{ $reference }}"
                   placeholder="Contoh: MBG/SIK/IX/0001"
                   autocomplete="off"
                   maxlength="40"
                   required>
            <div id="permitHint" class="realtime-hint">
              <span class="hint-text">Format resmi: <code>MBG/SIK/[BULAN]/[NOMOR]</code> (hanya huruf, angka, dan garis miring).</span>
            </div>
          </div>

          <div class="form-group" style="margin-bottom: 0;">
            <label for="trackPhone">Nomor WhatsApp / HP PIC <span class="req">*</span></label>
            <input id="trackPhone"
                   name="phone"
                   type="tel"
                   value="{{ $phoneInput }}"
                   placeholder="Contoh: 081234567890"
                   autocomplete="off"
                   maxlength="20"
                   required>
            <div id="phoneHint" class="realtime-hint">
              <span class="hint-text">Wajib nomor lengkap PIC yang didaftarkan (minimal 9 digit angka).</span>
            </div>
          </div>
        </div>

        <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; margin-top: 16px;">
          <p style="display: flex; align-items: center; gap: 6px; margin: 0; font-size: var(--text-xs); color: var(--c-text-2);">
            <svg width="14" height="14" style="flex-shrink:0;"><use href="#i-lock"/></svg>
            Data permohonan hanya dapat diakses oleh penanggung jawab yang terdaftar.
          </p>
          <button class="btn-primary" id="btnSubmitTrack" type="submit" disabled>
            <svg width="18" height="18"><use href="#i-shield-check"/></svg>
            <span id="btnSubmitText">Verifikasi &amp; Periksa Status</span>
          </button>
        </div>
      </form>
    </div>

    @if($securityError)
      <div class="permit-alert permit-alert--error" style="margin-bottom: 24px;" role="alert">
        <svg><use href="#i-info"/></svg>
        <div>
          <strong>Verifikasi Tidak Berhasil</strong>
          <p style="margin: 2px 0 0;">{{ $securityError }}</p>
        </div>
      </div>
    @endif

    @if($permit)
      @php
        $cleanDigits = preg_replace('/\D+/', '', (string) $permit->applicant_phone);
        $maskedPhone = strlen($cleanDigits) >= 8
          ? substr($cleanDigits, 0, 4) . '****' . substr($cleanDigits, -4)
          : '****' . substr($cleanDigits, -4);
      @endphp

      <x-applicant-lifecycle-stepper type="loading" :permit="$permit" />

      @if($permit->revoked_at)
        <div class="permit-alert permit-alert--error" style="margin-bottom: 18px;" role="alert">
          <svg><use href="#i-info"/></svg>
          <span><strong>Surat izin telah dicabut.</strong> Alasan: {{ $permit->revocation_reason }}</span>
        </div>
      @elseif($permit->status === 'rejected')
        <div class="permit-alert permit-alert--error" style="margin-bottom: 18px;" role="alert">
          <svg><use href="#i-info"/></svg>
          <span>Permohonan belum dapat disetujui oleh tim verifikasi TR. Catatan: "{{ $permit->review_notes ?: 'Tidak ada catatan tambahan.' }}"</span>
        </div>
      @endif

      <x-active-permit-revisions :permit="$permit" :action-url="URL::temporarySignedRoute('loading.revision.edit', now()->addMinutes(30), ['permitNumber' => $permit->permit_number])" />

      <div class="tenant-status-grid" style="margin-bottom: 20px;">
        <div class="detail-card">
          <div class="detail-card-header">
            <h2 class="detail-card-title">Detail Permohonan Izin</h2>
            <span class="badge-status badge-status--{{ $permit->revoked_at ? 'revoked' : $permit->status }}">{{ $permit->status_label }}</span>
          </div>

          <dl class="detail-dl">
            <dt>Nomor Surat</dt><dd><strong>{{ $permit->permit_number }}</strong></dd>
            <dt>Nama Tenant</dt><dd>{{ $permit->tenant_name }}</dd>
            <dt>Penanggung Jawab (PIC)</dt><dd>{{ $permit->applicant_name }} ({{ $maskedPhone }})</dd>
            @if($permit->applicant_email)
              <dt>Email</dt><dd>{{ $permit->applicant_email }}</dd>
            @endif
            <dt>Bentuk Perizinan</dt><dd>{{ $permit->direction_label }}</dd>
            <dt>Tanggal Mulai</dt><dd>{{ $permit->start_date->format('d M Y') }}</dd>
            <dt>Tanggal Selesai</dt><dd>{{ $permit->end_date->format('d M Y') }}</dd>
            <dt>{{ $permit->movement_time_field_label }}</dt><dd>{{ $permit->movement_time_label }}</dd>
            <dt>Jumlah Barang</dt><dd>{{ $permit->item_count }} {{ $permit->item_unit ?? 'pcs' }}</dd>
            <dt>Keterangan</dt><dd>{{ $permit->item_description ?: '-' }}</dd>
            @if($permit->vehicle_plate)
              <dt>No. Kendaraan</dt><dd>{{ $permit->vehicle_plate }}</dd>
            @endif
            <dt>Waktu Pengajuan</dt><dd>{{ $permit->created_at->format('d M Y, H:i') }} WITA</dd>
          </dl>

          <div class="detail-card-actions">
            <a href="{{ route('portal.track') }}" class="btn-secondary">
              <svg><use href="#i-chevron-left"/></svg>
              <span>Cari Surat Lain</span>
            </a>
          </div>
        </div>

        <div class="tenant-status-pass-col">
          @if($permit->status === 'approved' && !$permit->revoked_at)
            <x-applicant-gate-pass
              :permit="$permit"
              :qr-token="$permit->barcode_token"
              :preview-url="\Illuminate\Support\Facades\URL::temporarySignedRoute('loading.letter.preview', now()->addMinutes(15), ['permitNumber' => $permit->permit_number])"
              :download-url="\Illuminate\Support\Facades\URL::temporarySignedRoute('loading.letter', now()->addMinutes(15), ['permitNumber' => $permit->permit_number])"
              :schedule-text="$permit->movement_time_label" />
          @else
            <aside class="detail-card" aria-label="Status penerbitan surat">
              <h2 class="detail-card-title">Status Surat Resmi</h2>
              <p class="text-muted">Kartu pas QR dan dokumen PDF akan ditampilkan di sini setelah permohonan disetujui oleh validator TR.</p>
            </aside>
          @endif
        </div>
      </div>
    @endif

    <div class="permit-alert permit-alert--info">
      <svg width="20" height="20"><use href="#i-help"/></svg>
      <div>
        <strong>Lupa Nomor Surat atau Kontak PIC?</strong>
        <p style="margin: 2px 0 0;">Jika Anda mengajukan permohonan saat login, Anda dapat melihat seluruh riwayat surat di menu <a href="{{ route('permits.index') }}">Permohonan Saya</a>.</p>
      </div>
    </div>

  </div>
</section>
@endsection

@push('scripts')
<script nonce="{{ request()->attributes->get('csp_nonce') }}">
(function () {
  'use strict';

  const permitInput = document.getElementById('trackPermitNumber');
  const phoneInput  = document.getElementById('trackPhone');
  const permitHint  = document.getElementById('permitHint');
  const phoneHint   = document.getElementById('phoneHint');
  const submitBtn   = document.getElementById('btnSubmitTrack');
  const trackForm   = document.getElementById('trackForm');

  if (!permitInput || !phoneInput || !submitBtn) return;

  const permitPattern = /^MBG\/SIK\/[A-Za-z0-9_-]+\/[0-9]+$/;

  function validatePermit(showFeedback = true) {
    let val = permitInput.value.trim().toUpperCase().replace(/[^A-Z0-9\/\-_]/g, '');
    if (permitInput.value !== val) permitInput.value = val;

    if (!val) {
      if (showFeedback) {
        permitInput.classList.remove('is-valid', 'is-invalid');
        permitHint.className = 'realtime-hint';
        permitHint.innerHTML = '<span>Format resmi: <code>MBG/SIK/[BULAN]/[NOMOR]</code> (contoh: MBG/SIK/IX/0001).</span>';
      }
      return false;
    }

    const isValid = permitPattern.test(val);
    if (showFeedback) {
      permitInput.classList.toggle('is-valid', isValid);
      permitInput.classList.toggle('is-invalid', !isValid);
      permitHint.className = 'realtime-hint ' + (isValid ? 'realtime-hint--valid' : 'realtime-hint--error');
      permitHint.innerHTML = isValid
        ? '<span>Format nomor surat valid</span>'
        : '<span>Format harus sesuai contoh: <code>MBG/SIK/IX/0001</code></span>';
    }
    return isValid;
  }

  function validatePhone(showFeedback = true) {
    let val = phoneInput.value.trim().replace(/[^0-9+\s\-()]/g, '');
    if (phoneInput.value !== val) phoneInput.value = val;
    const cleanDigits = val.replace(/\D/g, '');

    if (!val) {
      if (showFeedback) {
        phoneInput.classList.remove('is-valid', 'is-invalid');
        phoneHint.className = 'realtime-hint';
        phoneHint.innerHTML = '<span>Wajib nomor lengkap PIC yang didaftarkan (minimal 9 digit angka).</span>';
      }
      return false;
    }

    const hasValidLength = cleanDigits.length >= 9 && cleanDigits.length <= 16;
    const hasValidPrefix = cleanDigits.startsWith('08') || cleanDigits.startsWith('62') || cleanDigits.startsWith('0') || cleanDigits.length >= 10;
    const isValid = hasValidLength && hasValidPrefix;

    if (showFeedback) {
      phoneInput.classList.toggle('is-valid', isValid);
      phoneInput.classList.toggle('is-invalid', !isValid);
      phoneHint.className = 'realtime-hint ' + (isValid ? 'realtime-hint--valid' : 'realtime-hint--error');
      phoneHint.innerHTML = isValid
        ? `<span>Nomor kontak valid (${cleanDigits.length} digit)</span>`
        : (cleanDigits.length < 9
            ? `<span>Nomor HP masih kurang lengkap (${cleanDigits.length}/9 digit minimum)</span>`
            : '<span>Format nomor telepon tidak sesuai standar</span>');
    }
    return isValid;
  }

  function checkFormValidity() {
    submitBtn.disabled = !(validatePermit(false) && validatePhone(false));
  }

  permitInput.addEventListener('input', () => { validatePermit(true); checkFormValidity(); });
  permitInput.addEventListener('blur', () => { validatePermit(true); checkFormValidity(); });
  phoneInput.addEventListener('input', () => { validatePhone(true); checkFormValidity(); });
  phoneInput.addEventListener('blur', () => { validatePhone(true); checkFormValidity(); });

  trackForm.addEventListener('submit', function (e) {
    if (!validatePermit(true) || !validatePhone(true)) {
      e.preventDefault();
      checkFormValidity();
      return false;
    }
    submitBtn.disabled = true;
    document.getElementById('btnSubmitText').textContent = 'Memverifikasi Data...';
  });

  validatePermit(permitInput.value.length > 0);
  validatePhone(phoneInput.value.length > 0);
  checkFormValidity();
})();
</script>
@endpush
