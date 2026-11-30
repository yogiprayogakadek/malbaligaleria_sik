@extends('layouts.admin')

@section('title', 'Detail Loading : Admin MBG')
@section('page-title', 'Detail Loading Barang')

@section('content')
<div class="page-wrap admin-page-wrap">
  <div class="page-header admin-detail-heading">
    <div>
      <nav class="page-breadcrumb" aria-label="Breadcrumb">
        <a href="{{ route('admin.loading.index') }}">Data Loading</a>
        <svg width="14" height="14" aria-hidden="true"><use href="#i-chevron-right"/></svg>
        <span aria-current="page">{{ $permit->permit_number }}</span>
      </nav>
      <h1 class="page-title">{{ $permit->permit_number }}</h1>
      <p class="page-subtitle">{{ $permit->tenant_name }} &middot; Diajukan {{ $permit->created_at->timezone(config('operating-hours.timezone'))->format('d M Y, H:i') }} WITA</p>
    </div>
    <div class="page-actions">
      <span class="admin-status admin-status--{{ $permit->revoked_at ? 'revoked' : $permit->status }}">{{ $permit->status_label }}</span>
      @if($permit->status === 'approved' && !$permit->revoked_at)
        <x-permit-letter-link :href="route('loading.letter.preview', $permit->permit_number)" />
      @endif
      <a href="{{ route('admin.loading-evidence.index', ['q' => $permit->permit_number]) }}" class="btn-secondary"><svg><use href="#i-gallery"/></svg>Bukti akses</a>
      <a href="{{ route('admin.loading.index', ['status' => $permit->status]) }}" class="validator-back-link"><svg><use href="#i-arrow-left"/></svg>Kembali ke data loading</a>
    </div>
  </div>

  @if(session('success'))<div class="permit-alert permit-alert--success" role="status"><svg><use href="#i-check"/></svg><span>{{ session('success') }}</span></div>@endif
  @if(session('info'))<div class="permit-alert permit-alert--info" role="status"><svg><use href="#i-info"/></svg><span>{{ session('info') }}</span></div>@endif
  @if($errors->any())<div class="permit-alert permit-alert--error" role="alert"><svg><use href="#i-info"/></svg><span>{{ $errors->first() }}</span></div>@endif
  @if($permit->revoked_at)
    <div class="permit-alert permit-alert--error" role="alert"><svg><use href="#i-info"/></svg><span><strong>Surat izin telah dicabut.</strong> {{ $permit->revocation_reason }} Dicabut {{ $permit->revoked_at->timezone(config('operating-hours.timezone'))->format('d M Y, H:i') }} WITA oleh {{ $permit->revoker?->name ?? 'petugas' }}.</span></div>
  @endif

  <div class="split-inspector">
    <div class="inspector-main">
      <section class="detail-card">
        <h2 class="detail-card-title">Tenant dan pemohon</h2>
        <dl class="detail-dl">
          <dt>Tenant</dt><dd>{{ $permit->tenant_name }}</dd>
          <dt>Nama pemohon</dt><dd>{{ $permit->applicant_name }}</dd>
          <dt>Nomor telepon</dt><dd>{{ $permit->applicant_phone }}</dd>
          <dt>Email</dt><dd>{{ $permit->applicant_email ?: '-' }}</dd>
        </dl>
      </section>

      <section class="detail-card">
        <h2 class="detail-card-title">Rincian pergerakan barang</h2>
        <dl class="detail-dl">
          <dt>Arah</dt><dd>{{ $permit->direction_label }}</dd>
          <dt>Periode</dt><dd>{{ $permit->start_date->format('d M Y') }} s.d. {{ $permit->end_date->format('d M Y') }}</dd>
          <dt>{{ $permit->movement_time_field_label }}</dt><dd>{{ $permit->movement_time_label }}</dd>
          <dt>Jumlah</dt><dd>{{ $permit->item_count }} {{ $permit->item_unit }}</dd>
          <dt>Nomor kendaraan</dt><dd>{{ $permit->vehicle_plate ?: '-' }}</dd>
          <dt>Deskripsi barang</dt><dd>{{ $permit->item_description }}</dd>
        </dl>
      </section>

      <section class="detail-card">
        <h2 class="detail-card-title">Lampiran dokumen</h2>
        <div class="doc-evidence-grid">
          <div class="doc-evidence-card">
            <div class="doc-evidence-meta">
              <strong>Dokumen identitas ({{ strtoupper($permit->id_doc_type) }})</strong>
              <small>Tautan aman berlaku selama 5 menit</small>
            </div>
            <a href="{{ URL::temporarySignedRoute('admin.loading.document.preview', now()->addMinutes(5), ['documentToken' => $permit->document_token]) }}" class="admin-secondary-button">
              <svg width="16" height="16"><use href="#i-eye"/></svg>Lihat dokumen
            </a>
          </div>
          @if($permit->instruction_letter_path)
            <div class="doc-evidence-card">
              <div class="doc-evidence-meta">
                <strong>Surat izin / perintah kerja</strong>
                <small>Dokumen rujukan dari tenant</small>
              </div>
              <a href="{{ URL::temporarySignedRoute('admin.loading.instruction-letter.preview', now()->addMinutes(5), ['documentToken' => $permit->document_token]) }}" class="admin-secondary-button">
                <svg width="16" height="16"><use href="#i-file"/></svg>Surat izin/perintah
              </a>
            </div>
          @endif
        </div>
      </section>

      <x-communication-timeline :items="$communicationTimeline" />
    </div>

    <aside class="inspector-rail">
      <section class="detail-card">
        <h2 class="detail-card-title">Hasil pemeriksaan</h2>
        @if($permit->reviewed_at)
          <dl class="detail-dl">
            <dt>Validator</dt><dd>{{ $permit->reviewer?->name ?? '-' }}</dd>
            <dt>Waktu pemeriksaan</dt><dd>{{ $permit->reviewed_at->timezone(config('operating-hours.timezone'))->format('d M Y, H:i') }} WITA</dd>
            <dt>Catatan</dt><dd>{{ $permit->review_notes ?: 'Tidak ada catatan.' }}</dd>
            @if($permit->official_document_id)
              <dt>ID dokumen resmi</dt><dd><code>{{ $permit->official_document_id }}</code></dd>
              <dt>Sidik SHA-256</dt><dd><code>{{ substr($permit->official_document_sha256, 0, 16) }}...</code></dd>
            @endif
          </dl>
        @else
          <p class="text-muted">Permohonan ini masih menunggu pemeriksaan oleh validator Tenant Relation (TR).</p>
        @endif
      </section>

      @if($permit->official_document_id)
        <x-official-document-history :permit="$permit" />
      @endif

      @if($permit->status === 'approved' && !$permit->revoked_at && $permit->official_document_id)
        <x-permit-reissue-form :action="route('admin.permit-reissues.loading', $permit)" />
      @endif

      @if($permit->status === 'approved' && !$permit->revoked_at)
        <section class="permit-revoke-panel" aria-labelledby="revokeLoadingTitle">
          <div>
            <h2 id="revokeLoadingTitle">Cabut surat izin</h2>
            <p>QR dan unduhan surat akan langsung dinonaktifkan. Riwayat persetujuan tetap tersimpan.</p>
          </div>
          <form action="{{ route('staff.permit-revocations.loading', $permit->permit_number) }}" method="POST" data-confirm="Cabut surat izin ini? QR dan dokumen resmi tidak dapat digunakan lagi." data-staff-action-progress="Mencabut surat izin">
            @csrf
            <label for="revocation_reason">Alasan pencabutan <span class="req">*</span></label>
            <textarea id="revocation_reason" name="revocation_reason" rows="3" minlength="10" maxlength="1000" required placeholder="Jelaskan alasan operasional atau keamanan secara spesifik.">{{ old('revocation_reason') }}</textarea>
            <button type="submit" class="btn-tr-reject"><svg><use href="#i-lock"/></svg>Cabut surat</button>
          </form>
        </section>
      @endif
    </aside>
  </div>
</div>
@endsection
