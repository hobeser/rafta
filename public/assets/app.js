'use strict';
// Confirm dialogs, auto-submitting filters, printing.
document.addEventListener('submit', e => {
  const m = e.submitter?.dataset.confirm || e.target.dataset.confirm;
  if (m && !confirm(m)) e.preventDefault();
});
document.querySelectorAll('[data-autosubmit]').forEach(x => x.addEventListener('change', () => x.form.submit()));
document.querySelectorAll('[data-print]').forEach(x => x.addEventListener('click', () => print()));

const till = document.getElementById('till');
if (till) {
  const $ = s => till.querySelector(s), T = JSON.parse(till.dataset.text), { group, dec, cur } = till.dataset;
  const search = $('#search'), found = $('#found'), body = $('#cart'), disc = $('#discount'), card = $('#card'), given = $('#given'), key = 'cart' + till.dataset.branch;
  let cart = [], timer, seq = 0, pay = 'cash';
  const plain = v => Math.floor(v / 100) + dec + String(v % 100).padStart(2, '0');
  const fmt = v => { const s = plain(Math.abs(v)).replace(/\B(?=(\d{3})+(?!\d))/g, group); return dec === ',' ? s + ' ' + cur : cur + s; };
  const cents = s => { // same rules as parse_money() on the server
    s = s.replace(/[\s₺$€£]/g, ''); if (!s) return 0;
    const c = s.lastIndexOf(','), d = s.lastIndexOf('.');
    if (c >= 0 && d >= 0) s = c > d ? s.replace(/\./g, '').replace(',', '.') : s.replace(/,/g, '');
    else if (c >= 0) s = s.replace(',', '.');
    else if (group === '.' && /^\d{1,3}(\.\d{3})+$/.test(s)) s = s.replace(/\./g, '');
    const m = /^(\d{1,9})(?:\.(\d{1,2}))?$/.exec(s); return m ? +m[1] * 100 + +(m[2] || '0').padEnd(2, '0') : NaN;
  };
  const el = (tag, cls, text) => { const n = document.createElement(tag); if (cls) n.className = cls; if (text != null) n.textContent = text; return n; };
  const say = m => { $('#msg').textContent = m || ''; };
  function add(p) {
    const row = cart.find(x => x.id === p.id), n = (row ? row.n : 0) + 1;
    if (n > p.qty) { say(T.no_stock.replace('{name}', p.name).replace('{qty}', p.qty)); return; }
    row ? (row.n = n, row.qty = p.qty) : cart.push({ ...p, n: 1 });
    say(''); draw();
  }
  function draw() {
    body.replaceChildren(...cart.map(x => {
      const r = el('li'), info = el('div', 'grow'); info.append(el('strong', '', x.name), el('small', '', fmt(x.price)));
      const step = (d, label) => { const b = el('button', 'step', d > 0 ? '+' : '−'); b.type = 'button'; b.setAttribute('aria-label', label + ': ' + x.name);
        b.onclick = () => { if (d > 0) add(x); else { x.n--; if (!x.n) cart = cart.filter(y => y !== x); draw(); } }; return b; };
      r.append(info, step(-1, T.less), el('span', 'num', x.n), step(1, T.more), el('span', 'num sum', fmt(x.n * x.price))); return r;
    }));
    $('#empty').hidden = cart.length > 0;
    const sub = cart.reduce((a, x) => a + x.n * x.price, 0), d = cents(disc.value), total = sub - d;
    let c = pay === 'card' ? total : pay === 'cash' ? 0 : cents(card.value);
    const ok = cart.length && d >= 0 && total >= 0 && c >= 0 && c <= total;
    $('#subtotal').textContent = fmt(sub); $('#total').textContent = Number.isFinite(total) && total >= 0 ? fmt(total) : '—';
    $('#split').hidden = pay !== 'split'; $('#cashpart').textContent = ok ? fmt(total - c) : '—';
    $('#finish').disabled = !ok;
    // Change due is only a help for the cashier: it is never sent, and never blocks the sale.
    const back = cents(given.value) - (total - c), line = $('#changeline');
    $('#cashbox').hidden = pay === 'card'; line.hidden = !ok || !given.value.trim();
    line.classList.toggle('bad', !(back >= 0)); line.firstChild.textContent = back < 0 ? T.cash_short : T.change_due;
    line.lastChild.textContent = Number.isFinite(back) ? fmt(Math.abs(back)) : '—';
    $('[name=items]').value = JSON.stringify(cart.map(x => [x.id, x.n])); $('[name=card]').value = ok ? plain(c) : '0';
    try { sessionStorage.setItem(key, JSON.stringify(cart)); } catch {}
  }
  async function find(enter) {
    const s = search.value.trim(), mine = ++seq; if (!s) { found.replaceChildren(); return; }
    let j; try { const r = await fetch('index.php?p=find&s=' + encodeURIComponent(s)); if (r.redirected || !r.ok) throw 0; j = await r.json(); } catch { say(T.offline); return; }
    if (mine !== seq) return;
    if (enter && j.items.length && (j.exact || j.items.length === 1)) { add(j.items[0]); search.value = ''; found.replaceChildren(); search.focus(); return; }
    if (enter && !j.items.length) { say(T.not_found.replace('{s}', s)); search.select(); }
    found.replaceChildren(...j.items.map(p => { const b = el('button', 'hit'); b.type = 'button';
      b.append(el('span', 'grow', p.name), el('small', p.qty > 0 ? '' : 'bad', T.in_stock.replace('{qty}', p.qty)), el('span', 'num', fmt(p.price)));
      b.onclick = () => { add(p); search.value = ''; found.replaceChildren(); search.focus(); }; return b; }));
  }
  // Barcode scanners type fast and end with Enter; waiting avoids half-read codes.
  search.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(find, 250); });
  search.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); clearTimeout(timer); find(true); } });
  [disc, card, given].forEach(x => x.addEventListener('input', draw));
  till.querySelectorAll('[name=pay]').forEach(r => r.addEventListener('change', () => { pay = r.value; draw(); if (pay === 'split') card.focus(); }));
  $('form').addEventListener('submit', () => { $('#finish').disabled = true; });
  try { cart = JSON.parse(sessionStorage.getItem(key)) || []; } catch {}
  draw(); search.focus();
}
if (document.querySelector('[data-clear-cart]')) try { Object.keys(sessionStorage).filter(k => k.startsWith('cart')).forEach(k => sessionStorage.removeItem(k)); } catch {}
