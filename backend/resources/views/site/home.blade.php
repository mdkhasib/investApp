@extends('site.layout')
@section('title', $S['site_name'].' - '.$S['tagline'])

@section('content')
{{-- ===== hero ===== --}}
<section class="hero">
  <span class="blob a"></span><span class="blob b"></span>
  <div class="wrap hero-grid">
    <div>
      <span class="eyebrow reveal"><svg class="ic"><use href="#i-sparkle"/></svg> Built for investors in Bangladesh</span>
      <h1 class="reveal d1">Know exactly where your money is &mdash; and <span class="hl">who you can trust</span> with it.</h1>
      <p class="lead reveal d2">Investor App tracks every individual and group investment, works out your <b>real returns</b>, reminds you before payments are due, and shows <b>verified risk ratings</b> of the businesses you invest in. In Bangla and English.</p>
      <div class="cta reveal d3">
        <a class="btn btn-gold" href="{{ route('download') }}"><svg class="ic"><use href="#i-download"/></svg> Download for Android</a>
        <a class="btn btn-ghost" href="#features">Explore features <svg class="ic"><use href="#i-arrow"/></svg></a>
      </div>
      <div class="chips reveal d3">
        <span class="chip"><svg class="ic"><use href="#i-check"/></svg> Free</span>
        <span class="chip"><svg class="ic"><use href="#i-check"/></svg> Android 7.0+</span>
        <span class="chip"><svg class="ic"><use href="#i-check"/></svg> Connects to the server automatically</span>
      </div>
    </div>

    <div class="stage" id="heroStage">
      <div class="phone" id="heroPhone">@include('site.partials.screens')</div>
      <div class="float f1"><span class="dot"><svg class="ic"><use href="#i-trend"/></svg></span><span>+৳ 7,600<small>your share this month</small></span></div>
      <div class="float f2"><span class="dot"><svg class="ic"><use href="#i-shield"/></svg></span><span>Low risk · 82<small>verified by moderators</small></span></div>
      <div class="float f3"><span class="dot"><svg class="ic"><use href="#i-bell"/></svg></span><span>Due in 3 days<small>৳ 6,000 · Shop A</small></span></div>
      <div class="dots" id="heroDots" style="position:absolute;bottom:-4px;left:0;right:0"><button class="on" aria-label="Dashboard"></button><button aria-label="Group"></button><button aria-label="Ratings"></button><button aria-label="Reports"></button></div>
    </div>
  </div>
</section>

{{-- ===== quick facts (real product facts, not made-up user numbers) ===== --}}
<div class="facts"><div class="wrap"><div class="facts-in reveal">
  <div class="fact"><b data-count="5">0</b><span>deal types supported</span></div>
  <div class="fact"><b data-count="5">0</b><span>investors in one group</span></div>
  <div class="fact"><b data-count="100" data-suffix="%">0</b><span>exact money maths (to the paisa)</span></div>
  <div class="fact"><b data-count="2">0</b><span>languages: বাংলা &amp; English</span></div>
</div></div></div>

{{-- ===== features ===== --}}
<section class="sec" id="features">
  <div class="wrap">
    <div class="sec-head reveal"><span class="tag">Features</span><h2>Everything you need to invest with confidence</h2><p>From one-off loans to shop partners to five-person group projects. One clear picture, always up to date.</p></div>
    <div class="grid3">
      @php
        $features = [
          ['i-pie', 'One portfolio, every project', 'Individual and group investments combine into a single report: total invested, profit, outstanding capital, allocation and monthly profit.'],
          ['i-trend', 'Real returns with XIRR', 'Uses the exact date of every payment, so your annual return stays accurate even when payments are late or uneven.'],
          ['i-clock', 'Smart payment schedules', 'The full schedule is generated from the deal: fixed %, fixed amount, profit share, lump sum or installments. Paid, partial, late, overdue, missed.'],
          ['i-bell', 'Reminders that work', '3 days before, on the due date and the moment a payment becomes overdue. Your contact person can be reminded too.'],
          ['i-users', 'Group investing, no disputes', 'Up to 5 investors. Shares to the paisa, an append-only ledger with reversals, admin fee, comments, chat and polls on big decisions.'],
          ['i-star', 'Verified business ratings', 'Public profiles with moderator-approved reviews, an "Evidence verified" badge and a right to reply for the business.'],
          ['i-shield', 'A risk score you can read', 'Five weighted factors, from real payment history to documents, give a 0-100 score and a clear Low to Very High level.'],
          ['i-file', 'Reports in PDF and Excel', 'Filter by date, project, type or fiscal year (July-June) and export in one tap.'],
          ['i-lock', 'Private by design', 'Agreements and receipts live in private storage and open only through short-lived secure links.'],
          ['i-bell', 'News and offers from businesses', 'Owners post updates and special offers. Investors read them in a live feed, comment, and get a notification when a business they invest in posts.'],
          ['i-star', 'Accounts for business owners', 'Claim your business, get verified by our team, and manage your own news, offers and customer comments from the same app.'],
          ['i-shield', 'Every phone number confirmed', 'Sign-up and password reset use a one-time code sent to your phone, so every account belongs to a real person.'],
        ];
      @endphp
      @foreach($features as $k => [$icon, $title, $text])
        <div class="card reveal d{{ $k % 3 + 1 }}"><div class="ico"><svg class="ic"><use href="#{{ $icon }}"/></svg></div><h3>{{ $title }}</h3><p>{{ $text }}</p></div>
      @endforeach
    </div>
  </div>
</section>

{{-- ===== showcase ===== --}}
<section class="sec alt">
  <div class="wrap show">
    <div class="reveal">
      <span class="tag">See it in action</span>
      <h2>A calm, clear view of your money</h2>
      <div class="tabs">
        <button class="tab on" data-tab><h3><svg class="ic"><use href="#i-pie"/></svg> Your dashboard</h3><p>Total invested, this month's profit, what is due next and what is overdue, in one glance.</p></button>
        <button class="tab" data-tab><h3><svg class="ic"><use href="#i-users"/></svg> Group projects</h3><p>Every member sees the same shares, ledger and documents. Mistakes are fixed with a visible reversal, never a silent edit.</p></button>
        <button class="tab" data-tab><h3><svg class="ic"><use href="#i-shield"/></svg> Business ratings</h3><p>Check the score, the recommendation and verified reviews before you put money in.</p></button>
        <button class="tab" data-tab><h3><svg class="ic"><use href="#i-file"/></svg> Reports &amp; export</h3><p>Expected versus actual profit by month, allocation and exposure to high-risk businesses.</p></button>
      </div>
    </div>
    <div class="stage light reveal d2"><div class="phone" id="showPhone">@include('site.partials.screens')</div></div>
  </div>
</section>

{{-- ===== how it works ===== --}}
<section class="sec dark">
  <div class="wrap">
    <div class="sec-head reveal"><span class="tag">How it works</span><h2>Start in three steps</h2><p>No spreadsheets, no notebooks, no guessing.</p></div>
    <div class="steps">
      <div class="step reveal"><h3>Create your account</h3><p>Sign up with your phone number. Choose Bangla or English any time.</p></div>
      <div class="step reveal d1"><h3>Add what you invested</h3><p>Pick the business (its rating is shown first), enter the amount and deal terms. Or start a group and invite partners by phone number.</p></div>
      <div class="step reveal d2"><h3>Record payments, watch it grow</h3><p>Log profit and principal as they arrive. Returns, schedule status and reports update instantly.</p></div>
    </div>
  </div>
</section>

{{-- ===== group calculator ===== --}}
<section class="sec">
  <div class="wrap show">
    <div class="reveal">
      <span class="tag">Group maths, made fair</span>
      <h2>Every member's payout, calculated for you</h2>
      <p class="mut">Money received, minus group expenses, minus the optional admin fee, split by each member's share. Losses use the same shares. When someone adds money or leaves, a new share version starts from that date and the past stays untouched.</p>
      <ul style="list-style:none;padding:0;color:var(--ink2)">
        <li><svg class="ic" style="color:var(--g500)"><use href="#i-check"/></svg> Shares add up to exactly 100%, payouts to the exact paisa</li>
        <li><svg class="ic" style="color:var(--g500)"><use href="#i-check"/></svg> Every ledger entry notifies all members</li>
        <li><svg class="ic" style="color:var(--g500)"><use href="#i-check"/></svg> Each member confirms their contribution and payouts</li>
      </ul>
    </div>
    <div class="calc reveal d2" id="calc">
      <b>Try it: a 5-member group with ৳ 10,00,000</b>
      <div class="in" style="margin-top:14px">
        <div><label for="c-profit">Profit received (৳)</label><input id="c-profit" type="number" value="40000" min="0"></div>
        <div><label for="c-exp">Group expenses (৳)</label><input id="c-exp" type="number" value="2000" min="0"></div>
        <div><label for="c-fee">Admin fee (%)</label><input id="c-fee" type="number" value="0" min="0" max="50"></div>
      </div>
      <div class="net"><span>Net distributable</span><b id="c-net">৳ 38,000</b></div>
      <div id="c-rows"></div>
      <p class="small mut" style="margin:10px 0 0">Sample group: Rahim 30% · You 20% · Member 3 20% · Member 4 15% · Member 5 15%.</p>
    </div>
  </div>
</section>

{{-- ===== risk ===== --}}
<section class="sec dark">
  <div class="wrap risk-grid">
    <div class="reveal center">
      <div class="gauge-xl" data-score="82"><div><b>82</b><span>Low risk</span></div></div>
      <div class="levels"><span class="lv l">80-100 Low</span><span class="lv m">60-79 Medium</span><span class="lv h">40-59 High</span><span class="lv v">Below 40 Very high</span></div>
    </div>
    <div class="reveal d1">
      <span class="tag">Trust, measured</span>
      <h2>A risk score built from real behaviour</h2>
      <p style="color:#b8dcca">The strongest signal is the payment record that comes from investors' own tracker data, shared anonymously. Admins can review and override, with a written reason everyone can read.</p>
      @foreach([['Payment track record (on-time %)', 35, 92], ['Verified negative reports', 25, 100], ['Document verification', 15, 75], ['Average verified rating', 15, 88], ['Time in business', 10, 70]] as [$name, $weight, $val])
        <div class="factor"><p>{{ $name }}<small>weight {{ $weight }}%</small></p><em>{{ $val }}</em><div class="bar"><span style="--w: {{ $val }}%"></span></div></div>
      @endforeach
    </div>
  </div>
</section>

{{-- ===== problems we solve ===== --}}
<section class="sec">
  <div class="wrap">
    <div class="sec-head reveal"><span class="tag">Why Investor App</span><h2>Made for the problems investors really have</h2></div>
    <div class="grid3">
      <div class="card reveal"><h3>"Who paid what, and when?"</h3><p>A single, dated record of every payment in and out, visible to every group member, so arguments end with facts.</p></div>
      <div class="card reveal d1"><h3>"I forgot the due date."</h3><p>Automatic reminders before, on and after the due day, plus a clear overdue list and the amount at risk.</p></div>
      <div class="card reveal d2"><h3>"Can I trust this person?"</h3><p>Verified reviews with evidence, the owner's reply, and a transparent risk score. Check first, then invest.</p></div>
    </div>
  </div>
</section>

{{-- ===== faq ===== --}}
<section class="sec alt">
  <div class="wrap">
    <div class="sec-head reveal"><span class="tag">FAQ</span><h2>Questions, answered</h2></div>
    <div class="faq reveal">
      <details open><summary>Is Investor App free?</summary><p>Yes. Download the Android app and use it at no cost.</p></details>
      <details><summary>Does the app hold or move my money?</summary><p>No. It is a tracker and a trust tool. Money stays between you and the people you invest with, and the app is not financial advice.</p></details>
      <details><summary>How does the app know which server to talk to?</summary><p>When you download from this website the address is written into your copy automatically, so it connects by itself. If it ever does not, the page that opens after the download has a one-tap link, a QR code and step-by-step help.</p></details>
      <details><summary>How are reviews kept honest?</summary><p>Every review needs evidence and is checked by a moderator before it is public. Businesses can reply, and either side can raise a dispute that an admin re-reviews.</p></details>
      <details><summary>Which phones are supported?</summary><p>Android 7.0 and newer. Choose the 64-bit build for most phones, or the 32-bit build for older ones. An iPhone version is planned.</p></details>
      <details><summary>Is my data private?</summary><p>Documents are stored privately and opened only through short-lived links. Reviewers are shown with a shortened name.</p></details>
    </div>
  </div>
</section>

{{-- ===== final call to action ===== --}}
<section class="sec">
  <div class="wrap"><div class="cta-band reveal">
    <h2>Take control of your investments today</h2>
    <p>Download the app, sign up with your phone number and add your first investment in a couple of minutes.</p>
    <div class="cta">
      @foreach($apks as $a)
        @if($a['available'])
          <a class="btn {{ $loop->first ? 'btn-gold' : 'btn-ghost' }}" href="{{ route('download.file', $a['key']) }}" data-setup="{{ route('setup', ['abi' => $a['key']]) }}"><svg class="ic"><use href="#i-download"/></svg> {{ $a['label'] }} · {{ $a['size'] }}</a>
        @endif
      @endforeach
      @if(! collect($apks)->contains('available', true))<a class="btn btn-gold" href="{{ route('download') }}">Download page</a>@endif
    </div>
    <p class="small" style="margin:0">Not sure which one? <a href="{{ route('download') }}" style="color:var(--gold2);text-decoration:underline">We explain it here</a>.</p>
  </div></div>
</section>
@endsection
