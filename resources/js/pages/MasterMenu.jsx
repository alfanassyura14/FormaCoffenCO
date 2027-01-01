import { useState } from 'react';
import { api, nf, rp, useAct, useApp, useData } from '../lib.js';
import { Confirm, Field, Icon, MenuImg, Modal, Money, Search, Seg } from '../ui.jsx';
import Impor from './Impor.jsx';
import { Variants } from './Varian.jsx';

const pct = (m) => (m.price ? Math.round(((m.price - m.hpp) / m.price) * 100) : 0);

export default function MasterMenu() {
  const { menu, categories, refresh } = useApp();
  const [ings] = useData('/ingredients');
  const [cat, setCat] = useState(0);
  const [q, setQ] = useState('');
  const [sel, setSel] = useState(null);
  const [cats, setCats] = useState(false);
  const [vars, setVars] = useState(false);
  const [impor, setImpor] = useState(false);
  const [busy, act] = useAct();
  const shown = menu.filter((m) => (!cat || m.category_id === cat) && m.name.toLowerCase().includes(q.trim().toLowerCase()));
  const cur = menu.find((m) => m.id === sel);
  if (impor) return <Impor kind="menu" onBack={() => setImpor(false)} onDone={refresh} />;
  return (
    <>
      <main>
        <header className="top"><h1>Menu<em>{menu.length}</em></h1><div className="acts">
          <Search label="Search menu" value={q} onChange={setQ} />
          <button type="button" className="btn small white" onClick={() => setVars(true)}>Variants</button><button type="button" className="btn small white" onClick={() => setCats(true)}>Categories</button><button type="button" className="btn small white" onClick={() => setImpor(true)}>Import</button><button type="button" className="btn small main" onClick={() => setSel('new')}>Add item</button></div></header>
        <div className="chips" role="group" aria-label="Category">{[{ id: 0, name: 'All' }, ...categories].map((c) => <button type="button" key={c.id} aria-pressed={cat === c.id} onClick={() => setCat(c.id)}>{c.name}</button>)}</div>
        <div className="scroll"><div className="cards">
          {shown.map((m) => (
            <article key={m.id} className={'mcard' + (m.active ? '' : ' off')}>
              <button type="button" className="hit" onClick={() => setSel(m.id)}><MenuImg m={m} /><span><b>{m.name}</b><small>{m.category}</small><span className="nums"><strong>{rp(m.price)}</strong>{m.recipe.length ? <em className={pct(m) < 50 ? 'warn' : ''}>Margin {pct(m)}%</em> : <em className="warn">No recipe</em>}</span></span></button>
              <input type="checkbox" className="switch" aria-label={`${m.name} on sale`} checked={!!m.active} disabled={busy} onChange={(e) => { const active = e.target.checked; act(async () => { await api('/menu/' + m.id, 'PATCH', { active }); await refresh(); }, active ? `${m.name} is on sale again` : `${m.name} is hidden from the cashier`); }} />
            </article>))}
        </div>{!shown.length && <p className="empty">No matching items.</p>}</div>
      </main>
      {sel && ings && <Modal drawer title={cur ? 'Edit item' : 'New item'} onClose={() => setSel(null)}><Editor key={cur ? cur.id : 'new'} item={cur} ings={ings} onSaved={() => setSel(null)} /></Modal>}
      {vars && ings && <Variants ings={ings} onClose={() => setVars(false)} />}
      {cats && <Categories onClose={() => setCats(false)} />}
    </>
  );
}

/** Kecilkan foto dari HP (sisi terpanjang 800px) supaya kasir tetap cepat. */
async function shrink(file) {
  const img = await createImageBitmap(file).catch(() => { throw new Error('This file is not a readable image'); });
  const k = Math.min(1, 800 / Math.max(img.width, img.height)), c = document.createElement('canvas');
  c.width = Math.max(1, Math.round(img.width * k)); c.height = Math.max(1, Math.round(img.height * k));
  c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
  return new Promise((ok, no) => c.toBlob((b) => (b ? ok(b) : no(new Error('The photo could not be processed'))), 'image/webp', 0.85));
}

function Editor({ item, ings, onSaved }) {
  const { categories, refresh, arts, groups } = useApp();
  // photo: undefined = tidak diubah, null = pakai ilustrasi, Blob = foto baru
  const [photo, setPhoto] = useState();
  const [preview, setPreview] = useState(null);
  const [v, setV] = useState(() => (item ? { ...item, active: !!item.active, recipe: item.recipe.map(({ ingredient_id, qty }) => ({ ingredient_id, qty })) } : { name: '', category_id: categories[0]?.id, price: null, station: 'bar', art: 'minuman', active: true, recipe: [], groups: [] }));
  const [del, setDel] = useState(false);
  const [busy, act] = useAct();
  const set = (d) => setV({ ...v, ...d });
  const line = (i, d) => set({ recipe: v.recipe.map((r, j) => (j === i ? { ...r, ...d } : r)) });
  const by = (id) => ings.find((i) => i.id === Number(id));
  const hpp = Math.round(v.recipe.reduce((a, r) => a + (Number(r.qty) || 0) * (by(r.ingredient_id)?.cost || 0), 0));
  const unused = ings.filter((i) => !v.recipe.some((r) => r.ingredient_id === i.id));
  const upload = (file) => file && act(async () => { const b = await shrink(file); setPhoto(b); setPreview((old) => { if (old) URL.revokeObjectURL(old); return URL.createObjectURL(b); }); });
  const usesPhoto = photo ? true : photo === undefined && !!item?.photo;
  const save = (e) => {
    e.preventDefault();
    act(async () => {
      const body = { ...v, price: v.price ?? 0, active: item ? !!item.active : true, recipe: v.recipe.map((r) => ({ ingredient_id: r.ingredient_id, qty: Number(r.qty) })) };
      const r = await api(item ? '/menu/' + item.id : '/menu', item ? 'PUT' : 'POST', body);
      if (photo) await api(`/menu/${r.id}/photo`, 'PUT', photo);
      else if (photo === null && item?.photo) await api(`/menu/${r.id}/photo`, 'DELETE');
      setPhoto(undefined); await refresh(); onSaved(r.id);
    }, 'Item saved');
  };
  return (
    <form className="editor" onSubmit={save}>
      <div className="stack grow">
        <div className="field"><span>Picture</span>
          {photo ? <img className="pic" alt="" src={preview} /> : <MenuImg m={{ ...item, art: v.art, photo: usesPhoto ? item.photo : null }} />}
          <div className="row2"><label className="btn small soft file">{usesPhoto ? 'Change photo' : 'Upload photo'}<input type="file" accept="image/*" className="sr" onChange={(e) => { upload(e.target.files[0]); e.target.value = ''; }} /></label>
            {usesPhoto && <button type="button" className="btn small soft" onClick={() => setPhoto(null)}>Remove photo</button>}</div>
          {!usesPhoto && <div className="arts" role="group" aria-label="Choose an illustration">{arts.map((a) => <button type="button" key={a} aria-label={a.replaceAll('-', ' ')} aria-pressed={a === v.art} onClick={() => set({ art: a })}><img alt="" src={`/menu/${a}.svg`} /></button>)}</div>}</div>
        <Field label="Item name"><input required maxLength={80} value={v.name} onChange={(e) => set({ name: e.target.value })} /></Field>
        <div className="row2"><Field label="Category"><select required value={v.category_id} onChange={(e) => set({ category_id: Number(e.target.value) })}>{categories.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</select></Field>
          <Field label="Selling price"><Money required value={v.price} onChange={(price) => set({ price })} /></Field></div>
        <div className="field"><span>Made at</span><Seg label="Made at" value={v.station} onChange={(station) => set({ station })} options={[['bar', 'Bar'], ['dapur', 'Kitchen']]} /></div>
        <div className="field"><span>Variants & extras</span>
          {groups.length ? <div className="tags" role="group" aria-label="Variants & extras">{groups.map((g) => <button type="button" key={g.id} aria-pressed={v.groups.includes(g.id)} onClick={() => set({ groups: v.groups.includes(g.id) ? v.groups.filter((x) => x !== g.id) : [...v.groups, g.id] })}>{g.name}</button>)}</div> : <small>Belum ada. Buat dulu lewat tombol Variants di halaman Menu.</small>}</div>
        <div className="field"><span>Recipe per serving</span>
          {v.recipe.map((r, i) => { const g = by(r.ingredient_id); return (
            <div className="rec" key={r.ingredient_id}><select aria-label="Ingredient" value={r.ingredient_id} onChange={(e) => line(i, { ingredient_id: Number(e.target.value) })}>{ings.filter((x) => x.id === r.ingredient_id || unused.includes(x)).map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}</select>
              <input type="number" min="0.001" step="any" required aria-label={`Amount of ${g?.name}`} value={r.qty} onChange={(e) => line(i, { qty: e.target.value })} /><small>{g?.unit}</small>
              <button type="button" className="mini" aria-label={`Remove ${g?.name}`} onClick={() => set({ recipe: v.recipe.filter((_, j) => j !== i) })}><Icon name="tutup" size={16} /></button></div>); })}
          {unused.length > 0 && <button type="button" className="btn small soft" onClick={() => set({ recipe: [...v.recipe, { ingredient_id: unused[0].id, qty: '' }] })}>Add ingredient</button>}
          <small>Stok bahan berkurang sesuai resep setiap kali menu ini dibayar.</small></div>
        {v.recipe.length > 0 && <div className="lines"><p><span>Ingredient cost</span><span>{rp(hpp)}</span></p><p><span>Profit per serving</span><b>{rp((v.price || 0) - hpp)}{v.price ? ` (${nf(((v.price - hpp) / v.price) * 100, 0)}%)` : ''}</b></p></div>}
      </div>
      <div className="foot">{item && <button type="button" className="btn soft" onClick={() => setDel(true)}>Delete item</button>}<button className="btn main big" disabled={busy}>Save item</button></div>
      {del && <Confirm title="Delete item" text={`${item.name} dihapus dari daftar menu beserta resepnya. Riwayat penjualannya tetap ada di laporan.`} yes="Delete" onClose={() => setDel(false)} onYes={async () => { await api('/menu/' + item.id, 'DELETE'); await refresh(); }} />}
    </form>
  );
}

function Categories({ onClose }) {
  const { categories, refresh } = useApp();
  const [name, setName] = useState('');
  const [busy, act] = useAct();
  const go = (path, m, b, ok) => act(async () => { await api(path, m, b); await refresh(); }, ok);
  return (
    <Modal title="Menu categories" onClose={onClose}><div className="stack">
      {categories.map((c) => <form className="inline" key={c.id + c.name} onSubmit={(e) => { e.preventDefault(); go('/categories/' + c.id, 'PUT', { name: new FormData(e.target).get('name') }, 'Category saved'); }}>
        <input name="name" required maxLength={40} defaultValue={c.name} aria-label="Category name" /><button className="btn small soft" disabled={busy}>Save</button>
        <button type="button" className="mini" disabled={busy || c.items > 0} title={c.items ? `Contains ${c.items} items` : 'Delete'} aria-label={`Delete category ${c.name}`} onClick={() => go('/categories/' + c.id, 'DELETE', undefined, 'Category deleted')}><Icon name="tutup" size={16} /></button></form>)}
      <form className="inline" onSubmit={async (e) => { e.preventDefault(); if (await go('/categories', 'POST', { name }, 'Category added')) setName(''); }}>
        <input required maxLength={40} placeholder="New category" aria-label="New category" value={name} onChange={(e) => setName(e.target.value)} /><button className="btn small main" disabled={busy}>Add</button></form>
      <p className="muted">Kategori hanya bisa dihapus kalau sudah tidak berisi menu.</p>
    </div></Modal>
  );
}
