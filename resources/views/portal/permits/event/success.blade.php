@extends('layouts.portal')

@section('title', 'Permohonan Event Diterima : Mal Bali Galeria')
@section('page-title', 'Permohonan Diterima')

@section('content')
<div class="page-wrap page-wrap--narrow">
  @php
    $statusUrl = route('event-permits.status', $permit->applicant_token);
    $details = [
      ['label' => 'EO / Tenant', 'value' => $permit->contractor_name],
      ['label' => 'PIC', 'value' => $permit->applicant_name],
      ['label' => 'Jenis Surat', 'value' => $permit->event_type_label],
      ['label' => 'Kategori', 'value' => $permit->work_category_label],
      ['label' => 'Periode', 'value' => $permit->start_date->format('d M Y') . ' s.d. ' . $permit->end_date->format('d M Y')],
      ['label' => 'Status', 'html' => '<span class="badge-status badge-status--pending">Pemeriksaan EP</span>'],
    ];
  @endphp

  <x-applicant-submission-receipt
    title="Permohonan Surat Izin Event Terkirim"
    subtitle="Permohonan sudah tercatat dan menunggu pemeriksaan Divisi Event Promotion."
    reference-label="Nomor Permohonan"
    :reference="$permit->permit_number"
    :status-url="$statusUrl"
    :details="$details">

    <div class="permit-alert permit-alert--info" style="margin-bottom: 18px;" role="status">
      <svg width="20" height="20"><use href="#i-mail"/></svg>
      <div>
        <strong>Email untuk keputusan akhir</strong>
        <p style="margin: 2px 0 0;">Persetujuan, penolakan, atau pencabutan akan dikirim ke {{ $permit->applicant_email }}. Pantau perubahan lain melalui tautan status pribadi.</p>
      </div>
    </div>

    <div class="page-actions">
      <a href="{{ $statusUrl }}" class="btn-primary">Buka Status Permohonan</a>
      <a href="{{ route('portal.dashboard') }}" class="btn-secondary">Kembali ke Beranda</a>
    </div>
  </x-applicant-submission-receipt>
</div>
@endsection
