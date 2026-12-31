import { useState } from 'react';
import { fdate, nf, rp, short, tr, useApp, useData, ymd } from '../lib.js';
import { Amount, Bars, Icon, MenuImg, Seg, Skeleton } from '../ui.jsx';

const greet = (h) => (h < 12 ? 'Good morning' : h < 18 ? 'Good afternoon' : 'Good evening');

export default function Dashboard() {
  const { menu, user, can } = useApp();
  const [days, setDays] = useState(14);
  const [d] = useData('/dashboard?days=' + days, 30000);
  if (!d) return <Skeleton />;
  const avg = (s) => (s.trx ? s.sales / s.trx : 0), t = d.today, y = d.yesterday;
  const kpi = [['Transactions', nf(t.trx), nf(y.trx)], ['Average order', rp(avg(t)), rp(avg(y))], ['Gross profit', rp(t.sales - t.cogs), rp(y.sales - y.cogs)]];
  const top = Math.max(...d.top.map((m) => m.qty), 1);
  const used = d.hourly.filter((h) => h.value).map((h) => h.hour), lo = Math.min(8, ...used), hi = Math.max(21, ...used);
  return (
    <main>
      <header className="top"><div><h1>{greet(new Date().getHours())}, {user.name.split(' ')[0]}</h1><p className="muted">{fdate(ymd(), { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })}</p></div><Seg label="Range" value={days} onChange={setDays} options={[[7, '7 days'], [14, '14 days'], [30, '30 days']]} /></header>
      <div className="scroll"><div className="bento">
        <section className="hero" aria-label="Today">
          <div><span>Sales today</span><Amount value={t.sales} /><small>Yesterday {rp(y.sales)}</small></div>
          <dl>{kpi.map(([k, v, p]) => <div key={k}><dt>{k}</dt><dd>{v}</dd><small>Yesterday {p}</small></div>)}</dl>
        </section>
        <section className="card now"><h2>Right now</h2><div className="list">
          {d.balances.map((b) => <a href={can('laporan') ? '#/laporan' : undefined} key={b.name}><span>{tr(b.name)} balance</span><b>{rp(b.balance)}</b></a>)}</div></section>
        <Bars title={`Sales, last ${days} days`} head={['Date', 'Sales']} rows={d.daily.map((r) => ({ key: r.date, label: fdate(r.date, days > 7 ? { day: 'numeric' } : { weekday: 'short' }), name: fdate(r.date, { weekday: 'long', day: 'numeric', month: 'long' }), value: r.value }))} format={rp} axis={short} every={days > 14 ? 3 : 1} />
        <section className="card tall"><div className="card-head"><h2>Best sellers, {days} days</h2></div>
          {d.top.length ? <div className="rank">{d.top.map((m) => { const x = menu.find((i) => i.name === m.name); return <div key={m.name}>{x ? <MenuImg m={x} /> : <i />}<div><p><b>{m.name}</b><span>{nf(m.qty)} sold</span></p><div className="meter"><i style={{ width: (m.qty / top) * 100 + '%' }} /></div></div></div>; })}</div> : <p className="empty">No sales yet.</p>}</section>
        <Bars title="Busy hours today" head={['Hour', 'Transactions']} rows={d.hourly.slice(lo, hi + 1).map((h) => ({ key: h.hour, label: String(h.hour), name: `${String(h.hour).padStart(2, '0')}:00`, value: h.value }))} format={(v) => nf(v) + ' transactions'} axis={nf} />
        <section className={'card' + (d.low.length ? ' alert' : '')}><div className="card-head"><h2>To restock</h2>{can('stok') && <a className="go" href="#/stok" aria-label="Open stock"><Icon name="panah" size={18} /></a>}</div>
          {d.low.length ? <div className="list">{d.low.slice(0, 5).map((i) => <p key={i.id}><span>{i.name}</span><b>{nf(i.qty)} {i.unit}</b></p>)}{d.low.length > 5 && <p>and {d.low.length - 5} more ingredients</p>}</div> : <p className="empty">All stock is above the minimum.</p>}</section>
      </div></div>
    </main>
  );
}
