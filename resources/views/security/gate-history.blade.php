@extends('layouts.validator')

@section('title', 'Riwayat Pencatatan di Pos : Mal Bali Galeria')
@section('page-title', 'Riwayat Pencatatan di Pos')

@section('content')
<div class="page-wrap security-dashboard-page">
  <div class="page-header">
    <div>
      <h1 class="page-title">Riwayat Pencatatan di Pos</h1>
      <p class="page-subtitle">Cari catatan barang masuk, barang keluar, atau foto masuk pelengkap.</p>
    </div>
    <a href="{{ route('security.index') }}" class="btn-secondary">Kembali ke daftar surat</a>
  </div>

  <section class="security-gate-panel" aria-labelledby="gateHistoryResultsHeading">
    <div class="security-permit-heading">
      <div><h2 id="gateHistoryResultsHeading">Catatan gerbang</h2><p>{{ $gateEvents->total() }} catatan ditemukan</p></div>
      <form action="{{ route('security.gate-history') }}" method="GET" class="security-permit-filters">
        <div class="security-filter-fields security-history-search">
          <label><span>Cari catatan</span><input name="q" type="search" maxlength="100" value="{{ $query }}" placeholder="Nomor surat atau nama tenant"></label>
        </div>
        <div class="security-filter-actions">
          <button type="submit" class="btn-dt-action btn-dt-action--primary">Cari</button>
          @if($query !== '')<a href="{{ route('security.gate-history') }}" class="btn-dt-action btn-dt-action--view">Atur ulang</a>@endif
        </div>
      </form>
    </div>
    @if($gateEvents->isEmpty() && $query !== '')
      <x-data-table-empty icon="search" title="Catatan tidak ditemukan" message="Periksa nomor surat atau nama tenant, lalu coba lagi." />
    @else
      @include('security.partials.gate-events')
    @endif
    @if($gateEvents->isNotEmpty())
      @include('security.partials.pagination', ['paginator' => $gateEvents, 'itemLabel' => 'catatan'])
    @endif
  </section>
</div>
@endsection
