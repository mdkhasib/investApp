@extends('admin.layout')
@section('title', 'Disputes')
@section('content')
<h1>Disputes</h1>
<p class="tabs">@foreach(['open','upheld','dismissed','all'] as $s)<a href="{{ route('admin.disputes', ['status'=>$s]) }}" class="{{ $status===$s?'on':'' }}">{{ ucfirst($s) }}</a>@endforeach</p>
@forelse($disputes as $d)
<div class="card">
  <p><span class="tag {{ $d->status }}">{{ $d->status }}</span> Review <a href="{{ route('admin.reviews.show', $d->review) }}">#{{ $d->review_id }}</a> on <b>{{ $d->review->business->name }}</b>
     · raised by {{ $d->raiser->name }} · <span class="mut">{{ $d->created_at->diffForHumans() }}</span></p>
  <p style="white-space:pre-line">{{ $d->reason }}</p>
  @if($d->status === 'open')
  <form method="post" action="{{ route('admin.disputes.resolve', $d) }}">@csrf
    <label>Resolution (sent to the person who raised it)</label><textarea name="resolution" rows="2"></textarea>
    <p class="actions"><button class="btn" name="action" value="upheld">Uphold (send review back to queue)</button> <button class="btn grey" name="action" value="dismissed">Dismiss</button></p>
  </form>
  @else <p class="mut">Resolution: {{ $d->resolution }}</p> @endif
</div>
@empty <div class="card mut">Nothing here.</div> @endforelse
{{ $disputes->links() }}
@endsection
