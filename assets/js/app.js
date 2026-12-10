/* ============================================================
   KPI Manager — Front-end helpers (signature pad, live scoring, confirmations)
   Developed by Ing. DJOUAKEP DIEKEP Junior
   © 2026 Junior DJOUAKEP DIEKEP. All rights reserved.
   ============================================================ */
(function () {
  'use strict';

  // Confirmation on [data-confirm]
  document.addEventListener('click', function (e) {
    const el = e.target.closest('[data-confirm]');
    if (el && !window.confirm(el.getAttribute('data-confirm'))) {
      e.preventDefault();
      e.stopImmediatePropagation();
    }
  });
  document.addEventListener('submit', function (e) {
    const f = e.target;
    if (f.hasAttribute('data-confirm') && !window.confirm(f.getAttribute('data-confirm'))) e.preventDefault();
  });

  // Signature pads: <div class="sig-wrap" data-target="inputName"><canvas></canvas></div>
  document.querySelectorAll('.sig-wrap').forEach(function (wrap) {
    const canvas = wrap.querySelector('canvas');
    const input = document.querySelector('input[name="' + wrap.dataset.target + '"]');
    const ctx = canvas.getContext('2d');
    let drawing = false, dirty = false, last = null;

    function resize() {
      const ratio = Math.max(window.devicePixelRatio || 1, 1);
      const data = dirty ? canvas.toDataURL() : null;
      canvas.width = canvas.offsetWidth * ratio;
      canvas.height = canvas.offsetHeight * ratio;
      ctx.scale(ratio, ratio);
      ctx.lineWidth = 2.2; ctx.lineCap = 'round'; ctx.lineJoin = 'round'; ctx.strokeStyle = '#0f172a';
      if (data) { const img = new Image(); img.onload = () => ctx.drawImage(img, 0, 0, canvas.offsetWidth, canvas.offsetHeight); img.src = data; }
    }
    function pos(ev) {
      const r = canvas.getBoundingClientRect();
      const p = ev.touches ? ev.touches[0] : ev;
      return { x: p.clientX - r.left, y: p.clientY - r.top };
    }
    function start(ev) { drawing = true; last = pos(ev); ev.preventDefault(); }
    function move(ev) {
      if (!drawing) return;
      const p = pos(ev);
      ctx.beginPath(); ctx.moveTo(last.x, last.y); ctx.lineTo(p.x, p.y); ctx.stroke();
      last = p; dirty = true; ev.preventDefault();
      const hint = wrap.querySelector('.sig-hint'); if (hint) hint.style.display = 'none';
    }
    function end() {
      if (!drawing) return;
      drawing = false;
      if (input && dirty) input.value = canvas.toDataURL('image/png');
    }
    resize(); window.addEventListener('resize', resize);
    canvas.addEventListener('mousedown', start); canvas.addEventListener('mousemove', move); window.addEventListener('mouseup', end);
    canvas.addEventListener('touchstart', start, { passive: false }); canvas.addEventListener('touchmove', move, { passive: false }); canvas.addEventListener('touchend', end);

    const clear = document.querySelector('[data-clear="' + wrap.dataset.target + '"]');
    if (clear) clear.addEventListener('click', function () {
      ctx.clearRect(0, 0, canvas.width, canvas.height); dirty = false; if (input) input.value = '';
      const hint = wrap.querySelector('.sig-hint'); if (hint) hint.style.display = '';
    });
    const useSaved = document.querySelector('[data-use-saved="' + wrap.dataset.target + '"]');
    if (useSaved) useSaved.addEventListener('click', function () {
      const src = useSaved.dataset.src; const img = new Image();
      img.onload = function () {
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        const w = canvas.offsetWidth, h = canvas.offsetHeight, s = Math.min(w / img.width, h / img.height) * 0.9;
        ctx.drawImage(img, (w - img.width * s) / 2, (h - img.height * s) / 2, img.width * s, img.height * s);
        dirty = true; if (input) input.value = canvas.toDataURL('image/png');
        const hint = wrap.querySelector('.sig-hint'); if (hint) hint.style.display = 'none';
      };
      img.src = src;
    });
  });

  // Live score preview on the evaluation form
  const form = document.getElementById('evalForm');
  if (form && window.KPI_CAP) {
    const cap = window.KPI_CAP;
    function evalFormula(expr, vars) {
      // Tiny safe evaluator mirroring the PHP engine (numbers, vars, + - * / % ( ) min max abs round)
      const tokens = expr.match(/\d*\.?\d+|[A-Za-z_]\w*|[-+*/%(),]/g) || [];
      let i = 0;
      const peek = () => tokens[i], eat = t => (tokens[i] === t ? (i++, true) : false);
      function expr_() { let v = term(); for (;;) { if (eat('+')) v += term(); else if (eat('-')) v -= term(); else return v; } }
      function term() { let v = fact(); for (;;) { if (eat('*')) v *= fact(); else if (eat('/')) { const d = fact(); if (d === 0) throw 0; v /= d; } else if (eat('%')) v %= fact(); else return v; } }
      function fact() {
        if (eat('-')) return -fact(); if (eat('+')) return fact();
        const t = peek(); if (t === undefined) throw 0;
        if (eat('(')) { const v = expr_(); if (!eat(')')) throw 0; return v; }
        i++;
        if (/^\d*\.?\d+$/.test(t)) return parseFloat(t);
        const n = t.toLowerCase();
        if (['min', 'max', 'abs', 'round'].includes(n)) {
          if (!eat('(')) throw 0; const a = [expr_()]; while (eat(',')) a.push(expr_()); if (!eat(')')) throw 0;
          return n === 'min' ? Math.min(...a) : n === 'max' ? Math.max(...a) : n === 'abs' ? Math.abs(a[0]) : Math.round(a[0] * Math.pow(10, a[1] || 0)) / Math.pow(10, a[1] || 0);
        }
        if (!(n in vars)) throw 0; return vars[n];
      }
      const v = expr_(); if (i < tokens.length) throw 0; return v;
    }
    function fmt(n) { return (Math.round(n * 100) / 100).toLocaleString(document.documentElement.lang === 'en' ? 'en-US' : 'fr-FR'); }
    function update() {
      let total = 0, weights = 0, scored = 0;
      form.querySelectorAll('.kpi-row').forEach(function (row) {
        const d = row.dataset, weight = parseFloat(d.weight), target = parseFloat(d.target);
        weights += weight;
        let actual = null;
        try {
          if (d.type === 'formula') {
            const vars = {}; let ok = true;
            row.querySelectorAll('[data-var]').forEach(inp => { if (inp.value === '' || isNaN(inp.value)) ok = false; vars[inp.dataset.var] = parseFloat(inp.value); });
            if (ok) actual = evalFormula(d.formula, vars);
          } else {
            const inp = row.querySelector('[data-value]');
            if (inp && inp.value !== '' && !isNaN(inp.value)) actual = parseFloat(inp.value);
          }
        } catch (e) { actual = null; }
        let ach = null;
        if (actual !== null && isFinite(actual)) {
          if (d.type === 'qualitative') ach = target > 0 ? actual / target * 100 : actual * 20;
          else if (d.direction === 'lower') ach = actual <= 0 ? cap : target / actual * 100;
          else ach = target !== 0 ? actual / target * 100 : (actual > 0 ? cap : 0);
          ach = Math.max(0, Math.min(cap, ach));
          total += ach * weight / 100; scored++;
        }
        const out = row.querySelector('.kpi-result');
        if (out) out.textContent = ach === null ? '—' : (d.type === 'formula' ? fmt(actual) + ' ' + (d.unit || '') + ' → ' : '') + fmt(ach) + ' %';
      });
      const t = document.getElementById('liveTotal');
      if (t) t.textContent = scored && weights ? fmt(total / weights * 100) + ' / 100' : '—';
    }
    form.addEventListener('input', update);
    update();
  }
})();
