@extends('admin.layout')
@section('title', 'Dashboard')
@section('content')
<h1>Dashboard</h1>
<div class="grid">
  <a class="stat" href="{{ route('admin.reviews') }}" style="text-decoration:none;color:inherit"><b>{{ $pendingReviews }}</b><span>Reviews waiting</span></a>
  <a class="stat" href="{{ route('admin.documents') }}" style="text-decoration:none;color:inherit"><b>{{ $pendingDocs }}</b><span>Documents to verify</span></a>
  <a class="stat" href="{{ route('admin.businesses', ['claim'=>'pending']) }}" style="text-decoration:none;color:inherit"><b>{{ $pendingClaims }}</b><span>Profile claims</span></a>
  <a class="stat" href="{{ route('admin.disputes') }}" style="text-decoration:none;color:inherit"><b>{{ $openDisputes }}</b><span>Open disputes</span></a>
</div>
<div class="grid">
  <div class="stat"><b>{{ $users }}</b><span>Users</span></div>
  <div class="stat"><b>{{ $businesses }}</b><span>Businesses</span></div>
  <div class="stat"><b>{{ $investments }}</b><span>Investments tracked</span></div>
</div>
<div class="card">
  <b>Recent activity (audit log)</b>
  <table><tr><th>When</th><th>Who</th><th>Action</th></tr>
  @forelse($recent as $a)<tr><td class="mut">{{ $a->created_at->diffForHumans() }}</td><td>{{ $a->user?->name ?? 'system' }}</td><td>{{ $a->action }}</td></tr>
  @empty <tr><td colspan="3" class="mut">Nothing yet.</td></tr> @endforelse
  </table>
</div>
@endsection
