import { useRef, useState } from 'react';
import { api, nf, rp, tr, useAct, useApp } from './lib.js';
import { Amount, Icon, Modal, Money, Receipt, Seg } from './ui.jsx';
import { optionNames } from './Options.jsx';
import { payStatus } from './splash.js';

/** order: { type, customer, items, lines, subtotal }. Pesanan baru dibuat saat pembayaran diterima. */
export default function PayModal({ order, onPaid, onClose }) {
  const { settings, refresh } = useApp();
  const [key] = useState(() => crypto.randomUUID());
  const [paid, setPaid] = useState(null);
  const [method, setMethod] = useState('Tunai');
  const [unit, setUnit] = useState('Rp');
  const [disc, setDisc] = useState(null);
  const [got, setGot] = useState(null);
  const [busy, act] = useAct();
  const finish = useRef();

  if (paid) return (
    <Modal title="Payment successful" onClose={onClose}>
      <div className="stack">
        <div className="done"><i><Icon name="cek" size={34} /></i>{paid.method === 'Tunai' ? <><span>Change</span><b>{rp(paid.change)}</b></> : <><span>{tr(paid.method)}</span><b>{rp(paid.total)}</b></>}<small>Pesanan sudah masuk ke barista</small></div>
        <Receipt order={paid} settings={settings} />
        <div className="row2"><button className="btn soft" onClick={() => print()}>Print receipt</button><button ref={finish} className="btn main" autoFocus onClick={onClose}>Done</button></div>
      </div>
    </Modal>
  );

  const discount = Math.min(order.subtotal, unit === 'Rp' ? disc || 0 : Math.round((order.subtotal * Math.min(100, disc || 0)) / 100));
  const tax = Math.round(((order.subtotal - discount) * settings.tax_rate) / 100), total = order.subtotal - discount + tax;
  const quick = [...new Set([total, ...[10000, 20000, 50000, 100000].map((k) => Math.ceil(total / k) * k)])].slice(0, 4);
  const cash = method === 'Tunai', lacking = cash && (got ?? 0) < total;
  const press = (k) => setGot((g) => { const s = k === 'del' ? String(g ?? '').slice(0, -1) : (String(g ?? '') + k).replace(/^0+/, '').slice(0, 12); return s ? Number(s) : null; });
  const submit = (e) => {
    e.preventDefault();
    act(async () => {
      const { type, customer, items } = order;
      const status = payStatus();
      let sale;
      try { sale = await api('/orders', 'POST', { key, type, customer, items, method, discount, received: got ?? 0, expected: total }); } catch (x) { await status.stop(); throw x; }
      setPaid(sale); onPaid(); refresh();
      await status.done({ title: 'Payment successful', value: rp(sale.method === 'Tunai' ? sale.change : sale.total), note: sale.method === 'Tunai' ? 'Change' : tr(sale.method) });
      finish.current?.focus();
    });
  };
  return (
    <Modal wide title={'Pay: ' + (order.customer || 'order')} onClose={busy ? () => {} : onClose}>
      <form className="pay-grid" onSubmit={submit}>
        <section className="bill">
          <div className="due"><span>Total</span><Amount value={total} /></div>
          <div className="bill-items">{order.lines.map((l) => <p key={l.i}><span>{l.qty} {l.m.name}{l.opts.length > 0 && <small>{optionNames(l.opts)}</small>}</span><span>{rp(l.qty * l.price)}</span></p>)}</div>
          <div className="lines"><p><span>Subtotal</span><span>{rp(order.subtotal)}</span></p>{discount > 0 && <p><span>Discount</span><span>−{rp(discount)}</span></p>}<p><span>PB1 {nf(settings.tax_rate)}%</span><span>{rp(tax)}</span></p></div>
          <div className="field"><span>Discount</span><div className="inline">
            {unit === 'Rp' ? <Money aria-label="Discount in rupiah" value={disc} onChange={setDisc} placeholder="0" /> : <input type="number" min="0" max="100" aria-label="Discount in percent" value={disc ?? ''} onChange={(e) => setDisc(e.target.value === '' ? null : Number(e.target.value))} placeholder="0" />}
            <Seg label="Discount unit" value={unit} onChange={(u) => { setUnit(u); setDisc(null); }} options={['Rp', '%']} /></div></div>
        </section>
        <section className="tender">
          <div className="methods" role="group" aria-label="Payment method">{['Tunai', 'QRIS', 'Kartu', 'Transfer'].map((m) => <button type="button" key={m} aria-pressed={m === method} onClick={() => setMethod(m)}><Icon name={m} />{tr(m)}</button>)}</div>
          {cash ? <>
            <div className="got"><Money autoFocus aria-label="Amount received" value={got} onChange={setGot} placeholder="Amount received" /><p><span>Change</span><b>{lacking ? '-' : rp(got - total)}</b></p></div>
            <div className="quick">{quick.map((k, i) => <button type="button" key={k} onClick={() => setGot(k)}>{i ? nf(k) : 'Exact'}</button>)}</div>
            <div className="pad">{['1', '2', '3', '4', '5', '6', '7', '8', '9', '000', '0', 'del'].map((k) => <button type="button" key={k} aria-label={k === 'del' ? 'Delete digit' : k} onClick={() => press(k)}>{k === 'del' ? <Icon name="hapus" /> : k}</button>)}</div>
          </> : <div className="wait"><Icon name={method} size={64} /><p>Minta tamu membayar {rp(total)} lewat {method === 'Kartu' ? 'mesin kartu' : method}. Lanjutkan setelah uangnya masuk.</p></div>}
          <button className="btn main big" disabled={busy || lacking}>{cash ? 'Accept payment' : `${tr(method)} received`}</button>
        </section>
      </form>
    </Modal>
  );
}
