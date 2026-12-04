<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>Invoice Deposit {{ $invoiceNumber }}</title>
  <style>
    @page { margin: 26px 32px 26px; }
    * { box-sizing: border-box; }
    body { margin: 0; color: #0f172a; font-family: DejaVu Sans, sans-serif; font-size: 9.5px; line-height: 1.44; }
    table { width: 100%; border-collapse: collapse; }
    .masthead { border-top: 3px solid #0f172a; border-bottom: 1.5px solid #0f172a; }
    .masthead td { padding: 10px 0; vertical-align: middle; }
    .logo-cell { width: 60px; }
    .logo { display: block; width: 50px; height: auto; }
    .brand-name { display: block; color: #0f172a; font-size: 15px; font-weight: 700; letter-spacing: .04em; }
    .brand-unit { display: block; margin-top: 2px; color: #475569; font-size: 8.5px; }
    .invoice-heading { width: 230px; text-align: right; }
    .invoice-heading span { display: block; color: #2563eb; font-size: 7.5px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; }
    .invoice-heading strong { display: block; margin-top: 2px; color: #0f172a; font-size: 13px; }
    .invoice-heading small { display: block; margin-top: 2px; color: #64748b; font-size: 8px; }
    .title-row { margin: 16px 0 12px; }
    .title-row td { vertical-align: middle; }
    h1 { margin: 0; color: #0f172a; font-size: 20px; line-height: 1.15; }
    .subtitle { margin: 3px 0 0; color: #475569; font-size: 8.8px; }
    .status { display: inline-block; padding: 5px 10px; border: 1px solid #b45309; color: #b45309; background: #fffbeb; font-size: 8px; font-weight: 700; letter-spacing: .05em; }
    .summary { margin-bottom: 14px; border: 1px solid #cbd5e1; }
    .summary td { padding: 12px 14px; vertical-align: middle; }
    .summary .amount-cell { width: 62%; background: #0f172a; color: #ffffff; }
    .summary .due-cell { background: #f8fafc; border-left: 1px solid #cbd5e1; }
    .summary span { display: block; color: #64748b; font-size: 7.8px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; }
    .summary .amount-cell span { color: #cbd5e1; }
    .summary strong { display: block; margin-top: 4px; font-size: 18px; line-height: 1.2; }
    .summary .due-cell strong { color: #0f172a; font-size: 12px; }
    .section-title { margin: 0 0 6px; padding-bottom: 3px; border-bottom: 1px solid #0f172a; color: #0f172a; font-size: 8.5px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; }
    .two-column { margin-bottom: 14px; }
    .two-column > tbody > tr > td { width: 50%; vertical-align: top; }
    .two-column > tbody > tr > td:first-child { padding-right: 7px; }
    .two-column > tbody > tr > td:last-child { padding-left: 7px; }
    .panel { border: 1px solid #cbd5e1; }
    .data td { padding: 6.5px 9px; border-bottom: 1px solid #e2e8f0; vertical-align: top; overflow-wrap: break-word; }
    .data tr:last-child td { border-bottom: 0; }
    .data .label { width: 36%; color: #475569; font-size: 8px; background: #f8fafc; }
    .data .value { color: #0f172a; font-weight: 700; }
    .data .value-address { font-weight: 400; line-height: 1.45; }
    .accounts { margin-bottom: 14px; border: 1px solid #cbd5e1; }
    .accounts th { padding: 7px 9px; background: #f1f5f9; color: #0f172a; font-size: 8px; text-align: left; border-bottom: 1px solid #cbd5e1; }
    .accounts td { padding: 8px 9px; border-top: 1px solid #e2e8f0; vertical-align: top; }
    .accounts td strong { display: block; color: #0f172a; }
    .instruction { margin-bottom: 14px; padding: 9px 12px; border: 1px solid #cbd5e1; background: #f8fafc; }
    .instruction strong { display: block; margin-bottom: 3px; color: #0f172a; }
    .instruction p { margin: 0; color: #334155; white-space: pre-line; }
    .authorization { page-break-inside: avoid; border: 1px solid #cbd5e1; }
    .authorization td { padding: 11px 13px; vertical-align: middle; }
    .authorization-copy { background: #f8fafc; border-right: 1px solid #cbd5e1; }
    .authorization-copy strong { display: block; color: #0f172a; font-size: 9.5px; }
    .authorization-copy p { margin: 4px 0 0; color: #475569; font-size: 8px; line-height: 1.5; }
    .signature-cell { width: 225px; text-align: center; }
    .signature-label { display: block; color: #475569; font-size: 8px; }
    .signature-image { display: block; max-width: 116px; max-height: 66px; margin: 6px auto 5px; }
    .signature-image.qr { width: 76px; height: 76px; max-height: 76px; }
    .issuer-name { display: block; padding-top: 4px; border-top: 1px solid #475569; color: #0f172a; font-size: 9px; font-weight: 700; }
    .issuer-title { display: block; margin-top: 2px; color: #64748b; font-size: 8px; }
    .document-id { display: block; margin-top: 4px; color: #64748b; font-size: 6.5px; word-break: break-all; }
    .footer { position: fixed; right: 0; bottom: 0; left: 0; border-top: 1px solid #cbd5e1; padding-top: 6px; color: #64748b; font-size: 7px; }
    .footer td:last-child { text-align: right; }
  </style>
</head>
<body>
  <table class="masthead">
    <tr>
      <td class="logo-cell"><img class="logo" src="{{ $logoDataUri }}" alt=""></td>
      <td class="brand"><span class="brand-name">MAL BALI GALERIA</span><span class="brand-unit">Portal Administrasi Perizinan &middot; Finance Department</span></td>
      <td class="invoice-heading"><span>Nomor Invoice</span><strong>{{ $invoiceNumber }}</strong><small>Terbit {{ $issuedAt->locale('id')->translatedFormat('d F Y') }}</small></td>
    </tr>
  </table>

  <table class="title-row">
    <tr><td><h1>Invoice Security Deposit</h1><p class="subtitle">Tagihan deposit pekerjaan berdasarkan surat izin yang telah ditinjau.</p></td><td style="text-align:right"><span class="status">MENUNGGU PEMBAYARAN</span></td></tr>
  </table>

  <table class="summary">
    <tr>
      <td class="amount-cell"><span>Jumlah Yang Harus Dibayar</span><strong>Rp {{ number_format((float) $permit->deposit_amount, 0, ',', '.') }}</strong></td>
      <td class="due-cell"><span>Jatuh Tempo</span><strong>{{ \Carbon\Carbon::parse($dueDate)->locale('id')->translatedFormat('d F Y') }}</strong></td>
    </tr>
  </table>

  @php
    $resolvedRecipientName = $recipientName ?? $permit->resolvedDepositInvoiceRecipientName();
    $resolvedRecipientAddress = $recipientAddress ?? $permit->deposit_invoice_recipient_address;
  @endphp

  <table class="two-column">
    <tr>
      <td>
        <p class="section-title">Ditagihkan kepada</p>
        <div class="panel"><table class="data">
          <tr><td class="label">Nama penerima</td><td class="value">{{ $resolvedRecipientName }}</td></tr>
          @if(filled($resolvedRecipientAddress))
            <tr><td class="label">Alamat penagihan</td><td class="value value-address">{!! nl2br(e($resolvedRecipientAddress)) !!}</td></tr>
          @endif
          <tr><td class="label">Referensi izin</td><td class="value">{{ $permit->permit_number }}</td></tr>
        </table></div>
      </td>
      <td>
        <p class="section-title">Rincian pekerjaan</p>
        <div class="panel"><table class="data">
          <tr><td class="label">Pekerjaan</td><td class="value">{{ $permit->work_type }}</td></tr>
          @if($permit->other_work_type_label)
            <tr><td class="label">Rincian Pekerjaan</td><td class="value">{{ $permit->other_work_type_label }}</td></tr>
          @endif
          <tr><td class="label">Lokasi</td><td class="value">{{ $permit->work_location }}</td></tr>
          <tr><td class="label">Periode</td><td class="value">{{ $permit->start_date->locale('id')->translatedFormat('d M Y') }} sampai {{ $permit->end_date->locale('id')->translatedFormat('d M Y') }}</td></tr>
        </table></div>
      </td>
    </tr>
  </table>

  <p class="section-title">Rekening pembayaran</p>
  <table class="accounts">
    <thead><tr><th>Bank</th><th>Nomor rekening</th><th>Nama pemilik rekening</th></tr></thead>
    <tbody>
      @foreach($accounts as $account)
        <tr><td><strong>{{ $account->bank_name }}</strong></td><td><strong>{{ $account->account_number }}</strong></td><td><strong>{{ $account->account_holder }}</strong></td></tr>
      @endforeach
    </tbody>
  </table>

  @if($setting->payment_instructions)
    <div class="instruction"><strong>Instruksi pembayaran</strong><p>{{ $setting->payment_instructions }}</p></div>
  @endif

  <table class="authorization">
    <tr>
      <td class="authorization-copy">
        <strong>Pengesahan penerbit</strong>
        <p>Cantumkan nomor invoice pada keterangan pembayaran. Setelah Finance memverifikasi pembayaran, surat izin terbit jika Engineering menyetujui permohonan.</p>
        @if($signatureMethod === 'barcode')<p>Pindai QR untuk memeriksa identitas penerbit dan keutuhan file invoice.</p>@endif
      </td>
      <td class="signature-cell">
        <span class="signature-label">Diterbitkan oleh</span>
        <img class="signature-image {{ $signatureMethod === 'barcode' ? 'qr' : '' }}" src="{{ $signatureDataUri }}" alt="">
        <span class="issuer-name">{{ $issuerName }}</span>
        <span class="issuer-title">{{ $issuerTitle }}</span>
        @if($signatureMethod === 'barcode')<span class="document-id">ID {{ $documentId }}</span>@endif
      </td>
    </tr>
  </table>

  <table class="footer"><tr><td>{{ $invoiceNumber }}</td><td>Dokumen dibuat secara elektronik pada {{ $issuedAt->format('d-m-Y H:i') }} WITA</td></tr></table>
</body>
</html>
