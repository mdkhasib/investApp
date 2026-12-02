@extends('admin.layout')
@section('title', 'News & offers')
@section('content')
<h1>News &amp; offers</h1>
<p class="mut">Posts that business owners publish for investors. Hide a post that breaks the rules; investors stop seeing it straight away.</p>
<p class="tabs">@foreach(['all','published','hidden'] as $s)<a href="{{ route('admin.posts', ['status'=>$s]) }}" class="{{ $status===$s?'on':'' }}">{{ ucfirst($s) }}</a>@endforeach</p>
<div class="card">
<table>
  <tr><th>Post</th><th>Business</th><th>By</th><th>Comments</th><th>Status</th><th>Posted</th></tr>
  @forelse($posts as $p)
  <tr>
    <td><a href="{{ route('admin.posts.show', $p) }}"><b>{{ $p->title }}</b></a> <span class="tag">{{ $p->kind }}</span></td>
    <td><a href="{{ route('admin.businesses.show', $p->business) }}">{{ $p->business->name }}</a></td>
    <td>{{ $p->author->name }}</td>
    <td>{{ $p->comments_count }}</td>
    <td><span class="tag {{ $p->status === 'hidden' ? 'rejected' : 'approved' }}">{{ $p->status }}</span></td>
    <td class="mut">{{ $p->created_at->diffForHumans() }}</td>
  </tr>
  @empty
  <tr><td colspan="6" class="mut">No posts yet.</td></tr>
  @endforelse
</table>
{{ $posts->links() }}
</div>
@endsection
