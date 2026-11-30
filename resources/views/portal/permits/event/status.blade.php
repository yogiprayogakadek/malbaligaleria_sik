@extends('layouts.portal')

@section('title', 'Status Surat Izin Event : Mal Bali Galeria')
@section('page-title', 'Status Permohonan Event')

@section('content')
<div class="page-wrap">
  <div class="page-header">
    <div>
      <div class="page-breadcrumb">
        <a href="{{ route('portal.dashboard') }}">Beranda</a>
        <svg width="14" height="14"><use href="#i-chevron-right"/></svg>
        <span>Status Event</span>
      </div>
      <h1 class="page-title">{{ $permit->permit_number }}</h1>
      <p class="page-subtitle">{{ $permit->event_type_label }} untuk {{ $permit->contractor_name }}.</p>
    </div>
  </div>

  @if(session('success'))<div class="permit-alert permit-alert--success"><svg><use href="#i-check"/></svg><span>{{ session('success') }}</span></div>@endif
  @if($permit->revoked_at)
    <div class="permit-alert permit-alert--error" role="alert"><svg><use href="#i-info"/></svg><span><strong>Surat izin telah dicabut.</strong> Alasan: {{ $permit->revocation_reason }}</span></div>
  @elseif($permit->status === 'rejected')
    <div class="permit-alert permit-alert--error" role="alert"><svg><use href="#i-info"/></svg><span><strong>Permohonan tidak disetujui.</strong> {{ $permit->review_notes ?: 'Tidak ada catatan tambahan.' }}</span></div>
  @elseif($permit->status === 'revision_required')
    <section class="priority-action-card">
      <div class="priority-action-head">
        <div>
          <h2>Perbaikan Data Diperlukan</h2>
          <p class="page-subtitle" style="margin-top: 2px;">EP meminta beberapa data diperbaiki sebelum pemeriksaan dilanjutkan.</p>
        </div>
        <a class="btn-primary" href="{{ route('event-permits.revision.edit', $permit->applicant_token) }}">Perbaiki Permohonan</a>
      </div>
    </section>
  @endif

  <x-applicant-lifecycle-stepper type="event" :permit="$permit" />

  <div class="tenant-status-grid">
    <section class="detail-card">
      <div class="detail-card-header">
        <h2 class="detail-card-title">Data Event</h2>
        <span class="badge-status badge-status--{{ $permit->revoked_at ? 'revoked' : $permit->status }}">{{ $permit->status_label }}</span>
      </div>
      <dl class="detail-dl">
        <dt>EO / Tenant</dt><dd>{{ $permit->contractor_name }}</dd>
        <dt>PIC</dt><dd>{{ $permit->applicant_name }}</dd>
        <dt>Lokasi</dt><dd>{{ $permit->work_location }}</dd>
        <dt>Kategori</dt><dd>{{ $permit->work_category_label }}</dd>
        <dt>Jenis pekerjaan</dt><dd>{{ $permit->work_type }}</dd>
        <dt>Jam kegiatan</dt><dd>{{ $permit->work_schedule_label }}</dd>
        <dt>Periode</dt><dd>{{ $permit->start_date->locale('id')->translatedFormat('d F Y') }} s.d. {{ $permit->end_date->locale('id')->translatedFormat('d F Y') }}</dd>
        <dt>Surat tambahan loading</dt><dd>{{ $permit->includes_loading_material ? 'Ya, diterbitkan bersama surat event' : 'Tidak' }}</dd>
      </dl>
    </section>

    <div class="tenant-status-pass-col">
      @if($permit->status === 'approved' && !$permit->revoked_at)
        <x-applicant-gate-pass
          :permit="$permit"
          :qr-token="$permit->official_scan_token ?: $permit->public_token"
          :preview-url="$letterPreviewUrl"
          :download-url="$letterDownloadUrl"
          :schedule-text="$permit->work_schedule_label" />
      @else
        <aside class="detail-card" aria-label="Status penerbitan surat event">
          <h2 class="detail-card-title">Status Surat Resmi</h2>
          <p class="text-muted">Permohonan sedang diperiksa oleh Divisi Event Promotion. Surat resmi dan QR Security akan aktif di sini setelah disetujui.</p>
        </aside>
      @endif
    </div>
  </div>
</div>
@endsection
