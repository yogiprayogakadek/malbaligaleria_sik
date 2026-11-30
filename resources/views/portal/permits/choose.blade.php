@extends('layouts.portal')

@section('title', 'Pilih Jenis Permohonan : Mal Bali Galeria')
@section('page-title', 'Permohonan Baru')

@section('content')
<section class="view active" aria-labelledby="permitChoiceTitle">
  <div class="page-wrap page-wrap--narrow">
    <div class="page-header">
      <div>
        <h1 id="permitChoiceTitle" class="page-title">Pilih jenis surat izin</h1>
        <p class="page-subtitle">Pilih layanan sesuai kegiatan yang akan dilakukan di area Mal Bali Galeria.</p>
      </div>
      <a href="{{ route('portal.dashboard') }}" class="btn-secondary"><svg><use href="#i-arrow-left"/></svg>Kembali</a>
    </div>

    <div class="portal-service-list">
      <a href="{{ route('loading.create') }}" class="portal-service-row">
        <span class="portal-service-icon"><svg width="22" height="22"><use href="#i-box"/></svg></span>
        <div class="portal-service-body">
          <h3>Loading &amp; Unloading Barang</h3>
          <p>Perpindahan barang, material, dan logistik masuk atau keluar gedung.</p>
          <div class="portal-service-meta">
            <span class="portal-service-chip">Logistik</span>
            <span class="portal-service-chip">Maks. 3 hari kalender</span>
          </div>
        </div>
        <span class="portal-service-cta">Pilih</span>
      </a>

      <a href="{{ route('work-permits.create') }}" class="portal-service-row">
        <span class="portal-service-icon"><svg width="22" height="22"><use href="#i-wrench"/></svg></span>
        <div class="portal-service-body">
          <h3>Surat Izin Kerja</h3>
          <p>Pekerjaan teknis, perawatan, renovasi, dan aktivitas kontraktor.</p>
          <div class="portal-service-meta">
            <span class="portal-service-chip">Operasional</span>
            <span class="portal-service-chip">Maks. 7 hari kalender</span>
          </div>
        </div>
        <span class="portal-service-cta">Pilih</span>
      </a>

      <a href="{{ route('event-permits.create') }}" class="portal-service-row">
        <span class="portal-service-icon"><svg width="22" height="22"><use href="#i-calendar"/></svg></span>
        <div class="portal-service-body">
          <h3>Surat Izin Event</h3>
          <p>Kegiatan tenant, Event Organizer, dekorasi, dan event area mal.</p>
          <div class="portal-service-meta">
            <span class="portal-service-chip">Event</span>
            <span class="portal-service-chip">Maks. 7 hari kalender</span>
          </div>
        </div>
        <span class="portal-service-cta">Pilih</span>
      </a>
    </div>
  </div>
</section>
@endsection
