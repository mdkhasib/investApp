@extends('admin.layout')
@section('title', 'Review queue')
@section('content')
<h1>Review queue</h1>
<p class="tabs">
  @foreach(['pending','needs_info','approved','rejected','all'] as $s)
    <a href="{{ route('admin.reviews', ['status'=>$s]) }}" class="{{ $status===$s?'on':'' }}">{{ ucfirst(str_replace('_',' ',$s)) }}</a>
  @endforeach
</p>
<div class="card">
<table>
  <tr><th>#</th><th>Business</th><th>Reviewer</th><th>Type</th><th>Overall</th><th>Evidence</th><th>Status</th><th>Submitted</th><th></th></tr>
  @forelse($reviews as $r)
  <tr>
    <td>{{ $r->id }}</td><td>{{ $r->business->name }}</td><td>{{ $r->user->name }}</td>
    <td><span class="tag {{ $r->type }}">{{ $r->type }}</span></td><td>{{ $r->rating_overall }}★</td>
    <td>{{ $r->evidence->count() }} file(s)</td><td><span class="tag {{ $r->status }}">{{ $r->status }}</span></td>
    <td class="mut">{{ $r->created_at->diffForHumans() }}</td><td><a href="{{ route('admin.reviews.show', $r) }}">Open</a></td>
  </tr>
  @empty <tr><td colspan="9" class="mut">Nothing here.</td></tr> @endforelse
</table>
{{ $reviews->links() }}
</div>
@endsection
