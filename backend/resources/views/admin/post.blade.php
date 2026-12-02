@extends('admin.layout')
@section('title', $post->title)
@section('content')
<p><a href="{{ route('admin.posts') }}">&larr; All posts</a></p>
<h1>{{ $post->title }}</h1>
<div class="card">
  <p><span class="tag">{{ $post->kind }}</span> <span class="tag {{ $post->status === 'hidden' ? 'rejected' : 'approved' }}">{{ $post->status }}</span>
     by {{ $post->author->name }} for <a href="{{ route('admin.businesses.show', $post->business) }}">{{ $post->business->name }}</a>
     · <span class="mut">{{ $post->created_at->format('d M Y H:i') }}</span>
     @if($post->offer_ends_on) · offer ends {{ $post->offer_ends_on->format('d M Y') }} @endif</p>
  <p style="white-space:pre-line">{{ $post->body }}</p>
  <p class="actions" style="display:flex;gap:8px">
    <form method="post" action="{{ route('admin.posts.status', $post) }}">@csrf
      <input type="hidden" name="status" value="{{ $post->status === 'hidden' ? 'published' : 'hidden' }}">
      <button class="btn grey">{{ $post->status === 'hidden' ? 'Show to investors again' : 'Hide from investors' }}</button></form>
    <form method="post" action="{{ route('admin.posts.delete', $post) }}" onsubmit="return confirm('Delete this post and its comments for good?')">@csrf
      <button class="btn grey">Delete post</button></form>
  </p>
</div>
<h2>Comments ({{ $post->comments->count() }})</h2>
@forelse($post->comments as $c)
<div class="card" style="display:flex;justify-content:space-between;gap:12px">
  <div><b>{{ $c->user->name }}</b> <span class="mut">{{ $c->created_at->diffForHumans() }}</span><br><span style="white-space:pre-line">{{ $c->body }}</span></div>
  <form method="post" action="{{ route('admin.comments.delete', $c) }}" onsubmit="return confirm('Delete this comment?')">@csrf<button class="btn grey">Delete</button></form>
</div>
@empty <div class="card mut">No comments.</div> @endforelse
@endsection
