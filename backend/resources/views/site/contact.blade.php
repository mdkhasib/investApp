@extends('site.layout')
@section('title', 'Contact us - '.$S['site_name'])
@section('description', 'Questions, feedback or partnership ideas? Send us a message and we will reply by email.')

@section('content')
<section class="sub-hero" style="padding-bottom:110px">
  <div class="wrap">
    <span class="eyebrow reveal"><svg class="ic"><use href="#i-mail"/></svg> Contact</span>
    <h1 class="reveal d1">We'd love to hear from you</h1>
    <p class="reveal d2">Questions about the app, a business profile, a bug, or an idea? Write to us and a real person will reply.</p>
  </div>
</section>

<section style="padding-bottom:90px">
  <div class="wrap contact-grid">
    <form class="panel reveal" method="post" action="{{ route('contact.send') }}">
      @csrf
      <h2 style="font-size:1.6rem">Send a message</h2>
      @if(session('sent'))<div class="alert ok">Thank you! Your message was sent. We will reply to your email soon.</div>@endif
      @if($errors->any())<div class="alert err">Please fix the highlighted fields.</div>@endif
      <div class="hp" aria-hidden="true"><label>Leave this empty <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
      <div class="two">
        <div class="field"><label for="name">Your name</label><input id="name" name="name" value="{{ old('name') }}" required>@error('name')<div class="err">{{ $message }}</div>@enderror</div>
        <div class="field"><label for="email">Email</label><input id="email" type="email" name="email" value="{{ old('email') }}" required>@error('email')<div class="err">{{ $message }}</div>@enderror</div>
      </div>
      <div class="two">
        <div class="field"><label for="phone">Phone (optional)</label><input id="phone" name="phone" value="{{ old('phone') }}"></div>
        <div class="field"><label for="subject">Subject</label><input id="subject" name="subject" value="{{ old('subject') }}"></div>
      </div>
      <div class="field"><label for="message">Message</label><textarea id="message" name="message" required>{{ old('message') }}</textarea>@error('message')<div class="err">{{ $message }}</div>@enderror</div>
      <button class="btn btn-green" type="submit"><svg class="ic"><use href="#i-mail"/></svg> Send message</button>
    </form>

    <aside class="reveal d1" style="padding-top:44px">
      <div class="info"><div class="ico"><svg class="ic"><use href="#i-mail"/></svg></div><div><h4>Email</h4><a href="mailto:{{ $S['contact_email'] }}">{{ $S['contact_email'] }}</a></div></div>
      @if($S['contact_phone'])<div class="info"><div class="ico"><svg class="ic"><use href="#i-phone"/></svg></div><div><h4>Phone</h4><a href="tel:{{ preg_replace('/\s+/', '', $S['contact_phone']) }}">{{ $S['contact_phone'] }}</a></div></div>@endif
      @if($S['whatsapp'])<div class="info"><div class="ico"><svg class="ic"><use href="#i-whatsapp"/></svg></div><div><h4>WhatsApp</h4><a href="https://wa.me/{{ preg_replace('/\D+/', '', $S['whatsapp']) }}" target="_blank" rel="noopener">{{ $S['whatsapp'] }}</a></div></div>@endif
      @if($S['contact_address'])<div class="info"><div class="ico"><svg class="ic"><use href="#i-pin"/></svg></div><div><h4>Office</h4><p>{{ $S['contact_address'] }}</p></div></div>@endif
      @if($S['support_hours'])<div class="info"><div class="ico"><svg class="ic"><use href="#i-clock"/></svg></div><div><h4>Support hours</h4><p>{{ $S['support_hours'] }}</p></div></div>@endif
      <div class="info"><div class="ico"><svg class="ic"><use href="#i-phone-app"/></svg></div><div><h4>App not connecting?</h4><p>Open the <a href="{{ route('setup') }}">connection help page</a>: it can test your server address.</p></div></div>
    </aside>
  </div>
</section>
@endsection
