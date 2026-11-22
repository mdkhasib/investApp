@extends('site.layout')
@section('title', 'Connect the app - '.$S['site_name'])
@section('description', 'Finish setting up Investor App: open the app and connect to the server, or set the API address by hand.')

@section('content')
<section class="sub-hero">
  <div class="wrap">
    <span class="eyebrow reveal"><svg class="ic"><use href="#i-link"/></svg> Almost done</span>
    <h1 class="reveal d1">{{ $abi ? 'Your download has started' : 'Connect the app to the server' }}</h1>
    <p class="reveal d2">The app needs to know which server to talk to. For apps downloaded from this site that is already done. Here is how to check it, and how to fix it if it is not.</p>
  </div>
</section>

<section class="sec">
  <div class="wrap" style="max-width:980px">
    @if($abi)
      <div class="banner reveal"><svg class="ic"><use href="#i-download"/></svg><div><b>Downloading Investor App ({{ $abi === 'v7a' ? '32-bit' : '64-bit' }})</b><br><span style="opacity:.9">If nothing happened, <a style="color:#fff;text-decoration:underline" href="{{ route('download.file', $abi) }}">tap here to download again</a>.</span></div></div>
    @endif

    <div class="sec-head reveal" style="margin-bottom:34px;text-align:left"><span class="tag">Step 1</span><h2 style="font-size:1.8rem">Install, open, look for the green badge</h2></div>
    <ol class="install reveal">
      <li><div><b>Install the downloaded file</b><span>Open the APK from your notifications or Downloads. Allow "Install unknown apps" if Android asks.</span></div></li>
      <li><div><b>Open Investor App</b><span>On the login screen, the top card shows the server status.</span></div></li>
      <li><div><b>✅ "Connected to server" (green)</b><span>You are done. This is what normally happens, because this website wrote its address into your copy when you downloaded it.</span></div></li>
      <li><div><b>❌ "Cannot reach the server" (red)</b><span>Use one of the options below. It takes 10 seconds.</span></div></li>
    </ol>

    <div class="sec-head reveal" style="margin:56px 0 30px;text-align:left"><span class="tag">Step 2 · only if it is red</span><h2 style="font-size:1.8rem">Connect with one tap or a scan</h2></div>
    <div class="panel reveal connect">
      <div>
        <h3>Option A: open the app and connect</h3>
        <p class="mut">With the app installed, tap this button <b>on your phone</b>. It opens Investor App and sets the server for you.</p>
        <a class="btn btn-green" href="{{ $deepLink }}"><svg class="ic"><use href="#i-phone-app"/></svg> Open app &amp; connect</a>
        <h3 style="margin-top:28px">Option B: type the address yourself</h3>
        <p class="mut">In the app tap the server card (or the pencil icon) and paste this address:</p>
        <div class="urlbox"><code id="api-url">{{ $api }}</code><button class="btn btn-line sm" data-copy="{{ $api }}"><svg class="ic"><use href="#i-copy"/></svg> Copy</button></div>
        @if(! $customApi)<p class="small mut">This address was detected from the website address you are using right now. An admin can set a fixed one in Admin &gt; Settings.</p>@endif
      </div>
      <div class="qr"><img src="{{ route('setup.qr', ['t' => time()]) }}" alt="QR code that opens the app and connects it" width="210" height="210"><p class="small mut" style="margin:8px 0 0">Option A on another screen?<br>Scan with the phone camera.</p></div>
    </div>

    <div class="sec-head reveal" style="margin:56px 0 24px;text-align:left"><span class="tag">Check your address</span><h2 style="font-size:1.8rem">Is the address right?</h2></div>
    <div class="check reveal">
      <p class="mut" style="margin-top:0">Paste the address you use in the app. We will test it and explain what is wrong.</p>
      <form id="check-form" class="row"><input id="check-url" value="{{ $api }}" placeholder="https://yourdomain.com/api/v1" inputmode="url" autocapitalize="off" spellcheck="false"><button class="btn btn-green" type="submit"><svg class="ic"><use href="#i-check"/></svg> Check</button></form>
      <div id="check-result" class="result" role="status"></div>
    </div>

    <div class="sec-head reveal" style="margin:56px 0 24px;text-align:left"><span class="tag">Examples</span><h2 style="font-size:1.8rem">What a good address looks like</h2></div>
    <div class="reveal" style="overflow-x:auto">
      <table class="ex">
        <thead><tr><th>Situation</th><th>Address to use</th></tr></thead>
        <tbody>
          <tr><td>Live website with a domain</td><td><code>https://invest.yourdomain.com/api/v1</code></td></tr>
          <tr><td>Test server on a computer, phone on the same Wi-Fi</td><td><code>http://192.168.1.10:8000/api/v1</code><br><small class="mut">Use your computer's own Wi-Fi address and start the server with <code>--host=0.0.0.0</code>.</small></td></tr>
          <tr><td>Android emulator on the same computer</td><td><code>http://10.0.2.2:8000/api/v1</code></td></tr>
        </tbody>
      </table>
      <table class="ex" style="margin-top:16px">
        <thead><tr><th>Common mistake</th><th>Why it fails</th></tr></thead>
        <tbody>
          <tr><td><code>invest.yourdomain.com</code></td><td><span class="bad-i">✗</span> missing <b>https://</b> at the start</td></tr>
          <tr><td><code>https://invest.yourdomain.com</code></td><td><span class="bad-i">✗</span> missing <b>/api/v1</b> at the end</td></tr>
          <tr><td><code>http://localhost:8000/api/v1</code></td><td><span class="bad-i">✗</span> "localhost" is the phone itself, not your computer</td></tr>
          <tr><td><code>http://192.168.1.10:8000/api/v1</code> on mobile data</td><td><span class="bad-i">✗</span> a local address only works on the same Wi-Fi</td></tr>
        </tbody>
      </table>
    </div>

    <div class="sec-head reveal" style="margin:56px 0 24px;text-align:left"><span class="tag">Still stuck?</span><h2 style="font-size:1.8rem">Quick fixes</h2></div>
    <div class="faq reveal" style="max-width:none">
      <details><summary>The app says "Cannot reach the server"</summary><p>Check the phone has internet (or the same Wi-Fi as the server for a local address). Open <b>{{ $api }}/ping</b> in the phone's browser: you should see <code>{"status":"ok"}</code>. If you do, the app address is wrong; use Option A or B above.</p></details>
      <details><summary>The Open app &amp; connect button does nothing</summary><p>Install the app first, then tap the button on the phone itself. Some browsers ask "Open with Investor App?": choose yes. Otherwise use Option B.</p></details>
      <details><summary>I changed my phone or reinstalled the app</summary><p>Download it again from this site and the address is set for you again.</p></details>
      <details><summary>I run my own server</summary><p>An admin sets the address once in <b>Admin &gt; Settings &gt; API address</b>. Every APK downloaded afterwards carries it. Leave it empty to use the website's own address.</p></details>
      <details><summary>Need a person?</summary><p>Write to us on the <a href="{{ route('contact') }}">contact page</a>.</p></details>
    </div>
  </div>
</section>
@endsection
