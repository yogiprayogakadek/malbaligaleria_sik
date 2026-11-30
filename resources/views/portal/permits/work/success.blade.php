@extends('layouts.portal')

@section('title', 'Permohonan Izin Kerja Diterima : Mal Bali Galeria')
@section('page-title', 'Permohonan Diterima')

@section('content')
<div class="page-wrap page-wrap--narrow">
  @php
    $statusUrl = route('work-permits.status', $permit->applicant_token);
    $details = [
      ['label' => 'Kontraktor / Vendor', 'value' => $permit->contractor_name],
      ['label' => 'Tenant', 'value' => $permit->tenant_name ?: '-'],
      ['label' => 'Penanggung Jawab', 'value' => $permit->applicant_name],
      ['label' => 'Lokasi', 'value' => $permit->work_location],
      ['label' => 'Kategori', 'value' => $permit->work_category_label],
      ['label' => 'Divisi Pemeriksa', 'value' => $permit->assigned_division === 'MEP' ? 'Engineering' : $permit->assigned_division],
      ['label' => 'Jumlah Pekerja', 'value' => $permit->workers->count() . ' orang'],
      ['label' => 'Periode', 'value' => $permit->start_date->format('d M Y') . ' s.d. ' . $permit->end_date->format('d M Y')],
      ['label' => 'Status', 'html' => '<span class="badge-status badge-status--pending">Menunggu Verifikasi</span>'],
    ];
  @endphp

  <x-applicant-submission-receipt
    title="Permohonan Izin Kerja Terkirim"
    subtitle="Data kontraktor, pekerja, dan dokumen identitas telah tercatat dan menunggu pemeriksaan pengelola gedung."
    reference-label="Nomor Permohonan"
    :reference="$permit->permit_number"
    :status-url="$statusUrl"
    :details="$details">

    <div class="permit-alert permit-alert--info" style="margin-bottom: 12px;" role="status">
      <svg width="20" height="20"><use href="#i-info"/></svg>
      <div>
        <strong>Simpan nomor permohonan</strong>
        <p style="margin: 2px 0 0;">Pengelola gedung akan memeriksa jadwal, daftar pekerja, dan dokumen yang diajukan.</p>
      </div>
    </div>

    <div class="permit-alert permit-alert--warning" style="margin-bottom: 18px;" role="status">
      <svg width="20" height="20"><use href="#i-lock"/></svg>
      <div>
        <strong>Simpan tautan status pribadi</strong>
        @if($permit->assigned_division === 'MEP')
          <p style="margin: 2px 0 0;">Tautan acak ini diperlukan pemohon tanpa akun untuk mengikuti perkembangan permohonan dan mengunggah bukti deposit jika diminta.</p>
        @else
          <p style="margin: 2px 0 0;">Tautan acak ini diperlukan pemohon tanpa akun untuk mengikuti perkembangan permohonan.</p>
        @endif
      </div>
    </div>

    <div class="page-actions">
      <a href="{{ $statusUrl }}" class="btn-primary">Buka Status Permohonan</a>
      <a href="{{ route('portal.dashboard') }}" class="btn-secondary">Kembali ke Beranda</a>
    </div>
  </x-applicant-submission-receipt>
</div>
@endsection
