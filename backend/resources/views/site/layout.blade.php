<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>@yield('title', $S['site_name'].' - '.$S['tagline'])</title>
<meta name="description" content="@yield('description', 'Investor App tracks your individual and group investments, calculates real returns (XIRR), sends payment reminders and shows verified risk ratings of the businesses you invest in. Free Android app in Bangla and English.')">
<meta property="og:title" content="@yield('title', $S['site_name'])">
<meta property="og:description" content="@yield('description', $S['tagline'])">
<meta property="og:image" content="{{ asset('images/logo.svg') }}">
<meta name="theme-color" content="#094D32">
<link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Hind+Siliguri:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="{{ asset('css/site.css') }}?v={{ filemtime(public_path('css/site.css')) }}">
@stack('head')
</head>
<body>
@include('site.partials.icons')

<header class="nav" id="nav">
  <div class="wrap nav-in">
    <a class="brand" href="{{ route('home') }}" aria-label="{{ $S['site_name'] }}">
      <img src="{{ asset('images/logo.svg') }}" alt="" width="38" height="38">
      <span>Investor<b>App</b></span>
    </a>
    <nav class="links" id="links">
      <a href="{{ route('home') }}" class="{{ request()->routeIs('home') ? 'on' : '' }}">Home</a>
      <a href="{{ route('home') }}#features">Features</a>
      <a href="{{ route('about') }}" class="{{ request()->routeIs('about') ? 'on' : '' }}">About</a>
      <a href="{{ route('contact') }}" class="{{ request()->routeIs('contact') ? 'on' : '' }}">Contact</a>
      <a class="btn btn-gold sm" href="{{ route('download') }}"><svg class="ic"><use href="#i-download"/></svg> Download</a>
    </nav>
    <button class="burger" id="burger" aria-label="Menu"><svg class="ic"><use href="#i-menu"/></svg></button>
  </div>
</header>

<main>@yield('content')</main>

<footer class="foot">
  <div class="wrap foot-grid">
    <div>
      <a class="brand light" href="{{ route('home') }}"><img src="{{ asset('images/logo.svg') }}" alt="" width="40" height="40"><span>Investor<b>App</b></span></a>
      <p class="mut">{{ $S['tagline'] }}</p>
      <p class="mut small">Version {{ $S['app_version'] }} &middot; Free for Android 7.0+</p>
    </div>
    <div>
      <h4>Explore</h4>
      <a href="{{ route('home') }}">Home</a>
      <a href="{{ route('home') }}#features">Features</a>
      <a href="{{ route('about') }}">About us</a>
      <a href="{{ route('contact') }}">Contact</a>
      <a href="{{ route('setup') }}">Connect the app</a>
    </div>
    <div>
      <h4>Download the app</h4>
      @foreach($footerApks as $a)
        @if($a['available'])
          <a class="dl" href="{{ route('download.file', $a['key']) }}" data-setup="{{ route('setup', ['abi' => $a['key']]) }}">
            <svg class="ic"><use href="#i-download"/></svg>
            <span><b>Android APK &middot; {{ $a['label'] }}</b><small>{{ $a['size'] }} &middot; v{{ $S['app_version'] }}</small></span>
          </a>
        @else
          <span class="dl off"><svg class="ic"><use href="#i-download"/></svg><span><b>{{ $a['label'] }}</b><small>Coming soon</small></span></span>
        @endif
      @endforeach
      <p class="mut small">After the download starts you will be taken to a short page that connects the app to our server.</p>
    </div>
    <div>
      <h4>Contact</h4>
      <a href="mailto:{{ $S['contact_email'] }}"><svg class="ic"><use href="#i-mail"/></svg> {{ $S['contact_email'] }}</a>
      @if($S['contact_phone'])<a href="tel:{{ preg_replace('/\s+/', '', $S['contact_phone']) }}"><svg class="ic"><use href="#i-phone"/></svg> {{ $S['contact_phone'] }}</a>@endif
      @if($S['contact_address'])<span class="row-ic"><svg class="ic"><use href="#i-pin"/></svg> {{ $S['contact_address'] }}</span>@endif
      @if($S['facebook_url'])<a href="{{ $S['facebook_url'] }}" target="_blank" rel="noopener">Facebook</a>@endif
    </div>
  </div>
  <div class="wrap foot-bottom">
    <span>&copy; {{ date('Y') }} {{ $S['site_name'] }}. All rights reserved.</span>
    <span class="mut">Investor App is a tracking tool. It does not hold or move your money and is not financial advice.</span>
  </div>
</footer>

<script src="{{ asset('js/site.js') }}?v={{ filemtime(public_path('js/site.js')) }}" defer></script>
@stack('scripts')
</body>
</html>
