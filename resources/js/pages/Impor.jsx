import { useState } from 'react';
import { api, nf, rp, useAct } from '../lib.js';
import { ROLES } from '../nav.js';

/** Judul kolom sama dengan app/Services/ImportService.php, yang juga membuat templatenya. */
const KINDS = {
  menu: {
    title: 'Import menu', path: '/menu/import', template: '/api/menu/template', one: 'item', many: 'items',
    help: [['Item name', 'Nama menu.'], ['Category', 'Pilih dari dropdown, atau ketik kategori baru.'], ['Selling price', 'Tulis tanpa titik: 18000.'], ['Made at', 'Bar atau Kitchen.'],
      ['Ingredient', 'Bahan dari Stock, satu baris satu bahan. Boleh kosong.'], ['Amount', 'Takaran bahan itu untuk satu porsi. Satuannya ada di lembar Lists.'], ['Variants', 'Grup varian yang sudah ada, satu baris satu varian. Boleh kosong.']],
    note: 'Bahan kedua dan seterusnya ditulis di baris bawahnya, dengan kolom menu dikosongkan. Jangan diurutkan (sort) di Excel, karena baris itu mengikuti menu di atasnya.',
    sample: [['Item name', 'Price', 'Ingredient', 'Amount'], ['Es Kopi Susu', '18000', 'Biji kopi', '18'], ['', '', 'Susu UHT', '120'], ['', '', 'Gula aren', '20'], ['Roti Bakar', '15000', '', '']],
    head: ['Category', 'Price', 'Made at', 'Recipe'],
    cells: (v) => [<>{v.category}{v.new_category && <small>New category</small>}</>, rp(v.price), v.station === 'bar' ? 'Bar' : 'Kitchen', v.recipe.length ? v.recipe.map((r) => `${nf(r.qty)} ${r.unit} ${r.name}`).join(', ') : 'No recipe'],
  },
  bahan: {
    title: 'Import ingredients', path: '/ingredients/import', template: '/api/ingredients/template', one: 'ingredient', many: 'ingredients',
    help: [['Ingredient name', 'Nama bahan.'], ['Unit', 'Satuan, misalnya g, ml, atau pcs.'], ['Minimum stock', 'Batas untuk peringatan stok menipis.'], ['Opening stock', 'Jumlah yang ada sekarang, tanpa titik: 2000.'], ['Cost per unit', 'Harga per satuan, bukan per kemasan. Kopi Rp180.000 per kg berarti 180 per g.']],
    head: ['Unit', 'Minimum', 'Opening stock', 'Cost per unit'],
    cells: (v) => [v.unit, nf(v.min_qty), nf(v.qty), 'Rp' + nf(v.cost)],
  },
  pengguna: {
    title: 'Import users', path: '/users/import', template: '/api/users/template', one: 'user', many: 'users', key: 'Username', max: '100',
    help: [['Name', 'Nama lengkap, tampil di struk dan laporan.'], ['Username', 'Dipakai untuk masuk. Minimal 3 karakter: huruf, angka, titik, atau strip.'], ['Password', 'Minimal 8 karakter. Bisa diganti sendiri setelah masuk.'], ['Role', `Pilih dari dropdown: ${Object.values(ROLES).join(', ')}. Admin bisa membuka semua menu.`]],
    sample: [['Name', 'Username', 'Password', 'Role'], ['Dina Putri', 'dina', 'kopi-susu-12', 'Cashier'], ['Budi', 'budi', 'teh-manis-34', 'Barista']],
    note: 'Semua peran selain Admin mendapat akses menu bawaan yang sama. Ubah lewat Edit kalau perlu. File ini berisi password, jadi hapus setelah selesai diimport.',
    head: ['Username', 'Role', 'Menu access'],
    cells: (v) => [v.username, ROLES[v.role], v.role === 'admin' ? 'All menus' : 'Default menus'],
  },
};
const TAG = { new: ['good', 'New'], skip: ['ok', 'Skipped'], error: ['fail', 'Error'] };

export default function Impor({ kind, onBack, onDone }) {
  const k = KINDS[kind];
  const [data, setData] = useState(null); // { blob, name, result }
  const [busy, act] = useAct();
  const count = (n) => `${n} ${n === 1 ? k.one : k.many}`;
  // Isi file dibaca sekali, jadi yang disimpan pasti sama dengan yang diperiksa.
  const pick = (file) => file && act(async () => { const blob = new Blob([await file.arrayBuffer()], { type: 'application/octet-stream' }); setData(null); setData({ blob, name: file.name, result: await api(k.path, 'POST', blob) }); });
  const added = data?.result.added, errors = data?.result.errors;
  const save = () => act(async () => { await api(k.path + '?save=1', 'POST', data.blob); await onDone(); onBack(); }, `${count(added)} added`);
  const choose = <label className={'btn file ' + (data ? 'soft' : 'main')} aria-disabled={busy}>{busy && !data ? 'Checking file…' : data ? 'Choose another file' : 'Choose file'}<input type="file" accept=".xlsx,.csv,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" className="sr" disabled={busy} onChange={(e) => { const f = e.target.files[0]; e.target.value = ''; pick(f); }} /></label>;
  return (
    <main>
      <header className="top"><h1>{k.title}</h1><div className="acts"><button type="button" className="btn small white" onClick={onBack}>Back</button>{data && <a className="btn small white file" href={k.template} download>Download template</a>}</div></header>
      {!data ? <div className="scroll"><div className="stack po">
        <p>Unduh template Excel, isi, simpan, lalu pilih filenya di sini. Isinya ditampilkan dulu sebelum disimpan.</p>
        <div className="row2"><a className="btn soft file" href={k.template} download>Download template</a>{choose}</div>
        {k.sample && <><table className="sheet"><thead><tr>{k.sample[0].map((c) => <th key={c}>{c}</th>)}</tr></thead><tbody>{k.sample.slice(1).map((r, n) => <tr key={n}>{r.map((c, j) => <td key={j}>{c}</td>)}</tr>)}</tbody></table><p>{k.note}</p></>}
        <table><thead><tr><th>Column</th><th>What to write</th></tr></thead><tbody>{k.help.map(([c, t]) => <tr key={c}><td className="nw"><b>{c}</b></td><td>{t}</td></tr>)}</tbody></table>
        <p className="muted">{k.key ?? 'Nama'} yang sudah ada dan baris CONTOH dilewati. Data lama tidak diubah. Paling banyak {k.max ?? '1.000'} baris per file. File CSV dengan kolom yang sama juga bisa.</p>
      </div></div> : <>
        <div className="between"><p role="status"><b>{data.name}</b><br /><span className="muted">{count(added)} to add, {data.result.skipped} skipped, {errors} {errors === 1 ? 'error' : 'errors'}</span></p>
          <div className="acts">{choose}<button type="button" className="btn main" disabled={busy || !added || errors > 0} onClick={save}>{added ? `Add ${count(added)}` : 'Nothing to add'}</button></div></div>
        {errors > 0 && <p className="note">Perbaiki baris yang bertanda Error di file, lalu pilih lagi filenya. Belum ada yang disimpan.</p>}
        <div className="scroll card flush"><table>
          <thead><tr><th>Row</th><th>Name</th>{k.head.map((h) => <th key={h} className="hide-m">{h}</th>)}<th>Status</th></tr></thead>
          <tbody>{data.result.rows.toSorted((a, b) => (b.status === 'error') - (a.status === 'error')).map((r) => <tr key={r.line}><td className="dim">{r.line}</td><td><b>{r.name || '(empty)'}</b></td>
            {r.value ? k.cells(r.value).map((c, n) => <td key={n} className="hide-m">{c}</td>) : <td className="hide-m" colSpan={k.head.length}>{r.message}</td>}
            <td><span className={'tag ' + TAG[r.status][0]}>{TAG[r.status][1]}</span>{r.message && <small className="only-m">{r.message}</small>}</td></tr>)}</tbody>
        </table></div></>}
    </main>
  );
}
