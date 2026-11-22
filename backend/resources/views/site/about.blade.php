@extends('site.layout')
@section('title', 'About us - '.$S['site_name'])
@section('description', 'Why we built Investor App: clear records, fair group maths and honest business ratings for investors in Bangladesh.')

@section('content')
<section class="sub-hero">
  <div class="wrap">
    <span class="eyebrow reveal"><svg class="ic"><use href="#i-sparkle"/></svg> About us</span>
    <h1 class="reveal d1">Trust is built on <span style="color:var(--gold2)">clear records</span>.</h1>
    <p class="reveal d2">Informal investing runs on handshakes, phone calls and memory. Investor App gives it the transparency of a proper ledger, without taking away the personal side.</p>
  </div>
</section>

<section class="sec">
  <div class="wrap show">
    <div class="reveal">
      <span class="tag">Our story</span>
      <h2>From notebooks and chat threads to one trusted place</h2>
      <p class="mut">Across Bangladesh, people invest in shops, trade, farms and small businesses, alone or together with friends and relatives. Profits arrive late, amounts are remembered differently, and nobody can easily tell which partner is reliable.</p>
      <p class="mut">We built Investor App to fix exactly that: one dated record that every partner can see, calculations nobody has to argue about, and a rating system powered by what investors actually experience.</p>
    </div>
    <div class="grid2">
      <div class="card reveal"><div class="ico"><svg class="ic"><use href="#i-check"/></svg></div><h3>Accurate</h3><p>Money is stored as exact decimals, never rounded floats, so totals always match to the paisa.</p></div>
      <div class="card reveal d1"><div class="ico"><svg class="ic"><use href="#i-users"/></svg></div><h3>Fair</h3><p>Reviews need evidence, businesses can reply, and either side can raise a dispute.</p></div>
      <div class="card reveal d2"><div class="ico"><svg class="ic"><use href="#i-lock"/></svg></div><h3>Private</h3><p>Documents sit in private storage and open only through short-lived secure links.</p></div>
      <div class="card reveal d3"><div class="ico"><svg class="ic"><use href="#i-globe"/></svg></div><h3>Local</h3><p>Bangla and English, taka formatting, July-June fiscal years and phone-number sign-up.</p></div>
    </div>
  </div>
</section>

<section class="sec alt">
  <div class="wrap">
    <div class="sec-head reveal"><span class="tag">What the app does</span><h2>Two parts that work together</h2></div>
    <div class="grid2">
      <div class="card reveal"><h3>My Investments</h3>
        <ul>
          <li><svg class="ic"><use href="#i-check"/></svg> Individual and group projects (up to 5 investors)</li>
          <li><svg class="ic"><use href="#i-check"/></svg> Fixed %, fixed amount, profit share, lump sum and installment deals</li>
          <li><svg class="ic"><use href="#i-check"/></svg> ROI, monthly return, payback progress, expected vs actual and XIRR</li>
          <li><svg class="ic"><use href="#i-check"/></svg> Combined portfolio report with PDF and Excel export</li>
        </ul></div>
      <div class="card reveal d1"><h3>Business Ratings</h3>
        <ul>
          <li><svg class="ic"><use href="#i-check"/></svg> Public profiles for businesses, individuals and shops</li>
          <li><svg class="ic"><use href="#i-check"/></svg> Moderator-approved reviews with an "Evidence verified" badge</li>
          <li><svg class="ic"><use href="#i-check"/></svg> Risk score from payment record, reports, documents, ratings and history</li>
          <li><svg class="ic"><use href="#i-check"/></svg> Alerts when a business you invested in gets a new warning</li>
        </ul></div>
    </div>
  </div>
</section>

<section class="sec">
  <div class="wrap">
    <div class="sec-head reveal"><span class="tag">Roadmap</span><h2>Built to keep growing</h2><p>Phase 1 is a complete product on its own. Every later phase builds on the data the one before collects.</p></div>
    <div class="timeline">
      <div class="tl now reveal"><h3>Now <span class="pill ok">Available</span></h3><p>Individual and group investment tracking, payment schedules and reminders, business profiles with reviews and risk ratings, reports with export, admin web panel, Bangla and English.</p></div>
      <div class="tl reveal d1"><h3>Next <span class="pill blue">In progress</span></h3><p>Push notifications and SMS reminders through a local gateway, real-time group chat, and an iPhone version.</p></div>
      <div class="tl reveal d2"><h3>Soon <span class="pill warn">Planned</span></h3><p>Richer analytics, document verification workflows for businesses, and shareable investment summaries.</p></div>
      <div class="tl reveal d3"><h3>Later</h3><p>More market tools and integrations as the community grows. Tell us what you need: <a href="{{ route('contact') }}">we read every message</a>.</p></div>
    </div>
  </div>
</section>

<section class="sec" style="padding-top:0">
  <div class="wrap"><div class="cta-band reveal"><h2>Ready to invest with clarity?</h2><p>Download the app free and connect in seconds.</p><div class="cta"><a class="btn btn-gold" href="{{ route('download') }}"><svg class="ic"><use href="#i-download"/></svg> Download the app</a><a class="btn btn-ghost" href="{{ route('contact') }}">Talk to us</a></div></div></div>
</section>
@endsection
