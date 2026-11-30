@props(['active' => 'loading'])

<nav class="permit-type-switcher" aria-label="Pilih jenis pengajuan izin">
  <a href="{{ route('loading.create') }}" class="permit-type-tab {{ $active === 'loading' ? 'is-active' : '' }}" @if($active === 'loading') aria-current="page" @endif>
    <svg width="16" height="16" aria-hidden="true"><use href="#i-box"/></svg>
    <span>Loading Barang</span>
  </a>
  <a href="{{ route('work-permits.create') }}" class="permit-type-tab {{ $active === 'work' ? 'is-active' : '' }}" @if($active === 'work') aria-current="page" @endif>
    <svg width="16" height="16" aria-hidden="true"><use href="#i-wrench"/></svg>
    <span>Izin Kerja</span>
  </a>
  <a href="{{ route('event-permits.create') }}" class="permit-type-tab {{ $active === 'event' ? 'is-active' : '' }}" @if($active === 'event') aria-current="page" @endif>
    <svg width="16" height="16" aria-hidden="true"><use href="#i-calendar"/></svg>
    <span>Izin Event</span>
  </a>
</nav>
