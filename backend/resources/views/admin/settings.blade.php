@extends('admin.layout')
@section('title', 'Settings')
@section('content')
<h1>Website &amp; app settings</h1>
<p class="mut">Everything the public website shows, plus the address the app connects to. Changes apply immediately.</p>

<form method="post" action="{{ route('admin.settings.update') }}" enctype="multipart/form-data">
  @csrf
  <div class="card">
    <b>Contact details</b> <span class="mut">(shown on the Contact page and in the footer)</span>
    <div class="row">
      <div><label>Contact email *</label><input type="email" name="contact_email" value="{{ old('contact_email', $values['contact_email']) }}" required></div>
      <div><label>Contact phone</label><input name="contact_phone" value="{{ old('contact_phone', $values['contact_phone']) }}"></div>
    </div>
    <div class="row">
      <div><label>WhatsApp number (with country code)</label><input name="whatsapp" value="{{ old('whatsapp', $values['whatsapp']) }}" placeholder="+8801700000000"></div>
      <div><label>Facebook page URL</label><input name="facebook_url" value="{{ old('facebook_url', $values['facebook_url']) }}" placeholder="https://facebook.com/..."></div>
    </div>
    <div class="row">
      <div><label>Office address</label><input name="contact_address" value="{{ old('contact_address', $values['contact_address']) }}"></div>
      <div><label>Support hours</label><input name="support_hours" value="{{ old('support_hours', $values['support_hours']) }}"></div>
    </div>
    <p class="mut" style="margin-bottom:0">Messages sent through the contact form are saved in <a href="{{ route('admin.messages') }}">Messages</a> and emailed to the address above (configure the mail server in <code>.env</code>; until then they are written to the log).</p>
  </div>

  <div class="card">
    <b>App server address (API)</b>
    <p class="mut">This address is written into every APK people download from the website, so they never type it. Leave empty to detect it automatically from the address visitors use to open the site.</p>
    <label>API address</label>
    <input name="api_base_url" id="api" value="{{ old('api_base_url', $values['api_base_url']) }}" placeholder="{{ $detectedApi }}">
    <p style="margin:8px 0">Currently used for downloads: <code id="used">{{ $detectedApi }}</code>
      <button class="btn grey" type="button" id="test" style="padding:4px 12px;margin-left:8px">Test</button> <span id="test-out"></span></p>
    <p class="mut" style="margin-bottom:0">Examples: <code>https://invest.yourdomain.com/api/v1</code> (live) or <code>http://192.168.1.10:8000/api/v1</code> (test on your Wi-Fi). Do not use <code>localhost</code>: phones cannot reach it.</p>
  </div>

  <div class="card">
    <b>Sign-in codes (OTP)</b>
    <p class="mut">Every account must confirm its phone number with a 6-digit code at sign-up, and when resetting a password. Codes are sent as a text message through your SMS provider, and by email if the person gave one.</p>
    <label>SMS gateway address</label>
    <input name="sms_gateway_url" value="{{ old('sms_gateway_url', $values['sms_gateway_url']) }}" placeholder="https://sms.example.com/send?key=SECRET&to={phone}&text={message}">
    <p class="mut" style="margin:8px 0 0">Use <code>{phone}</code> and <code>{message}</code> where the number and text go. We call this address with GET. Leave empty until you have an SMS provider.</p>
    <label style="display:flex;gap:8px;align-items:center;margin-top:14px"><input type="hidden" name="otp_show_code" value="0"><input type="checkbox" name="otp_show_code" value="1" style="width:auto" @checked(old('otp_show_code', $values['otp_show_code']) === '1')> Show the code on the phone screen (testing only)</label>
    <p class="mut" style="margin:6px 0 0">Without an SMS gateway nobody receives a code. Turn this on only while testing, and <b>turn it off before real customers sign up</b>, because anyone could then verify any number. You can also confirm a phone by hand under Users.</p>
  </div>

  <div class="card">
    <b>Android app files</b>
    <div class="row">
      <div><label>Version shown on the website</label><input name="app_version" value="{{ old('app_version', $values['app_version']) }}" required></div>
      <div><label>Release note (one line)</label><input name="release_notes" value="{{ old('release_notes', $values['release_notes']) }}"></div>
    </div>
    <table style="margin-top:12px">
      <tr><th>Build</th><th>Status</th><th>Downloads</th><th>Upload a new APK (replaces the current one)</th></tr>
      @foreach($apks as $a)
        <tr>
          <td><b>{{ $a['label'] }}</b><br><span class="mut">{{ $a['hint'] }}</span></td>
          <td>@if($a['available'])<span class="tag approved">live · {{ $a['size'] }}</span>@else<span class="tag rejected">not uploaded</span>@endif</td>
          <td>{{ number_format($a['downloads']) }}</td>
          <td><input type="file" name="apk_{{ $a['key'] }}" accept=".apk,application/vnd.android.package-archive"></td>
        </tr>
      @endforeach
    </table>
    <p class="mut" style="margin-bottom:0">Build with <code>flutter build apk --release --split-per-abi</code> and upload <code>app-arm64-v8a-release.apk</code> and <code>app-armeabi-v7a-release.apk</code>. The file must be signed (Flutter does this); the server adds the API address per download without breaking the signature.</p>
  </div>

  <div class="card">
    <b>Site</b>
    <div class="row">
      <div><label>Site name *</label><input name="site_name" value="{{ old('site_name', $values['site_name']) }}" required></div>
      <div><label>Tagline</label><input name="tagline" value="{{ old('tagline', $values['tagline']) }}"></div>
    </div>
  </div>

  <button class="btn">Save settings</button>
</form>

<script>
  document.getElementById('test').addEventListener('click', function () {
    var v = (document.getElementById('api').value || document.getElementById('used').textContent).trim().replace(/\/+$/, '');
    var out = document.getElementById('test-out'); out.textContent = 'checking...';
    fetch(v + '/ping').then(function (r) { return r.json(); }).then(function (j) { out.innerHTML = j.status === 'ok' ? '<b style="color:#0f7b4f">✓ reachable</b>' : '<b style="color:#c0392b">✗ unexpected answer</b>'; })
      .catch(function () { out.innerHTML = '<b style="color:#c0392b">✗ not reachable from this browser</b>'; });
  });
</script>
@endsection
