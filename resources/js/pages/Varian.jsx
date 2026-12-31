import { useState } from 'react';
import { api, rp, useAct, useApp } from '../lib.js';
import { Confirm, Field, Icon, Modal, Money, Seg } from '../ui.jsx';
import { optionNames } from '../Options.jsx';

const blank = () => ({ key: crypto.randomUUID(), name: '', price: null, recipe: [] });

export function Variants({ ings, onClose }) {
  const { groups } = useApp();
  const [edit, setEdit] = useState(null);
  return (
    <Modal drawer title={edit ? (edit.id ? 'Edit ' + edit.name : 'New group') : 'Variants & extras'} onClose={onClose}>
      {edit ? <GroupEditor key={edit.id || 'new'} g={edit} ings={ings} onBack={() => setEdit(null)} /> : <>
        <div className="stack grow">
          <p className="muted">Buat grup pilihan seperti Ukuran, Suhu, atau Tambahan. Satu grup bisa dipakai di banyak menu.</p>
          <div className="people">{groups.map((g) => <div key={g.id}><span><b>{g.name}</b><small>{optionNames(g.options)}</small><small>{g.menus.length ? `Used in ${g.menus.length} items` : 'Not used in any item yet'}</small></span><button type="button" className="link" onClick={() => setEdit(g)}>Edit</button></div>)}</div>
          {!groups.length && <p className="empty">No option groups yet.</p>}
        </div>
        <div className="foot"><button type="button" className="btn main big" onClick={() => setEdit({ name: '', kind: 'one', options: [], menus: [] })}>Add group</button></div></>}
    </Modal>
  );
}

function GroupEditor({ g, ings, onBack }) {
  const { menu, refresh } = useApp();
  const [v, setV] = useState(() => ({ name: g.name, kind: g.kind, menus: g.menus, options: g.options.length ? g.options.map((o) => ({ id: o.id, key: o.id, name: o.name, price: o.price, recipe: o.recipe.map(({ ingredient_id, qty }) => ({ ingredient_id, qty })) })) : [blank(), blank()] }));
  const [del, setDel] = useState(false);
  const [busy, act] = useAct();
  const set = (d) => setV({ ...v, ...d });
  const opt = (i, d) => set({ options: v.options.map((o, j) => (j === i ? { ...o, ...d } : o)) });
  const save = (e) => {
    e.preventDefault();
    act(async () => {
      const options = v.options.map((o) => ({ id: o.id, name: o.name, price: o.price ?? 0, recipe: o.recipe.map((r) => ({ ...r, qty: Number(r.qty) })) }));
      await api(g.id ? '/groups/' + g.id : '/groups', g.id ? 'PUT' : 'POST', { ...v, options });
      await refresh(); onBack();
    }, 'Option group saved');
  };
  return (
    <form className="editor" onSubmit={save}>
      <div className="stack grow">
        <Field label="Group name"><input autoFocus required maxLength={40} placeholder="Misalnya Ukuran" value={v.name} onChange={(e) => set({ name: e.target.value })} /></Field>
        <div className="field"><span>Selection rule</span><Seg label="Selection rule" value={v.kind} onChange={(kind) => set({ kind })} options={[['one', 'Exactly one'], ['many', 'Any number']]} />
          <small>{v.kind === 'one' ? 'Cocok untuk ukuran atau suhu. Pilihan pertama terpilih otomatis di kasir.' : 'Cocok untuk tambahan seperti extra shot.'}</small></div>
        <div className="field"><span>Options</span>
          {v.options.map((o, i) => <OptionCard key={o.key} o={o} ings={ings} set={(d) => opt(i, d)} onRemove={v.options.length > 1 ? () => set({ options: v.options.filter((_, j) => j !== i) }) : null} />)}
          <button type="button" className="btn small soft" onClick={() => set({ options: [...v.options, blank()] })}>Add option</button>
          <small>Takaran bahan ditambahkan ke resep menu. Pakai angka minus untuk mengurangi, misalnya −1 gelas plastik untuk minuman panas.</small></div>
        <div className="field"><span>Used in items</span>
          <div className="tags" role="group" aria-label="Used in items">{menu.map((m) => <button type="button" key={m.id} aria-pressed={v.menus.includes(m.id)} onClick={() => set({ menus: v.menus.includes(m.id) ? v.menus.filter((x) => x !== m.id) : [...v.menus, m.id] })}>{m.name}</button>)}</div></div>
      </div>
      <div className="foot"><div className="row2"><button type="button" className="btn soft" onClick={onBack}>Back</button>{g.id && <button type="button" className="btn soft" onClick={() => setDel(true)}>Delete group</button>}</div>
        <button className="btn main big" disabled={busy}>Save group</button></div>
      {del && <Confirm title="Delete group" text={`${g.name} dihapus dari semua menu yang memakainya. Riwayat penjualannya tetap ada.`} yes="Delete" onClose={() => setDel(false)} onYes={async () => { await api('/groups/' + g.id, 'DELETE'); await refresh(); onBack(); }} />}
    </form>
  );
}

function OptionCard({ o, ings, set, onRemove }) {
  const by = (id) => ings.find((i) => i.id === id);
  const unused = ings.filter((i) => !o.recipe.some((r) => r.ingredient_id === i.id));
  const line = (i, d) => set({ recipe: o.recipe.map((r, j) => (j === i ? { ...r, ...d } : r)) });
  const cost = o.recipe.reduce((a, r) => a + (Number(r.qty) || 0) * (by(r.ingredient_id)?.cost || 0), 0);
  return (
    <div className="opt-card">
      <div className="inline"><input required maxLength={40} placeholder="Option name" aria-label="Option name" value={o.name} onChange={(e) => set({ name: e.target.value })} />
        <Money placeholder="0" aria-label={`Extra price for ${o.name}`} value={o.price || null} onChange={(price) => set({ price })} />
        {onRemove && <button type="button" className="mini" aria-label={`Remove option ${o.name}`} onClick={onRemove}><Icon name="tutup" size={16} /></button>}</div>
      {o.recipe.map((r, i) => { const x = by(r.ingredient_id); return (
        <div className="rec" key={r.ingredient_id}><select aria-label="Ingredient" value={r.ingredient_id} onChange={(e) => line(i, { ingredient_id: Number(e.target.value) })}>{ings.filter((y) => y.id === r.ingredient_id || unused.includes(y)).map((y) => <option key={y.id} value={y.id}>{y.name}</option>)}</select>
          <input type="number" step="any" required aria-label={`Amount of ${x?.name}`} value={r.qty} onChange={(e) => line(i, { qty: e.target.value })} /><small>{x?.unit}</small>
          <button type="button" className="mini" aria-label={`Remove ${x?.name}`} onClick={() => set({ recipe: o.recipe.filter((_, j) => j !== i) })}><Icon name="tutup" size={16} /></button></div>); })}
      <div className="between">{unused.length > 0 && <button type="button" className="link" onClick={() => set({ recipe: [...o.recipe, { ingredient_id: unused[0].id, qty: '' }] })}>Add ingredient</button>}{o.recipe.length > 0 && <small>Cost {cost < 0 ? '' : '+'}{rp(cost)}</small>}</div>
    </div>
  );
}
