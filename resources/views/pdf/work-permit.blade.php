<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>Surat Izin Kerja {{ $permit->permit_number }}</title>
  @include('pdf.partials.styles')
</head>
<body class="work-document">
  <img class="watermark" src="{{ $logoDataUri }}" alt="">

  @php
    $divisionLabel = $permit->assigned_division === 'MEP' ? 'Engineering' : $permit->assigned_division;
  @endphp

  <table class="header">
    <tr>
      <td style="width:62px"><img class="header-logo" src="{{ $logoDataUri }}" alt="Mal Bali Galeria"></td>
      <td class="brand-cell">
        <div class="brand-name">MAL BALI GALERIA</div>
        <div class="brand-address">Jl. By Pass Ngurah Rai, Kuta, Badung, Bali 80361 &middot; Property Management</div>
      </td>
      <td class="document-meta" style="width:230px">
        <div class="document-kind">Surat Izin Kerja</div>
        <div class="document-number">{{ $permit->permit_number }}</div>
        @if($permit->letter_code)<div class="document-code">Kode Surat: {{ $permit->formatted_letter_code }}</div>@endif
      </td>
    </tr>
    </table>

  <div class="doc-title-band">
    <h1 class="title">SURAT IZIN KERJA</h1>
    <p class="subtitle">Area toko, roof, basement, dan parkir Mal Bali Galeria</p>
  </div>

  <table class="status-validity-grid">
    <tr>
      <td class="status-cell">
        <span class="band-label">Status Pengesahan</span>
        <div class="approval">Dokumen telah disetujui secara digital oleh Divisi {{ $divisionLabel }} Mal Bali Galeria.</div>
      </td>
      <td class="validity-cell">
        <span class="band-label">Masa Berlaku &amp; Waktu Kerja</span>
        <div class="validity"><strong>Masa berlaku:</strong> {{ $permit->start_date->copy()->locale('id')->translatedFormat('d F Y') }} sampai {{ $permit->end_date->copy()->locale('id')->translatedFormat('d F Y') }} &middot; {{ $permit->work_schedule_label }}.</div>
      </td>
    </tr>
  </table>

  <p class="intro">Manajemen Mal Bali Galeria memberikan izin pelaksanaan pekerjaan berdasarkan data dan ketentuan berikut:</p>

  <div class="section-title">Data Pekerjaan</div>
  <table class="detail-table">
    <tr><th>Kontraktor / Vendor</th><td>{{ $permit->contractor_name }}</td></tr>
    <tr><th>Tenant</th><td>{{ $permit->tenant_name ?: '-' }}</td></tr>
    <tr><th>Penanggung Jawab</th><td>{{ $permit->applicant_name }} &middot; {{ $permit->applicant_phone }}</td></tr>
    <tr><th>Kategori Pekerjaan</th><td>{{ $permit->work_category_label }}</td></tr>
    <tr><th>Jenis Pekerjaan</th><td>{{ $permit->work_type }}</td></tr>
    @if($permit->work_category === 'other')
      <tr><th>Rincian Tambahan</th><td>{{ collect([$permit->other_work_type_label, $permit->includes_loading_material && $permit->other_work_type !== 'loading_material' ? 'Loading / unloading barang' : null, !in_array($permit->other_work_type, ['loading_material', 'rooftop', 'atm_repair'], true) && $permit->is_rooftop_work ? 'Rooftop: '.($permit->rooftop_network_type_label ?: 'Ya') : null, !in_array($permit->other_work_type, ['loading_material', 'rooftop', 'atm_repair'], true) && $permit->is_atm_repair ? 'Perbaikan ATM' : null])->filter()->implode(' | ') ?: '-' }}</td></tr>
      @if(filled($permit->loading_material_description))
        <tr><th>Deskripsi Barang Loading / Unloading</th><td>{{ $permit->loading_material_description }}</td></tr>
      @endif
    @endif
    <tr><th>Lokasi Pekerjaan</th><td>{{ $permit->work_location }}</td></tr>
    <tr><th>Waktu Kerja</th><td>{{ $permit->work_schedule_label }}</td></tr>
    <tr><th>Kebutuhan Tambahan</th><td>{{ collect([$permit->needs_water ? 'Air' : null, $permit->needs_lighting ? 'Tambahan penerangan' : null])->filter()->implode(' | ') ?: 'Tidak ada' }}@if($permit->deposit_required) &middot; Security deposit Rp {{ number_format((float) $permit->deposit_amount, 0, ',', '.') }}@endif</td></tr>
    <tr><th>Disetujui Oleh</th><td>{{ $permit->official_approved_by_name ?? $permit->reviewer?->name ?? 'Divisi '.$divisionLabel }}</td></tr>
    <tr><th>Tanggal Persetujuan</th><td>{{ $permit->reviewed_at?->copy()->locale('id')->translatedFormat('d F Y, H:i') }} WITA</td></tr>
  </table>

  <div class="section-title">Penanggung Jawab / Daftar Kerja</div>
  <table class="worker-table">
    <thead><tr><th class="number">No.</th><th>Nama Pekerja</th><th class="identity">Nomor ID</th></tr></thead>
    <tbody>
      @foreach($permit->workers as $worker)
        <tr><td class="number">{{ $loop->iteration }}</td><td>{{ $worker->name ?: '-' }}</td><td>{{ $worker->identity_number ?: '-' }}</td></tr>
      @endforeach
    </tbody>
  </table>

  @if($permit->notes || $permit->review_notes)<div class="notes"><strong>Catatan:</strong> {{ collect([$permit->notes, $permit->review_notes])->filter()->implode(' | ') }}</div>@endif
  @if($permit->division_needs_notes)<div class="notes"><strong>Catatan untuk divisi terkait:</strong> {{ $permit->division_needs_notes }}</div>@endif
  <p class="closing">Seluruh pekerja wajib membawa identitas, menggunakan alat pelindung yang sesuai, menjaga kebersihan area, serta mengikuti arahan petugas Mal Bali Galeria.</p>

  @include('pdf.partials.verification', ['divisionLabel' => $divisionLabel])
</body>
</html>
