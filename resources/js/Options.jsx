import { useState } from 'react';
import { rp, useApp } from './lib.js';
import { Modal } from './ui.jsx';

/** Grup pilihan yang berlaku untuk satu menu. */
export const groupsOf = (m, groups) => m.groups.map((id) => groups.find((g) => g.id === id)).filter(Boolean);
/** Pilihan terpilih, urut sesuai grup. Pilihan yang sudah dihapus admin ikut hilang. */
export const pickedOf = (m, ids, groups) => groupsOf(m, groups).flatMap((g) => g.options).filter((o) => ids.includes(o.id));
export const optionNames = (options) => options.map((o) => o.name).join(', ');

export function OptionPicker({ m, initial, onDone, onClose }) {
  const { groups } = useApp();
  const mine = groupsOf(m, groups);
  const [ids, setIds] = useState(() => {
    const had = initial || [];
    return mine.flatMap((g) => { const on = g.options.filter((o) => had.includes(o.id)).map((o) => o.id); return g.kind === 'one' && !on.length ? [g.options[0].id] : on; });
  });
  const toggle = (g, o) => setIds((old) => (g.kind === 'one' ? [...old.filter((id) => !g.options.some((x) => x.id === id)), o.id] : old.includes(o.id) ? old.filter((id) => id !== o.id) : [...old, o.id]));
  const price = m.price + pickedOf(m, ids, groups).reduce((a, o) => a + o.price, 0);
  return (
    <Modal title={m.name} onClose={onClose}>
      <form className="stack" onSubmit={(e) => { e.preventDefault(); onDone(ids); onClose(); }}>
        {mine.map((g) => (
          <div className="field" key={g.id} role="group" aria-label={g.name}><span>{g.name}</span><small>{g.kind === 'one' ? 'Pilih satu' : 'Boleh lebih dari satu, boleh kosong'}</small>
            <div className="opts">{g.options.map((o) => <button type="button" key={o.id} aria-pressed={ids.includes(o.id)} onClick={() => toggle(g, o)}><b>{o.name}</b><span>{o.price ? '+' + rp(o.price) : 'No extra charge'}{o.portions === 0 && ', out of stock'}</span></button>)}</div></div>))}
        <button className="btn pay" autoFocus><span>{initial ? 'Save options' : 'Add to order'}</span><b>{rp(price)}</b></button>
      </form>
    </Modal>
  );
}
