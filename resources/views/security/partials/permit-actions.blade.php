@if($permit->usage_status === 'today')
  <a href="{{ route('scanner.index', ['token' => $permit->scan_token]) }}" class="btn-dt-action btn-dt-action--primary">Verifikasi</a>
@elseif($permit->can_add_inbound_photo)
  <a href="{{ route('scanner.index', ['token' => $permit->scan_token]) }}" class="btn-dt-action btn-dt-action--primary">Buka Scanner untuk Tambah Foto</a>
@endif
@if($permit->identity_preview_url)
  <button type="button" class="btn-dt-action btn-dt-action--view" data-identity-preview-url="{{ $permit->identity_preview_url }}" aria-haspopup="dialog" aria-controls="identityPreviewDialog">Lihat KTP/SIM</button>
@endif
<a href="{{ $permit->permit_type === 'loading' ? route('security.permits.loading.letter', $permit->id) : route('security.permits.work.letter', $permit->id) }}" class="btn-dt-action btn-dt-action--view">Unduh surat</a>
@unless($permit->identity_preview_url)
  <span class="identity-preview-note">Dokumen identitas tidak tersedia</span>
@endunless
