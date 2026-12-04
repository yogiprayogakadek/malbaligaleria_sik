@props([
  'closeClass' => 'btn-secondary',
  'errorMessage' => 'Dokumen identitas tidak dapat dibuka. Muat ulang daftar surat untuk mencoba lagi.',
])

<dialog class="identity-preview-dialog" id="identityPreviewDialog" aria-labelledby="identityPreviewTitle" data-error-message="{{ $errorMessage }}">
  <h2 id="identityPreviewTitle">Dokumen identitas pemohon</h2>
  <p class="identity-preview-note" id="identityPreviewStatus" role="status"></p>
  <img id="identityPreviewImage" alt="Foto KTP atau SIM pemohon dengan watermark Security" referrerpolicy="no-referrer" hidden>
  <form method="dialog">
    <button class="{{ $closeClass }}" type="submit" autofocus>Tutup</button>
  </form>
</dialog>
