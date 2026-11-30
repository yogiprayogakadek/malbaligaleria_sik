@extends('layouts.admin')

@section('title', 'Dashboard Admin : Mal Bali Galeria')
@section('page-title', 'Dashboard Admin')

@section('content')
<div class="page-wrap admin-page-wrap">
  <x-page-header
    title="Kendali operasional perizinan"
    subtitle="Pantau permohonan, akun validator, dan ketersediaan portal tenant."
    :breadcrumbs="[['label' => 'Administrasi'], ['label' => 'Ringkasan']]"
    class="admin-page-header">
    <span class="admin-live-state {{ $siteIsOpen ? 'is-open' : 'is-closed' }}"><span></span>{{ $siteIsOpen ? 'Portal beroperasi' : 'Portal ditutup' }}</span>
  </x-page-header>

  @if(session('success'))<div class="permit-alert permit-alert--success" role="alert"><svg><use href="#i-check"/></svg><span>{{ session('success') }}</span></div>@endif

  <section class="triage-strip" aria-labelledby="adminAttentionTitle">
    <div class="triage-card triage-card--priority">
      <div class="triage-card-head">
        <div>
          <span class="triage-card-label">Perlu perhatian</span>
          <div id="adminAttentionTitle" class="triage-metric-value">{{ $counts['action_required'] }} hal</div>
        </div>
        <span class="badge-status {{ $counts['action_required'] > 0 ? 'badge-status--warning' : 'badge-status--success' }}">
          {{ $counts['action_required'] > 0 ? 'Tindakan diperlukan' : 'Terkendali' }}
        </span>
      </div>
      <div class="triage-links">
        <a href="{{ route('admin.emergency-validation.index') }}" class="triage-link-item {{ $counts['pending'] > 0 ? 'is-warning' : '' }}">
          <strong>{{ $counts['pending'] }} antrean menunggu</strong>
          <small>{{ $counts['pending_by_type']['loading'] }} loading, {{ $counts['pending_by_type']['work'] }} izin kerja, {{ $counts['pending_by_type']['event'] }} event</small>
        </a>
        <a href="{{ route('admin.communication-logs.index', ['status' => 'failed']) }}" class="triage-link-item {{ $counts['failed_communications'] > 0 ? 'is-danger' : '' }}">
          <strong>{{ $counts['failed_communications'] }} komunikasi gagal</strong>
          <small>Pengiriman email atau WhatsApp tertunda</small>
        </a>
        <a href="{{ route('admin.health.index') }}" class="triage-link-item {{ $counts['unresolved_alerts'] > 0 ? 'is-danger' : '' }}">
          <strong>{{ $counts['unresolved_alerts'] }} peringatan sistem</strong>
          <small>Layanan eksternal, queue, dan keamanan</small>
        </a>
      </div>
    </div>

    <a href="{{ route('admin.validators.index') }}" class="triage-card">
      <div class="triage-card-head">
        <span class="triage-card-label">Validator aktif</span>
        <svg width="16" height="16" aria-hidden="true"><use href="#i-users"/></svg>
      </div>
      <div class="triage-metric-value">{{ $counts['active_validators'] }} dari {{ $counts['validators'] }}</div>
      <div class="triage-card-meta">Kelola divisi TR, MEP, EP, Security, dan Finance</div>
    </a>

    <a href="{{ route('admin.loading.index') }}" class="triage-card">
      <div class="triage-card-head">
        <span class="triage-card-label">Total data loading</span>
        <svg width="16" height="16" aria-hidden="true"><use href="#i-box"/></svg>
      </div>
      <div class="triage-metric-value">{{ $counts['loading'] }}</div>
      <div class="triage-card-meta">Riwayat permohonan keluar masuk barang tenant</div>
    </a>
  </section>

  <section class="admin-panel">
    <div class="admin-panel-header">
      <div>
        <h2>Permohonan terbaru</h2>
        <p>Enam pengajuan loading terakhir yang masuk ke sistem.</p>
      </div>
      <a href="{{ route('admin.loading.index') }}" class="btn-secondary">Lihat semua</a>
    </div>
    @include('admin.loading._list', ['permits' => $recentPermits, 'compactList' => true])
  </section>
</div>
@endsection
