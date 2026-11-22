@extends('admin.layout')
@section('title', 'Businesses')
@section('content')
<h1>Businesses &amp; risk</h1>
<form method="get" class="card" style="display:flex;gap:10px">
  <input name="q" value="{{ $q }}" placeholder="Search by name">
  <select name="claim" style="max-width:200px"><option value="">Any claim status</option>@foreach(['pending','approved','rejected','none'] as $c)<option @selected($claim===$c)>{{ $c }}</option>@endforeach</select>
  <button class="btn">Search</button>
</form>
<div class="card">
<table>
  <tr><th>Name</th><th>Type</th><th>Area</th><th>Score</th><th>Risk</th><th>Recommendation</th><th>Claim</th><th></th></tr>
  @forelse($businesses as $b)
  <tr>
    <td>{{ $b->name }}</td><td>{{ $b->type }}</td><td>{{ $b->area }}</td><td>{{ $b->risk_score ?? '-' }}</td>
    <td><span class="tag {{ $b->effectiveRiskLevel() }}">{{ $b->effectiveRiskLevel() }}</span>@if($b->risk_override_level) <span class="mut">(override)</span>@endif</td>
    <td>{{ str_replace('_',' ',$b->recommendation) }}</td><td><span class="tag {{ $b->claim_status }}">{{ $b->claim_status }}</span></td>
    <td><a href="{{ route('admin.businesses.show', $b) }}">Manage</a></td>
  </tr>
  @empty <tr><td colspan="8" class="mut">No businesses.</td></tr> @endforelse
</table>
{{ $businesses->links() }}
</div>
@endsection
