{{-- Four sample app screens drawn in HTML so they stay sharp on every display. The numbers match the worked example in the product plan. --}}
<div class="screen">
  <div class="scr on">
    <div class="app-bar"><span><img src="{{ asset('images/logo.svg') }}" alt="">Investor</span><span>🔔</span></div>
    <div class="m-grid">
      <div class="m-card"><small>Total invested</small><b>৳ 4,00,000</b></div>
      <div class="m-card g"><small>This month profit</small><b>৳ 13,600</b></div>
      <div class="m-card"><small>Total profit</small><b>৳ 19,600</b><small>ROI 4.9%</small></div>
      <div class="m-card"><small>Outstanding</small><b>৳ 4,00,000</b><small>XIRR 18.4%</small></div>
    </div>
    <div class="m-h">Upcoming payments</div>
    <div class="m-row"><div><b>Shop A</b><small>Due 5 Dec</small></div><div style="text-align:right"><b>৳ 6,000</b><br><span class="pill blue">Upcoming</span></div></div>
    <div class="m-row"><div><b>Project B</b><small>Due 10 Dec · group</small></div><div style="text-align:right"><b>৳ 8,000</b><br><span class="pill blue">Upcoming</span></div></div>
    <div class="m-h" style="color:#b02d2d">Overdue (1)</div>
    <div class="m-row"><div><b>Rahman Traders</b><small>Due 5 Nov · 15 days</small></div><div style="text-align:right"><b>৳ 5,000</b><br><span class="pill bad">Overdue</span></div></div>
    <div class="m-nav"><div class="on"><i></i>Home</div><div><i></i>Invest</div><div><i></i>Business</div><div><i></i>Reports</div><div><i></i>Profile</div></div>
  </div>

  <div class="scr">
    <div class="app-bar"><span>Project B</span><span class="pill ok">Group</span></div>
    <div class="m-grid">
      <div class="m-card"><small>Total pool</small><b>৳ 10,00,000</b></div>
      <div class="m-card g"><small>My share</small><b>20.00%</b></div>
    </div>
    <div class="m-h">Members &amp; shares</div>
    <div class="m-row" style="display:block"><div style="display:flex;justify-content:space-between"><b>Rahim (admin)</b><b>30%</b></div><div class="bar"><span style="width:60%"></span></div></div>
    <div class="m-row" style="display:block"><div style="display:flex;justify-content:space-between"><b style="color:#0f7b4f">You</b><b>20%</b></div><div class="bar"><span style="width:40%"></span></div></div>
    <div class="m-row" style="display:block"><div style="display:flex;justify-content:space-between"><b>Member 3</b><b>20%</b></div><div class="bar"><span style="width:40%"></span></div></div>
    <div class="m-h">Ledger</div>
    <div class="m-row"><div><b>Profit</b><small>10 Oct · my share ৳ 8,000</small></div><b>৳ 40,000</b></div>
    <div class="m-row"><div><b>Expense</b><small>11 Oct · travel &amp; documents</small></div><b>৳ 2,000</b></div>
    <div class="m-nav"><div><i></i>Home</div><div class="on"><i></i>Invest</div><div><i></i>Business</div><div><i></i>Reports</div><div><i></i>Profile</div></div>
  </div>

  <div class="scr">
    <div class="app-bar"><span>Green Valley Poultry</span></div>
    <div class="m-row" style="padding:12px"><div class="gauge"><span>82</span></div><div style="flex:1;padding-left:6px"><span class="pill ok">Low risk</span><div style="font-weight:800;font-size:13px;margin-top:4px">Recommended</div><small>Reliable payer, documents verified</small></div></div>
    <div class="m-h">Why this score</div>
    <div style="margin-bottom:6px"><div style="display:flex;justify-content:space-between"><span>Payment track record</span><b>92</b></div><div class="bar"><span style="width:92%"></span></div></div>
    <div style="margin-bottom:6px"><div style="display:flex;justify-content:space-between"><span>Verified reports</span><b>100</b></div><div class="bar"><span style="width:100%"></span></div></div>
    <div style="margin-bottom:6px"><div style="display:flex;justify-content:space-between"><span>Documents</span><b>75</b></div><div class="bar"><span style="width:75%"></span></div></div>
    <div class="m-h">Reviews</div>
    <div class="m-row" style="display:block"><b>★★★★★ Always paid on time</b><small>Rahim U. · <span style="color:#0f7b4f">✔ Evidence verified</span></small></div>
    <div class="m-nav"><div><i></i>Home</div><div><i></i>Invest</div><div class="on"><i></i>Business</div><div><i></i>Reports</div><div><i></i>Profile</div></div>
  </div>

  <div class="scr">
    <div class="app-bar"><span>Reports</span><span class="pill blue">FY 2026-27</span></div>
    <div class="m-grid">
      <div class="m-card g"><small>Total profit</small><b>৳ 19,600</b></div>
      <div class="m-card"><small>XIRR</small><b>18.4%</b></div>
    </div>
    <div class="m-h">Monthly profit</div>
    <div class="mini-bars">
      <div><i style="height:40%"></i><i class="e" style="height:55%"></i></div>
      <div><i style="height:62%"></i><i class="e" style="height:58%"></i></div>
      <div><i style="height:74%"></i><i class="e" style="height:70%"></i></div>
      <div><i style="height:92%"></i><i class="e" style="height:80%"></i></div>
    </div>
    <div class="m-h">Allocation</div>
    <div class="m-row"><div>Individual</div><b>50%</b></div>
    <div class="m-row"><div>Group</div><b>50%</b></div>
    <div class="m-row"><div>Money with high-risk</div><b style="color:#b02d2d">12%</b></div>
    <div class="m-nav"><div><i></i>Home</div><div><i></i>Invest</div><div><i></i>Business</div><div class="on"><i></i>Reports</div><div><i></i>Profile</div></div>
  </div>
</div>
