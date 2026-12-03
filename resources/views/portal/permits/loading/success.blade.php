@extends('layouts.portal')

@section('title', 'Permohonan Berhasil Diajukan : Mal Bali Galeria')
@section('page-title', 'Permohonan Diterima')

@section('content')
<div class="page-wrap page-wrap--narrow">
  @php
    $details = [
      ['label' => 'Unit Tenant', 'value' => $permit->tenant_name],
      ['label' => 'Bentuk Perizinan', 'value' => $permit->direction_label],
      ['label' => 'Periode Izin', 'value' => $permit->start_date->format('d M Y') . ' s.d. ' . $permit->end_date->format('d M Y')],
      ['label' => $permit->movement_time_field_label, 'value' => $permit->movement_time_label],
      ['label' => 'Jumlah Barang', 'value' => $permit->item_count . ' ' . ($permit->item_unit ?? 'pcs')],
      ['label' => 'Status Saat Ini', 'html' => '<span class="badge-status badge-status--pending">Menunggu Verifikasi TR</span>'],
    ];
  @endphp

  <x-applicant-submission-receipt
    title="Permohonan Berhasil Dikirimkan"
    subtitle="Permohonan izin loading barang telah tercatat dan segera diverifikasi oleh tim Tenant Relationship (TR)."
    reference-label="Nomor Surat Izin"
    :reference="$permit->permit_number"
    :details="$details">

    <div class="permit-alert permit-alert--info" style="margin-bottom: 14px;" role="status">
      <svg width="20" height="20"><use href="#i-info"/></svg>
      <div>
        <strong>Simpan Nomor Surat Anda</strong>
        <p style="margin: 2px 0 0;">Pantau perkembangan izin kapan saja melalui menu <a href="{{ route('portal.track') }}">Cek Status</a> menggunakan nomor surat di atas.</p>
      </div>
    </div>

    @if($permit->applicant_email)
      <div class="permit-alert permit-alert--info" style="margin-bottom: 18px;" role="status">
        <svg width="20" height="20"><use href="#i-mail"/></svg>
        <div>
          <strong>Email untuk keputusan akhir</strong>
          <p style="margin: 2px 0 0;">Persetujuan, penolakan, atau pencabutan akan dikirim ke <b>{{ $permit->applicant_email }}</b>. Pantau perubahan lain melalui tautan status pribadi.</p>
        </div>
      </div>
    @endif

    <div class="page-actions">
      @auth
        <a href="{{ route('loading.show', $permit->permit_number) }}" class="btn-primary">Lihat Detail Permohonan</a>
        <a href="{{ route('permits.index') }}" class="btn-secondary">Riwayat Permohonan</a>
      @else
        <button type="submit" form="quickTrackForm" class="btn-primary">Pantau Status Surat</button>
        <form id="quickTrackForm" action="{{ route('loading.track') }}" method="POST" style="display:none;">
          @csrf
          <input type="hidden" name="permit_number" value="{{ $permit->permit_number }}">
          <input type="hidden" name="phone" value="{{ $permit->applicant_phone }}">
        </form>
        <a href="{{ route('portal.track') }}" class="btn-secondary">Cek Status Permohonan</a>
      @endauth
    </div>
  </x-applicant-submission-receipt>
</div>
@endsection
