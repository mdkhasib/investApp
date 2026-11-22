@extends('admin.layout')
@section('title', 'Messages')
@section('content')
<h1>Contact messages</h1>
@forelse($messages as $m)
  <div class="card" style="{{ $m->read_at ? '' : 'border-left:4px solid var(--g2)' }}">
    <div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap">
      <div><b>{{ $m->subject ?: 'No subject' }}</b>
        @unless($m->read_at)<span class="tag pending">new</span>@endunless
        <div class="mut">{{ $m->name }} · <a href="mailto:{{ $m->email }}">{{ $m->email }}</a>@if($m->phone) · {{ $m->phone }}@endif · {{ $m->created_at->diffForHumans() }}</div></div>
      <div class="actions">
        <a class="btn" href="mailto:{{ $m->email }}?subject=Re: {{ rawurlencode($m->subject ?: 'Your message') }}">Reply</a>
        <form method="post" action="{{ route('admin.messages.read', $m) }}">@csrf<button class="btn grey">{{ $m->read_at ? 'Mark unread' : 'Mark read' }}</button></form>
        <form method="post" action="{{ route('admin.messages.delete', $m) }}" onsubmit="return confirm('Delete this message?')">@csrf<button class="btn red">Delete</button></form>
      </div>
    </div>
    <p style="white-space:pre-line;margin-bottom:0">{{ $m->message }}</p>
  </div>
@empty
  <div class="card mut">No messages yet.</div>
@endforelse
{{ $messages->links() }}
@endsection
