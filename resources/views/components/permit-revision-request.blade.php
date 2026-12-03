@props(['permit'])

@php
  $revisionFields = app(\App\Services\PermitRevisionService::class)->fieldsFor($permit);
  $revisionType = $permit instanceof \App\Models\LoadingPermit ? 'loading' : 'work';
  $selectedFields = array_intersect(array_keys($revisionFields), (array) old('fields', []));
  $selectionError = $errors->first('fields') ?: $errors->first('fields.*');
  $reopenPicker = $selectionError !== '' || collect(array_keys($revisionFields))->contains(fn ($field) => $errors->has("reasons.{$field}"));
  $hasRevision = $reopenPicker ? '1' : old('has_revision', $selectedFields !== [] ? '1' : '0');
  $coordinationError = $errors->first('coordination_notes') ?: $errors->first('reasons.'.\App\Services\PermitRevisionService::MEP_COORDINATION_FIELD);
  $isMepPermit = $permit instanceof \App\Models\WorkPermit && $permit->assigned_division === 'MEP';
  $coordinationRequired = $isMepPermit ? old('coordination_required', '0') : '0';
  $depositChoice = $isMepPermit
    ? old('deposit_required', $permit->deposit_required === null ? null : ($permit->deposit_required ? '1' : '0'))
    : null;
  $defaultRecipientName = $isMepPermit ? $permit->defaultDepositInvoiceRecipientName() : '';
  $draftRecipientName = $isMepPermit
    ? old(
      'deposit_invoice_recipient_name',
      $permit->deposit_invoice_recipient_source === \App\Models\WorkPermit::DEPOSIT_INVOICE_RECIPIENT_SOURCE_CUSTOM
        ? ($permit->deposit_invoice_recipient_name ?? '')
        : '',
    )
    : '';
  $draftRecipientAddress = $isMepPermit
    ? old('deposit_invoice_recipient_address', $permit->deposit_invoice_recipient_address ?? '')
    : '';
@endphp

<section class="permit-revision-request" aria-labelledby="revisionRequestTitle">
  <div class="permit-revision-request-head">
    <h3 id="revisionRequestTitle">{{ $isMepPermit ? 'Pemeriksaan Engineering' : 'Minta Perbaikan Data' }}</h3>
    <p>{{ $isMepPermit ? 'Catat tindak lanjut dan keputusan deposit dalam satu pemeriksaan.' : 'Pilih field yang perlu diperbaiki dan tuliskan alasan yang spesifik.' }}</p>
  </div>
  <form action="{{ $isMepPermit ? route('mep.work-permits.deposit', $permit->public_token) : route('staff.permit-revisions.store', [$revisionType, $permit->id]) }}" method="POST" class="tr-decision-form" data-revision-request-form @if($isMepPermit) data-deposit-decision @endif data-staff-action-progress="Menyimpan pemeriksaan">
    @csrf
    <div class="pf">
      <label>Apakah ada data yang perlu diperbaiki?</label>
      <div class="pf-radio-group" data-revision-choice>
        <label class="pf-radio"><input type="radio" name="has_revision" value="0" @checked($hasRevision === '0')><svg><use href="#i-check"/></svg><span>Tidak ada perbaikan</span></label>
        <label class="pf-radio"><input type="radio" name="has_revision" value="1" aria-controls="revisionPicker" @checked($hasRevision === '1')><svg><use href="#i-edit"/></svg><span>Ada field yang perlu diperbaiki</span></label>
      </div>
    </div>
    <div class="revision-picker-summary" data-revision-summary @if($hasRevision !== '1') hidden @endif>
      <span data-revision-count aria-live="polite">{{ count($selectedFields) }} field dipilih</span>
      <button type="button" class="btn-secondary" data-revision-open aria-haspopup="dialog" aria-controls="revisionPicker">Ubah Pilihan</button>
    </div>
    @if($isMepPermit)
      <div class="pf permit-coordination-choice">
        <label>Koordinasi dengan Office Management</label>
        <div class="pf-radio-group" data-coordination-choice>
          <label class="pf-radio"><input type="radio" name="coordination_required" value="0" @checked($coordinationRequired === '0')><svg><use href="#i-check"/></svg><span>Tidak perlu koordinasi lebih lanjut</span></label>
          <label class="pf-radio"><input type="radio" name="coordination_required" value="1" @checked($coordinationRequired === '1')><svg><use href="#i-info"/></svg><span>Perlu koordinasi dengan Office Management</span></label>
        </div>
        <span class="pf-hint">Pemohon akan diarahkan ke Office Management untuk berkoordinasi dengan MEP.</span>
      </div>
      <div class="pf" data-coordination-notes @if($coordinationRequired !== '1') hidden @endif>
        <label for="coordination_notes">Instruksi koordinasi <span class="pf-optional">Opsional</span></label>
        <textarea id="coordination_notes" name="coordination_notes" rows="3" maxlength="500" @disabled($coordinationRequired !== '1') @if($coordinationError) aria-invalid="true" aria-describedby="coordinationNotesError" @endif>{{ old('coordination_notes') }}</textarea>
        <span class="pf-hint">Isi jika ada hal khusus yang perlu dibahas dengan Office Management.</span>
        @if($coordinationError)<span id="coordinationNotesError" class="pf-error">{{ $coordinationError }}</span>@endif
      </div>
    @endif
    <dialog id="revisionPicker" class="revision-picker" aria-labelledby="revisionPickerTitle" aria-describedby="revisionPickerHint" @if($reopenPicker) data-revision-reopen @endif>
      <div class="revision-picker-header">
        <h4 id="revisionPickerTitle" tabindex="-1">Pilih Data yang Perlu Diperbaiki</h4>
        <p id="revisionPickerHint">Pilih field dan isi alasan untuk masing-masing (10–500 karakter).</p>
        <p class="pf-error" data-revision-error role="alert" @unless($selectionError) hidden @endunless>{{ $selectionError }}</p>
      </div>
      <div class="revision-request-list">
        @foreach($revisionFields as $field => $label)
          @php($checked = in_array($field, $selectedFields, true))
          <div class="revision-request-row" data-revision-row>
            <label class="revision-request-check" for="revision_field_{{ $field }}">
              <input id="revision_field_{{ $field }}" type="checkbox" name="fields[]" value="{{ $field }}" data-revision-checkbox aria-controls="revision_reason_wrap_{{ $field }}" aria-expanded="{{ $checked ? 'true' : 'false' }}" @checked($checked) @disabled($hasRevision !== '1')>
              <span>{{ $label }}</span>
            </label>
            <div id="revision_reason_wrap_{{ $field }}" class="revision-request-reason" @unless($checked) hidden @endunless>
              <label for="revision_reason_{{ $field }}">Alasan perbaikan</label>
              <textarea id="revision_reason_{{ $field }}" name="reasons[{{ $field }}]" rows="2" minlength="10" maxlength="500" @disabled(!$checked || $hasRevision !== '1') @error("reasons.{$field}") aria-invalid="true" aria-describedby="revision_reason_error_{{ $field }}" @enderror>{{ old("reasons.{$field}") }}</textarea>
              @error("reasons.{$field}")<span id="revision_reason_error_{{ $field }}" class="pf-error">{{ $message }}</span>@enderror
            </div>
          </div>
        @endforeach
      </div>
      <div class="revision-picker-footer">
        <button type="button" class="btn-primary" data-revision-close>Selesai</button>
      </div>
    </dialog>
    @if($isMepPermit)
      <div class="permit-deposit-decision">
        <div class="pf"><label>Keputusan Security Deposit <span class="req">*</span></label><div class="pf-radio-group">
          <label class="pf-radio"><input type="radio" name="deposit_required" value="0" required @checked($depositChoice === '0')><svg><use href="#i-check"/></svg><span>Tidak diperlukan</span></label>
          <label class="pf-radio"><input type="radio" name="deposit_required" value="1" required @checked($depositChoice === '1')><svg><use href="#i-lock"/></svg><span>Diperlukan</span></label>
        </div></div>
        <div class="pf" data-deposit-amount @if($depositChoice !== '1') hidden @endif>
          <label for="deposit_amount">Nominal Deposit <span class="req">*</span></label>
          <input id="deposit_amount" name="deposit_amount" type="text" inputmode="numeric" autocomplete="off" class="pf-input-rupiah" data-rupiah-input value="{{ \App\Models\WorkPermit::formatRupiahInput(old('deposit_amount', $permit->deposit_amount)) }}" placeholder="Rp 5.000.000" @required($depositChoice === '1') @if($errors->has('deposit_amount')) aria-invalid="true" @endif>
          <span class="pf-hint">Otomatis diformat ke Rupiah saat mengetik.</span>
          @error('deposit_amount')<span class="pf-error">{{ $message }}</span>@enderror
        </div>
        <div class="deposit-recipient-section" data-deposit-recipient @if($depositChoice !== '1') hidden @endif>
          <div class="deposit-recipient-head">
            <h4 class="deposit-recipient-title">Tujuan penagihan invoice</h4>
            <p class="deposit-recipient-note">Jika masih diperlukan koordinasi langsung dengan tenant atau kontraktor, nama penerima dan alamat penagihan dapat dikosongkan terlebih dahulu. Setelah koordinasi selesai, lengkapi data tersebut sebelum mengonfirmasi tujuan penagihan.</p>
            <p class="deposit-recipient-note">Jika data penagihan tetap kosong saat konfirmasi, invoice memakai nama dari permohonan ({{ $defaultRecipientName }}) tanpa mencetak alamat.</p>
          </div>
          <div class="pf">
            <label for="deposit_invoice_recipient_name">Nama penerima / perusahaan <span class="pf-optional">Opsional</span></label>
            <input id="deposit_invoice_recipient_name" name="deposit_invoice_recipient_name" type="text" maxlength="200" value="{{ $draftRecipientName }}" placeholder="Contoh: PT Nama Perusahaan" @disabled($depositChoice !== '1') aria-describedby="deposit_invoice_recipient_name_hint{{ $errors->has('deposit_invoice_recipient_name') ? ' deposit_invoice_recipient_name_error' : '' }}" @if($errors->has('deposit_invoice_recipient_name')) aria-invalid="true" @endif>
            <span id="deposit_invoice_recipient_name_hint" class="pf-hint">Kosongkan untuk memakai {{ $defaultRecipientName }}.</span>
            @error('deposit_invoice_recipient_name')<span id="deposit_invoice_recipient_name_error" class="pf-error">{{ $message }}</span>@enderror
          </div>
          <div class="pf">
            <label for="deposit_invoice_recipient_address">Alamat penagihan <span class="pf-optional">Opsional</span></label>
            <textarea id="deposit_invoice_recipient_address" name="deposit_invoice_recipient_address" rows="3" maxlength="500" placeholder="Isi alamat penagihan jika perlu dicetak pada invoice" @disabled($depositChoice !== '1') aria-describedby="deposit_invoice_recipient_address_hint{{ $errors->has('deposit_invoice_recipient_address') ? ' deposit_invoice_recipient_address_error' : '' }}" @if($errors->has('deposit_invoice_recipient_address')) aria-invalid="true" @endif>{{ $draftRecipientAddress }}</textarea>
            <span id="deposit_invoice_recipient_address_hint" class="pf-hint">Dapat menggunakan beberapa baris. Jika kosong, baris alamat tidak dicetak pada invoice.</span>
            @error('deposit_invoice_recipient_address')<span id="deposit_invoice_recipient_address_error" class="pf-error">{{ $message }}</span>@enderror
          </div>
        </div>
        <div class="pf"><label for="deposit_notes">Catatan Management</label><textarea id="deposit_notes" name="deposit_notes" rows="3" maxlength="1000" placeholder="Dasar penetapan deposit atau catatan pemeriksaan">{{ old('deposit_notes', $permit->deposit_notes) }}</textarea></div>
        <span class="pf-hint">Jika deposit diperlukan, invoice tersedia setelah tindak lanjut selesai. Finance memverifikasi pembayaran sebelum Engineering mengambil keputusan akhir.</span>
      </div>
    @endif
    <div data-revision-submit @if(!$isMepPermit && $hasRevision !== '1' && $coordinationRequired !== '1') hidden @endif>
      <button type="submit" class="{{ $isMepPermit ? 'btn-primary' : 'btn-tr-reject' }}"><svg><use href="#{{ $isMepPermit ? 'i-check' : 'i-edit' }}"/></svg>{{ $isMepPermit ? 'Simpan Pemeriksaan Engineering' : 'Kirim Tindak Lanjut' }}</button>
    </div>
  </form>
</section>

@once
  @push('scripts')
    <script nonce="{{ request()->attributes->get('csp_nonce') }}">
    document.querySelectorAll('[data-revision-request-form]').forEach(form => {
      const dialog = form.querySelector('#revisionPicker');
      const revisionChoice = form.querySelector('input[name="has_revision"][value="1"]');
      const summary = form.querySelector('[data-revision-summary]');
      const editButton = form.querySelector('[data-revision-open]');
      const count = form.querySelector('[data-revision-count]');
      const selectionError = dialog.querySelector('[data-revision-error]');
      const coordinationChoices = form.querySelectorAll('input[name="coordination_required"]');
      const coordinationNotes = form.querySelector('[data-coordination-notes]');
      const coordinationTextarea = coordinationNotes?.querySelector('textarea');
      const submit = form.querySelector('[data-revision-submit]');
      const rows = [...dialog.querySelectorAll('[data-revision-row]')].map(row => ({
        row, checkbox: row.querySelector('input'), reason: row.querySelector('.revision-request-reason'),
        textarea: row.querySelector('textarea'),
      }));
      const selectedCount = () => rows.filter(({ checkbox }) => checkbox.checked).length;
      let opener = editButton;

      const openPicker = (trigger, target = dialog.querySelector('h4')) => {
        if (!dialog.open) {
          opener = trigger;
          dialog.showModal();
        }
        target.focus();
      };
      const syncReasonValidity = (textarea) => {
        const length = Array.from(textarea.value.trim()).length;
        textarea.setCustomValidity(length < 10 || length > 500 ? 'Isi alasan perbaikan antara 10 dan 500 karakter.' : '');
      };
      const syncRevision = () => {
        const enabled = revisionChoice.checked;
        summary.hidden = !enabled;
        count.textContent = selectedCount() + ' field dipilih';
        rows.forEach(({ row, checkbox, reason, textarea }) => {
          checkbox.disabled = !enabled;
          reason.hidden = !checkbox.checked;
          textarea.disabled = !enabled || !checkbox.checked;
          textarea.required = !textarea.disabled;
          checkbox.setAttribute('aria-expanded', checkbox.checked ? 'true' : 'false');
          row.classList.toggle('is-selected', checkbox.checked);
          syncReasonValidity(textarea);
        });
        submit.hidden = !form.hasAttribute('data-deposit-decision') && !enabled;
      };
      const syncCoordination = () => {
        const coordinationEnabled = form.querySelector('input[name="coordination_required"]:checked')?.value === '1';
        if (coordinationNotes && coordinationTextarea) {
          coordinationNotes.hidden = !coordinationEnabled;
          coordinationTextarea.disabled = !coordinationEnabled;
        }
      };

      rows.forEach(({ checkbox, textarea }) => {
        checkbox.addEventListener('change', () => {
          selectionError.hidden = true;
          syncRevision();
          if (checkbox.checked) textarea.focus();
        });
        textarea.addEventListener('input', () => syncReasonValidity(textarea));
      });
      form.querySelectorAll('input[name="has_revision"]').forEach(choice => {
        choice.addEventListener('change', () => {
          syncRevision();
          if (revisionChoice.checked) openPicker(revisionChoice);
        });
      });
      coordinationChoices.forEach(choice => choice.addEventListener('change', syncCoordination));
      editButton.addEventListener('click', () => openPicker(editButton));
      dialog.querySelector('[data-revision-close]').addEventListener('click', () => dialog.close());
      dialog.addEventListener('close', () => opener.focus());

      form.addEventListener('invalid', event => {
        if (dialog.contains(event.target) && !dialog.open) openPicker(editButton, event.target);
      }, true);
      form.addEventListener('submit', event => {
        if (!revisionChoice.checked || selectedCount() > 0) return;
        event.preventDefault();
        selectionError.textContent = 'Pilih minimal satu field yang perlu diperbaiki.';
        selectionError.hidden = false;
        openPicker(editButton, rows[0].checkbox);
      });

      syncRevision();
      syncCoordination();
      if (dialog.hasAttribute('data-revision-reopen')) {
        const invalidReason = dialog.querySelector('textarea[aria-invalid="true"]:not(:disabled)');
        openPicker(editButton, invalidReason || dialog.querySelector('h4'));
      }
    });
    </script>
  @endpush
@endonce
