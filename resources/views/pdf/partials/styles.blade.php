<style>
  @page { margin: 12mm 14mm; }
  * { box-sizing: border-box; }
  body {
    margin: 0;
    color: #0f172a;
    font-family: 'DejaVu Sans', sans-serif;
    font-size: 8.5pt;
    line-height: 1.4;
  }

  .watermark {
    position: fixed;
    top: 78mm;
    left: 13mm;
    z-index: -10;
    width: 154mm; opacity: .05;
  }

  /* Swiss Architectural Masthead */
  .header {
    width: 100%;
    border-collapse: collapse;
    border-top: 3px solid #0f172a;
    border-bottom: 1.5px solid #0f172a;
  }
  .header td {
    padding: 8px 0 9px;
    vertical-align: middle;
  }
  .header-logo { width: 52px; display: block; }
  .brand-cell { padding-left: 8px !important; text-align: left; }
  .brand-name {
    margin: 0;
    color: #0f172a;
    font-family: 'DejaVu Sans', sans-serif;
    font-size: 13pt;
    font-weight: 700;
    letter-spacing: 0.04em;
  }
  .brand-address {
    margin-top: 2px;
    color: #475569;
    font-size: 7.2pt;
  }

  .document-meta {
    text-align: right;
    vertical-align: middle;
  }
  .document-kind {
    color: #2563eb;
    font-size: 7.2pt;
    font-weight: 700;
    letter-spacing: 0.06em;
    text-transform: uppercase;
  }
  .document-number {
    margin-top: 2px;
    color: #0f172a;
    font-size: 8.6pt;
    font-weight: 700;
    word-wrap: break-word;
  }
  .document-code {
    display: inline-block;
    margin-top: 5px;
    padding: 3px 8px;
    border: 1px solid #0f172a;
    background: #0f172a;
    color: #ffffff;
    font-size: 8.5pt;
    font-weight: 700;
    letter-spacing: .08em;
  }

  /* Document Title Block */
  .doc-title-band {
    margin: 10px 0 8px;
  }
  .title {
    margin: 0;
    color: #0f172a;
    font-family: 'DejaVu Sans', sans-serif;
    font-size: 13.5pt;
    font-weight: 700;
    letter-spacing: 0.02em;
    text-align: left;
  }
  .subtitle {
    margin: 2px 0 0;
    color: #475569;
    font-size: 8pt;
    text-align: left;
  }

  /* Two-Column Status & Validity Grid */
  .status-validity-grid {
    width: 100%;
    table-layout: fixed;
    border-collapse: collapse;
    margin-bottom: 10px;
    border: 1px solid #cbd5e1;
  }
  .status-validity-grid td {
    padding: 7px 10px;
    vertical-align: top;
    border: 1px solid #cbd5e1;
  }
  .status-cell {
    width: 44%;
    background: #f0fdf4;
    border-top: 2.5px solid #15803d !important;
  }
  .validity-cell {
    width: 56%;
    background: #f8fafc;
    border-top: 2.5px solid #2563eb !important;
  }
  .band-label {
    display: block;
    font-size: 6.8pt;
    font-weight: 700;
    letter-spacing: 0.06em;
    text-transform: uppercase;
    color: #475569;
    margin-bottom: 2px;
  }
  .approval {
    margin: 0;
    padding: 0;
    border: 0;
    color: #166534;
    font-size: 7.6pt;
    font-weight: 700;
  }
  .validity {
    margin: 0;
    padding: 0;
    border: 0;
    background: transparent;
    color: #0f172a;
    font-size: 7.8pt;
  }

  .intro {
    margin: 0 0 8px;
    color: #334155;
    font-size: 8pt;
  }

  /* Section Headings & Structured Tables */
  .section-title {
    margin: 10px 0 4px;
    padding-bottom: 3px;
    border-bottom: 1px solid #0f172a;
    color: #0f172a;
    font-family: 'DejaVu Sans', sans-serif;
    font-size: 8pt;
    font-weight: 700;
    letter-spacing: 0.06em;
    text-transform: uppercase;
  }

  .detail-table, .worker-table {
    width: 100%;
    border-collapse: collapse;
    margin-bottom: 8px;
  }
  .detail-table th,
  .detail-table td,
  .worker-table th,
  .worker-table td {
    padding: 4.5px 8px;
    border: 1px solid #cbd5e1;
    vertical-align: top;
  }
  .detail-table th {
    width: 31%;
    background: #f8fafc;
    color: #334155;
    font-family: 'DejaVu Sans', sans-serif !important;
    font-weight: 700;
    text-align: left;
  }
  .detail-table td {
    color: #0f172a;
    overflow-wrap: break-word;
  }

  .worker-table thead th {
    background: #f1f5f9;
    color: #0f172a;
    font-family: 'DejaVu Sans', sans-serif;
    font-size: 7.5pt;
    font-weight: 700;
    text-align: left;
  }
  .worker-table .number { width: 8%; text-align: center; }
  .worker-table .identity { width: 32%; }

  /* Provisions / Notes Box */
  .notes {
    margin-top: 7px;
    padding: 7px 10px;
    border: 1px solid #cbd5e1;
    background: #f8fafc;
    color: #334155;
    font-size: 7.4pt;
    line-height: 1.45;
  }
  .closing {
    margin: 8px 0 0;
    color: #475569;
    font-size: 7.5pt;
  }

  /* Dual QR Verification Block */
  .verification {
    width: 100%;
    margin-top: 14px;
    border-collapse: collapse;
    border: 1px solid #cbd5e1;
    page-break-inside: avoid;
  }
  .verification td {
    width: 50%;
    padding: 11px 14px;
    vertical-align: top;
    text-align: center;
    border: 1px solid #cbd5e1;
  }
  .verification-qr-col {
    background: #f8fafc;
  }

  .qr-mark { position: relative; display: block; width: 90px; height: 90px; margin: 0 auto; }
  .qr-image { position: absolute; top: 0; left: 0; display: block; width: 90px; height: 90px; }
  .qr-logo { position: absolute; top: 26px; left: 26px; display: block; width: 38px; height: 38px; border-radius: 50%; background: #ffffff; }
  .qr-logo img { display: block; width: 32px; height: 24px; margin: 7px 3px 0; }
  .qr-copy { width: auto; margin-top: 6px; color: #475569; font-size: 6.8pt; line-height: 1.38; text-align: center; }
  .qr-copy strong { color: #0f172a; font-size: 7.5pt; }
  .qr-doc-id-label { display: inline-block; margin-top: 3px; color: #64748b; font-size: 6.4pt; }
  .qr-doc-id-value { display: block; font-size: 6.4pt; color: #334155; word-break: break-all; }

  .signature {
    text-align: center;
    background: #ffffff;
  }
  .signature-date { margin: 0 0 6px; color: #475569; font-size: 7.4pt; }
  .validator-qr-mark { position: relative; display: block; width: 72px; height: 72px; margin: 0 auto; }
  .validator-qr-image { position: absolute; top: 0; left: 0; display: block; width: 72px; height: 72px; }
  .validator-qr-logo { position: absolute; top: 22px; left: 22px; display: block; width: 28px; height: 28px; border-radius: 50%; background: #ffffff; }
  .validator-qr-logo img { display: block; width: 24px; height: 18px; margin: 5px 2px 0; }
  .signature-name { margin-top: 6px; color: #0f172a; font-size: 7.8pt; font-weight: 700; }
  .signature-line {
    width: 82%;
    margin: 4px auto 0;
    border-top: 1px solid #475569;
    padding-top: 4px;
    color: #0f172a;
    font-size: 7.4pt;
    font-weight: 700;
  }
  .signature-role { margin-top: 1px; color: #64748b; font-size: 6.9pt; }

  .work-document { font-size: 8.1pt; }
  .work-document .detail-table th,
  .work-document .detail-table td,
  .work-document .worker-table th,
  .work-document .worker-table td { padding-top: 3.5px; padding-bottom: 3.5px; }
</style>
