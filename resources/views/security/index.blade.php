@extends('layouts.validator')

@section('title', 'Dashboard Security : Mal Bali Galeria')
@section('page-title', 'Dashboard Security')

@section('content')
<div class="page-wrap security-dashboard-page">
  <div class="page-header">
    <div>
      <h1 class="page-title">Pemeriksaan izin di pos</h1>
      <p class="page-subtitle">Pindai QR atau masukkan Kode Surat. Ikuti hasil verifikasi di scanner. Untuk Loading / Unloading, catat barang masuk atau keluar sesuai kejadian di pos.</p>
    </div>
    <a href="{{ route('scanner.index') }}" class="btn-primary"><svg><use href="#i-scan"/></svg>Buka scanner</a>
  </div>

  <section class="dt-card security-permit-table" aria-labelledby="securityPermitsHeading">
    <div class="security-permit-heading">
      <div><h2 id="securityPermitsHeading">Daftar surat izin</h2><p>{{ $permits->total() }} surat ditemukan</p></div>
      <form method="GET" action="{{ route('security.index') }}" class="security-permit-filters">
        <div class="security-filter-fields">
          <label><span>Cari surat</span><input type="search" name="q" value="{{ $query }}" maxlength="100" placeholder="Nomor surat, tenant, atau kontraktor"></label>
          <label><span>Jenis izin</span><select name="type">
            <option value="all">Semua jenis</option>
            @foreach($permitTypes as $value => $label)<option value="{{ $value }}" @selected($type === $value)>{{ $label }}</option>@endforeach
          </select></label>
          <label><span>Status penggunaan</span><select name="status">
            @foreach($usageLabels as $value => $label)<option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>@endforeach
          </select></label>
          <label><span>Per halaman</span><select name="per_page">
            @foreach([10, 20, 50] as $option)<option value="{{ $option }}" @selected($perPage === $option)>{{ $option }} surat</option>@endforeach
          </select></label>
        </div>
        <div class="security-filter-actions">
          <button type="submit" class="btn-dt-action btn-dt-action--primary">Terapkan filter</button>
          @if($query !== '' || $type !== 'all' || $status !== 'today' || $perPage !== 20)
            <a href="{{ route('security.index') }}" class="btn-dt-action btn-dt-action--view">Atur ulang</a>
          @endif
        </div>
      </form>
    </div>

    @if($permits->isEmpty())
      <x-data-table-empty icon="search" title="Surat tidak ditemukan" message="Periksa kata kunci atau ubah jenis izin dan status penggunaan." />
    @else
      <x-identity-preview />
      <div class="dt-table-responsive">
        <table class="dt-table">
          <thead><tr><th>JENIS</th><th>NOMOR SURAT</th><th>TENANT / KONTRAKTOR</th><th>URAIAN PEKERJAAN / BARANG</th><th>PERIODE</th><th>STATUS</th><th>AKSI</th></tr></thead>
          <tbody>
            @foreach($permits as $permit)
              @php
                $typeLabel = match($permit->permit_type) { 'loading' => 'Loading / Unloading', 'event' => 'Surat Izin Event', default => 'Surat Izin Kerja' };
                $statusClass = match($permit->usage_status) { 'today' => 'dt-status-approved', 'expired' => 'dt-status-rejected', 'upcoming' => 'dt-status-pending', default => 'security-usage-neutral' };
                $summaryMeta = collect([$permit->work_location, $permit->work_details])->filter()->implode(' · ');
              @endphp
              <tr class="dt-row">
                <td><span class="dt-badge-role role-{{ $permit->permit_type === 'loading' ? 'loading' : 'work' }}">{{ $typeLabel }}</span></td>
                <td><span class="dt-mono-ref">{{ $permit->permit_number }}</span></td>
                <td><span class="dt-user-name">{{ $permit->entity_name }}</span></td>
                <td>
                  <span class="dt-user-name">{{ $permit->work_summary ?: '-' }}</span>
                  @if($summaryMeta !== '')<div class="dt-user-sub">{{ $summaryMeta }}</div>@endif
                </td>
                <td><span class="dt-period">{{ \Carbon\Carbon::parse($permit->start_date)->format('d M') }} s.d. {{ \Carbon\Carbon::parse($permit->end_date)->format('d M Y') }}</span></td>
                <td><span class="dt-badge-status {{ $statusClass }}"><span class="dt-dot"></span>{{ $permit->status_label }}</span></td>
                <td><div class="security-permit-actions">@include('security.partials.permit-actions')</div></td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>

      <div class="dt-mobile-list">
        @foreach($permits as $permit)
          @php
            $typeLabel = match($permit->permit_type) { 'loading' => 'Loading / Unloading', 'event' => 'Surat Izin Event', default => 'Surat Izin Kerja' };
          @endphp
          <article class="dt-mobile-card security-permit-card">
            <div class="dt-mobile-card-header"><div class="dt-mobile-card-main"><div class="dt-mobile-card-title-row"><span class="dt-mobile-card-title">{{ $permit->entity_name }}</span><span class="dt-badge-role role-{{ $permit->permit_type === 'loading' ? 'loading' : 'work' }}">{{ $typeLabel }}</span></div><div class="dt-mobile-card-meta"><span class="dt-mono-ref">{{ $permit->permit_number }}</span><span>{{ $permit->status_label }}</span></div></div></div>
            <dl class="dt-mobile-detail-grid">
              <div class="dt-mobile-detail-row"><dt>{{ $permit->permit_type === 'loading' ? 'Deskripsi barang' : 'Uraian pekerjaan' }}</dt><dd>{{ $permit->work_summary ?: '-' }}</dd></div>
              @if(filled($permit->work_details))<div class="dt-mobile-detail-row"><dt>Rincian pekerjaan</dt><dd>{{ $permit->work_details }}</dd></div>@endif
              @if(filled($permit->work_location))<div class="dt-mobile-detail-row"><dt>Lokasi</dt><dd>{{ $permit->work_location }}</dd></div>@endif
              <div class="dt-mobile-detail-row"><dt>Periode</dt><dd>{{ \Carbon\Carbon::parse($permit->start_date)->format('d M') }} s.d. {{ \Carbon\Carbon::parse($permit->end_date)->format('d M Y') }}</dd></div>
            </dl>
            <div class="dt-mobile-card-footer security-permit-actions">
              @include('security.partials.permit-actions')
            </div>
          </article>
        @endforeach
      </div>

      @include('security.partials.pagination', ['paginator' => $permits, 'itemLabel' => 'surat'])
    @endif
  </section>

  <section class="security-gate-panel" aria-labelledby="recentGateHistoryHeading">
    <div class="security-gate-header">
      <div>
        <h2 id="recentGateHistoryHeading">Riwayat Pencatatan di Pos</h2>
        <p>Hari ini: {{ $checkedInCount }} catatan masuk dan {{ $checkedOutCount }} catatan keluar.</p>
      </div>
      <a href="{{ route('security.gate-history') }}" class="btn-dt-action btn-dt-action--view">Lihat riwayat</a>
    </div>
    @include('security.partials.gate-events')
  </section>
</div>
@endsection
