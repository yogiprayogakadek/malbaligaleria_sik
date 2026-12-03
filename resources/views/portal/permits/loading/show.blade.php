@extends('layouts.portal')

@section('title', 'Detail Permohonan ' . $permit->permit_number . ' : Mal Bali Galeria')
@section('page-title', 'Detail Permohonan')

@section('content')
<div class="page-wrap">

  @if(session('success'))<div class="permit-alert permit-alert--success" role="status"><svg><use href="#i-check"/></svg><span>{{ session('success') }}</span></div>@endif

  <div class="page-header">
    <div>
      <div class="page-breadcrumb">
        <a href="{{ route('portal.dashboard') }}">Beranda</a>
        <svg width="14" height="14"><use href="#i-chevron-right"/></svg>
        <a href="{{ route('permits.index') }}">Permohonan Saya</a>
        <svg width="14" height="14"><use href="#i-chevron-right"/></svg>
        <span>Detail</span>
      </div>
      <h1 class="page-title">{{ $permit->permit_number }}</h1>
      <p class="page-subtitle">{{ $permit->tenant_name }} &middot; {{ $permit->direction_label }}</p>
    </div>
    <div class="page-actions">
      <a href="{{ route('permits.index') }}" class="btn-secondary">
        <svg><use href="#i-chevron-left"/></svg>
        <span>Kembali ke Daftar</span>
      </a>
    </div>
  </div>

  @if($permit->revoked_at)
    <div class="permit-alert permit-alert--error" style="margin-bottom: 18px;" role="alert">
      <svg><use href="#i-info"/></svg>
      <span><strong>Surat izin telah dicabut.</strong> Alasan: {{ $permit->revocation_reason }}</span>
    </div>
  @elseif($permit->status === 'rejected')
    <div class="permit-alert permit-alert--error" style="margin-bottom: 18px;" role="alert">
      <svg><use href="#i-info"/></svg>
      <span><strong>Permohonan belum dapat disetujui.</strong> Catatan tim verifikasi: "{{ $permit->review_notes ?: 'Tidak ada catatan tambahan.' }}"</span>
    </div>
  @endif

  <x-applicant-lifecycle-stepper type="loading" :permit="$permit" />

  <x-active-permit-revisions :permit="$permit" :action-url="URL::temporarySignedRoute('loading.revision.edit', now()->addMinutes(30), ['permitNumber' => $permit->permit_number])" />

  <div class="tenant-status-grid">
    <div class="detail-card">
      <div class="detail-card-header">
        <h2 class="detail-card-title">Informasi Permohonan</h2>
        <span class="badge-status badge-status--{{ $permit->revoked_at ? 'revoked' : $permit->status }}">{{ $permit->status_label }}</span>
      </div>

      <dl class="detail-dl">
        <dt>Nomor Surat</dt><dd><strong>{{ $permit->permit_number }}</strong></dd>
        <dt>Nama Tenant</dt><dd>{{ $permit->tenant_name }}</dd>
        <dt>Penanggung Jawab (PIC)</dt><dd>{{ $permit->applicant_name }} ({{ $permit->applicant_phone }})</dd>
        @if($permit->applicant_email)
          <dt>Email PIC</dt><dd>{{ $permit->applicant_email }}</dd>
        @endif
        <dt>Bentuk Perizinan</dt><dd>{{ $permit->direction_label }}</dd>
        <dt>Periode Izin</dt><dd>{{ $permit->start_date->format('d M Y') }} sampai {{ $permit->end_date->format('d M Y') }}</dd>
        <dt>{{ $permit->movement_time_field_label }}</dt><dd>{{ $permit->movement_time_label }}</dd>
        <dt>Jumlah Barang</dt><dd>{{ $permit->item_count }} {{ $permit->item_unit ?? 'pcs' }}</dd>
        <dt>Keterangan Barang</dt><dd>{{ $permit->item_description ?: '-' }}</dd>
        @if($permit->vehicle_plate)
          <dt>Nomor Polisi Kendaraan</dt><dd>{{ $permit->vehicle_plate }}</dd>
        @endif
        <dt>Dokumen Identitas</dt><dd>Foto {{ strtoupper($permit->id_doc_type) }} telah terverifikasi sistem</dd>
        <dt>Waktu Pengajuan</dt><dd>{{ $permit->created_at->format('d M Y, H:i') }} WITA</dd>
        @if($permit->review_notes && $permit->status === 'approved')
          <dt>Catatan Khusus</dt><dd>{{ $permit->review_notes }}</dd>
        @endif
      </dl>
    </div>

    <div class="tenant-status-pass-col">
      @if($permit->status === 'approved' && !$permit->revoked_at)
        <x-applicant-gate-pass
          :permit="$permit"
          :qr-token="$permit->barcode_token"
          :preview-url="route('loading.letter.preview', $permit->permit_number)"
          :download-url="route('loading.letter', $permit->permit_number)"
          :schedule-text="$permit->movement_time_label" />
      @else
        <aside class="detail-card" aria-label="Status penerbitan surat">
          <h2 class="detail-card-title">Status Surat Resmi</h2>
          @if($permit->status === 'revision_required')
            <p class="text-muted">Validator meminta perbaikan data melalui formulir di atas sebelum surat izin dapat diterbitkan.</p>
          @elseif($permit->status === 'rejected' || $permit->revoked_at)
            <p class="text-muted">Surat izin digital dan QR pos keamanan tidak tersedia untuk permohonan ini.</p>
          @else
            <p class="text-muted">Permohonan sedang dalam antrean pemeriksaan Divisi Tenant Relationship (TR). Kartu pas QR dan PDF akan muncul otomatis setelah disetujui.</p>
          @endif
        </aside>
      @endif
    </div>
  </div>
</div>
@endsection
