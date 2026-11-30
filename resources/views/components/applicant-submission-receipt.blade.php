@props([
  'title',
  'subtitle',
  'referenceLabel' => 'Nomor Permohonan',
  'reference',
  'statusUrl' => null,
  'details' => [],
])

<section class="receipt-card" aria-labelledby="receiptTitle">
  <div class="lifecycle-header-top" style="margin-bottom: 12px;">
    <div style="display: flex; align-items: center; gap: 12px;">
      <span class="gate-pass-qr" style="width: 44px; height: 44px; margin: 0; padding: 0; display: grid; place-items: center; border-color: var(--c-success-border); background: var(--c-success-bg); color: var(--c-success);">
        <svg width="22" height="22"><use href="#i-check"/></svg>
      </span>
      <div>
        <h1 id="receiptTitle" class="page-title" style="font-size: var(--text-xl);">{{ $title }}</h1>
        <p class="page-subtitle" style="margin-top: 2px;">{{ $subtitle }}</p>
      </div>
    </div>
    <span class="badge-status badge-status--success">Tercatat di Sistem</span>
  </div>

  <div class="receipt-ref-strip">
    <div>
      <span class="gate-pass-code-label">{{ $referenceLabel }}</span>
      <div class="gate-pass-code-value" id="refNumber" style="font-size: 1.375rem;">{{ $reference }}</div>
    </div>
    <div class="receipt-ref-actions">
      <button type="button" class="btn-secondary" id="copyRefBtn" aria-label="Salin nomor surat">
        <svg width="16" height="16"><use href="#i-copy"/></svg>
        <span>Salin Nomor</span>
      </button>
      @if($statusUrl)
        <button type="button" class="btn-secondary" id="copyStatusLinkBtn" data-copy-url="{{ $statusUrl }}">
          <svg width="16" height="16"><use href="#i-link"/></svg>
          <span>Salin Tautan Status</span>
        </button>
      @endif
    </div>
  </div>

  @if(!empty($details))
    <dl class="detail-dl" style="margin-bottom: 18px;">
      @foreach($details as $item)
        <dt>{{ $item['label'] }}</dt>
        <dd>{!! $item['html'] ?? e($item['value'] ?? '-') !!}</dd>
      @endforeach
    </dl>
  @endif

  {{ $slot }}
</section>

@push('scripts')
<script nonce="{{ request()->attributes->get('csp_nonce') }}">
(() => {
  const copyText = async (text, successMsg) => {
    if (!text) return;
    try {
      await navigator.clipboard.writeText(text);
      window.showToast?.(successMsg, 'success');
    } catch {
      window.prompt('Salin teks berikut:', text);
    }
  };

  document.getElementById('copyRefBtn')?.addEventListener('click', () => {
    const ref = document.getElementById('refNumber')?.textContent.trim();
    copyText(ref, 'Nomor permohonan disalin ke clipboard.');
  });

  document.getElementById('copyStatusLinkBtn')?.addEventListener('click', (event) => {
    const url = event.currentTarget.dataset.copyUrl;
    copyText(url, 'Tautan pemantauan status pribadi disalin.');
  });
})();
</script>
@endpush
