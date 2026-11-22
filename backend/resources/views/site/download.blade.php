@extends('site.layout')
@section('title', 'Download the app - '.$S['site_name'])
@section('description', 'Download Investor App for Android (64-bit or 32-bit). Free, and it connects to the server automatically.')

@section('content')
<section class="sub-hero">
  <div class="wrap">
    <span class="eyebrow reveal"><svg class="ic"><use href="#i-download"/></svg> Download</span>
    <h1 class="reveal d1">Get Investor App for Android</h1>
    <p class="reveal d2">Version {{ $S['app_version'] }}. @if($S['release_notes']){{ $S['release_notes'] }}@endif Your copy is prepared for you, so it connects to our server on its own.</p>
  </div>
</section>

<section class="sec">
  <div class="wrap">
    <div class="dl-grid">
      @foreach($apks as $a)
        <div class="dl-card reveal {{ $loop->first ? 'rec' : '' }}">
          @if($loop->first)<span class="badge">Recommended</span>@endif
          <h2 style="font-size:1.5rem">{{ $a['label'] }}</h2>
          <p class="mut">{{ $a['hint'] }}</p>
          <div class="meta"><span><svg class="ic"><use href="#i-phone-app"/></svg> Android 7.0+</span><span><svg class="ic"><use href="#i-file"/></svg> {{ $a['size'] ?? '-' }}</span><span><svg class="ic"><use href="#i-check"/></svg> v{{ $S['app_version'] }}</span></div>
          @if($a['available'])
            <a class="btn {{ $loop->first ? 'btn-green' : 'btn-line' }}" href="{{ route('download.file', $a['key']) }}" data-setup="{{ route('setup', ['abi' => $a['key']]) }}"><svg class="ic"><use href="#i-download"/></svg> Download APK</a>
          @else
            <span class="btn btn-line off">Coming soon</span>
          @endif
        </div>
      @endforeach
    </div>
    <p class="center mut small reveal" style="margin-top:18px"><b>Which one?</b> If you are not sure, take the 64-bit build. If Android says "App not installed" or "not compatible", try the 32-bit build.</p>
  </div>
</section>

<section class="sec alt">
  <div class="wrap">
    <div class="sec-head reveal"><span class="tag">Install in 4 steps</span><h2>It takes about a minute</h2></div>
    <ol class="install" style="max-width:820px;margin:0 auto">
      <li class="reveal"><div><b>Tap download</b><span>The APK file is saved to your phone. Right after, this site opens a page that connects the app for you.</span></div></li>
      <li class="reveal d1"><div><b>Open the file</b><span>Open it from the notification or the Downloads folder. If Android asks, allow "Install unknown apps" for your browser or file manager, once.</span></div></li>
      <li class="reveal d2"><div><b>Install and open</b><span>Tap Install, then Open. On the login screen you will see a green "Connected to server" badge.</span></div></li>
      <li class="reveal d3"><div><b>Sign up with your phone number</b><span>Choose Bangla or English, add your first investment, and you are done.</span></div></li>
    </ol>
    <p class="center reveal" style="margin-top:28px"><a class="btn btn-line" href="{{ route('setup') }}"><svg class="ic"><use href="#i-link"/></svg> Connection help &amp; address checker</a></p>
  </div>
</section>
@endsection
