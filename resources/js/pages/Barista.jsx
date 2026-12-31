import { useState } from 'react';
import { api, mins, typeName, useAct, useData } from '../lib.js';
import { Icon, Seg } from '../ui.jsx';

export default function Barista() {
  const [queue, reload] = useData('/queue', 5000);
  const [st, setSt] = useState('semua');
  const [show, setShow] = useState('antre');
  const [busy, act] = useAct();
  const groups = (queue || []).map((g) => ({ ...g, items: g.items.filter((i) => st === 'semua' || i.station === st) })).filter((g) => g.items.length);
  const wait = groups.filter((g) => g.items.some((i) => !i.done_at)), done = groups.filter((g) => g.items.every((i) => i.done_at)).reverse();
  const list = show === 'antre' ? wait : done;
  const set = (ids, v) => act(async () => { await api('/queue', 'POST', { ids, done: v }); await reload(); });
  return (
    <main>
      <header className="top">
        <h1>Barista<em>{wait.length || ''}</em></h1>
        <div className="acts"><Seg label="Station" value={st} onChange={setSt} options={[['semua', 'All'], ['bar', 'Bar'], ['dapur', 'Kitchen']]} /><Seg label="Status" value={show} onChange={setShow} options={[['antre', 'Queue'], ['selesai', 'Just done']]} /></div>
      </header>
      <div className="scroll">
        <div className="tickets">
          {list.map((g) => {
            const m = mins(g.sent_at), open = g.items.filter((i) => !i.done_at);
            return (
              <article key={g.key} className={'ticket' + (open.length && m >= 15 ? ' late' : '')}>
                <header><b>{g.customer || typeName(g)}{g.customer && <small>{typeName(g)}</small>}</b><span>{open.length ? (m >= 15 ? `Late, ${m} min` : `${m} min`) : 'Done'}</span></header>
                <div className="prog" role="img" aria-label={`${g.items.length - open.length} of ${g.items.length} ready`}><i style={{ width: ((g.items.length - open.length) / g.items.length) * 100 + '%' }} /></div>
                <div className="tk-items">{g.items.map((i) => <button type="button" key={i.id} disabled={busy} aria-pressed={!!i.done_at} onClick={() => set([i.id], !i.done_at)}><b>{i.qty}</b><span>{i.name}{i.options.length > 0 && <small>{i.options.map((o) => o.name).join(', ')}</small>}{i.note && <small>{i.note}</small>}</span><i aria-hidden="true">{i.done_at && <Icon name="cek" size={18} />}</i></button>)}</div>
                {open.length > 0 ? <button type="button" className="btn main" disabled={busy} onClick={() => set(open.map((i) => i.id), true)}>All ready</button> : <button type="button" className="btn soft" disabled={busy} onClick={() => set(g.items.map((i) => i.id), false)}>Return to queue</button>}
              </article>
            );
          })}
        </div>
        {queue && !list.length && <p className="empty">{show === 'antre' ? 'Orders sent from the cashier will appear here.' : 'No orders finished in the last 30 minutes.'}</p>}
      </div>
    </main>
  );
}
