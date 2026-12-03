@extends('layouts.portal')

@section('title', 'Permohonan Loading Barang : Mal Bali Galeria')
@section('page-title', 'Pengajuan Loading')

@section('content')
<div class="page-wrap">

  <x-page-header
    title="Permohonan Loading Barang"
    subtitle="Izin perpindahan barang masuk atau keluar area gedung Mal Bali Galeria."
    :breadcrumbs="[['label' => 'Beranda', 'url' => route('portal.dashboard')], ['label' => 'Pengajuan Loading']]">
    <div class="permit-draft-tools" aria-live="polite">
      <span data-draft-status data-state="{{ $draftSavedAt ? 'restored' : '' }}">{{ $draftSavedAt ? 'Draft dipulihkan. Lampiran perlu dipilih ulang.' : 'Isian akan disimpan otomatis.' }}</span>
      <button type="button" class="permit-draft-clear" data-draft-clear {{ $draftSavedAt ? '' : 'hidden' }}>Buang draft</button>
    </div>
  </x-page-header>

  @if ($errors->any())
    <div class="permit-alert permit-alert--error" role="alert">
      <svg aria-hidden="true"><use href="#i-info"/></svg>
      <div>
        <strong>Periksa isian formulir:</strong>
        <ul>
          @foreach ($errors->all() as $err)
            <li>{{ $err }}</li>
          @endforeach
        </ul>
      </div>
    </div>
  @endif

  <x-permit-type-switcher active="loading" />

  <div class="permit-form-workspace">
    <div class="permit-form-main">
      <form id="loadingForm" action="{{ route('loading.store') }}" method="POST"
            enctype="multipart/form-data" novalidate data-permit-draft
            data-draft-save-url="{{ route('permit-drafts.store', 'loading') }}"
            data-draft-clear-url="{{ route('permit-drafts.destroy', 'loading') }}">
    @csrf
    <input type="hidden" name="submission_token" value="{{ old('submission_token', $submissionToken) }}">
    <input type="hidden" name="draft_step" id="draftStep" value="{{ old('draft_step', data_get($draft, 'draft_step', 1)) }}">

    <div class="mobile-wizard-header" aria-label="Langkah pengajuan">
      <div class="wizard-stepper">
        @foreach([1 => 'Pemohon', 2 => 'Barang', 3 => 'Jadwal', 4 => 'Dokumen', 5 => 'Ringkasan'] as $step => $label)
          @if($step > 1)<div class="wizard-line" data-line="{{ $step - 1 }}"></div>@endif
          <button type="button" class="wizard-step-indicator {{ $step === 1 ? 'active' : '' }}" data-step="{{ $step }}" aria-label="Langkah {{ $step }}: {{ $label }}">
            <span class="wizard-circle"><span class="step-num">{{ $step }}</span><svg class="step-check"><use href="#i-check"/></svg></span>
            <span class="wizard-step-label">{{ $label }}</span>
          </button>
        @endforeach
      </div>
    </div>

    <div class="permit-grid">

      {{-- ─── LANGKAH 1: Data Pemohon ─────────────────── --}}
      <div class="permit-section wizard-step active" data-wizard-step="1">
        <div class="permit-section-head">
          <div class="permit-section-icon blue">
            <svg><use href="#i-user"/></svg>
          </div>
          <div>
            <h2>Data Pemohon</h2>
            <p>Informasi tenant dan penanggung jawab permohonan.</p>
          </div>
        </div>

        {{-- Nama Tenant --}}
        <div class="pf" id="pf-tenant_name">
          <label for="tenant_name">Nama Tenant / Toko <span class="req">*</span></label>
          <div class="pf-wrap">
            <svg class="pf-icon"><use href="#i-building"/></svg>
            <input id="tenant_name" name="tenant_name" type="text"
                   value="{{ old('tenant_name', data_get($draft, 'tenant_name', $user?->tenant_name)) }}"
                   placeholder="Nama tenant/toko di Mal Bali Galeria"
                   {{ $user ? 'readonly' : 'required' }}
                   data-validate="tenant_name"
                   aria-describedby="err-tenant_name">
            @if($user)
              <span class="pf-badge-locked" title="Data diambil dari akun Anda">
                <svg width="12" height="12"><use href="#i-shield-check"/></svg>
              </span>
            @endif
          </div>
          <span class="pf-error" id="err-tenant_name" role="alert" aria-live="polite">
            {{ $errors->first('tenant_name') }}
          </span>
        </div>

        {{-- Nama PIC --}}
        <div class="pf" id="pf-applicant_name">
          <label for="applicant_name">Nama Penanggung Jawab (PIC) <span class="req">*</span></label>
          <div class="pf-wrap">
            <svg class="pf-icon"><use href="#i-user"/></svg>
            <input id="applicant_name" name="applicant_name" type="text"
                   value="{{ old('applicant_name', data_get($draft, 'applicant_name', $user?->name)) }}"
                   placeholder="Nama lengkap penanggung jawab"
                   data-validate="applicant_name"
                   aria-describedby="err-applicant_name" required>
          </div>
          <span class="pf-error" id="err-applicant_name" role="alert" aria-live="polite">
            {{ $errors->first('applicant_name') }}
          </span>
        </div>

        {{-- Nomor HP --}}
        <div class="pf" id="pf-applicant_phone">
          <label for="applicant_phone">Nomor HP / WhatsApp <span class="req">*</span></label>
          <div class="pf-wrap">
            <svg class="pf-icon"><use href="#i-phone"/></svg>
            <input id="applicant_phone" name="applicant_phone" type="tel"
                   value="{{ old('applicant_phone', data_get($draft, 'applicant_phone', $user?->phone)) }}"
                   placeholder="081234567890"
                   data-validate="applicant_phone"
                   aria-describedby="err-applicant_phone" required>
          </div>
          <span class="pf-error" id="err-applicant_phone" role="alert" aria-live="polite">
            {{ $errors->first('applicant_phone') }}
          </span>
        </div>

        {{-- Email --}}
        <div class="pf" id="pf-applicant_email">
          <label for="applicant_email">Email <span class="req">*</span></label>
          <div class="pf-wrap">
            <svg class="pf-icon"><use href="#i-mail"/></svg>
            <input id="applicant_email" name="applicant_email" type="email"
                   value="{{ old('applicant_email', data_get($draft, 'applicant_email', $user?->email)) }}"
                   placeholder="email@tenant.com"
                   data-validate="applicant_email"
                   aria-describedby="err-applicant_email" required>
          </div>
          <span class="pf-error" id="err-applicant_email" role="alert" aria-live="polite">
            {{ $errors->first('applicant_email') }}
          </span>
        </div>
      </div>

      {{-- ─── LANGKAH 2: Detail Loading ──────────────── --}}
      <div class="permit-section wizard-step" data-wizard-step="2">
        <div class="permit-section-head">
          <div class="permit-section-icon blue">
            <svg><use href="#i-box"/></svg>
          </div>
          <div>
            <h2>Rincian Barang</h2>
            <p>Bentuk perizinan dan barang yang akan dipindahkan.</p>
          </div>
        </div>

        {{-- Bentuk Perizinan --}}
        <div class="pf" id="pf-direction">
          <label>Bentuk Perizinan <span class="req">*</span></label>
          <div class="pf-radio-group" role="group" aria-labelledby="lbl-direction">
            @foreach(['in' => ['Barang Masuk', 'i-arrow-right'], 'out' => ['Barang Keluar', 'i-arrow-left'], 'both' => ['Masuk & Keluar', 'i-arrow-right']] as $val => [$label, $icon])
              <label class="pf-radio {{ old('direction', data_get($draft, 'direction')) === $val ? 'selected' : '' }}">
                <input type="radio" name="direction" value="{{ $val }}"
                       {{ old('direction', data_get($draft, 'direction')) === $val ? 'checked' : '' }}
                       data-validate="direction">
                <svg><use href="#{{ $icon }}"/></svg>
                <span>{{ $label }}</span>
              </label>
            @endforeach
          </div>
          <span class="pf-error" id="err-direction" role="alert" aria-live="polite">
            {{ $errors->first('direction') }}
          </span>
        </div>

        {{-- Jumlah & Satuan Barang --}}
        <div class="pf-row">
          <div class="pf" id="pf-item_count">
            <label for="item_count">Jumlah Barang <span class="req">*</span></label>
            <div class="pf-wrap">
              <svg class="pf-icon"><use href="#i-box"/></svg>
              <input id="item_count" name="item_count" type="number"
                     value="{{ old('item_count', data_get($draft, 'item_count')) }}"
                     placeholder="Contoh: 12" min="1" max="9999"
                     data-validate="item_count"
                     aria-describedby="err-item_count" required>
            </div>
            <span class="pf-error" id="err-item_count" role="alert" aria-live="polite">
              {{ $errors->first('item_count') }}
            </span>
          </div>

          <div class="pf" id="pf-item_unit">
            <label for="item_unit">Satuan Barang <span class="req">*</span></label>
            <div class="pf-wrap pf-select-wrap">
              <svg class="pf-icon"><use href="#i-grid"/></svg>
              <select id="item_unit" name="item_unit" data-validate="item_unit" aria-describedby="err-item_unit" required>
                <option value="koli" @selected(old('item_unit', data_get($draft, 'item_unit', 'koli')) === 'koli')>Koli</option>
                <option value="unit" @selected(old('item_unit', data_get($draft, 'item_unit')) === 'unit')>Unit</option>
                <option value="pack" @selected(old('item_unit', data_get($draft, 'item_unit')) === 'pack')>Pack</option>
              </select>
              <svg class="pf-select-arrow" aria-hidden="true"><use href="#i-chevron-right"/></svg>
            </div>
            <span class="pf-error" id="err-item_unit" role="alert" aria-live="polite">
              {{ $errors->first('item_unit') }}
            </span>
          </div>
        </div>

        {{-- Keterangan Barang --}}
        <div class="pf" id="pf-item_description">
          <label for="item_description">Keterangan / Deskripsi Barang <span class="req">*</span></label>
          <textarea id="item_description" name="item_description"
                    placeholder="Deskripsi barang yang akan keluar/masuk. Contoh: 5 pack minuman kemasan, 7 koli peralatan, 2 unit display stand"
                    data-validate="item_description"
                    aria-describedby="hint-item_description err-item_description"
                    rows="3" minlength="3" maxlength="500" required>{{ old('item_description', data_get($draft, 'item_description')) }}</textarea>
          <div class="pf-char-count">
            <span id="desc-count">0</span>/500
          </div>
          <span class="pf-hint" id="hint-item_description">Hanya barang sesuai deskripsi yang akan diizinkan</span>
          <span class="pf-error" id="err-item_description" role="alert" aria-live="polite">
            {{ $errors->first('item_description') }}
          </span>
        </div>
      </div>

      <div class="permit-section wizard-step" data-wizard-step="3">
        <div class="permit-section-head">
          <div class="permit-section-icon blue"><svg><use href="#i-calendar"/></svg></div>
          <div><h2>Jadwal Pergerakan</h2><p>Tentukan waktu dan masa berlaku izin loading atau unloading.</p></div>
        </div>

        <div class="pf" id="pf-movement_time">
          <label for="movement_time" id="movement-time-label">Waktu Loading / Unloading <span class="req">*</span></label>
          <div class="pf-wrap">
            <svg class="pf-icon"><use href="#i-clock"/></svg>
            <input id="movement_time" name="movement_time" type="time"
                   value="{{ old('movement_time', data_get($draft, 'movement_time', '22:00')) }}"
                   min="22:00" max="10:00" step="60"
                   data-validate="movement_time"
                   aria-describedby="hint-movement_time err-movement_time" required>
          </div>
          <span class="pf-hint" id="hint-movement_time">Diizinkan pukul 22.00 sampai 10.00 WITA keesokan harinya.</span>
          <span class="pf-error" id="err-movement_time" role="alert" aria-live="polite">{{ $errors->first('movement_time') }}</span>
        </div>

        <div class="pf-row">
          <div class="pf" id="pf-start_date">
            <label for="start_date">Tanggal Mulai <span class="req">*</span></label>
            <div class="pf-wrap">
              <svg class="pf-icon"><use href="#i-calendar"/></svg>
              <input id="start_date" name="start_date" type="date"
                     value="{{ old('start_date', data_get($draft, 'start_date')) }}"
                     min="{{ date('Y-m-d') }}" data-validate="start_date"
                     aria-describedby="err-start_date" required>
            </div>
            <span class="pf-error" id="err-start_date" role="alert" aria-live="polite">{{ $errors->first('start_date') }}</span>
          </div>

          <div class="pf" id="pf-end_date">
            <label for="end_date">Tanggal Selesai <span class="req">*</span></label>
            <div class="pf-wrap">
              <svg class="pf-icon"><use href="#i-calendar"/></svg>
              <input id="end_date" name="end_date" type="date"
                     value="{{ old('end_date', data_get($draft, 'end_date')) }}"
                     min="{{ date('Y-m-d') }}" data-max-duration-days="3"
                     data-validate="end_date" aria-describedby="err-end_date" required>
            </div>
            <span class="pf-error" id="err-end_date" role="alert" aria-live="polite">{{ $errors->first('end_date') }}</span>
            <span class="pf-hint" id="hint-end_date">Maksimal 3 hari dari tanggal mulai (contoh: tgl 1 s.d. 3).</span>
          </div>
        </div>
      </div>

    </div>{{-- /.permit-grid --}}

    {{-- ─── UPLOAD KTP / SIM ──────────────────────────────────────────── --}}
    <div class="permit-section permit-section--full wizard-step" data-wizard-step="4">
      <div class="permit-section-head">
        <div class="permit-section-icon rose">
          <svg><use href="#i-shield-check"/></svg>
        </div>
        <div>
          <h2>Dokumen Identitas</h2>
          <p>Upload foto KTP atau SIM penanggung jawab yang jelas dan terbaca (landscape/horizontal).</p>
        </div>
      </div>

      {{-- Jenis Dokumen --}}
      <div class="pf" id="pf-id_doc_type">
        <label>Jenis Dokumen Identitas <span class="req">*</span></label>
        <div class="pf-radio-group pf-radio-group--sm">
          <label class="pf-radio {{ old('id_doc_type', data_get($draft, 'id_doc_type', 'ktp')) === 'ktp' ? 'selected' : '' }}">
            <input type="radio" name="id_doc_type" value="ktp"
                   {{ old('id_doc_type', data_get($draft, 'id_doc_type', 'ktp')) === 'ktp' ? 'checked' : '' }}
                   data-validate="id_doc_type">
            <svg><use href="#i-user"/></svg>
            <span>KTP</span>
          </label>
          <label class="pf-radio {{ old('id_doc_type', data_get($draft, 'id_doc_type')) === 'sim' ? 'selected' : '' }}">
            <input type="radio" name="id_doc_type" value="sim"
                   {{ old('id_doc_type', data_get($draft, 'id_doc_type')) === 'sim' ? 'checked' : '' }}
                   data-validate="id_doc_type">
            <svg><use href="#i-arrow-right"/></svg>
            <span>SIM</span>
          </label>
        </div>
      </div>

      {{-- Upload Area --}}
      <div class="pf" id="pf-id_doc">
        <div class="id-upload-area" id="idUploadArea" tabindex="0" role="button"
             aria-label="Area upload foto KTP/SIM">
          <input id="id_doc" name="id_doc" type="file"
                 accept="image/jpeg,image/jpg,image/png,image/webp"
                 class="id-upload-input"
                 data-validate="id_doc"
                 data-upload-error="{{ $errors->has('id_doc') ? 'true' : 'false' }}"
                 aria-describedby="err-id_doc" required>
          <div class="id-upload-prompt" id="idUploadPrompt">
            <div class="id-upload-icon">
              <svg><use href="#i-shield-check"/></svg>
            </div>
            <div class="id-upload-text">
              <strong>Klik atau seret foto ke sini</strong>
              <span>JPG, PNG, atau WebP; maks. 8 MB. Foto besar akan dioptimalkan otomatis.</span>
            </div>
          </div>
          <div class="id-upload-preview" id="idUploadPreview" hidden>
            <img id="idPreviewImg" src="" alt="Preview dokumen identitas">
            <div class="id-upload-preview-info">
              <span id="idPreviewName"></span>
              <button type="button" class="id-upload-remove" id="idUploadRemove" aria-label="Hapus file">
                <svg><use href="#i-trash"/></svg>
              </button>
            </div>
          </div>
        </div>
        <span class="pf-error" id="err-id_doc" role="alert" aria-live="polite">
          {{ $errors->first('id_doc') }}
        </span>
        <div class="id-upload-validation" id="idValidationFeedback" hidden>
          <svg aria-hidden="true"><use href="#i-info"/></svg>
          <span id="idValidationMsg"></span>
        </div>
      </div>

      {{-- Field surat izin/perintah dinonaktifkan sementara karena belum digunakan.
      <div class="pf" id="pf-instruction_letter">
        <label for="instruction_letter">Surat Izin atau Surat Perintah <span class="req">*</span></label>
        <div class="id-upload-area" id="instructionUploadArea" tabindex="0" role="button" aria-label="Area upload surat izin atau surat perintah">
          <input id="instruction_letter" name="instruction_letter" type="file"
                 accept="application/pdf,image/jpeg,image/jpg,image/png,image/webp"
                 class="id-upload-input" data-validate="instruction_letter"
                 data-upload-error="{{ $errors->has('instruction_letter') ? 'true' : 'false' }}"
                 aria-describedby="err-instruction_letter" required>
          <div class="id-upload-prompt" id="instructionUploadPrompt">
            <div class="id-upload-icon"><svg><use href="#i-file"/></svg></div>
            <div class="id-upload-text"><strong>Klik atau seret surat ke sini</strong><span>PDF, JPG, PNG, atau WebP; maks. 8 MB. Foto besar akan dioptimalkan otomatis.</span></div>
          </div>
          <div class="id-upload-preview" id="instructionUploadPreview" hidden>
            <img id="instructionPreviewImg" src="" alt="Preview surat izin atau surat perintah" hidden>
            <span class="id-upload-preview-file" id="instructionPreviewFile"><svg><use href="#i-file"/></svg></span>
            <div class="id-upload-preview-info">
              <span class="id-upload-preview-name" id="instructionPreviewName"></span>
              <button type="button" class="id-upload-remove" id="instructionUploadRemove" aria-label="Hapus surat izin atau surat perintah"><svg><use href="#i-trash"/></svg></button>
            </div>
          </div>
        </div>
        <span class="pf-error" id="err-instruction_letter" role="alert" aria-live="polite">{{ $errors->first('instruction_letter') }}</span>
      </div>
      --}}
    </div>

    {{-- ─── LANGKAH 5: Ringkasan & Konfirmasi ──────────────────────────── --}}
    <div class="permit-section permit-section--full wizard-step" data-wizard-step="5">
      <div class="permit-section-head">
        <div class="permit-section-icon amber">
          <svg><use href="#i-check"/></svg>
        </div>
        <div>
          <h2>Ringkasan Permohonan</h2>
          <p>Periksa kembali semua data sebelum mengajukan.</p>
        </div>
      </div>

      {{-- Review: Data Pemohon --}}
      <div class="review-section">
        <div class="review-section-title">
          <svg><use href="#i-user"/></svg>
          Data Pemohon
          <button type="button" class="review-edit-link" data-goto-step="1">Ubah</button>
        </div>
        <dl class="review-dl">
          <dt>Nama Tenant</dt><dd id="rv-tenant_name">-</dd>
          <dt>Nama PIC</dt><dd id="rv-applicant_name">-</dd>
          <dt>Nomor HP</dt><dd id="rv-applicant_phone">-</dd>
          <dt>Email</dt><dd id="rv-applicant_email">-</dd>
        </dl>
      </div>

      {{-- Review: Detail Barang --}}
      <div class="review-section">
        <div class="review-section-title">
          <svg><use href="#i-box"/></svg>
          Detail Barang
          <button type="button" class="review-edit-link" data-goto-step="2">Ubah</button>
        </div>
        <dl class="review-dl">
          <dt>Arah</dt><dd id="rv-direction">-</dd>
          <dt>Jumlah Barang</dt><dd id="rv-item_count">-</dd>
          <dt>Keterangan</dt><dd id="rv-item_description">-</dd>
        </dl>
      </div>

      <div class="review-section">
        <div class="review-section-title">
          <svg><use href="#i-calendar"/></svg>
          Jadwal Pergerakan
          <button type="button" class="review-edit-link" data-goto-step="3">Ubah</button>
        </div>
        <dl class="review-dl">
          <dt id="rv-movement_time_label">Waktu Loading / Unloading</dt><dd id="rv-movement_time">-</dd>
          <dt>Tanggal Mulai</dt><dd id="rv-start_date">-</dd>
          <dt>Tanggal Selesai</dt><dd id="rv-end_date">-</dd>
        </dl>
      </div>

      {{-- Review: Dokumen Identitas --}}
      <div class="review-section">
        <div class="review-section-title">
          <svg><use href="#i-shield-check"/></svg>
          Dokumen Identitas
          <button type="button" class="review-edit-link" data-goto-step="4">Ubah</button>
        </div>
        <dl class="review-dl">
          <dt>Jenis Dokumen</dt><dd id="rv-id_doc_type">-</dd>
          {{-- <dt>Surat Izin / Perintah</dt><dd id="rv-instruction_letter">-</dd> --}}
        </dl>
        <div class="review-doc-preview" id="rv-doc-preview" hidden>
          <svg><use href="#i-shield-check"/></svg>
          <span id="rv-doc-name">-</span>
        </div>
      </div>

      <p class="review-agree-note">
        Dengan mengajukan permohonan ini, Anda menyatakan bahwa seluruh informasi di atas benar
        dan Anda bertanggung jawab penuh atas kegiatan loading yang dilakukan.
      </p>
    </div>

    {{-- ─── SUBMIT (Desktop only) ──────────────────────────────────────────── --}}
    <div class="permit-submit-row">
      <p class="permit-submit-note">
        Dengan mengajukan permohonan ini, Anda menyatakan bahwa informasi yang diberikan benar
        dan bertanggung jawab atas kegiatan loading yang dilakukan.
      </p>
      <div class="permit-submit-actions">
        <a href="{{ route('portal.dashboard') }}" class="btn-secondary">Batal</a>
        <button type="submit" class="btn-primary" id="submitBtn" disabled>
          <span class="btn-label" data-idle-label="Ajukan Permohonan">Ajukan Permohonan</span>
          <span class="btn-spinner" aria-hidden="true"></span>
        </button>
      </div>
    </div>

    {{-- ─── MOBILE WIZARD BOTTOM BAR ────────────────────────────────────── --}}
    <div class="mobile-wizard-nav" id="mobileWizardNav">
      <button type="button" class="btn-wizard-prev" id="wizardPrevBtn" style="display:none;">
        <svg><use href="#i-chevron-left"/></svg>
        <span>Sebelumnya</span>
      </button>
      <button type="button" class="btn-wizard-next" id="wizardNextBtn">
        <span>Lanjut</span>
        <svg><use href="#i-chevron-right"/></svg>
      </button>
      <button type="submit" class="btn-wizard-submit" id="wizardSubmitBtn" style="display:none;" disabled>
        <svg><use href="#i-check"/></svg>
        <span class="btn-label" data-idle-label="Ajukan Permohonan">Ajukan Permohonan</span>
        <span class="btn-spinner" aria-hidden="true"></span>
      </button>
    </div>

      </form>
    </div>

    <aside class="permit-context-rail" aria-label="Ringkasan ketentuan loading">
      <h2>Panduan Pengajuan</h2>
      <ul class="permit-context-list">
        <li><svg><use href="#i-clock"/></svg><span>Estimasi pengisian: 5-10 menit</span></li>
        <li><svg><use href="#i-calendar"/></svg><span>Masa berlaku: Maksimal 3 hari kalender</span></li>
        <li><svg><use href="#i-shield-check"/></svg><span>Lampiran wajib: KTP atau SIM penanggung jawab (JPG, PNG, atau WebP)</span></li>
        <li><svg><use href="#i-check"/></svg><span>Divisi pemeriksa: Tenant Relationship (TR)</span></li>
      </ul>
      <div style="padding-top: 12px; border-top: 1px solid var(--c-border); font-size: var(--text-xs); color: var(--c-text-2);">
        Jam operasional loading/unloading barang berlaku pukul <strong>22.00 - 10.00 WITA</strong>.
      </div>
    </aside>
  </div>
</div>
<x-form-presence-tracker type="loading" />
@endsection

@push('scripts')
<script src="{{ asset('form-image.js') }}?v={{ filemtime(public_path('form-image.js')) }}"></script>
<script nonce="{{ request()->attributes->get('csp_nonce') }}">
(function () {
  'use strict';
  const form = document.getElementById('loadingForm');

  // ── Tanggal: max 3 hari dari start ─────────────────────────────────────────
  const startInput = document.getElementById('start_date');
  const endInput   = document.getElementById('end_date');
  const movementInput = document.getElementById('movement_time');

  function updateEndDateConstraints() {
    if (!startInput.value) return;
    const start = new Date(startInput.value + 'T00:00:00');

    // Min end = start date
    endInput.min = startInput.value;

    // Max end = start + 2 days (inclusive 3 days: tgl 1 s.d. 3)
    const maxEnd = new Date(start);
    maxEnd.setDate(maxEnd.getDate() + 2);
    const yyyy = maxEnd.getFullYear();
    const mm = String(maxEnd.getMonth() + 1).padStart(2, '0');
    const dd = String(maxEnd.getDate()).padStart(2, '0');
    const maxStr = `${yyyy}-${mm}-${dd}`;
    endInput.max = maxStr;

    // Reset if current end_date violates new max
    if (endInput.value && endInput.value > maxStr) {
      endInput.value = maxStr;
      showEndDateHint('Tanggal selesai disesuaikan ke maksimal 3 hari.');
    } else {
      clearEndDateHint();
    }
    validateField(endInput);
  }

  function showEndDateHint(msg) {
    const hint = document.getElementById('hint-end_date');
    if (hint) { hint.textContent = msg; hint.classList.add('pf-hint--warn'); }
  }

  function clearEndDateHint() {
    const hint = document.getElementById('hint-end_date');
    if (hint) { hint.textContent = 'Maksimal 3 hari dari tanggal mulai (contoh: tgl 1 s.d. 3).'; hint.classList.remove('pf-hint--warn'); }
  }

  function enforceEndDateConstraints() {
    updateEndDateConstraints();
    if (!endInput?.value) return;
    if (endInput.value < endInput.min) endInput.value = endInput.min;
    if (endInput.max && endInput.value > endInput.max) {
      endInput.value = endInput.max;
      showEndDateHint('Tanggal selesai disesuaikan ke maksimal 3 hari.');
    }
  }

  startInput?.addEventListener('input', updateEndDateConstraints);
  startInput?.addEventListener('change', updateEndDateConstraints);
  endInput?.addEventListener('input', enforceEndDateConstraints);
  endInput?.addEventListener('change', enforceEndDateConstraints);

  function normalizeMovementTime() {
    if (!movementInput?.value) {
      movementInput.value = '22:00';
      return;
    }

    const [hours, minutes] = movementInput.value.split(':').map(Number);
    const totalMinutes = (hours * 60) + minutes;
    if (totalMinutes > (10 * 60) && totalMinutes < (22 * 60)) {
      movementInput.value = '22:00';
      const hint = document.getElementById('hint-movement_time');
      if (hint) hint.textContent = 'Waktu disesuaikan ke 22.00 WITA. Pilihan yang tersedia adalah pukul 22.00 sampai 10.00 keesokan harinya.';
      validateField(movementInput);
    }
  }

  movementInput?.addEventListener('input', normalizeMovementTime);
  movementInput?.addEventListener('change', normalizeMovementTime);

  // ── Radio styling ──────────────────────────────────────────────────────────
  function syncMovementTimeLabel() {
    const direction = document.querySelector('[name="direction"]:checked')?.value;
    const labels = { in: 'Waktu Unloading', out: 'Waktu Loading', both: 'Waktu Loading & Unloading' };
    const label = document.getElementById('movement-time-label');
    if (label) label.firstChild.textContent = `${labels[direction] || 'Waktu Loading / Unloading'} `;
  }

  document.querySelectorAll('.pf-radio-group').forEach(group => {
    group.querySelectorAll('input[type="radio"]').forEach(radio => {
      radio.addEventListener('change', () => {
        group.querySelectorAll('.pf-radio').forEach(lbl => lbl.classList.remove('selected'));
        if (radio.checked) radio.closest('.pf-radio').classList.add('selected');
        validateField(radio);
        if (radio.name === 'direction') syncMovementTimeLabel();
      });
    });
  });
  syncMovementTimeLabel();

  // ── Char counter ───────────────────────────────────────────────────────────
  const descTextarea = document.getElementById('item_description');
  const descCount    = document.getElementById('desc-count');
  if (descTextarea && descCount) {
    descTextarea.addEventListener('input', () => {
      descCount.textContent = descTextarea.value.length;
    });
    descCount.textContent = descTextarea.value.length;
  }

  // ── KTP/SIM Upload & Preview ───────────────────────────────────────────────
  const fileInput   = document.getElementById('id_doc');
  const uploadArea  = document.getElementById('idUploadArea');
  const prompt      = document.getElementById('idUploadPrompt');
  const preview     = document.getElementById('idUploadPreview');
  const previewImg  = document.getElementById('idPreviewImg');
  const previewName = document.getElementById('idPreviewName');
  const removeBtn   = document.getElementById('idUploadRemove');
  const validFb     = document.getElementById('idValidationFeedback');
  const validMsg    = document.getElementById('idValidationMsg');

  function showPreview(file) {
    const reader = new FileReader();
    reader.onload = (e) => {
      previewImg.src = e.target.result;
      previewName.textContent = file.name;
      prompt.hidden = true;
      preview.hidden = false;
      uploadArea.classList.add('has-file');

      const img = new Image();
      img.onload = () => {
        if (img.width < 200 || img.height < 100) {
          showValidationFeedback('Gambar terlalu kecil. Gunakan foto yang lebih jelas.', 'warn');
        } else {
          showValidationFeedback('Foto siap diunggah. Pastikan tulisan dan seluruh bagian dokumen terlihat jelas.', 'ok');
        }
      };
      img.src = e.target.result;
    };
    reader.readAsDataURL(file);
  }

  function showValidationFeedback(msg, type) {
    validFb.hidden = false;
    validMsg.textContent = msg;
    validFb.className = 'id-upload-validation id-upload-validation--' + type;
  }

  function clearUpload() {
    fileInput.value = '';
    previewImg.src = '';
    previewName.textContent = '';
    prompt.hidden = false;
    preview.hidden = true;
    uploadArea.classList.remove('has-file');
    validFb.hidden = true;
    fieldStates['id_doc'] = 'empty';
    updateSubmitButton();
    populateReview();
  }

  fileInput?.addEventListener('change', async () => {
    if (!fileInput.files[0]) return;
    try {
      await window.prepareIdentityImage(fileInput);
    } catch (error) {
      setFieldError('id_doc', error.message || 'Foto tidak dapat diproses.');
      clearUpload();
      return;
    }

    const file = fileInput.files[0];
    const extension = file.name.split('.').pop()?.toLowerCase();
    const supportedExtension = ['jpg', 'jpeg', 'png', 'webp'].includes(extension);
    if ((file.type && !['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) || (!file.type && !supportedExtension)) {
      setFieldError('id_doc', 'Gunakan foto JPG, PNG, atau WebP.');
      clearUpload();
      return;
    }
    if (file.size > 8 * 1024 * 1024) {
      setFieldError('id_doc', 'Ukuran file melebihi 8 MB. Pilih foto lain yang lebih kecil.');
      clearUpload();
      return;
    }
    clearFieldError('id_doc');
    showPreview(file);
    fieldStates['id_doc'] = 'valid';
    updateSubmitButton();
  });

  {{-- Upload surat izin/perintah dinonaktifkan bersama field formulirnya.
  const instructionLetterInput = document.getElementById('instruction_letter');
  const instructionUploadArea = document.getElementById('instructionUploadArea');
  const instructionUploadPrompt = document.getElementById('instructionUploadPrompt');
  const instructionUploadPreview = document.getElementById('instructionUploadPreview');
  const instructionPreviewImg = document.getElementById('instructionPreviewImg');
  const instructionPreviewFile = document.getElementById('instructionPreviewFile');
  const instructionPreviewName = document.getElementById('instructionPreviewName');
  const instructionUploadRemove = document.getElementById('instructionUploadRemove');

  const clearInstructionUpload = (preserveError = false) => {
    instructionLetterInput.value = '';
    instructionPreviewImg.src = '';
    instructionPreviewImg.hidden = true;
    instructionPreviewFile.hidden = false;
    instructionPreviewName.textContent = '';
    instructionUploadPrompt.hidden = false;
    instructionUploadPreview.hidden = true;
    instructionUploadArea.classList.remove('has-file');
    fieldStates.instruction_letter = 'empty';
    if (!preserveError) clearFieldError('instruction_letter');
    updateSubmitButton();
    populateReview();
  };

  const showInstructionPreview = file => {
    instructionPreviewName.textContent = file.name;
    instructionUploadPrompt.hidden = true;
    instructionUploadPreview.hidden = false;
    instructionUploadArea.classList.add('has-file');
    const isImage = file.type.startsWith('image/') || /\.(jpe?g|png|webp)$/i.test(file.name);
    instructionPreviewImg.hidden = !isImage;
    instructionPreviewFile.hidden = isImage;
    if (!isImage) return;
    const reader = new FileReader();
    reader.addEventListener('load', event => { instructionPreviewImg.src = event.target.result; }, { once: true });
    reader.readAsDataURL(file);
  };

  instructionLetterInput?.addEventListener('change', async () => {
    let file = instructionLetterInput.files?.[0];
    if (!file) return;
    if (file.type.startsWith('image/') || /\.(jpe?g|png|webp)$/i.test(file.name)) {
      try {
        await window.prepareIdentityImage(instructionLetterInput);
      } catch (error) {
        setFieldError('instruction_letter', error.message || 'Foto surat tidak dapat diproses.');
        clearInstructionUpload(true);
        return;
      }
    }
    file = instructionLetterInput.files?.[0];
    const validType = file && (['application/pdf', 'image/jpeg', 'image/png', 'image/webp'].includes(file.type) || /\.(pdf|jpe?g|png|webp)$/i.test(file.name));
    if (!validType) {
      setFieldError('instruction_letter', 'Gunakan file PDF, JPG, PNG, atau WebP.');
      clearInstructionUpload(true);
      return;
    }
    if (file.size > 8 * 1024 * 1024) {
      setFieldError('instruction_letter', 'Ukuran file melebihi 8 MB.');
      clearInstructionUpload(true);
      return;
    }
    validateField(instructionLetterInput);
    showInstructionPreview(file);
    populateReview();
  });

  instructionUploadRemove?.addEventListener('click', () => clearInstructionUpload());
  instructionUploadArea?.addEventListener('dragover', event => { event.preventDefault(); instructionUploadArea.classList.add('drag-over'); });
  instructionUploadArea?.addEventListener('dragleave', () => instructionUploadArea.classList.remove('drag-over'));
  instructionUploadArea?.addEventListener('drop', event => {
    event.preventDefault();
    instructionUploadArea.classList.remove('drag-over');
    const file = event.dataTransfer?.files[0];
    if (!file) return;
    const transfer = new DataTransfer();
    transfer.items.add(file);
    instructionLetterInput.files = transfer.files;
    instructionLetterInput.dispatchEvent(new Event('change'));
  });
  instructionUploadArea?.addEventListener('keydown', event => {
    if (event.key === ' ' || event.key === 'Enter') {
      event.preventDefault();
      instructionLetterInput.click();
    }
  });
  --}}

  removeBtn?.addEventListener('click', clearUpload);

  // Drag & drop
  uploadArea?.addEventListener('dragover', (e) => { e.preventDefault(); uploadArea.classList.add('drag-over'); });
  uploadArea?.addEventListener('dragleave', () => uploadArea.classList.remove('drag-over'));
  uploadArea?.addEventListener('drop', (e) => {
    e.preventDefault();
    uploadArea.classList.remove('drag-over');
    const file = e.dataTransfer?.files[0];
    if (file && file.type.startsWith('image/')) {
      const dt = new DataTransfer();
      dt.items.add(file);
      fileInput.files = dt.files;
      fileInput.dispatchEvent(new Event('change'));
    }
  });

  // Keyboard: open file dialog on Space/Enter
  uploadArea?.addEventListener('keydown', (e) => {
    if (e.key === ' ' || e.key === 'Enter') { e.preventDefault(); fileInput.click(); }
  });

  // ── Generic field validation ───────────────────────────────────────────────
  const fieldStates = {};

  const RULES = {
    'tenant_name':      v => !v ? 'Nama tenant wajib diisi.' : v.length < 2 ? 'Nama terlalu singkat.' : null,
    'applicant_name':   v => !v ? 'Nama PIC wajib diisi.' : v.length < 2 ? 'Nama terlalu singkat.' : null,
    'applicant_phone':  v => !v ? 'Nomor HP wajib diisi.' : !/^[\d\+\-\s\(\)]{9,25}$/.test(v) ? 'Format nomor HP tidak valid.' : null,
    'applicant_email':  v => !v ? 'Email wajib diisi.' : !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v) ? 'Format email tidak valid.' : null,
    'direction':        (_, el) => !document.querySelector('[name="direction"]:checked') ? 'Bentuk perizinan wajib dipilih.' : null,
    'movement_time': v => {
      if (!v) return 'Waktu loading atau unloading wajib diisi.';
      if (!/^([01]\d|2[0-3]):[0-5]\d$/.test(v)) return 'Format waktu tidak valid.';

      const [hours, minutes] = v.split(':').map(Number);
      const totalMinutes = (hours * 60) + minutes;

      return totalMinutes > (10 * 60) && totalMinutes < (22 * 60)
        ? 'Waktu hanya diizinkan pukul 22.00 sampai 10.00 WITA.'
        : null;
    },
    'start_date':       v => !v ? 'Tanggal mulai wajib diisi.' : new Date(v + 'T00:00:00') < new Date(new Date().toDateString()) ? 'Tanggal tidak boleh sebelum hari ini.' : null,
    'end_date':         v => {
      if (!v) return 'Tanggal selesai wajib diisi.';
      const s = startInput?.value;
      if (s && v < s) return 'Tanggal selesai tidak boleh sebelum tanggal mulai.';
      if (s) {
        const diff = Math.round((new Date(v + 'T00:00:00') - new Date(s + 'T00:00:00')) / 86400000);
        if (diff > 2) return 'Tanggal selesai maksimal 3 hari dari tanggal mulai (contoh: tgl 1 s.d. 3).';
      }
      return null;
    },
    'item_count':       v => !v ? 'Jumlah barang wajib diisi.' : (parseInt(v) < 1 || parseInt(v) > 9999) ? 'Jumlah harus antara 1-9999.' : null,
    'item_unit':        v => !v ? 'Satuan barang wajib diisi.' : v.length > 30 ? 'Maksimal 30 karakter.' : null,
    'item_description': v => !v ? 'Deskripsi barang wajib diisi.' : v.length < 3 ? 'Deskripsi minimal 3 karakter.' : v.length > 500 ? 'Maksimal 500 karakter.' : null,
    'id_doc_type':      (_, el) => !document.querySelector('[name="id_doc_type"]:checked') ? 'Pilih jenis dokumen.' : null,
    'id_doc':           () => null, // Handled separately via file input
    // 'instruction_letter': () => document.getElementById('instruction_letter')?.files[0] ? null : 'Surat izin atau perintah wajib diunggah.',
  };

  function setFieldError(rule, msg) {
    const errEl = document.getElementById('err-' + rule);
    const wrap  = document.getElementById('pf-' + rule);
    if (errEl) errEl.textContent = msg;
    wrap?.classList.add('pf--invalid');
    wrap?.classList.remove('pf--valid');
    fieldStates[rule] = 'invalid';
    updateSubmitButton();
  }

  function clearFieldError(rule) {
    const errEl = document.getElementById('err-' + rule);
    const wrap  = document.getElementById('pf-' + rule);
    if (errEl) errEl.textContent = '';
    wrap?.classList.remove('pf--invalid');
    fieldStates[rule] = 'valid';
    updateSubmitButton();
  }

  function validateField(input) {
    const rule = input.dataset.validate;
    if (!rule || !RULES[rule]) return;

    const val = (input.type === 'radio' || input.type === 'checkbox') ? input.value : input.value.trim();
    const error = RULES[rule](val, input);

    if (error) setFieldError(rule, error);
    else { clearFieldError(rule); document.getElementById('pf-' + rule)?.classList.add('pf--valid'); }
  }

  function updateSubmitButton() {
    const desktopBtn = document.getElementById('submitBtn');
    const mobileBtn  = document.getElementById('wizardSubmitBtn');
    const required = ['tenant_name','applicant_name','applicant_phone','applicant_email','direction','movement_time','start_date','end_date','item_count','item_unit','item_description','id_doc'];
    const allValid = required.every(r => fieldStates[r] === 'valid');
    if (desktopBtn) desktopBtn.disabled = !allValid;
    if (mobileBtn)  mobileBtn.disabled = !allValid;
  }

  document.querySelectorAll('[data-validate]').forEach(input => {
    const isRadioOrCheck = (input.type === 'radio' || input.type === 'checkbox');
    const ev = isRadioOrCheck ? 'change' : 'input';
    input.addEventListener(ev, () => validateField(input));
    input.addEventListener('blur', () => validateField(input));
    if (isRadioOrCheck ? input.checked : Boolean(input.value)) {
      validateField(input);
    }
  });
  updateEndDateConstraints();
  normalizeMovementTime();

  // ── Mobile Wizard Logic ───────────────────────────────────────────────────
  let currentStep = 1;
  const draftStep = document.getElementById('draftStep');
  const totalSteps = 5;

  const stepRequiredFields = {
    1: ['tenant_name', 'applicant_name', 'applicant_phone', 'applicant_email'],
    2: ['direction', 'item_count', 'item_unit', 'item_description'],
    3: ['movement_time', 'start_date', 'end_date'],
    4: ['id_doc'],
    5: []
  };

  const prevBtn = document.getElementById('wizardPrevBtn');
  const nextBtn = document.getElementById('wizardNextBtn');
  const wizardSubmitBtn = document.getElementById('wizardSubmitBtn');

  // Populate review fields when entering step 4
  function populateReview() {
    const directionMap = { in: 'Barang Masuk', out: 'Barang Keluar', both: 'Masuk & Keluar' };
    const set = (id, val) => { const el = document.getElementById(id); if (el) el.textContent = val || '-'; };

    set('rv-tenant_name',     document.getElementById('tenant_name')?.value);
    set('rv-applicant_name',  document.getElementById('applicant_name')?.value);
    set('rv-applicant_phone', document.getElementById('applicant_phone')?.value);
    const email = document.getElementById('applicant_email')?.value;
    set('rv-applicant_email', email || '-');

    const dirVal = document.querySelector('[name="direction"]:checked')?.value;
    set('rv-direction', dirVal ? directionMap[dirVal] : '-');
    const movementLabels = { in: 'Waktu Unloading', out: 'Waktu Loading', both: 'Waktu Loading & Unloading' };
    set('rv-movement_time_label', movementLabels[dirVal] || 'Waktu Loading / Unloading');
    const movementTime = document.getElementById('movement_time')?.value;
    set('rv-movement_time', movementTime ? `${movementTime} WITA` : '-');

    const startDate = document.getElementById('start_date')?.value;
    const endDate   = document.getElementById('end_date')?.value;
    const fmtDate = d => d ? new Date(d + 'T00:00:00').toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' }) : '-';
    set('rv-start_date', fmtDate(startDate));
    set('rv-end_date',   fmtDate(endDate));

    const count = document.getElementById('item_count')?.value;
    const unit  = document.getElementById('item_unit')?.value || 'koli';
    set('rv-item_count', count ? `${count} ${unit}` : '-');

    const desc = document.getElementById('item_description')?.value;
    set('rv-item_description', desc || '-');

    const docType = document.querySelector('[name="id_doc_type"]:checked')?.value;
    set('rv-id_doc_type', docType ? docType.toUpperCase() : '-');
    // set('rv-instruction_letter', document.getElementById('instruction_letter')?.files[0]?.name || '-');

    const docFile = fileInput?.files[0];
    const docPreview = document.getElementById('rv-doc-preview');
    const docName    = document.getElementById('rv-doc-name');
    if (docFile && docPreview && docName) {
      docName.textContent = docFile.name;
      docPreview.hidden = false;
    } else if (docPreview) {
      docPreview.hidden = true;
    }
  }

  function setStep(step) {
    if (step < 1 || step > totalSteps) return;
    currentStep = step;
    if (draftStep) draftStep.value = String(step);

    if (step === 5) {
      populateReview();
      updateSubmitButton();
    }

    // Show/hide wizard-step cards on mobile
    document.querySelectorAll('.wizard-step').forEach(el => {
      const stepNum = parseInt(el.getAttribute('data-wizard-step'), 10);
      el.classList.toggle('active', stepNum === currentStep);
    });

    // Update wizard stepper indicators in header
    document.querySelectorAll('.wizard-step-indicator').forEach(ind => {
      const s = parseInt(ind.getAttribute('data-step'), 10);
      ind.classList.remove('active', 'completed');
      if (s === currentStep) ind.classList.add('active');
      else if (s < currentStep) ind.classList.add('completed');
      ind.setAttribute('aria-current', s === currentStep ? 'step' : 'false');
    });

    // Update connector lines
    document.querySelectorAll('.wizard-line').forEach(line => {
      const l = parseInt(line.getAttribute('data-line'), 10);
      line.classList.toggle('completed', l < currentStep);
    });

    document.querySelector(`.wizard-step-indicator[data-step="${currentStep}"]`)
      ?.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'center' });

    // Button visibility
    if (prevBtn) prevBtn.style.display = (currentStep > 1) ? 'inline-flex' : 'none';
    if (nextBtn) nextBtn.style.display = (currentStep < totalSteps) ? 'inline-flex' : 'none';
    if (wizardSubmitBtn) wizardSubmitBtn.style.display = (currentStep === totalSteps) ? 'inline-flex' : 'none';

    // Scroll to wizard header on mobile
    if (window.innerWidth < 860) {
      document.querySelector('.mobile-wizard-header')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
  }

  function validateStep(step) {
    const requiredList = stepRequiredFields[step] || [];
    let isValid = true;
    requiredList.forEach(rule => {
      if (rule === 'id_doc') {
        if (!fileInput?.files[0]) {
          setFieldError('id_doc', 'Upload foto KTP atau SIM wajib dilampirkan.');
          isValid = false;
        }
      } else {
        const input = document.querySelector(`[data-validate="${rule}"]`);
        if (input) {
          validateField(input);
          if (fieldStates[rule] !== 'valid') isValid = false;
        }
      }
    });
    return isValid;
  }

  function focusStepError(step) {
    const section = form.querySelector(`[data-wizard-step="${step}"]`);
    const invalid = section?.querySelector('[aria-invalid="true"], :invalid');
    requestAnimationFrame(() => {
      invalid?.focus({ preventScroll: true });
      invalid?.scrollIntoView({ behavior: 'smooth', block: 'center' });
      window.showToast?.('Periksa field yang ditandai pada langkah ini.', 'error');
    });
  }

  prevBtn?.addEventListener('click', () => {
    if (currentStep > 1) setStep(currentStep - 1);
  });

  nextBtn?.addEventListener('click', () => {
    if (validateStep(currentStep)) setStep(currentStep + 1);
    else focusStepError(currentStep);
  });

  const reviewEditTargets = {
    1: { section: '#pf-tenant_name', field: '#tenant_name' },
    2: { section: '#pf-direction', field: '[name="direction"]' },
    3: { section: '#pf-movement_time', field: '#movement_time' },
    4: { section: '#pf-id_doc', field: '#idUploadArea' }
  };

  function goToReviewField(step) {
    const target = reviewEditTargets[step];
    if (!target) return;

    setStep(step);

    window.requestAnimationFrame(() => {
      document.querySelector(target.section)?.scrollIntoView({
        behavior: 'smooth',
        block: 'center'
      });
      document.querySelector(target.field)?.focus({ preventScroll: true });
    });
  }

  // Review "Ubah" links jump to the related section and field.
  document.querySelectorAll('[data-goto-step]').forEach(btn => {
    btn.addEventListener('click', () => {
      const target = parseInt(btn.getAttribute('data-goto-step'), 10);
      goToReviewField(target);
    });
  });

  // Clicking completed step indicators in the header
  document.querySelectorAll('.wizard-step-indicator').forEach(ind => {
    ind.addEventListener('click', () => {
      const targetStep = parseInt(ind.getAttribute('data-step'), 10);
      if (targetStep < currentStep) {
        setStep(targetStep);
      } else if (targetStep === currentStep + 1 && validateStep(currentStep)) {
        setStep(targetStep);
      }
    });
    ind.style.cursor = 'pointer';
  });

  const serverError = [...form.querySelectorAll('.wizard-step .pf-error')]
    .find(error => error.textContent.trim());
  const errorStep = Number(serverError?.closest('.wizard-step')?.dataset.wizardStep);
  const restoredStep = Math.min(4, Math.max(1, Number(draftStep?.value) || 1));
  setStep(errorStep || restoredStep);

  const loadingForm = document.getElementById('loadingForm');
  loadingForm?.addEventListener('input', populateReview);
  loadingForm?.addEventListener('change', populateReview);
  populateReview();


  // ── Form submit ────────────────────────────────────────────────────────────
  loadingForm?.addEventListener('submit', (e) => {
    let hasError = false;
    document.querySelectorAll('[data-validate]').forEach(input => {
      validateField(input);
      const rule = input.dataset.validate;
      if (rule && fieldStates[rule] === 'invalid') hasError = true;
    });
    if (!fileInput?.files[0]) {
      setFieldError('id_doc', 'Upload foto KTP atau SIM wajib dilampirkan.');
      hasError = true;
    }
    if (hasError) {
      e.preventDefault();
      // On mobile jump to first step with an error
      for (let s = 1; s <= 4; s++) {
        const reqs = stepRequiredFields[s] || [];
        const hasStepErr = reqs.some(r => r === 'id_doc'
          ? !fileInput?.files[0]
          : fieldStates[r] !== 'valid'
        );
        if (hasStepErr) {
          setStep(s);
          focusStepError(s);
          break;
        }
      }
      return;
    }

    loadingForm.dispatchEvent(new Event('permit-draft:submitting'));

    // Show loading state on desktop and mobile submit buttons
    const desktopBtn = document.getElementById('submitBtn');
    if (desktopBtn) {
      desktopBtn.classList.add('loading');
      desktopBtn.disabled = true;
      desktopBtn.querySelector('.btn-label').textContent = 'Mengajukan...';
    }
    if (wizardSubmitBtn) {
      wizardSubmitBtn.disabled = true;
      wizardSubmitBtn.classList.add('loading');
      wizardSubmitBtn.querySelector('.btn-label').textContent = 'Mengajukan...';
    }
    window.showPermitSubmitProgress?.('Mengirim permohonan loading / unloading');
  });

})();
</script>
<script src="{{ asset('permit-draft.js') }}"></script>
@endpush
