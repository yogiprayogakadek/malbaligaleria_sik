@extends('layouts.portal')

@section('title', 'Mal Bali Galeria : Beranda Portal Izin')
@section('page-title', 'Beranda')

@section('content')
<section class="view active" id="view-home" aria-labelledby="home-title">
  <div class="page-wrap">
    <div class="page-header">
      <div>
        <h1 id="home-title" class="page-title">Layanan Perizinan Mal Bali Galeria</h1>
        <p class="page-subtitle">Ajukan izin keluar masuk barang, pekerjaan teknis kontraktor, dan kegiatan event secara terstruktur tanpa dokumen cetak.</p>
      </div>
      <div class="page-actions">
        <a href="{{ route('portal.help') }}" class="btn-secondary">
          <svg width="16" height="16"><use href="#i-help"/></svg>
          <span>Panduan Perizinan</span>
        </a>
      </div>
    </div>

    <div class="portal-hero-workspace">
      <div class="portal-service-list" aria-label="Pilih layanan perizinan">
        <a href="{{ route('loading.create') }}" class="portal-service-row">
          <span class="portal-service-icon" aria-hidden="true">
            <svg width="22" height="22"><use href="#i-box"/></svg>
          </span>
          <div class="portal-service-body">
            <h3>Loading &amp; Unloading Barang</h3>
            <p>Pengajuan keluar atau masuk barang, material, dan logistik toko melalui area loading dock.</p>
            <div class="portal-service-meta">
              <span class="portal-service-chip">Durasi: maks. 3 hari</span>
              <span class="portal-service-chip">Jam: 22.00 - 10.00 WITA</span>
              <span class="portal-service-chip">Pemeriksa: TR</span>
            </div>
          </div>
          <span class="portal-service-cta">Ajukan izin</span>
        </a>

        <a href="{{ route('work-permits.create') }}" class="portal-service-row">
          <span class="portal-service-icon" aria-hidden="true">
            <svg width="22" height="22"><use href="#i-wrench"/></svg>
          </span>
          <div class="portal-service-body">
            <h3>Surat Izin Kerja (SIK)</h3>
            <p>Renovasi, perawatan unit, instalasi jaringan, pembersihan umum, dan aktivitas kontraktor vendor.</p>
            <div class="portal-service-meta">
              <span class="portal-service-chip">Durasi: maks. 7 hari</span>
              <span class="portal-service-chip">Lampiran: KTP / SIM</span>
              <span class="portal-service-chip">Pemeriksa: TR / Engineering</span>
            </div>
          </div>
          <span class="portal-service-cta">Ajukan izin</span>
        </a>

        <a href="{{ route('event-permits.create') }}" class="portal-service-row">
          <span class="portal-service-icon" aria-hidden="true">
            <svg width="22" height="22"><use href="#i-calendar"/></svg>
          </span>
          <div class="portal-service-body">
            <h3>Surat Izin Event</h3>
            <p>Kegiatan pameran tenant, Event Organizer, instalasi dekorasi, dan aktivitas promosi di area mal.</p>
            <div class="portal-service-meta">
              <span class="portal-service-chip">Durasi: maks. 7 hari</span>
              <span class="portal-service-chip">Opsi loading terintegrasi</span>
              <span class="portal-service-chip">Pemeriksa: EP</span>
            </div>
          </div>
          <span class="portal-service-cta">Ajukan izin</span>
        </a>
      </div>

      <aside class="portal-quick-tracker" aria-labelledby="quickTrackerTitle">
        <div>
          <h2 id="quickTrackerTitle">Lacak Status &amp; Unduh Surat</h2>
          <p>Sudah memiliki nomor surat? Verifikasi dengan nomor HP penanggung jawab untuk melihat progres dan kartu pas QR.</p>
        </div>

        <form action="{{ route('portal.track') }}" method="GET" style="display: flex; flex-direction: column; gap: 12px;">
          <div class="pf" style="margin: 0;">
            <label for="homeTrackPermit">Nomor Surat</label>
            <input id="homeTrackPermit" name="permit_number" type="text" placeholder="Contoh: MBG/SIK/XI/0001" maxlength="40" required>
          </div>
          <div class="pf" style="margin: 0;">
            <label for="homeTrackPhone">Nomor WhatsApp PIC</label>
            <input id="homeTrackPhone" name="phone" type="tel" placeholder="081234567890" maxlength="20" required>
          </div>
          <button type="submit" class="btn-primary" style="width: 100%;">
            <svg width="16" height="16"><use href="#i-search"/></svg>
            <span>Periksa Status Izin</span>
          </button>
        </form>

        <div style="display: flex; align-items: center; gap: 8px; padding-top: 10px; border-top: 1px solid var(--c-border); font-size: var(--text-xs); color: var(--c-text-2);">
          <svg width="15" height="15" style="flex: none; color: var(--c-success);"><use href="#i-shield-check"/></svg>
          <span>Persetujuan, revisi, dan invoice deposit dipantau secara langsung.</span>
        </div>
      </aside>
    </div>
  </div>
</section>
@endsection
