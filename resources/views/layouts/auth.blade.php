@extends('layouts.master')

@push('head')
  <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
  <link rel="apple-touch-icon" href="{{ asset('pwa/icon-192.png') }}">
  <meta name="application-name" content="MBG Staff">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="default">
  <meta name="apple-mobile-web-app-title" content="MBG Staff">
@endpush

@section('body-class', 'auth-page ' . (request()->routeIs('login') ? 'auth-page--login' : '') . (request()->routeIs('register') ? ' auth-page--register' : '') . (request()->routeIs('password.*') ? ' auth-page--password' : '') . (request()->routeIs('two-factor.*') ? ' auth-page--two-factor' : ''))

@section('body')
@php
  $portalOpen = true;
  try {
    $portalOpen = \App\Models\OperatingSchedule::siteIsOpen();
  } catch (\Throwable) {
    $portalOpen = true;
  }
@endphp
<div class="auth-screen">

  <div class="auth-layout {{ request()->routeIs('login', 'register') ? 'auth-layout--with-media' : '' }}">

    @if(request()->routeIs('login', 'register'))
    <div class="auth-media" aria-hidden="true">
      <picture>
        <source media="(max-width: 860px)" srcset="{{ asset('assets/images/portrait.png') }}">
        <img src="{{ asset('assets/images/desktop.png') }}" width="1200" height="900" alt="" fetchpriority="high">
      </picture>
      <div class="auth-media-scrim">
        <span class="auth-media-pill">
          <span class="auth-media-pill-dot {{ $portalOpen ? '' : 'is-closed' }}"></span>
          <span>{{ $portalOpen ? 'Portal Beroperasi · WITA' : 'Di Luar Jam Layanan Publik · WITA' }}</span>
        </span>
        <p class="auth-media-caption">Sistem Kendali Izin Kerja, Loading &amp; Event Terpadu</p>
      </div>
    </div>
    @endif

    <div class="auth-container">
      <a href="{{ route('portal.dashboard') }}" class="auth-brand-row" aria-label="Beranda Portal Mal Bali Galeria">
        <img src="{{ asset('logo.png') }}" alt="Mal Bali Galeria" width="40" height="40" class="auth-hero-logo" draggable="false">
        <span class="auth-brand-name">Mal Bali Galeria <span class="auth-brand-unit">&middot; Property Management</span></span>
      </a>

      <main id="mainContent" class="auth-card" tabindex="-1">
        @yield('auth-card')
      </main>
    </div>

  </div>

</div>
@endsection
