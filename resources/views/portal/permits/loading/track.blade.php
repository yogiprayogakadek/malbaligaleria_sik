@extends('layouts.portal')

@section('title', 'Status Permohonan ' . $permit->permit_number . ' : Mal Bali Galeria')
@section('page-title', 'Status Permohonan')

@section('content')
<div class="page-wrap page-wrap--narrow">

  @if(session('success'))<div class="permit-alert permit-alert--success" role="status"><svg><use href="#i-check"/></svg><span>{{ session('success') }}</span></div>@endif

  <div class="page-header">
    <div>
      <div class="page-breadcrumb">
        <a href="{{ route('portal.dashboard') }}">Beranda</a>
        <svg width="14" height="14"><use href="#i-chevron-right"/></svg>
        <a href="{{ route('portal.track') }}">Cek Status</a>
        <svg width="14" height="14"><use href="#i-chevron-right"/></svg>
        <span>Status Permohonan</span>
      </div>
      <h1 class="page-title">{{ $permit->permit_number }}</h1>
    </div>
    <div class="page-actions">
      @if($permit->status === 'approved' && !$permit->revoked_at)
        <x-permit-letter-link :href="\Illuminate\Support\Facades\URL::temporarySignedRoute('loading.letter.preview', now()->addMinutes(15), ['permitNumber' => $permit->permit_number])" />
      @endif
    </div>
  </div>

  {{-- Status Banner --}}
  @php
    $bannerClass = match(true) {
      (bool) $permit->revoked_at => 'status-banner--rejected',
      $permit->status === 'approved' => 'status-banner--approved',
      in_array($permit->status, ['rejected', 'revision_required'], true) => 'status-banner--rejected',
      default    => 'status-banner--pending',
    };
  @endphp
  <div class="status-banner {{ $bannerClass }}">
    <div class="status-banner-icon">
      <svg><use href="#i-{{ $permit->status === 'approved' && !$permit->revoked_at ? 'check' : ($permit->revoked_at || in_array($permit->status, ['rejected', 'revision_required'], true) ? 'info' : 'clock') }}"/></svg>
    </div>
    <div class="status-banner-content">
      <strong>Status: {{ $permit->status_label }}</strong>
      @if($permit->revoked_at)
        <p>Surat izin ini telah dicabut dan tidak lagi berlaku. Alasan: {{ $permit->revocation_reason }}</p>
      @elseif($permit->status === 'approved')
        <p>Permohonan disetujui pada {{ $permit->reviewed_at?->format('d M Y, H:i') }} WITA. Surat izin resmi telah diterbitkan.</p>
      @elseif($permit->status === 'revision_required')
        <p>Validator meminta beberapa data diperbaiki sebelum pemeriksaan dilanjutkan.</p>
      @elseif($permit->status === 'rejected')
        <p>Permohonan ditolak oleh tim verifikasi. Alasan: {{ $permit->review_notes }}</p>
      @else
        <p>Permohonan sedang dalam antrian verifikasi operasional divisi TR (Tenant Relationship).</p>
      @endif
    </div>
  </div>

  <x-active-permit-revisions :permit="$permit" :action-url="URL::temporarySignedRoute('loading.revision.edit', now()->addMinutes(30), ['permitNumber' => $permit->permit_number])" />

  {{-- Detail Permohonan --}}
  <div class="detail-card">
    <div class="detail-card-header">
      <h2 class="detail-card-title">Detail Permohonan</h2>
      <span class="badge-status badge-status--{{ $permit->status }}">{{ $permit->status_label }}</span>
    </div>

    <dl class="detail-dl">
      <dt>Nomor Surat</dt><dd><strong>{{ $permit->permit_number }}</strong></dd>
      <dt>Nama Tenant</dt><dd>{{ $permit->tenant_name }}</dd>
      <dt>Penanggung Jawab (PIC)</dt><dd>{{ $permit->applicant_name }} ({{ $permit->applicant_phone }})</dd>
      <dt>Bentuk Perizinan</dt><dd>{{ $permit->direction_label }}</dd>
      <dt>Tanggal Mulai</dt><dd>{{ $permit->start_date->format('d M Y') }}</dd>
      <dt>Tanggal Selesai</dt><dd>{{ $permit->end_date->format('d M Y') }}</dd>
      <dt>{{ $permit->movement_time_field_label }}</dt><dd>{{ $permit->movement_time_label }}</dd>
      <dt>Jumlah Barang</dt><dd>{{ $permit->item_count }} {{ $permit->item_unit ?? 'pcs' }}</dd>
      <dt>Keterangan</dt><dd>{{ $permit->item_description ?: '-' }}</dd>
      @if($permit->vehicle_plate)
        <dt>No. Kendaraan</dt><dd>{{ $permit->vehicle_plate }}</dd>
      @endif
      <dt>Diajukan</dt><dd>{{ $permit->created_at->format('d M Y, H:i') }} WITA</dd>
    </dl>

    <div class="detail-card-actions">
      <a href="{{ route('portal.track') }}" class="btn-secondary">
        <svg><use href="#i-chevron-left"/></svg>
        Cari Surat Lain
      </a>
    </div>
  </div>

</div>
@endsection
