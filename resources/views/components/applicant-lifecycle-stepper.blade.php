@props([
  'type' => 'loading',
  'permit',
])

@php
  $isRevoked = (bool) $permit->revoked_at;
  $status = $permit->status;

  if ($type === 'loading') {
    $step1State = 'is-done';
    $step2State = match (true) {
      $isRevoked => 'is-danger',
      $status === 'approved' => 'is-done',
      $status === 'rejected' => 'is-danger',
      $status === 'revision_required' => 'is-danger',
      default => 'is-active',
    };
    $step3State = match (true) {
      $isRevoked => 'is-danger',
      $status === 'approved' => 'is-done',
      $status === 'rejected' => 'is-danger',
      default => '',
    };
    $step4State = match (true) {
      $isRevoked => 'is-danger',
      $status === 'approved' => 'is-active',
      default => '',
    };

    $steps = [
      ['label' => 'Diajukan', 'sub' => $permit->created_at?->format('d M, H:i') ?? '-', 'state' => $step1State],
      ['label' => 'Pemeriksaan TR', 'sub' => $status === 'revision_required' ? 'Perlu perbaikan' : ($status === 'pending' ? 'Sedang ditinjau' : ($status === 'rejected' ? 'Ditolak' : 'Selesai')), 'state' => $step2State],
      ['label' => 'Penerbitan Surat', 'sub' => $status === 'approved' ? 'Surat & QR terbit' : ($isRevoked ? 'Dicabut' : 'Menunggu persetujuan'), 'state' => $step3State],
      ['label' => 'Siap di Pos Security', 'sub' => $status === 'approved' && !$isRevoked ? 'Aktif digunakan' : ($isRevoked ? 'Nonaktif' : 'Belum aktif'), 'state' => $step4State],
    ];
  } elseif ($type === 'event') {
    $isDoneOrApproved = $status === 'approved';
    $steps = [
      ['label' => 'Diajukan', 'sub' => $permit->created_at?->format('d M, H:i') ?? '-', 'state' => 'is-done'],
      ['label' => 'Pemeriksaan EP', 'sub' => $status === 'revision_required' ? 'Perlu perbaikan' : ($status === 'rejected' ? 'Ditolak' : ($isDoneOrApproved ? 'Disetujui EP' : 'Sedang ditinjau')), 'state' => $isRevoked || $status === 'rejected' || $status === 'revision_required' ? 'is-danger' : ($isDoneOrApproved ? 'is-done' : 'is-active')],
      ['label' => 'Penerbitan Surat', 'sub' => $isDoneOrApproved ? 'Surat & QR terbit' : 'Menunggu persetujuan', 'state' => $isRevoked ? 'is-danger' : ($isDoneOrApproved ? 'is-done' : '')],
      ['label' => 'Siap di Pos Security', 'sub' => $isDoneOrApproved && !$isRevoked ? 'Aktif digunakan' : ($isRevoked ? 'Nonaktif' : 'Belum aktif'), 'state' => $isRevoked ? 'is-danger' : ($isDoneOrApproved ? 'is-active' : '')],
    ];
  } else {
    $isMep = $permit->assigned_division === 'MEP';
    $divisionName = $isMep ? 'Engineering' : ($permit->assigned_division ?: 'TR');
    $needsDepositFlow = $isMep && (bool) $permit->deposit_required;
    $isIssued = in_array($status, ['approved', 'completed', 'refund_processing', 'refunded'], true);

    $reviewPassed = $isIssued || in_array($status, ['awaiting_invoice', 'awaiting_payment', 'payment_review', 'payment_revision'], true);
    $paymentPassed = $isIssued;

    $step2State = match (true) {
      $status === 'rejected' || $status === 'revision_required' => 'is-danger',
      $reviewPassed => 'is-done',
      default => 'is-active',
    };

    $step3Label = $needsDepositFlow ? 'Deposit & Invoice Finance' : 'Peninjauan Akhir';
    $step3Sub = match (true) {
      $status === 'awaiting_invoice' => 'Menunggu invoice Finance',
      $status === 'awaiting_payment' => 'Menunggu bukti bayar',
      $status === 'payment_revision' => 'Upload ulang bukti bayar',
      $status === 'payment_review' => 'Verifikasi bukti bayar',
      $isIssued && $needsDepositFlow => 'Deposit terverifikasi',
      $isIssued => 'Tanpa security deposit',
      $status === 'rejected' => 'Tidak dilanjutkan',
      default => 'Menunggu pemeriksaan',
    };
    $step3State = match (true) {
      $status === 'payment_revision' => 'is-danger',
      $paymentPassed => 'is-done',
      in_array($status, ['awaiting_invoice', 'awaiting_payment', 'payment_review'], true) => 'is-active',
      default => '',
    };

    $step4State = match (true) {
      $isRevoked => 'is-danger',
      $isIssued => 'is-active',
      default => '',
    };

    $steps = [
      ['label' => 'Diajukan', 'sub' => $permit->created_at?->format('d M, H:i') ?? '-', 'state' => 'is-done'],
      ['label' => 'Pemeriksaan ' . $divisionName, 'sub' => $reviewPassed ? 'Lolos pemeriksaan' : ($status === 'revision_required' ? 'Perlu perbaikan' : ($status === 'rejected' ? 'Ditolak' : 'Sedang ditinjau')), 'state' => $step2State],
      ['label' => $step3Label, 'sub' => $step3Sub, 'state' => $step3State],
      ['label' => 'Surat Izin Terbit', 'sub' => $isRevoked ? 'Dicabut' : ($isIssued ? 'Siap di Pos Security' : 'Menunggu tahap sebelumnya'), 'state' => $step4State],
    ];
  }
@endphp

<section class="lifecycle-header-card" aria-label="Progres status permohonan">
  <div class="lifecycle-header-top">
    <div>
      <span class="triage-card-label">Tahapan Persetujuan</span>
      <h2 style="margin: 4px 0 0; font-size: var(--text-lg);">{{ $permit->status_label }}</h2>
    </div>
    <span class="badge-status badge-status--{{ $isRevoked ? 'revoked' : $status }}">{{ $permit->status_label }}</span>
  </div>

  <ol class="lifecycle-stepper">
    @foreach($steps as $index => $step)
      <li class="lifecycle-step {{ $step['state'] }}">
        <span class="lifecycle-step-dot" aria-hidden="true">
          @if($step['state'] === 'is-done')
            <svg width="14" height="14"><use href="#i-check"/></svg>
          @elseif($step['state'] === 'is-danger')
            <svg width="14" height="14"><use href="#i-info"/></svg>
          @else
            {{ $index + 1 }}
          @endif
        </span>
        <span class="lifecycle-step-copy">
          <strong>{{ $step['label'] }}</strong>
          <span>{{ $step['sub'] }}</span>
        </span>
      </li>
    @endforeach
  </ol>
</section>
