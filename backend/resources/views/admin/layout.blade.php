<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>@yield('title', 'Admin') · Investor Admin</title>
<link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
<style>
  :root { --g:#0f5132; --g2:#198754; --bg:#f4f6f8; --card:#fff; --line:#e3e7ec; --txt:#1b2430; --mut:#6b7684; --red:#c0392b; --amb:#b7791f; }
  * { box-sizing: border-box; }
  body { margin:0; font:14px/1.5 system-ui,Segoe UI,Roboto,sans-serif; background:var(--bg); color:var(--txt); }
  header { background:var(--g); color:#fff; padding:0 20px; display:flex; align-items:center; gap:24px; height:52px; }
  header b { font-size:16px; } header nav a { color:#d6efe2; text-decoration:none; margin-right:16px; font-weight:500; }
  header nav a:hover, header nav a.on { color:#fff; border-bottom:2px solid #fff; padding-bottom:4px; }
  header form { margin-left:auto; } header button { background:transparent; border:1px solid #9fd1b8; color:#fff; padding:4px 12px; border-radius:6px; cursor:pointer; }
  main { max-width:1100px; margin:24px auto; padding:0 16px; }
  h1 { font-size:20px; margin:0 0 14px; }
  .card { background:var(--card); border:1px solid var(--line); border-radius:10px; padding:16px; margin-bottom:16px; }
  .grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(170px,1fr)); gap:12px; margin-bottom:16px; }
  .stat { background:var(--card); border:1px solid var(--line); border-radius:10px; padding:14px; }
  .stat b { display:block; font-size:24px; } .stat span { color:var(--mut); }
  table { width:100%; border-collapse:collapse; } th,td { text-align:left; padding:8px 10px; border-bottom:1px solid var(--line); vertical-align:top; }
  th { color:var(--mut); font-weight:600; font-size:12px; text-transform:uppercase; }
  .tag { display:inline-block; padding:2px 8px; border-radius:99px; font-size:12px; background:#e9ecef; }
  .tag.pending,.tag.needs_info,.tag.open { background:#fff3cd; color:#7a5a00; } .tag.approved,.tag.verified,.tag.low,.tag.upheld { background:#d1e7dd; color:#0f5132; }
  .tag.rejected,.tag.very_high,.tag.high,.tag.negative,.tag.warning { background:#f8d7da; color:#842029; } .tag.medium,.tag.dismissed { background:#ffe8cc; color:#7a4a00; }
  a { color:var(--g2); } .btn { background:var(--g2); color:#fff; border:0; padding:7px 14px; border-radius:7px; cursor:pointer; font-size:14px; text-decoration:none; display:inline-block; }
  .btn.red { background:var(--red); } .btn.amb { background:var(--amb); } .btn.grey { background:#6b7684; }
  input,select,textarea { width:100%; padding:8px; border:1px solid #cfd6de; border-radius:7px; font:inherit; background:#fff; }
  label { display:block; font-weight:600; margin:10px 0 4px; } .row { display:grid; grid-template-columns:1fr 1fr; gap:14px; }
  .ok { background:#d1e7dd; color:#0f5132; padding:10px 14px; border-radius:8px; margin-bottom:14px; }
  .err { background:#f8d7da; color:#842029; padding:10px 14px; border-radius:8px; margin-bottom:14px; }
  .mut { color:var(--mut); } .tabs a { margin-right:12px; } .tabs a.on { font-weight:700; text-decoration:none; color:var(--txt); }
  .actions form { display:inline-block; margin-right:6px; }
  .pagination { list-style:none; display:flex; gap:6px; padding:0; margin:12px 0 0; flex-wrap:wrap; }
  .pagination a, .pagination span { display:block; padding:4px 10px; border:1px solid var(--line); border-radius:6px; text-decoration:none; background:#fff; }
  .pagination .active span { background:var(--g2); color:#fff; border-color:var(--g2); } .pagination .disabled span { color:#aab; }
</style>
</head>
<body>
@auth
<header>
  <a href="{{ route("home") }}" target="_blank" style="display:flex;align-items:center;gap:8px;color:#fff;text-decoration:none"><img src="{{ asset("images/logo.svg") }}" alt="" width="30" height="30" style="border-radius:8px"><b>Investor Admin</b></a>
  <nav>
    @php $r = request()->route()?->getName(); @endphp
    <a href="{{ route('admin.dashboard') }}" class="{{ $r==='admin.dashboard'?'on':'' }}">Dashboard</a>
    <a href="{{ route('admin.reviews') }}" class="{{ str_starts_with($r,'admin.reviews')?'on':'' }}">Review queue</a>
    <a href="{{ route('admin.documents') }}" class="{{ str_starts_with($r,'admin.documents')?'on':'' }}">Documents</a>
    <a href="{{ route('admin.businesses') }}" class="{{ str_starts_with($r,'admin.businesses')?'on':'' }}">Businesses &amp; risk</a>
    <a href="{{ route('admin.posts') }}" class="{{ str_starts_with($r,'admin.posts')?'on':'' }}">News &amp; offers</a>
    <a href="{{ route('admin.disputes') }}" class="{{ str_starts_with($r,'admin.disputes')?'on':'' }}">Disputes</a>
    <a href="{{ route('admin.messages') }}" class="{{ str_starts_with($r,'admin.messages')?'on':'' }}">Messages @php $unread = \App\Models\ContactMessage::whereNull('read_at')->count(); @endphp @if($unread)<span class="tag pending">{{ $unread }}</span>@endif</a>
    @if(auth()->user()->isAdmin())<a href="{{ route('admin.settings') }}" class="{{ str_starts_with($r,'admin.settings')?'on':'' }}">Settings</a>@endif
    <a href="{{ route('admin.users') }}" class="{{ str_starts_with($r,'admin.users')?'on':'' }}">Users</a>
  </nav>
  <form method="post" action="{{ route('admin.logout') }}">@csrf <span style="margin-right:8px">{{ auth()->user()->name }} ({{ auth()->user()->role }})</span><button>Log out</button></form>
</header>
@endauth
<main>
  @if(session('ok'))<div class="ok">{{ session('ok') }}</div>@endif
  @if($errors->any())<div class="err">@foreach($errors->all() as $e){{ $e }}<br>@endforeach</div>@endif
  @yield('content')
</main>
</body>
</html>
