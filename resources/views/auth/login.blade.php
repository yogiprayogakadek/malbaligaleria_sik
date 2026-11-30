@extends('layouts.auth')

@section('title', 'Mal Bali Galeria : Masuk ke Portal')

@section('auth-card')
<div class="auth-tab-panel active" id="panel-login" role="tabpanel">
  <div class="auth-heading">
    <h1>Masuk Workspace Staf</h1>
    <p>Akses khusus Admin, Validator TR/MEP/EP/Finance, Secretary, dan Security.</p>
  </div>

  @if (session('error'))
    <div class="auth-alert auth-alert--error" role="alert">
      <svg aria-hidden="true"><use href="#i-info"/></svg>
      <span>{{ session('error') }}</span>
    </div>
  @endif

  @if ($errors->any())
    <div class="auth-alert auth-alert--error" role="alert">
      <svg aria-hidden="true"><use href="#i-info"/></svg>
      <span>{{ $errors->first() }}</span>
    </div>
  @endif

  @if (session('success'))
    <div class="auth-alert auth-alert--success" role="alert">
      <svg aria-hidden="true"><use href="#i-check"/></svg>
      <span>{{ session('success') }}</span>
    </div>
  @endif

  @if (session('info'))
    <div class="auth-alert auth-alert--info" role="alert">
      <svg aria-hidden="true"><use href="#i-info"/></svg>
      <span>{{ session('info') }}</span>
    </div>
  @endif

  <form id="loginForm" action="{{ route('login.post') }}" method="POST" novalidate>
    @csrf

    <div class="auth-field" id="field-login">
      <label for="loginInput">Email atau Nomor HP <span class="required" aria-hidden="true">*</span></label>
      <div class="auth-input-wrap">
        <svg class="auth-input-icon" aria-hidden="true"><use href="#i-user"/></svg>
        <input id="loginInput" name="login" type="text"
               value="{{ old('login') }}"
               autocomplete="username"
               placeholder="nama@malbaligaleria.com atau 08123456789"
               aria-required="true"
               aria-describedby="err-login"
               data-validate="login"
               required>
      </div>
      <span class="auth-field-error" id="err-login" role="alert" aria-live="polite"></span>
    </div>

    <div class="auth-field" id="field-password">
      <label for="loginPassword">Kata Sandi <span class="required" aria-hidden="true">*</span></label>
      <div class="auth-input-wrap">
        <svg class="auth-input-icon" aria-hidden="true"><use href="#i-lock"/></svg>
        <input id="loginPassword" name="password" type="password"
               autocomplete="current-password"
               placeholder="Masukkan kata sandi akun"
               aria-required="true"
               aria-describedby="err-password"
               data-validate="password-login"
               required minlength="6">
        <button type="button" class="auth-eye-btn"
                data-toggle-pw="loginPassword" aria-label="Tampilkan kata sandi">
          <svg aria-hidden="true"><use href="#i-eye"/></svg>
        </button>
      </div>
      <span class="auth-field-error" id="err-password" role="alert" aria-live="polite"></span>
    </div>

    <div class="auth-options">
      <label class="auth-remember">
        <input type="checkbox" name="remember" id="rememberMe" {{ old('remember') ? 'checked' : '' }}>
        <span>Ingat saya</span>
      </label>
      <a href="{{ route('password.request') }}" class="auth-link-btn">Lupa kata sandi?</a>
    </div>

    <button type="submit" class="btn-auth" id="loginSubmit" disabled>
      <span class="btn-auth-label">Masuk ke Portal</span>
      <span class="btn-auth-spinner" aria-hidden="true"></span>
    </button>
  </form>

  <a href="{{ route('portal.track') }}" class="auth-tenant-shortcut">
    <span>Pemohon atau Tenant? Lacak status surat izin</span>
    <svg aria-hidden="true"><use href="#i-arrow-right"/></svg>
  </a>
</div>
@endsection

@push('scripts')
<script nonce="{{ request()->attributes->get('csp_nonce') }}">
(function () {
  'use strict';

  document.querySelectorAll('[data-toggle-pw]').forEach(btn => {
    btn.addEventListener('click', () => {
      const input = document.getElementById(btn.dataset.togglePw);
      if (!input) return;
      const isText = input.type === 'text';
      input.type = isText ? 'password' : 'text';
      const use = btn.querySelector('use');
      if (use) use.setAttribute('href', isText ? '#i-eye' : '#i-eye-off');
      btn.setAttribute('aria-label', isText ? 'Tampilkan kata sandi' : 'Sembunyikan kata sandi');
    });
  });

  const RULES = {
    'login': (val) => {
      if (!val) return 'Alamat email atau nomor HP wajib diisi.';
      if (val.length < 5) return 'Input terlalu pendek.';
      const isEmail = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(val);
      const isPhone = /^[\d\+\-\s\(\)]{9,20}$/.test(val);
      if (!isEmail && !isPhone) return 'Masukkan alamat email yang valid atau nomor HP (min. 9 digit).';
      return null;
    },
    'password-login': (val) => {
      if (!val) return 'Kata sandi wajib diisi.';
      if (val.length < 6) return 'Kata sandi minimal 6 karakter.';
      return null;
    },
  };

  const fieldStates = {};

  function setFieldState(input, errEl, fieldId, state, message) {
    const wrap = input.closest('.auth-field');
    if (!wrap) return;
    wrap.classList.remove('is-valid', 'is-invalid');
    if (state === 'valid') {
      wrap.classList.add('is-valid');
      if (errEl) errEl.textContent = '';
      input.removeAttribute('aria-invalid');
    } else if (state === 'invalid') {
      wrap.classList.add('is-invalid');
      if (errEl) errEl.textContent = message || '';
      input.setAttribute('aria-invalid', 'true');
    } else {
      if (errEl) errEl.textContent = '';
      input.removeAttribute('aria-invalid');
    }
    fieldStates[fieldId] = state;
    syncSubmit();
  }

  function syncSubmit() {
    const btn = document.getElementById('loginSubmit');
    if (!btn) return;
    const allValid = ['field-login', 'field-password'].every(k => fieldStates[k] === 'valid');
    btn.disabled = !allValid;
  }

  function validateInput(input, showEmptyError = false) {
    const ruleKey = input.dataset.validate;
    const rule = RULES[ruleKey];
    if (!rule) return true;
    const val = input.value.trim();
    const fieldWrap = input.closest('.auth-field');
    const fieldId = fieldWrap ? fieldWrap.id : input.id;
    const errEl = document.getElementById(input.getAttribute('aria-describedby'));

    if (!val && !showEmptyError) {
      setFieldState(input, errEl, fieldId, 'neutral', '');
      return false;
    }

    const errMsg = rule(val);
    if (errMsg) {
      setFieldState(input, errEl, fieldId, 'invalid', errMsg);
      return false;
    }
    setFieldState(input, errEl, fieldId, 'valid', '');
    return true;
  }

  const inputs = [...document.querySelectorAll('#loginForm [data-validate]')];
  inputs.forEach(input => {
    input.addEventListener('input', () => validateInput(input, false));
    input.addEventListener('blur', () => validateInput(input, true));
    if (input.value.trim()) validateInput(input, false);
  });

  const form = document.getElementById('loginForm');
  form?.addEventListener('submit', e => {
    let ok = true;
    inputs.forEach(input => {
      if (!validateInput(input, true)) ok = false;
    });
    if (!ok) {
      e.preventDefault();
      form.querySelector('[aria-invalid="true"]')?.focus();
      return;
    }
    const btn = document.getElementById('loginSubmit');
    if (btn) {
      btn.disabled = true;
      btn.classList.add('is-loading');
    }
  });
})();
</script>
@endpush
