@extends('admin.layout')
@section('title', 'Document verification')
@section('content')
<h1>Document verification</h1>
<p class="tabs">@foreach(['pending','verified','rejected','all'] as $s)<a href="{{ route('admin.documents', ['status'=>$s]) }}" class="{{ $status===$s?'on':'' }}">{{ ucfirst($s) }}</a>@endforeach</p>
<div class="card">
<table>
  <tr><th>Business</th><th>Type</th><th>File</th><th>Status</th><th>Decision</th></tr>
  @forelse($docs as $d)
  <tr>
    <td><a href="{{ route('admin.businesses.show', $d->business) }}">{{ $d->business->name }}</a></td>
    <td>{{ str_replace('_',' ',$d->type) }}</td>
    <td><a target="_blank" href="{{ route('admin.documents.view', $d) }}">{{ $d->original_name }}</a></td>
    <td><span class="tag {{ $d->status }}">{{ $d->status }}</span> <span class="mut">{{ $d->admin_note }}</span></td>
    <td>
      <form method="post" action="{{ route('admin.documents.verify', $d) }}" class="actions">@csrf
        <input name="note" placeholder="Note (optional)" style="width:160px;display:inline-block">
        <button class="btn" name="action" value="verify">Verify</button>
        <button class="btn red" name="action" value="reject">Reject</button>
      </form>
    </td>
  </tr>
  @empty <tr><td colspan="5" class="mut">Nothing here.</td></tr> @endforelse
</table>
{{ $docs->links() }}
</div>
@endsection
