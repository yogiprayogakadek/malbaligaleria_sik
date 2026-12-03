<div class="security-gate-list">
  @forelse($gateEvents as $event)
    @php $localTime = $event->occurred_at->copy()->timezone('Asia/Makassar'); @endphp
    <article>
      <div class="security-gate-event">
        <span class="security-gate-status security-gate-status--{{ $event->is_supplemental ? 'supplemental' : ($event->event === 'check_in' ? 'in' : 'out') }}">{{ $event->event_label }}</span>
        @if($event->item_quantity !== null)
          <span>{{ $event->item_quantity }} {{ $event->item_unit }}</span>
        @endif
      </div>
      <div class="security-gate-reference">
        <strong>{{ $event->entity_name ?: 'Nama tenant tidak tersedia' }}</strong>
        <span>{{ $event->display_reference ?: 'Nomor surat tidak tersedia' }}</span>
      </div>
      <div class="security-gate-record">
        <span>Petugas: {{ $event->securityOfficer?->name ?? $event->user?->name ?? 'Tidak tercatat' }}</span>
        <time datetime="{{ $localTime->toIso8601String() }}">{{ $event->is_supplemental ? 'Diunggah ' : '' }}{{ $localTime->format('d M Y, H:i') }} WITA</time>
      </div>
    </article>
  @empty
    <div class="security-gate-empty"><strong>Tidak ada catatan yang ditampilkan</strong><span>Catatan yang disimpan melalui scanner akan muncul di sini.</span></div>
  @endforelse
</div>
