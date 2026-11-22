/* Investor App website behaviour. Progressive enhancement: every page still works without this file. */
(function () {
  'use strict';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

  /* sticky nav + mobile menu */
  var nav = $('#nav');
  var onScroll = function () { nav && nav.classList.toggle('solid', window.scrollY > 20); };
  onScroll();
  window.addEventListener('scroll', onScroll, { passive: true });
  var burger = $('#burger'), links = $('#links');
  if (burger && links) {
    burger.addEventListener('click', function () {
      var open = links.classList.toggle('open');
      nav.classList.toggle('menu', open);
    });
    $$('a', links).forEach(function (a) { a.addEventListener('click', function () { links.classList.remove('open'); nav.classList.remove('menu'); }); });
  }

  /* reveal on scroll */
  var items = $$('.reveal');
  if ('IntersectionObserver' in window) {
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (e) { if (e.isIntersecting) { e.target.classList.add('in'); io.unobserve(e.target); } });
    }, { threshold: 0.14 });
    items.forEach(function (el) { io.observe(el); });
  } else { items.forEach(function (el) { el.classList.add('in'); }); }

  /* animated numbers */
  $$('[data-count]').forEach(function (el) {
    var target = parseFloat(el.getAttribute('data-count')), suffix = el.getAttribute('data-suffix') || '', done = false;
    var run = function () {
      if (done) return; done = true;
      var start = performance.now(), dur = 1200;
      (function tick(now) {
        var p = Math.min(1, (now - start) / dur), eased = 1 - Math.pow(1 - p, 3);
        el.textContent = Math.round(target * eased) + suffix;
        if (p < 1) requestAnimationFrame(tick);
      })(start);
    };
    if ('IntersectionObserver' in window) {
      new IntersectionObserver(function (en, ob) { if (en[0].isIntersecting) { run(); ob.disconnect(); } }).observe(el);
    } else { run(); }
  });

  /* phone screens: hero rotation and the feature tabs share one small controller */
  function screens(root, tabs, dots, delay) {
    var scr = $$('.scr', root), i = 0, timer = null;
    function show(n) {
      i = (n + scr.length) % scr.length;
      scr.forEach(function (s, k) { s.classList.toggle('on', k === i); });
      (tabs || []).forEach(function (t, k) { t.classList.toggle('on', k === i); });
      (dots || []).forEach(function (d, k) { d.classList.toggle('on', k === i); });
    }
    function play() { stop(); if (delay) timer = setInterval(function () { show(i + 1); }, delay); }
    function stop() { if (timer) clearInterval(timer); }
    (tabs || []).forEach(function (t, k) { t.addEventListener('click', function () { show(k); play(); }); });
    (dots || []).forEach(function (d, k) { d.addEventListener('click', function () { show(k); play(); }); });
    root.addEventListener('mouseenter', stop); root.addEventListener('mouseleave', play);
    show(0); play();
  }
  var hero = $('#heroPhone');
  if (hero) screens(hero, null, $$('#heroDots button'), 4200);
  var showcase = $('#showPhone');
  if (showcase) screens(showcase, $$('.tab[data-tab]'), null, 5200);

  /* tilt the hero phone with the pointer */
  var stage = $('#heroStage');
  if (stage && window.matchMedia('(hover: hover)').matches) {
    var phone = $('.phone', stage);
    stage.addEventListener('mousemove', function (e) {
      var r = stage.getBoundingClientRect(), x = (e.clientX - r.left) / r.width - .5, y = (e.clientY - r.top) / r.height - .5;
      phone.style.transform = 'rotateY(' + (-12 + x * 14) + 'deg) rotateX(' + (4 - y * 10) + 'deg)';
    });
    stage.addEventListener('mouseleave', function () { phone.style.transform = ''; });
  }

  /* group share calculator (the same maths the app uses: split by contribution, loss/expense by the same shares) */
  var calc = $('#calc');
  if (calc) {
    var members = [['Rahim (admin)', 300000], ['You', 200000], ['Member 3', 200000], ['Member 4', 150000], ['Member 5', 150000]];
    var total = members.reduce(function (s, m) { return s + m[1]; }, 0);
    var fmt = function (n) { return '৳ ' + Math.round(n).toLocaleString('en-IN'); };
    var profit = $('#c-profit'), exp = $('#c-exp'), fee = $('#c-fee'), net = $('#c-net'), rows = $('#c-rows');
    var draw = function () {
      var p = Math.max(0, +profit.value || 0), e = Math.max(0, +exp.value || 0), f = Math.min(50, Math.max(0, +fee.value || 0));
      var feeAmt = p * f / 100, distributable = p - feeAmt - e;
      net.textContent = fmt(distributable);
      rows.innerHTML = members.map(function (m, k) {
        var share = m[1] / total, pay = distributable * share + (k === 0 ? feeAmt : 0);
        return '<div class="mrow"><span class="' + (m[0] === 'You' ? 'you' : '') + '">' + m[0] + '</span><div class="track"><span style="width:' + (share * 100 * 3.2).toFixed(0) + '%"></span></div><b>' + (share * 100).toFixed(0) + '% · ' + fmt(pay) + '</b></div>';
      }).join('');
    };
    [profit, exp, fee].forEach(function (el) { el.addEventListener('input', draw); });
    draw();
  }

  /* risk gauge gets its value from data-score */
  $$('[data-score]').forEach(function (g) { g.style.setProperty('--p', g.getAttribute('data-score') + '%'); });

  /* downloads: start the file, then take the visitor to the page that connects the app */
  $$('a[data-setup]').forEach(function (a) {
    a.addEventListener('click', function () {
      var target = a.getAttribute('data-setup');
      setTimeout(function () { window.location.href = target; }, 1600);
    });
  });

  /* copy buttons */
  $$('[data-copy]').forEach(function (b) {
    b.addEventListener('click', function () {
      var text = b.getAttribute('data-copy'), label = b.innerHTML;
      var done = function () { b.innerHTML = 'Copied!'; setTimeout(function () { b.innerHTML = label; }, 1500); };
      if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(text).then(done); }
      else { var t = document.createElement('textarea'); t.value = text; document.body.appendChild(t); t.select(); try { document.execCommand('copy'); done(); } catch (e) {} t.remove(); }
    });
  });

  /* "Check my address" on the setup page */
  var form = $('#check-form');
  if (form) {
    var input = $('#check-url'), out = $('#check-result');
    var say = function (cls, html) { out.className = 'result show ' + cls; out.innerHTML = html; };
    form.addEventListener('submit', function (ev) {
      ev.preventDefault();
      var raw = (input.value || '').trim().replace(/\/+$/, '');
      if (!raw) { say('bad', 'Type or paste the address first.'); return; }
      var tips = [];
      if (!/^https?:\/\//i.test(raw)) tips.push('It must start with <b>http://</b> or <b>https://</b>.');
      if (!/\/api\/v1$/i.test(raw)) tips.push('It should end with <b>/api/v1</b>, for example <code>' + (raw.replace(/\/api.*$/i, '') || 'https://yourdomain.com') + '/api/v1</code>.');
      if (/localhost|127\.0\.0\.1/i.test(raw)) tips.push('<b>localhost / 127.0.0.1</b> means "this phone". Use the computer\'s address on your Wi-Fi (for example 192.168.1.10) or your real domain.');
      if (/^http:/i.test(raw) && location.protocol === 'https:') tips.push('This page is on https, so the browser blocks a plain http test. The app itself can still use http addresses; test from the phone browser by opening <code>' + raw + '/ping</code>.');
      say('wait', 'Checking ' + raw + ' ...');
      var ctrl = new AbortController(); var timer = setTimeout(function () { ctrl.abort(); }, 8000);
      fetch(raw + '/ping', { signal: ctrl.signal, headers: { Accept: 'application/json' } })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          clearTimeout(timer);
          if (j && j.status === 'ok') { say('good', '✓ Connected. The server answered: <b>' + (j.app || 'ok') + '</b>. Use this exact address in the app.'); }
          else { say('bad', '✗ The address answered, but not like Investor App server.' + (tips.length ? '<ul><li>' + tips.join('</li><li>') + '</li></ul>' : '')); }
        })
        .catch(function () {
          clearTimeout(timer);
          var base = '<li>The phone and the server must be online (same Wi-Fi for a local address).</li><li>If the server is on a computer, allow it through the firewall and start it with <code>--host=0.0.0.0</code>.</li><li>Open <code>' + raw + '/ping</code> in the phone browser: you should see <code>{"status":"ok"}</code>.</li>';
          say('bad', '✗ Cannot reach that address from this browser.<ul>' + (tips.length ? '<li>' + tips.join('</li><li>') + '</li>' : '') + base + '</ul>');
        });
    });
  }
})();
