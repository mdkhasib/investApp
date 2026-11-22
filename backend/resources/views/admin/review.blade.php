@extends('admin.layout')
@section('title', 'Review #'.$review->id)
@section('content')
<h1>Review #{{ $review->id }} · {{ $review->business->name }}</h1>
<div class="card">
  <p><span class="tag {{ $review->type }}">{{ $review->type }}</span> <span class="tag {{ $review->status }}">{{ $review->status }}</span>
     &nbsp; by <b>{{ $review->user->name }}</b> ({{ $review->user->phone }}) · {{ $review->created_at->format('d M Y H:i') }}</p>
  @if($review->title)<h3 style="margin:6px 0">{{ $review->title }}</h3>@endif
  <p style="white-space:pre-line">{{ $review->body }}</p>
  <table style="max-width:420px">
    <tr><td>Payment on time</td><td>{{ $review->rating_payment ?? '-' }}</td></tr>
    <tr><td>Honesty</td><td>{{ $review->rating_honesty ?? '-' }}</td></tr>
    <tr><td>Communication</td><td>{{ $review->rating_communication ?? '-' }}</td></tr>
    <tr><td>Documentation</td><td>{{ $review->rating_documentation ?? '-' }}</td></tr>
    <tr><td><b>Overall</b></td><td><b>{{ $review->rating_overall }}</b></td></tr>
  </table>
</div>

<div class="card">
  <b>Evidence ({{ $review->evidence->count() }})</b>
  <ul>
  @forelse($review->evidence as $e)<li><a target="_blank" href="{{ route('admin.evidence.view', $e) }}">{{ $e->original_name }}</a> <span class="mut">{{ $e->mime }}</span></li>
  @empty <li class="mut">No evidence uploaded. Approving will publish it without the “Evidence verified” badge.</li> @endforelse
  </ul>
</div>

@if($review->moderator_note)<div class="card"><b>Last moderator note</b><p>{{ $review->moderator_note }}</p></div>@endif

@if($review->replies->count())
<div class="card"><b>Business replies</b>@foreach($review->replies as $rep)<p>{{ $rep->body }} <span class="mut">— {{ $rep->user->name }}</span></p>@endforeach</div>
@endif

@if($review->disputes->count())
<div class="card"><b>Disputes</b>@foreach($review->disputes as $d)<p><span class="tag {{ $d->status }}">{{ $d->status }}</span> {{ $d->reason }} <span class="mut">— {{ $d->raiser->name }}</span></p>@endforeach</div>
@endif

<div class="card">
  <form method="post" action="{{ route('admin.reviews.decide', $review) }}">
    @csrf
    <label>Note to the reviewer (required for reject / more info)</label>
    <textarea name="note" rows="3">{{ old('note') }}</textarea>
    <p class="actions" style="margin-top:12px">
      <button class="btn" name="action" value="approve">Approve &amp; publish</button>
      <button class="btn amb" name="action" value="needs_info">Ask for more information</button>
      <button class="btn red" name="action" value="reject">Reject</button>
    </p>
  </form>
</div>
@endsection
