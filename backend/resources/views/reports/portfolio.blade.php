<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
  body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1b2430; }
  h1 { font-size: 18px; margin: 0 0 2px; } h2 { font-size: 12px; margin: 16px 0 4px; }
  .muted { color: #6b7684; }
  table { width: 100%; border-collapse: collapse; margin-top: 4px; }
  th { background: #0f5132; color: #fff; text-align: left; padding: 4px 5px; }
  td { padding: 4px 5px; border-bottom: 1px solid #e3e7ec; }
  td.n, th.n { text-align: right; }
  .cards td { border: 1px solid #e3e7ec; padding: 8px; width: 16%; }
  .big { font-size: 14px; font-weight: bold; }
</style>
</head>
<body>
<h1>Portfolio report</h1>
<div class="muted">{{ $user->name }} &middot; generated {{ now()->format('d M Y H:i') }}
@if($data['filters']['from'] || $data['filters']['to']) &middot; period {{ $data['filters']['from'] ?? '...' }} to {{ $data['filters']['to'] ?? '...' }} @endif
</div>

<table class="cards"><tr>
  <td>Total invested<br><span class="big">{{ number_format($data['totals']['total_invested'], 2) }}</span></td>
  <td>Total profit<br><span class="big">{{ number_format($data['totals']['total_profit'], 2) }}</span></td>
  <td>Outstanding capital<br><span class="big">{{ number_format($data['totals']['outstanding_principal'], 2) }}</span></td>
  <td>Overall ROI<br><span class="big">{{ $data['totals']['roi_percent'] }}%</span></td>
  <td>XIRR<br><span class="big">{{ $data['totals']['xirr_percent'] !== null ? $data['totals']['xirr_percent'].'%' : 'n/a' }}</span></td>
  <td>High-risk exposure<br><span class="big">{{ $data['risk_exposure']['high_risk_percent'] }}%</span></td>
</tr></table>

<h2>Projects</h2>
<table>
<tr><th>Project</th><th>Type</th><th>Business</th><th class="n">Share %</th><th class="n">Invested</th><th class="n">Allocation %</th><th class="n">Profit</th><th class="n">Outstanding</th><th class="n">ROI %</th><th class="n">Expected</th><th class="n">Shortfall</th></tr>
@foreach($data['projects'] as $p)
<tr>
  <td>{{ $p['title'] }}</td><td>{{ $p['kind'] }}</td><td>{{ $p['business']['name'] ?? '-' }}</td>
  <td class="n">{{ $p['share_percent'] }}</td>
  <td class="n">{{ number_format($p['metrics']['total_invested'], 2) }}</td>
  <td class="n">{{ $p['allocation_percent'] }}</td>
  <td class="n">{{ number_format($p['metrics']['total_profit'], 2) }}</td>
  <td class="n">{{ number_format($p['metrics']['outstanding_principal'], 2) }}</td>
  <td class="n">{{ $p['metrics']['roi_percent'] }}</td>
  <td class="n">{{ number_format($p['metrics']['expected_profit'], 2) }}</td>
  <td class="n">{{ number_format($p['metrics']['shortfall'], 2) }}</td>
</tr>
@endforeach
</table>

<h2>Monthly profit: actual vs expected</h2>
<table>
<tr><th>Month</th><th class="n">Actual</th><th class="n">Expected</th></tr>
@foreach($data['monthly'] as $m)
<tr><td>{{ $m['month'] }}</td><td class="n">{{ number_format($m['actual'], 2) }}</td><td class="n">{{ number_format($m['expected'], 2) }}</td></tr>
@endforeach
</table>

<h2>Overdue payments</h2>
<table>
<tr><th>Project</th><th>Due date</th><th class="n">Expected</th><th class="n">Received</th><th>Status</th><th class="n">Days</th></tr>
@forelse($data['overdue'] as $o)
<tr><td>{{ $o['title'] }}</td><td>{{ $o['due_date'] }}</td><td class="n">{{ number_format($o['expected_amount'], 2) }}</td><td class="n">{{ number_format($o['received_amount'], 2) }}</td><td>{{ $o['status'] }}</td><td class="n">{{ $o['days_overdue'] }}</td></tr>
@empty
<tr><td colspan="6" class="muted">No overdue payments.</td></tr>
@endforelse
</table>
</body>
</html>
