@props([
  'permit',
  'qrToken',
  'previewUrl',
  'downloadUrl' => null,
  'scheduleText' => null,
  'inactiveLabel' => null,
])

@php
  $qrSvg = $inactiveLabel ? null : \SimpleSoftwareIO\QrCode\Facades\QrCode::format('svg')->size(132)->margin(1)
    ->generate(route('scanner.verify', ['token' => $qrToken]));
@endphp

<aside class="gate-pass-card" aria-label="Kartu Pas Izin Digital">
  <div class="gate-pass-banner">
    <strong>{{ $inactiveLabel ?? 'DISETUJUI & AKTIF' }}</strong>
    <svg width="18" height="18" aria-hidden="true"><use href="#i-shield-check"/></svg>
  </div>

  @if($permit->letter_code)
    <div class="gate-pass-code-box">
      <span class="gate-pass-code-label">Kode Surat Resmi</span>
      <span class="gate-pass-code-value">{{ $permit->formatted_letter_code }}</span>
    </div>
  @endif

  @if($qrSvg)
    <div class="gate-pass-qr" aria-label="QR Code Verifikasi Pos Security">
      {!! $qrSvg !!}
    </div>
    <p style="margin: 8px 0 14px; font-size: var(--text-xs); color: var(--c-text-2); text-align: center;">
      Tunjukkan QR atau Kode Surat ini kepada petugas Security di pos masuk.
    </p>
  @endif

  <dl class="detail-dl">
    <dt>Nomor Surat</dt><dd><code>{{ $permit->permit_number }}</code></dd>
    <dt>Berlaku</dt><dd>{{ $permit->start_date->format('d M Y') }} s.d. {{ $permit->end_date->format('d M Y') }}</dd>
    @if($scheduleText)
      <dt>Jam Izin</dt><dd>{{ $scheduleText }}</dd>
    @endif
  </dl>

  <div class="gate-pass-actions">
    <a href="{{ $previewUrl }}" class="btn-primary">
      <svg width="16" height="16"><use href="#i-eye"/></svg>
      <span>Lihat Surat Resmi</span>
    </a>
    @if($downloadUrl)
      <a href="{{ $downloadUrl }}" class="btn-secondary" download>
        <svg width="16" height="16"><use href="#i-download"/></svg>
        <span>Unduh Surat</span>
      </a>
    @endif
  </div>
</aside>
