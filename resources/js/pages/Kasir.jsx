import { useState } from 'react';
import { ftime, nf, rp, useApp } from '../lib.js';
import { Icon, MenuImg, Search, Seg } from '../ui.jsx';
import { OptionPicker, optionNames, pickedOf } from '../Options.jsx';

export default function Kasir() {
  const { menu, categories, settings, draft, setDraft, clearDraft, pay, toast, groups, shift, openShift } = useApp();
  const [cat, setCat] = useState(0);
  const [q, setQ] = useState('');
  const [open, setOpen] = useState(false); // panel pesanan di layar HP

  const [picking, setPicking] = useState(null); // { m, i? }: menu yang sedang dipilih variannya; i = baris yang diubah

  const lines = draft.items.map((x, i) => ({ ...x, i, m: menu.find((m) => m.id === x.menu_id) })).filter((x) => x.m).map((x) => { const opts = pickedOf(x.m, x.options, groups); return { ...x, opts, price: x.m.price + opts.reduce((a, o) => a + o.price, 0) }; });
  const count = lines.reduce((a, x) => a + x.qty, 0), inCart = (id) => lines.reduce((a, x) => a + (x.menu_id === id ? x.qty : 0), 0);
  const change = (i, d) => setDraft((o) => ({ ...o, items: o.items.map((x, j) => (j === i ? { ...x, ...d(x) } : x)).filter((x) => x.qty > 0) }));
  const same = (a, b) => a.length === b.length && a.every((id) => b.includes(id));
  const add = (m) => (m.groups.length ? setPicking({ m }) : put(m, []));
  const put = (m, options) => {
    if (m.portions !== null && inCart(m.id) >= m.portions) toast(`Not enough recorded stock for ${m.name}`, true);
    const i = draft.items.findIndex((x) => x.menu_id === m.id && !x.note && same(x.options, options));
    if (i >= 0) change(i, (x) => ({ qty: x.qty + 1 })); else setDraft((o) => ({ ...o, items: [...o.items, { menu_id: m.id, qty: 1, note: '', options }] }));
  };
  const less = (m) => { const l = lines.findLast((x) => x.menu_id === m.id); if (l) change(l.i, (x) => ({ qty: x.qty - 1 })); };

  const subtotal = lines.reduce((a, x) => a + x.qty * x.price, 0), tax = Math.round((subtotal * settings.tax_rate) / 100);
  const shown = menu.filter((m) => m.active && (!cat || m.category_id === cat) && m.name.toLowerCase().includes(q.trim().toLowerCase()));
  const checkout = () => pay({ type: draft.type, customer: draft.customer, subtotal, lines, items: lines.map(({ menu_id, qty, note, opts }) => ({ menu_id, qty, note, options: opts.map((o) => o.id) })) }, () => { clearDraft(); setOpen(false); });

  return (
    <>
      <main className="kasir">
        <header className="top"><h1>Cashier</h1><div className="acts"><button type="button" className={'btn small ' + (shift.current?.mine ? 'white' : 'on')} onClick={openShift}>{!shift.current ? 'Open shift' : shift.current.mine ? `Close shift (opened ${ftime(shift.current.opened_at)})` : `${shift.current.cashier}'s shift is still open`}</button><Search label="Search menu" value={q} onChange={setQ} /></div></header>
        <div className="cats" role="group" aria-label="Category">
          {[{ id: 0, name: 'All' }, ...categories.filter((c) => c.items)].map((c) => <button type="button" key={c.id} aria-pressed={cat === c.id} onClick={() => setCat(c.id)}>{c.name}</button>)}
        </div>
        <div className="scroll">
          <div className="menu-grid">
            {shown.map((m) => { const n = inCart(m.id); return (
              <div key={m.id} className={'item' + (n ? ' in' : '') + (m.portions === 0 ? ' out' : '')}>
                <button type="button" className="hit" onClick={() => add(m)} aria-label={`Add ${m.name}, ${rp(m.price)}`}>
                  <MenuImg m={m} /><b>{m.name}</b><span>{rp(m.price)}</span>
                  {m.portions !== null && m.portions <= 10 && <em>{m.portions ? `${m.portions} left` : 'Out of stock'}</em>}
                </button>
                {n ? <div className="pill"><button type="button" aria-label={`Remove one ${m.name}`} onClick={() => less(m)}><Icon name="minus" size={18} /></button><b>{n}</b><button type="button" aria-label={`Add one ${m.name}`} onClick={() => add(m)}><Icon name="plus" size={18} /></button></div>
                  : <span className="plus-dot" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 18 18" fill="currentColor"><path d="M7 1h4v16H7zM1 8.200h16v1.600H1z" /></svg></span>}
              </div>); })}
          </div>
          {!shown.length && <p className="empty">No matching items.</p>}
        </div>
      </main>

      {count > 0 && <button type="button" className="cart-bar" onClick={() => setOpen(true)}><i>{count}</i><span>View order</span><b>{rp(subtotal + tax)}</b></button>}
      <aside aria-label="Order" className={'order' + (open ? ' open' : '')}>
        <div className="order-head"><h2>Order</h2>{count > 0 && <button type="button" className="link" onClick={clearDraft}>Clear</button>}<button type="button" className="x only-m" aria-label="Close order" onClick={() => setOpen(false)}><Icon name="tutup" size={18} /></button></div>
        <Seg label="Order type" value={draft.type} onChange={(type) => setDraft((o) => ({ ...o, type }))} options={[['takeaway', 'Takeaway'], ['dine', 'Dine in']]} />
        <input placeholder="Customer name (optional)" aria-label="Customer name" maxLength={60} value={draft.customer} onChange={(e) => { const customer = e.target.value; setDraft((o) => ({ ...o, customer })); }} />
        <div className="cart">
          {lines.map((x) => (
            <div className="line" key={x.i}><MenuImg m={x.m} />
              <div><b>{x.m.name}</b>{x.m.groups.length > 0 && <button type="button" className="link" aria-label={`Change options for ${x.m.name}`} onClick={() => setPicking({ m: x.m, i: x.i, initial: x.options })}>{optionNames(x.opts) || 'Choose options'}</button>}<span>{rp(x.qty * x.price)}</span><input placeholder="Add note" aria-label={`Note for ${x.m.name}`} maxLength={200} value={x.note} onChange={(e) => { const note = e.target.value; change(x.i, () => ({ note })); }} /></div>
              <div className="pill"><button type="button" aria-label={`Remove one ${x.m.name}`} onClick={() => change(x.i, (l) => ({ qty: l.qty - 1 }))}><Icon name="minus" size={16} /></button><b>{x.qty}</b><button type="button" aria-label={`Add one ${x.m.name}`} onClick={() => change(x.i, (l) => ({ qty: l.qty + 1 }))}><Icon name="plus" size={16} /></button></div>
            </div>))}
          {!lines.length && <div className="blank"><img src="/menu/minuman.svg" alt="" /><p>Ketuk menu untuk mulai. Setelah dibayar, pesanan langsung masuk ke barista.</p></div>}
        </div>
        <div className="foot">
          {lines.length > 0 && <div className="lines"><p><span>Subtotal</span><span>{rp(subtotal)}</span></p><p><span>PB1 {nf(settings.tax_rate)}%</span><span>{rp(tax)}</span></p></div>}
          {shift.current?.mine ? <button type="button" className="btn pay" disabled={!lines.length} onClick={checkout}><span>Pay</span><b>{rp(subtotal + tax)}</b></button>
            : <button type="button" className="btn main big" onClick={openShift}>{shift.current ? `${shift.current.cashier}'s shift is still open` : 'Open a shift to start'}</button>}
        </div>
      </aside>
      {picking && <OptionPicker m={picking.m} initial={picking.initial} onClose={() => setPicking(null)} onDone={(options) => (picking.i === undefined ? put(picking.m, options) : change(picking.i, () => ({ options })))} />}
    </>
  );
}
