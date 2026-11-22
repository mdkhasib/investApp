@extends('admin.layout')
@section('title', 'Users')
@section('content')
<h1>Users</h1>
<form method="get" class="card" style="display:flex;gap:10px"><input name="q" value="{{ $q }}" placeholder="Name or phone"><button class="btn">Search</button></form>
<div class="card">
<table>
  <tr><th>Name</th><th>Phone</th><th>Role</th><th>Joined</th><th></th></tr>
  @foreach($users as $u)
  <tr><td>{{ $u->name }}</td><td>{{ $u->phone }}</td><td><span class="tag">{{ $u->role }}</span></td><td class="mut">{{ $u->created_at->format('d M Y') }}</td>
    <td>@if(auth()->user()->isAdmin() && $u->id !== auth()->id())
      <form method="post" action="{{ route('admin.users.role', $u) }}" style="display:flex;gap:6px">@csrf
        <select name="role" style="width:130px">@foreach(['investor','moderator','admin'] as $r)<option @selected($u->role===$r)>{{ $r }}</option>@endforeach</select><button class="btn grey">Set</button></form>
    @endif</td></tr>
  @endforeach
</table>
{{ $users->links() }}
</div>
@endsection
