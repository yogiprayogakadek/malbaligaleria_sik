@extends(Auth::user()->isAdmin() ? 'layouts.admin' : 'layouts.validator')

@section('title', $permit->permit_number . ' : ' . $permit->permit_title)
@section('page-title', 'Detail ' . $permit->permit_title)

@php
  $workspaceDivision = $activeValidatorDivision ?? Auth::user()->division;
  $isFinance = Auth::user()->isValidator() && $workspaceDivision === 'FIN';
  $isMep = Auth::user()->isValidator() && $workspaceDivision === 'MEP';
  $isTr = Auth::user()->isValidator() && $workspaceDivision === 'TR';
  $isEp = Auth::user()->isValidator() && $workspaceDivision === 'EP';
  $isSecretary = Auth::user()->isSecretary();
  $canRevoke = !$isSecretary && !$isFinance && (Auth::user()->isAdmin() || (Auth::user()->isValidator() && $workspaceDivision === $permit->assigned_division && Auth::user()->canValidateDivision($permit->assigned_division)));
  $backUrl = Auth::user()->isAdmin() ? route('admin.dashboard') : ($isSecretary ? route('secretary.index', ['status' => 'work']) : ($isFinance ? route('finance.index') : ($isTr ? route('tr.work-permits.index') : ($isEp ? route('ep.index') : route('mep.index')))));
  $backLabel = Auth::user()->isAdmin() ? 'Dashboard Admin' : ($isSecretary ? 'Dashboard Secretary' : ($isFinance ? 'Dashboard Finance' : ($isTr ? 'Izin Kerja TR' : ($isEp ? 'Dashboard EP' : 'Dashboard Engineering'))));
  $divisionDisplay = $permit->assigned_division === 'MEP' ? 'Engineering' : $permit->assigned_division;
  $isApprovedOrBeyond = !$permit->revoked_at && in_array($permit->status, ['approved', 'completed', 'refund_processing', 'refunded'], true);
  $isDepositStage = in_array($permit->status, ['awaiting_invoice', 'awaiting_payment', 'payment_review', 'payment_revision'], true);
@endphp

@section('content')
<div class="page-wrap">
  <div class="page-header">
    <div>
      <nav class="page-breadcrumb" aria-label="Breadcrumb">
        <a href="{{ $backUrl }}">{{ $backLabel }}</a>
        <svg width="14" height="14" aria-hidden="true"><use href="#i-chevron-right"/></svg>
        <span>{{ $permit->permit_title }}</span>
      </nav>
      <div style="display:flex; flex-wrap:wrap; align-items:center; gap:10px;">
        <h1 class="page-title mono-code">{{ $permit->permit_number }}</h1>
        <span class="badge-status badge-status--{{ $permit->revoked_at ? 'revoked' : $permit->status }}">{{ $permit->status_label }}</span>
      </div>
      <p class="page-subtitle">Diajukan {{ $permit->created_at->format('d M Y, H:i') }} WITA &middot; Divisi {{ $divisionDisplay }}</p>
    </div>
    <div class="page-actions">
      @if($nextPermit)
        <a href="{{ route('staff.work-permits.show', Auth::user()->workPermitRouteParameters($nextPermit)) }}" class="btn-secondary">Permohonan berikutnya<svg aria-hidden="true"><use href="#i-arrow-right"/></svg></a>
      @endif
      @if(!$isFinance && $isApprovedOrBeyond)
        <x-permit-letter-link :href="route('staff.work-permits.letter.preview', $permit->public_token)" />
      @endif
      <a href="{{ $backUrl }}" class="validator-back-link"><svg aria-hidden="true"><use href="#i-arrow-left"/></svg>Kembali</a>
    </div>
  </div>

  @if(session('success'))<div class="permit-alert permit-alert--success" role="alert"><svg aria-hidden="true"><use href="#i-check"/></svg><span>{{ session('success') }}</span></div>@endif
  @if(session('info'))<div class="permit-alert permit-alert--info" role="status"><svg aria-hidden="true"><use href="#i-info"/></svg><span>{{ session('info') }}</span></div>@endif
  @if($errors->any())<div class="permit-alert permit-alert--error" role="alert"><svg aria-hidden="true"><use href="#i-info"/></svg><div><strong>Periksa kembali data:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div></div>@endif

  @if($permit->revoked_at)
    <div class="permit-alert permit-alert--error" role="alert"><svg aria-hidden="true"><use href="#i-info"/></svg><span><strong>Surat izin telah dicabut.</strong> {{ $permit->revocation_reason }} Dicabut {{ $permit->revoked_at->format('d M Y, H:i') }} WITA oleh {{ $permit->revoker?->name ?? 'petugas' }}.</span></div>
  @endif

  <x-active-permit-revisions :permit="$permit" />

  <div class="split-inspector">
    <div class="split-inspector-main">
      <section class="detail-card">
        <h2 class="detail-card-title">Detail Permohonan</h2>
        <dl class="detail-dl">
          <dt>{{ $permit->isEventPermit() ? 'Nama EO / Tenant' : 'Kontraktor / Vendor' }}</dt><dd>{{ $permit->contractor_name }}</dd>
          @unless($permit->isEventPermit())<dt>Tenant</dt><dd>{{ $permit->tenant_name ?: '-' }}</dd>@endunless
          @unless($isFinance)
            <dt>Penanggung Jawab</dt><dd>{{ $permit->applicant_name }}</dd>
            <dt>Nomor WhatsApp</dt><dd>{{ $permit->applicant_phone }}</dd>
            @if($permit->applicant_email)<dt>Email</dt><dd>{{ $permit->applicant_email }}</dd>@endif
          @endunless
          <dt>Lokasi Pekerjaan</dt><dd>{{ $permit->work_location }}</dd>
          <dt>Kategori</dt><dd>{{ $permit->work_category_label }}</dd>
          @if($permit->isEventPermit())<dt>Jenis Surat</dt><dd>{{ $permit->event_type_label }}</dd>@endif
          <dt>Uraian Pekerjaan</dt><dd>{{ $permit->work_type }}</dd>
          @if(!$permit->isEventPermit() && $permit->work_category === 'other')
            <dt>Rincian Pekerjaan</dt><dd>{{ $permit->other_work_type_label ?: '-' }}</dd>
            <dt>Aktivitas Loading / Unloading</dt><dd>{{ $permit->includes_loading_material ? 'Ya, tercakup dalam Surat Izin Kerja' : 'Tidak' }}</dd>
            <dt>Pekerjaan Rooftop</dt><dd>{{ $permit->is_rooftop_work ? ($permit->rooftop_network_type_label ?: 'Ya') : 'Tidak' }}</dd>
            <dt>Perbaikan ATM</dt><dd>{{ $permit->is_atm_repair ? 'Ya' : 'Tidak' }}</dd>
          @endif
          <dt>Divisi Pemeriksa</dt><dd>{{ $divisionDisplay }}</dd>
          <dt>Waktu Kerja</dt><dd>{{ $permit->work_schedule_label }}</dd>
          <dt>Periode</dt><dd>{{ $permit->start_date->format('d M Y') }} s.d. {{ $permit->end_date->format('d M Y') }}</dd>
          @if($permit->isEventPermit())
            <dt>Surat Tambahan Loading</dt><dd>{{ $permit->includes_loading_material ? 'Ya, pukul 22.00 - 10.00 WITA' : 'Tidak' }}</dd>
            <dt>Kebutuhan Event</dt><dd>{{ collect($permit->event_requirements)->map(fn($item) => $item['group'].': '.$item['name'])->implode(' · ') ?: 'Tidak ada' }}</dd>
            <dt>Rincian Pekerjaan</dt><dd>{{ $permit->notes }}</dd>
          @else
            <dt>Kebutuhan Air</dt><dd>{{ $permit->needs_water ? 'Ya' : 'Tidak' }}</dd>
            <dt>Tambahan Penerangan</dt><dd>{{ $permit->needs_lighting ? 'Ya' : 'Tidak' }}</dd>
            <dt>Catatan</dt><dd>{{ $permit->notes ?: '-' }}</dd>
            @if($permit->division_needs_notes)<dt>Catatan untuk divisi terkait</dt><dd>{{ $permit->division_needs_notes }}</dd>@endif
          @endif
          @if($permit->official_document_id)
            <dt>ID Dokumen Resmi</dt><dd><code>{{ $permit->official_document_id }}</code></dd>
            <dt>Sidik SHA-256</dt><dd><code>{{ substr($permit->official_document_sha256, 0, 16) }}...</code></dd>
          @endif
          @if($permit->assigned_division === 'MEP')
            <dt>Security Deposit</dt><dd>{{ $permit->deposit_required === null ? 'Belum ditentukan Management' : ($permit->deposit_required ? 'Diperlukan' : 'Tidak diperlukan') }}</dd>
          @endif
          @if($permit->assigned_division === 'MEP' && $permit->deposit_required)
            <dt>Nominal Deposit</dt><dd><strong>Rp {{ number_format((float) $permit->deposit_amount, 0, ',', '.') }}</strong></dd>
            <dt>Catatan Deposit</dt><dd>{{ $permit->deposit_notes ?: '-' }}</dd>
            @if(!$isSecretary && ($permit->hasConfirmedDepositInvoiceRecipient() || $permit->hasDepositInvoiceRecipientMetadata()))
              <dt>{{ $permit->hasConfirmedDepositInvoiceRecipient() ? 'Tujuan Penagihan Invoice' : 'Draft Tujuan Penagihan' }}</dt>
              <dd>
                <strong>{{ $permit->resolvedDepositInvoiceRecipientName() }}</strong>
                @if(filled($permit->deposit_invoice_recipient_address))
                  <div class="deposit-recipient-dl-address">{!! nl2br(e($permit->deposit_invoice_recipient_address)) !!}</div>
                @endif
                <div class="deposit-recipient-dl-meta">
                  @if($permit->hasConfirmedDepositInvoiceRecipient())
                    Terkunci &middot; {{ $permit->deposit_invoice_recipient_source === \App\Models\WorkPermit::DEPOSIT_INVOICE_RECIPIENT_SOURCE_CUSTOM ? 'Data khusus' : 'Data permohonan' }}
                  @else
                    Draft &middot; belum dikunci
                  @endif
                </div>
              </dd>
            @endif
          @endif
        </dl>

        @php
          $hasIdDoc = !$permit->isEventPermit() && !$isFinance && !$isSecretary;
          $hasAssignmentDoc = $permit->assignment_letter_path && !$isFinance && !$isSecretary;
          $hasPaymentProof = $permit->payment_proof_path && !$isSecretary;
          $hasDepositInvoice = $permit->deposit_invoice_path && !$isSecretary;
          $hasRefundProof = $permit->refund_proof_path && !$isFinance && !$isSecretary;
        @endphp
        @if($hasIdDoc || $hasAssignmentDoc || $hasPaymentProof || $hasDepositInvoice || $hasRefundProof)
          <div style="margin-top:18px; padding-top:14px; border-top:1px solid var(--c-border);">
            <h3 style="margin:0 0 10px; font-size:var(--text-sm); font-weight:700; color:var(--c-text-1);">Dokumen Terlampir (Terproteksi Watermark)</h3>
            <div class="doc-evidence-grid">
              @if($hasIdDoc)
                <div class="tr-id-doc-preview">
                  <div class="tr-id-doc-label">Dokumen Identitas ({{ strtoupper($permit->id_doc_type) }})</div>
                  <a href="{{ URL::temporarySignedRoute('staff.work-permits.document.preview', now()->addMinutes(5), ['token' => $permit->public_token]) }}" class="tr-id-doc-link"><svg aria-hidden="true"><use href="#i-shield-check"/></svg>Lihat Dokumen Identitas</a>
                </div>
              @endif
              @if($hasAssignmentDoc)
                <div class="tr-id-doc-preview">
                  <div class="tr-id-doc-label">Surat Tugas</div>
                  <a href="{{ URL::temporarySignedRoute('staff.work-permits.assignment-letter.preview', now()->addMinutes(5), ['token' => $permit->public_token]) }}" class="tr-id-doc-link"><svg aria-hidden="true"><use href="#i-file"/></svg>Lihat Surat Tugas</a>
                </div>
              @endif
              @if($hasPaymentProof)
                <div class="tr-id-doc-preview">
                  <div class="tr-id-doc-label">Bukti Pembayaran Deposit</div>
                  <a href="{{ \Illuminate\Support\Facades\URL::temporarySignedRoute('staff.work-permits.payment-proof.preview', now()->addMinutes(5), ['token' => $permit->public_token]) }}" class="tr-id-doc-link"><svg aria-hidden="true"><use href="#i-file"/></svg>Lihat Bukti Pembayaran</a>
                </div>
              @endif
              @if($hasDepositInvoice)
                <div class="tr-id-doc-preview">
                  <div>
                    <div class="tr-id-doc-label">Invoice Security Deposit</div>
                    @if($permit->deposit_invoice_number)<div class="dt-user-sub">{{ $permit->deposit_invoice_number }} &middot; {{ $permit->deposit_invoice_source === 'generated' ? 'Diterbitkan otomatis' : 'Diunggah Finance' }}@if($permit->deposit_invoice_due_date) &middot; jatuh tempo {{ $permit->deposit_invoice_due_date->format('d M Y') }}@endif</div>@endif
                  </div>
                  <a href="{{ URL::temporarySignedRoute('staff.work-permits.deposit-invoice.preview', now()->addMinutes(5), ['token' => $permit->public_token]) }}" class="tr-id-doc-link"><svg aria-hidden="true"><use href="#i-file"/></svg>Lihat Invoice Deposit</a>
                </div>
              @endif
              @if($hasRefundProof)
                <div class="tr-id-doc-preview">
                  <div class="tr-id-doc-label">Bukti Pengembalian Deposit</div>
                  <a href="{{ URL::temporarySignedRoute('staff.work-permits.refund-proof.preview', now()->addMinutes(5), ['token' => $permit->public_token]) }}" class="tr-id-doc-link"><svg aria-hidden="true"><use href="#i-file"/></svg>Lihat Bukti Pengembalian</a>
                </div>
              @endif
            </div>
          </div>
        @endif
      </section>

      @if(!$permit->isEventPermit() && !$isFinance)
        <section class="detail-card">
          <h2 class="detail-card-title">Penanggung Jawab / Daftar Kerja ({{ $permit->workers->count() }} Orang)</h2>
          <div class="work-worker-list">
            <div class="work-worker-head" aria-hidden="true"><span>No.</span><span>Nama Pekerja</span><span>Nomor ID</span><span></span></div>
            @foreach($permit->workers as $worker)
              <div class="work-worker-row work-worker-row--static"><span class="work-worker-number">{{ $loop->iteration }}</span><span>{{ $worker->name ?: 'Tidak diisi' }}</span><span class="mono-code">{{ $worker->identity_number ?: 'Tidak diisi' }}</span><span></span></div>
            @endforeach
          </div>
        </section>
      @endif

      @if(Auth::user()->isAdmin() && $permit->official_document_id)
        <x-official-document-history :permit="$permit" />
      @endif

      @unless(Auth::user()->isValidator())
        <x-communication-timeline :items="$communicationTimeline" />
      @endunless
    </div>

    <aside class="split-inspector-rail" id="inspectorDecisionRail" aria-label="Alur dan Keputusan Pemeriksaan">
      <section class="detail-card">
        <h2 class="detail-card-title">Alur Persetujuan</h2>
        <ol class="human-timeline">
          <li>
            <time>{{ $permit->created_at->format('d M Y, H:i') }} WITA</time>
            <strong>1. Pengajuan Masuk</strong>
            <p>Diterima untuk pemeriksaan Divisi {{ $divisionDisplay }}.</p>
          </li>
          <li>
            <time>Tahap 2</time>
            <strong>2. Pemeriksaan {{ $divisionDisplay }}</strong>
            <p>{{ in_array($permit->status, ['tr_review', 'ep_review', 'mep_review', 'revision_required', 'mep_final_review'], true) ? 'Sedang ditinjau: ' . $permit->status_label : 'Telah melewati tinjauan awal.' }}</p>
          </li>
          @if($permit->assigned_division === 'MEP')
            <li>
              <time>Tahap 3</time>
              <strong>3. Security Deposit</strong>
              <p>
                @if($permit->deposit_required === null)
                  Menunggu keputusan deposit Engineering.
                @elseif(!$permit->deposit_required)
                  Tidak memerlukan deposit.
                @else
                  Rp {{ number_format((float) $permit->deposit_amount, 0, ',', '.') }} ({{ $isDepositStage ? $permit->status_label : 'Terverifikasi' }}).
                @endif
              </p>
            </li>
          @endif
          <li>
            <time>{{ $permit->reviewed_at ? $permit->reviewed_at->format('d M Y, H:i') . ' WITA' : 'Tahap Akhir' }}</time>
            <strong>{{ $permit->assigned_division === 'MEP' ? '4.' : '3.' }} Penerbitan Surat Resmi</strong>
            <p>{{ $permit->revoked_at ? 'Surat telah dicabut.' : ($isApprovedOrBeyond ? 'Surat izin aktif dan tersegel SHA-256.' : 'Menunggu seluruh pemeriksaan selesai.') }}</p>
          </li>
        </ol>
      </section>

      @php
        $revisionReviewStatus = match($permit->assigned_division) { 'TR' => 'tr_review', 'EP' => 'ep_review', default => 'mep_review' };
        $canRequestRevision = Auth::user()->isValidator()
          && Auth::user()->division === $permit->assigned_division
          && !$permit->revoked_at
          && $permit->status === $revisionReviewStatus;
      @endphp
      @if($canRequestRevision)
        <section class="detail-card work-flow-action">
          <x-permit-revision-request :permit="$permit" />
        </section>
      @endif

      @if(!$permit->revoked_at && $isTr)
        <section class="detail-card work-flow-action">
          <h2 class="detail-card-title">Keputusan TR</h2>
          @if($permit->status === 'tr_review')
            <form action="{{ route('tr.work-permits.decision', $permit->public_token) }}" method="POST" class="tr-decision-form" data-staff-action-progress>
              @csrf
              <div class="pf"><label for="tr_review_notes">Catatan Pemeriksaan</label><textarea id="tr_review_notes" name="review_notes" rows="3" maxlength="1000" placeholder="Alasan wajib diisi jika permohonan ditolak"></textarea></div>
              @if(in_array($permit->work_category, ['stock_opname', 'general_cleaning'], true))<div class="pf"><label for="division_needs_notes">Catatan untuk divisi terkait</label><textarea id="division_needs_notes" name="division_needs_notes" rows="3" maxlength="1000" placeholder="Keperluan operasional yang perlu disiapkan divisi terkait">{{ old('division_needs_notes') }}</textarea><span class="pf-hint">Opsional dan akan dicetak pada surat jika diisi.</span></div>@endif
              <div class="permit-submit-actions"><button type="submit" name="decision" value="approved" class="btn-primary"><svg aria-hidden="true"><use href="#i-check"/></svg>Setujui Permohonan</button><button type="submit" name="decision" value="rejected" class="btn-danger-outline"><svg aria-hidden="true"><use href="#i-info"/></svg>Tolak Permohonan</button></div>
            </form>
          @else
            <p class="page-subtitle">Permohonan ini sudah diproses oleh TR.</p>
          @endif
        </section>
      @elseif(!$permit->revoked_at && $isEp)
        <section class="detail-card work-flow-action">
          <h2 class="detail-card-title">Keputusan EP</h2>
          @if($permit->status === 'ep_review')
            <form action="{{ route('ep.work-permits.decision', $permit->public_token) }}" method="POST" class="tr-decision-form" data-staff-action-progress>
              @csrf
              <div class="pf"><label for="ep_review_notes">Catatan Pemeriksaan</label><textarea id="ep_review_notes" name="review_notes" rows="3" maxlength="1000" placeholder="Alasan wajib diisi jika permohonan ditolak"></textarea></div>
              <div class="permit-submit-actions"><button type="submit" name="decision" value="approved" class="btn-primary"><svg aria-hidden="true"><use href="#i-check"/></svg>Setujui Permohonan</button><button type="submit" name="decision" value="rejected" class="btn-danger-outline"><svg aria-hidden="true"><use href="#i-info"/></svg>Tolak Permohonan</button></div>
            </form>
          @else
            <p class="page-subtitle">Permohonan ini sudah diproses oleh EP.</p>
          @endif
        </section>
      @elseif(!$permit->revoked_at && $isMep && $permit->status !== 'mep_review')
        <section class="detail-card work-flow-action">
          <h2 class="detail-card-title">Tindakan Engineering</h2>
          @if($permit->status === 'revision_required' && $permit->revisions->whereNull('resolved_at')->contains('field_key', 'other_mep_coordination'))
            <div class="permit-alert permit-alert--warning"><svg aria-hidden="true"><use href="#i-info"/></svg><span>Koordinasi pemohon dengan Office Management masih aktif. Pastikan koordinasi dengan MEP sudah selesai sebelum melanjutkan pemeriksaan.</span></div>
            @if($permit->deposit_required)
              @php
                $defaultRecipientName = $permit->defaultDepositInvoiceRecipientName();
                $hasCustomDraft = $permit->hasCustomDepositInvoiceRecipientDraft();
                $recipientMode = old('deposit_invoice_recipient_mode', $hasCustomDraft ? 'custom' : 'application');
                $recipientNameInput = old('deposit_invoice_recipient_name', $hasCustomDraft ? ($permit->deposit_invoice_recipient_name ?? '') : '');
                $recipientAddressInput = old('deposit_invoice_recipient_address', $permit->deposit_invoice_recipient_address ?? '');
                $hasRecipientErrors = $errors->hasAny(['deposit_invoice_recipient_mode', 'deposit_invoice_recipient_name', 'deposit_invoice_recipient_address']);
                $hasOtherActiveRevisions = $permit->revisions->whereNull('resolved_at')->where('field_key', '!=', 'other_mep_coordination')->isNotEmpty();
                $willLockOnComplete = ! $hasOtherActiveRevisions && $permit->revision_return_status === 'awaiting_invoice';
                $initialPreviewName = $recipientMode === 'custom' && filled(trim((string) $recipientNameInput))
                  ? trim((string) $recipientNameInput)
                  : $defaultRecipientName;
                $initialPreviewAddress = $recipientMode === 'custom' ? trim((string) $recipientAddressInput) : '';
              @endphp
              <div class="coordination-recipient-wrap" data-coordination-recipient-root data-default-recipient-name="{{ $defaultRecipientName }}" data-reopen-on-load="{{ $hasRecipientErrors ? 'true' : 'false' }}">
                <button type="button" class="btn-primary" data-coordination-dialog-open aria-haspopup="dialog" aria-controls="coordinationRecipientDialog" hidden>
                  <svg aria-hidden="true"><use href="#i-check"/></svg>Koordinasi selesai
                </button>

                <dialog id="coordinationRecipientDialog" class="coordination-recipient-dialog" open aria-labelledby="coordinationRecipientTitle" aria-describedby="coordinationRecipientDesc" data-coordination-recipient-dialog>
                  <form action="{{ route('mep.work-permits.coordination.complete', $permit->public_token) }}" method="POST" class="coordination-recipient-form" data-coordination-recipient-form data-staff-action-progress="Menyelesaikan koordinasi MEP">
                    @csrf
                    <div class="coordination-recipient-header">
                      <div>
                        <h3 id="coordinationRecipientTitle">Konfirmasi tujuan penagihan invoice</h3>
                        <p id="coordinationRecipientDesc">Periksa nama penerima dan alamat penagihan sebelum menyelesaikan koordinasi.</p>
                      </div>
                      <button type="button" class="coordination-recipient-close" data-coordination-dialog-close aria-label="Tutup dialog" hidden>
                        <svg aria-hidden="true"><use href="#i-x"/></svg>
                      </button>
                    </div>

                    <div class="coordination-recipient-body">
                      <fieldset class="coordination-recipient-fieldset">
                        <legend class="coordination-recipient-legend">Pilih tujuan penagihan</legend>
                        <div class="coordination-recipient-options">
                          <label class="coordination-recipient-option" for="recipient_mode_application">
                            <input id="recipient_mode_application" type="radio" name="deposit_invoice_recipient_mode" value="application" @checked($recipientMode === 'application') required>
                            <span class="coordination-recipient-option-copy">
                              <strong>Gunakan data permohonan</strong>
                              <span class="coordination-recipient-option-preview">{{ $defaultRecipientName }}</span>
                              <span class="coordination-recipient-option-note">Alamat penagihan tidak tersedia dari form permohonan.</span>
                            </span>
                          </label>

                          <label class="coordination-recipient-option" for="recipient_mode_custom">
                            <input id="recipient_mode_custom" type="radio" name="deposit_invoice_recipient_mode" value="custom" @checked($recipientMode === 'custom') required>
                            <span class="coordination-recipient-option-copy">
                              <strong>Gunakan data lain</strong>
                              <span class="coordination-recipient-option-note">Masukkan nama penerima atau alamat penagihan khusus untuk invoice deposit ini.</span>
                            </span>
                          </label>
                        </div>
                        @error('deposit_invoice_recipient_mode')<span class="pf-error">{{ $message }}</span>@enderror
                      </fieldset>

                      <div class="coordination-recipient-custom" data-coordination-custom-fields>
                        <div class="pf">
                          <label for="coordination_recipient_name">Nama penerima / perusahaan <span class="pf-optional">Opsional jika alamat diisi</span></label>
                          <input id="coordination_recipient_name" name="deposit_invoice_recipient_name" type="text" maxlength="200" value="{{ $recipientNameInput }}" placeholder="Contoh: PT Nama Perusahaan" aria-describedby="coordination_recipient_name_hint{{ $errors->has('deposit_invoice_recipient_name') ? ' coordination_recipient_name_error' : '' }}" @if($errors->has('deposit_invoice_recipient_name')) aria-invalid="true" @endif>
                          <span id="coordination_recipient_name_hint" class="pf-hint">Kosongkan jika nama tetap memakai {{ $defaultRecipientName }}.</span>
                          @error('deposit_invoice_recipient_name')<span id="coordination_recipient_name_error" class="pf-error">{{ $message }}</span>@enderror
                        </div>

                        <div class="pf">
                          <label for="coordination_recipient_address">Alamat penagihan <span class="pf-optional">Opsional jika nama diisi</span></label>
                          <textarea id="coordination_recipient_address" name="deposit_invoice_recipient_address" rows="3" maxlength="500" placeholder="Isi alamat penagihan jika perlu dicetak pada invoice" aria-describedby="coordination_recipient_address_hint{{ $errors->has('deposit_invoice_recipient_address') ? ' coordination_recipient_address_error' : '' }}" @if($errors->has('deposit_invoice_recipient_address')) aria-invalid="true" @endif>{{ $recipientAddressInput }}</textarea>
                          <span id="coordination_recipient_address_hint" class="pf-hint">Maksimal 500 karakter, dapat menggunakan beberapa baris.</span>
                          @error('deposit_invoice_recipient_address')<span id="coordination_recipient_address_error" class="pf-error">{{ $message }}</span>@enderror
                        </div>
                      </div>

                      <div class="coordination-recipient-client-error" data-coordination-client-error role="alert" aria-live="polite" hidden></div>

                      <div class="coordination-recipient-preview" aria-live="polite">
                        <span class="coordination-recipient-preview-label">Invoice akan ditagihkan kepada</span>
                        <strong class="coordination-recipient-preview-name" data-recipient-preview-name>{{ $initialPreviewName }}</strong>
                        <p class="coordination-recipient-preview-address" data-recipient-preview-address @if($initialPreviewAddress === '') hidden @endif>{{ $initialPreviewAddress }}</p>
                        <p class="coordination-recipient-preview-empty" data-recipient-preview-empty @if($initialPreviewAddress !== '') hidden @endif>Alamat penagihan tidak dicetak pada invoice.</p>
                      </div>

                      <p class="coordination-recipient-lock-note">
                        @if($willLockOnComplete)
                          Setelah dikonfirmasi, tujuan penagihan dikunci dan tidak dapat diubah oleh Engineering maupun Finance.
                        @else
                          Masih ada perbaikan pemohon lain yang aktif. Tujuan penagihan disimpan sebagai draft dan baru dikunci saat siap masuk ke proses invoice.
                        @endif
                      </p>
                    </div>

                    <div class="coordination-recipient-actions">
                      <button type="button" class="btn-secondary" data-coordination-dialog-close hidden>Batal</button>
                      <button type="submit" class="btn-primary"><svg aria-hidden="true"><use href="#i-check"/></svg>{{ $willLockOnComplete ? 'Konfirmasi dan selesaikan koordinasi' : 'Simpan draft dan selesaikan koordinasi' }}</button>
                    </div>
                  </form>
                </dialog>
              </div>
            @else
              <form action="{{ route('mep.work-permits.coordination.complete', $permit->public_token) }}" method="POST" data-staff-action-progress="Menyelesaikan koordinasi MEP">@csrf<button type="submit" class="btn-primary"><svg aria-hidden="true"><use href="#i-check"/></svg>Koordinasi selesai</button></form>
            @endif
          @elseif($permit->status === 'mep_final_review')
            @if($permit->deposit_required)
              <div class="permit-alert permit-alert--info"><svg aria-hidden="true"><use href="#i-info"/></svg><span>Pembayaran deposit telah diverifikasi. Setujui permohonan untuk menerbitkan surat. Jika ditolak, pengelola menangani pengembalian deposit secara manual.</span></div>
            @else
              <div class="permit-alert permit-alert--info"><svg aria-hidden="true"><use href="#i-info"/></svg><span>Koordinasi telah selesai. Periksa kembali permohonan, kemudian terbitkan surat atau batalkan seluruh permintaan.</span></div>
            @endif
            <form action="{{ route('mep.work-permits.decision', $permit->public_token) }}" method="POST" class="tr-decision-form" data-staff-action-progress>
              @csrf
              <div class="pf"><label for="review_notes">Catatan Keputusan</label><textarea id="review_notes" name="review_notes" rows="3" maxlength="1000" placeholder="Wajib diisi minimal 10 karakter jika permohonan dibatalkan"></textarea><span class="pf-hint">Catatan wajib diisi jika memilih {{ $permit->deposit_required ? 'Tolak Permohonan' : 'Batalkan Permintaan' }}.</span></div>
              <div class="permit-submit-actions"><button type="submit" name="decision" value="approved" class="btn-primary"><svg aria-hidden="true"><use href="#i-check"/></svg>{{ $permit->deposit_required ? 'Setujui Permohonan' : 'Simpan dan Terbitkan Surat' }}</button><button type="submit" name="decision" value="rejected" class="btn-danger-outline"><svg aria-hidden="true"><use href="#i-info"/></svg>{{ $permit->deposit_required ? 'Tolak Permohonan' : 'Batalkan Permintaan' }}</button></div>
            </form>
          @elseif($isDepositStage && $permit->deposit_required)
            <div class="permit-alert permit-alert--info"><svg aria-hidden="true"><use href="#i-info"/></svg><span>Finance menangani invoice dan memverifikasi pembayaran. Setelah verifikasi selesai, permohonan kembali ke Engineering untuk keputusan akhir.</span></div>
          @elseif($permit->acceptsCompletionReport())
            @if($permit->latestCompletionReport?->status === 'pending')
              @php $report = $permit->latestCompletionReport; @endphp
              <h3 class="detail-card-title">Bukti Penyelesaian Pekerjaan</h3>
              @if($report->notes)<p>{{ $report->notes }}</p>@endif
              <ul>
                @foreach($report->attachments as $index => $path)
                  <li><a class="tr-id-doc-link" href="{{ route('mep.work-permits.completion-attachment', [$permit->public_token, $report->id, $index]) }}" target="_blank" rel="noopener">Lihat lampiran {{ $loop->iteration }}</a></li>
                @endforeach
              </ul>
              <form action="{{ route('mep.work-permits.complete', $permit->public_token) }}" method="POST" class="tr-decision-form" data-staff-action-progress>
                @csrf
                <input type="hidden" name="report_id" value="{{ $report->id }}">
                <div class="pf"><label for="completion_review_notes">Catatan pemeriksaan</label><textarea id="completion_review_notes" name="completion_review_notes" rows="3" maxlength="1000">{{ old('completion_review_notes') }}</textarea><span class="pf-hint">Isi alasan minimal 10 karakter jika meminta bukti ulang.</span>@error('completion_review_notes')<span class="pf-error">{{ $message }}</span>@enderror</div>
                <div class="permit-submit-actions">
                  <button type="submit" name="decision" value="approved" class="btn-primary">Setujui dan Teruskan ke Finance</button>
                  <button type="submit" name="decision" value="revision" class="btn-danger-outline">Minta Bukti Ulang</button>
                </div>
              </form>
            @else
              <p class="page-subtitle">Menunggu pemohon mengirim bukti penyelesaian pekerjaan.</p>
            @endif
          @elseif($permit->status === 'completed' && $permit->deposit_required)
            <form action="{{ route('mep.work-permits.refund.start', $permit->public_token) }}" method="POST" data-staff-action-progress="Memulai pengembalian deposit">@csrf<button type="submit" class="btn-primary"><svg aria-hidden="true"><use href="#i-clock"/></svg>Mulai Pengembalian Deposit</button></form>
          @elseif($permit->status === 'refund_processing')
            <p class="page-subtitle">Pemeriksaan selesai. Finance sedang menangani pengembalian deposit.</p>
          @else
            <p class="page-subtitle">Tidak ada tindakan Engineering yang diperlukan pada status ini.</p>
          @endif
        </section>
      @elseif($isFinance && (!$permit->revoked_at || $permit->status === 'refund_processing'))
        <section class="detail-card work-flow-action">
          <h2 class="detail-card-title">Tindakan Finance</h2>
          @if($permit->status === 'refund_processing' && $permit->deposit_required && $permit->payment_verified_at)
            <p class="page-subtitle">Transfer pengembalian melalui bank, lalu unggah buktinya di sini.</p>
            <form action="{{ route('finance.work-permits.refund.finish', $permit->public_token) }}" method="POST" enctype="multipart/form-data" class="tr-decision-form" data-staff-action-progress="Menyimpan pengembalian deposit">
              @csrf
              <div class="pf"><label for="refund_amount">Nominal Dikembalikan <span class="req">*</span></label><input id="refund_amount" name="refund_amount" type="text" inputmode="numeric" autocomplete="off" class="pf-input-rupiah" data-rupiah-input value="{{ \App\Models\WorkPermit::formatRupiahInput(old('refund_amount', $permit->deposit_amount)) }}" placeholder="Rp 5.000.000" required @if($errors->has('refund_amount')) aria-invalid="true" @endif><span class="pf-hint">Maksimal Rp {{ number_format((float) $permit->deposit_amount, 0, ',', '.') }}.</span>@error('refund_amount')<span class="pf-error">{{ $message }}</span>@enderror</div>
              <div class="pf"><label for="refund_proof">Bukti Transfer Pengembalian <span class="req">*</span></label><input id="refund_proof" name="refund_proof" type="file" accept="image/jpeg,image/png,application/pdf" data-upload-error="{{ $errors->has('refund_proof') ? 'true' : 'false' }}" required><span class="pf-hint">JPG, PNG, atau PDF; maksimal 5 MB.</span>@error('refund_proof')<span class="pf-error">{{ $message }}</span>@enderror</div>
              <div class="pf"><label for="refund_notes">Catatan Pengembalian</label><textarea id="refund_notes" name="refund_notes" rows="3" maxlength="1000"></textarea></div>
              <button type="submit" class="btn-primary"><svg aria-hidden="true"><use href="#i-check"/></svg>Catat Deposit Dikembalikan</button>
            </form>
          @elseif(in_array($permit->status, ['awaiting_invoice', 'awaiting_payment'], true))
            <p class="page-subtitle">Nominal deposit yang ditetapkan Engineering: <strong>Rp {{ number_format((float) $permit->deposit_amount, 0, ',', '.') }}</strong>.</p>
            @if($permit->deposit_invoice_number)<p class="page-subtitle">Invoice {{ $permit->deposit_invoice_number }} diterbitkan {{ $permit->deposit_invoice_source === 'generated' ? 'otomatis oleh sistem' : 'melalui unggahan Finance' }}. File masih dapat diganti sebelum bukti pembayaran dikirim.</p>@endif
            <div class="finance-recipient-card" aria-labelledby="financeRecipientCardTitle">
              <div class="finance-recipient-card-head">
                <h3 id="financeRecipientCardTitle">Tujuan Penagihan Invoice</h3>
                <span class="finance-recipient-badge">{{ $permit->hasConfirmedDepositInvoiceRecipient() ? 'Final · Hanya baca' : 'Data permohonan · Hanya baca' }}</span>
              </div>
              <dl class="finance-recipient-dl">
                <div>
                  <dt>Nama penerima / perusahaan</dt>
                  <dd>{{ $permit->resolvedDepositInvoiceRecipientName() }}</dd>
                </div>
                <div>
                  <dt>Alamat penagihan</dt>
                  <dd>
                    @if(filled($permit->deposit_invoice_recipient_address))
                      <span class="finance-recipient-address">{!! nl2br(e($permit->deposit_invoice_recipient_address)) !!}</span>
                    @else
                      <span class="finance-recipient-empty">Tidak diisi. Baris alamat tidak perlu dicetak pada invoice.</span>
                    @endif
                  </dd>
                </div>
                <div>
                  <dt>Sumber data</dt>
                  <dd>{{ $permit->deposit_invoice_recipient_source === \App\Models\WorkPermit::DEPOSIT_INVOICE_RECIPIENT_SOURCE_CUSTOM ? 'Diisi khusus oleh Engineering' : 'Data permohonan (tenant dan kontraktor)' }}</dd>
                </div>
                @if($permit->hasConfirmedDepositInvoiceRecipient())
                  <div>
                    <dt>Dikonfirmasi</dt>
                    <dd>{{ $permit->deposit_invoice_recipient_confirmed_at->copy()->timezone('Asia/Makassar')->format('d M Y, H:i') }} WITA @if($permit->depositInvoiceRecipientConfirmer) oleh {{ $permit->depositInvoiceRecipientConfirmer->name }}@endif</dd>
                  </div>
                @endif
              </dl>
              <p class="finance-recipient-note">Siapkan invoice manual sesuai tujuan penagihan di atas. Sistem tidak mengubah isi file PDF yang Anda unggah.</p>
            </div>
            <form action="{{ route('finance.work-permits.invoice', $permit->public_token) }}" method="POST" enctype="multipart/form-data" class="tr-decision-form" data-staff-action-progress="Mengunggah invoice deposit">
              @csrf
              <div class="pf"><label for="finance_deposit_invoice">{{ $permit->deposit_invoice_path ? 'Ganti Invoice Deposit' : 'Invoice Deposit' }} <span class="req">*</span></label><input id="finance_deposit_invoice" name="deposit_invoice" type="file" accept="application/pdf,image/jpeg,image/png,image/webp" required><span class="pf-hint">PDF, JPG, PNG, atau WebP; maksimal 8 MB. Pemohon akan diberi tahu setelah file tersimpan.</span>@error('deposit_invoice')<span class="pf-error">{{ $message }}</span>@enderror</div>
              <button type="submit" class="btn-primary"><svg aria-hidden="true"><use href="#i-file"/></svg>{{ $permit->deposit_invoice_path ? 'Ganti Invoice' : 'Kirim Invoice ke Pemohon' }}</button>
            </form>
          @elseif($permit->status === 'payment_review')
            <p class="page-subtitle">Pastikan dana sebesar <strong>Rp {{ number_format((float) $permit->deposit_amount, 0, ',', '.') }}</strong> sudah masuk ke rekening. Konfirmasi meneruskan permohonan ke Engineering untuk keputusan akhir.</p>
            <form action="{{ route('finance.work-permits.verify', $permit->public_token) }}" method="POST" class="tr-decision-form" data-staff-action-progress>
              @csrf
              <div class="pf"><label for="finance_notes">Catatan Finance</label><textarea id="finance_notes" name="notes" rows="3" maxlength="1000" placeholder="Wajib diisi minimal 10 karakter jika meminta bukti ulang"></textarea><span class="pf-hint">Catatan wajib diisi jika memilih Minta Bukti Ulang.</span></div>
              <div class="permit-submit-actions"><button type="submit" name="decision" value="verified" class="btn-primary"><svg aria-hidden="true"><use href="#i-check"/></svg>Dana Sudah Masuk</button><button type="submit" name="decision" value="revision" class="btn-danger-outline"><svg aria-hidden="true"><use href="#i-info"/></svg>Minta Bukti Ulang</button></div>
            </form>
          @else
            <p class="page-subtitle">Pembayaran tidak sedang menunggu verifikasi.</p>
          @endif
        </section>
      @endif

      @if(Auth::user()->isAdmin() && !$permit->revoked_at && $permit->official_document_id && $isApprovedOrBeyond)
        <x-permit-reissue-form :action="route('admin.permit-reissues.work', $permit)" />
      @endif

      @if($canRevoke && $isApprovedOrBeyond)
        <section class="permit-revoke-panel permit-revoke-panel--stacked detail-card" aria-labelledby="revokeWorkTitle">
          <div><h2 id="revokeWorkTitle" class="detail-card-title">Cabut surat izin</h2><p class="page-subtitle">QR dan unduhan surat akan langsung dinonaktifkan. Status proses sebelumnya tetap tersimpan.</p></div>
          <form action="{{ route('staff.permit-revocations.work', $permit->public_token) }}" method="POST" data-confirm="Cabut surat izin ini? QR dan dokumen resmi tidak dapat digunakan lagi." data-staff-action-progress="Mencabut surat izin">
            @csrf
            <div class="pf">
              <label for="revocation_reason">Alasan pencabutan <span class="req">*</span></label>
              <textarea id="revocation_reason" name="revocation_reason" rows="3" minlength="10" maxlength="1000" required placeholder="Jelaskan alasan operasional atau keamanan secara spesifik.">{{ old('revocation_reason') }}</textarea>
            </div>
            <button type="submit" class="btn-danger-outline"><svg aria-hidden="true"><use href="#i-lock"/></svg>Cabut surat</button>
          </form>
        </section>
      @endif
    </aside>
  </div>
</div>
@endsection

@push('scripts')
<script nonce="{{ request()->attributes->get('csp_nonce') }}">
(() => {
  const depositForm = document.querySelector('[data-deposit-decision]');
  if (depositForm) {
    const amount = depositForm.querySelector('[data-deposit-amount]');
    const amountInput = document.getElementById('deposit_amount');
    const recipientSection = depositForm.querySelector('[data-deposit-recipient]');
    const recipientInputs = recipientSection
      ? [...recipientSection.querySelectorAll('input, textarea')]
      : [];

    const syncDeposit = () => {
      const checked = depositForm.querySelector('input[name="deposit_required"]:checked');
      const required = Boolean(checked && checked.value === '1');
      if (amount) amount.hidden = !required;
      if (amountInput) {
        amountInput.required = required;
        if (!required) amountInput.value = '';
      }
      if (recipientSection) recipientSection.hidden = !required;
      recipientInputs.forEach(field => {
        field.disabled = !required;
      });
    };

    depositForm.querySelectorAll('input[name="deposit_required"]').forEach(input => {
      input.addEventListener('change', syncDeposit);
    });
    syncDeposit();
  }

  const root = document.querySelector('[data-coordination-recipient-root]');
  if (!root) return;

  const openBtn = root.querySelector('[data-coordination-dialog-open]');
  const dialog = root.querySelector('[data-coordination-recipient-dialog]');
  const form = root.querySelector('[data-coordination-recipient-form]');
  const closeBtns = [...root.querySelectorAll('[data-coordination-dialog-close]')];
  const modeInputs = [...root.querySelectorAll('input[name="deposit_invoice_recipient_mode"]')];
  const customFields = root.querySelector('[data-coordination-custom-fields]');
  const nameInput = document.getElementById('coordination_recipient_name');
  const addressInput = document.getElementById('coordination_recipient_address');
  const previewName = root.querySelector('[data-recipient-preview-name]');
  const previewAddress = root.querySelector('[data-recipient-preview-address]');
  const previewEmpty = root.querySelector('[data-recipient-preview-empty]');
  const clientError = root.querySelector('[data-coordination-client-error]');
  const defaultName = root.dataset.defaultRecipientName || '-';

  if (!openBtn || !dialog || !form || typeof dialog.showModal !== 'function') return;

  let lastTrigger = openBtn;

  const normalizeName = value => String(value || '').replace(/\r\n|\r|\n/g, ' ').trim();
  const normalizeAddress = value => String(value || '')
    .replace(/\r\n|\r/g, '\n')
    .split('\n')
    .map(line => line.trim())
    .join('\n')
    .trim();

  const currentMode = () => modeInputs.find(radio => radio.checked)?.value || 'application';

  const clearClientError = () => {
    if (!clientError) return;
    clientError.hidden = true;
    clientError.textContent = '';
    if (nameInput && !document.getElementById('coordination_recipient_name_error')) {
      nameInput.removeAttribute('aria-invalid');
    }
  };

  const syncRecipientMode = () => {
    const isCustom = currentMode() === 'custom';
    if (customFields) customFields.hidden = !isCustom;
    if (nameInput) nameInput.disabled = !isCustom;
    if (addressInput) addressInput.disabled = !isCustom;

    const normalizedName = isCustom ? normalizeName(nameInput?.value) : '';
    const normalizedAddress = isCustom ? normalizeAddress(addressInput?.value) : '';

    if (previewName) previewName.textContent = normalizedName || defaultName;
    if (previewAddress) {
      previewAddress.textContent = normalizedAddress;
      previewAddress.hidden = normalizedAddress === '';
    }
    if (previewEmpty) previewEmpty.hidden = normalizedAddress !== '';

    if (!isCustom || normalizedName !== '' || normalizedAddress !== '') {
      clearClientError();
    }
  };

  const focusableInDialog = () => [...dialog.querySelectorAll(
    'a[href], button:not([disabled]):not([hidden]), input:not([disabled]):not([type="hidden"]), textarea:not([disabled]), select:not([disabled]), [tabindex]:not([tabindex="-1"])'
  )].filter(el => el.offsetParent !== null);

  const openDialog = (focusInvalid = false) => {
    if (dialog.open) dialog.close();
    syncRecipientMode();
    dialog.showModal();
    if (focusInvalid) {
      const invalidField = dialog.querySelector('[aria-invalid="true"]:not([disabled])');
      if (invalidField) {
        invalidField.focus();
        return;
      }
    }
    const target = modeInputs.find(radio => radio.checked) || focusableInDialog()[0];
    target?.focus();
  };

  dialog.close();
  openBtn.hidden = false;
  closeBtns.forEach(button => {
    button.hidden = false;
    button.addEventListener('click', () => dialog.close());
  });

  openBtn.addEventListener('click', () => {
    lastTrigger = openBtn;
    openDialog(false);
  });

  dialog.addEventListener('click', event => {
    if (event.target === dialog) dialog.close();
  });

  dialog.addEventListener('keydown', event => {
    if (event.key !== 'Tab' || !dialog.open) return;
    const focusables = focusableInDialog();
    if (focusables.length === 0) return;
    const first = focusables[0];
    const last = focusables[focusables.length - 1];
    if (event.shiftKey && document.activeElement === first) {
      event.preventDefault();
      last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
      event.preventDefault();
      first.focus();
    }
  });

  dialog.addEventListener('close', () => {
    clearClientError();
    if (lastTrigger && typeof lastTrigger.focus === 'function') {
      lastTrigger.focus();
    }
  });

  modeInputs.forEach(radio => radio.addEventListener('change', syncRecipientMode));
  nameInput?.addEventListener('input', syncRecipientMode);
  addressInput?.addEventListener('input', syncRecipientMode);

  form.addEventListener('submit', event => {
    if (currentMode() !== 'custom') return;
    const hasName = normalizeName(nameInput?.value) !== '';
    const hasAddress = normalizeAddress(addressInput?.value) !== '';
    if (hasName || hasAddress) return;

    event.preventDefault();
    if (clientError) {
      clientError.textContent = 'Isi nama penerima / perusahaan atau alamat penagihan jika memilih gunakan data lain.';
      clientError.hidden = false;
    }
    nameInput?.setAttribute('aria-invalid', 'true');
    nameInput?.focus();
  });

  syncRecipientMode();
  if (root.dataset.reopenOnLoad === 'true') {
    openDialog(true);
  }
})();
</script>
@endpush
