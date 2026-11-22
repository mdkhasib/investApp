@extends('admin.layout')
@section('title', $business->name)
@section('content')
<h1>{{ $business->name }}</h1>
<div class="card">
  <p class="mut">{{ $business->type }} · owner {{ $business->owner_name ?? '-' }} · {{ $business->area }} · {{ $business->phone }}<br>
  Claimed by: {{ $business->owner?->name ?? 'nobody' }}</p>
  <p><b>Automatic score:</b> {{ $business->risk_score ?? 'n/a' }} → <span class="tag {{ $business->risk_level }}">{{ $business->risk_level }}</span></p>
  @if($latest)
  <table style="max-width:560px"><tr><th>Factor</th><th>Weight</th><th>Value (0–100)</th></tr>
    @foreach($latest->factors as $name => $f)<tr><td>{{ ucfirst($name) }}</td><td>{{ $f['weight'] }}%</td><td>{{ $f['value'] }}</td></tr>@endforeach
  </table>
  @endif
</div>

<div class="card">
  <b>Documents</b>
  <table>@forelse($business->documents as $d)<tr><td>{{ str_replace('_',' ',$d->type) }}</td><td><a target="_blank" href="{{ route('admin.documents.view', $d) }}">{{ $d->original_name }}</a></td><td><span class="tag {{ $d->status }}">{{ $d->status }}</span></td></tr>
  @empty <tr><td class="mut">No documents.</td></tr> @endforelse</table>
</div>

<form method="post" action="{{ route('admin.businesses.update', $business) }}" class="card">
  @csrf
  <b>Risk override, recommendation and claim</b>
  <div class="row">
    <div><label>Risk override (leave empty to use the automatic level)</label>
      <select name="risk_override_level"><option value="">— automatic —</option>@foreach(['low','medium','high','very_high'] as $l)<option value="{{ $l }}" @selected(old('risk_override_level',$business->risk_override_level)===$l)>{{ $l }}</option>@endforeach</select></div>
    <div><label>Override reason</label><input name="risk_override_reason" value="{{ old('risk_override_reason',$business->risk_override_reason) }}"></div>
  </div>
  <div class="row">
    <div><label>Recommendation</label>
      <select name="recommendation">@foreach(['recommended'=>'Recommended','invest_with_caution'=>'Invest with caution','not_recommended'=>'Not recommended','not_enough_data'=>'Not enough data'] as $k=>$v)<option value="{{ $k }}" @selected(old('recommendation',$business->recommendation)===$k)>{{ $v }}</option>@endforeach</select></div>
    <div><label>Claim status</label>
      <select name="claim_status">@foreach(['none','pending','approved','rejected'] as $c)<option @selected(old('claim_status',$business->claim_status)===$c)>{{ $c }}</option>@endforeach</select></div>
  </div>
  <label>Written reason for the recommendation (shown to users)</label>
  <textarea name="recommendation_reason" rows="3">{{ old('recommendation_reason',$business->recommendation_reason) }}</textarea>
  <div class="row">
    <div><label>Trade licence no.</label><input name="trade_license" value="{{ old('trade_license',$business->trade_license) }}"></div>
    <div><label>TIN</label><input name="tin" value="{{ old('tin',$business->tin) }}"></div>
  </div>
  <label>Years in operation</label><input type="number" name="years_in_operation" value="{{ old('years_in_operation',$business->years_in_operation) }}" style="max-width:160px">
  <p><button class="btn">Save &amp; recalculate</button></p>
</form>
@endsection
