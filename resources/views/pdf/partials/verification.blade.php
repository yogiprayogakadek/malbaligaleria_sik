<table class="verification">
  <tr>
    <td class="verification-qr-col">
      <div class="qr-mark"><img class="qr-image" src="{{ $qrDataUri }}" alt="QR verifikasi"><span class="qr-logo"><img src="{{ $logoDataUri }}" alt=""></span></div>
      <div class="qr-copy">
        <strong>Verifikasi Pos Security</strong><br>
        Pindai untuk memverifikasi dokumen dan masa berlaku.<br>
        <span class="qr-doc-id-label">ID dokumen:</span>
        <span class="qr-doc-id-value">{{ $permit->official_document_id }}</span>
      </div>
    </td>
    <td class="signature">
      <div class="signature-date">Kuta, {{ ($permit->reviewed_at ?? now())->copy()->locale('id')->translatedFormat('d F Y') }}</div>
      <div class="validator-qr-mark"><img class="validator-qr-image" src="{{ $validatorQrDataUri }}" alt="QR validator"><span class="validator-qr-logo"><img src="{{ $logoDataUri }}" alt=""></span></div>
      <div class="signature-name">{{ $permit->official_approved_by_name ?? $permit->reviewer?->name ?? 'Validator '.$divisionLabel }}</div>
      <div class="signature-line">Divisi {{ $divisionLabel }}</div>
      <div class="signature-role">Mal Bali Galeria &middot; Pengesahan Digital</div>
    </td>
  </tr>
</table>
