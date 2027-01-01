import { useState } from 'react';
import { api, downloadCsv, nf, rp, useAct } from '../lib.js';

/** Judul kolom sama dengan app/Services/ImportService.php. Baris yang namanya diawali CONTOH dilewati server. */
const KINDS = {
  menu: {
    title: 'Import menu', path: '/menu/import', file: 'template-menu.csv', one: 'item', many: 'items',
    template: [['Item name', 'Category', 'Selling price', 'Made at', 'Recipe', 'Variants'],
      ['CONTOH Es Kopi Susu', 'Kopi', 18000, 'Bar', 'Biji kopi: 18 | Susu UHT: 120', ''], ['CONTOH Roti Bakar', 'Makanan', 15000, 'Kitchen', '', '']],
    help: [['Item name', 'Nama menu.'], ['Category', 'Kalau kategorinya belum ada, dibuatkan otomatis.'], ['Selling price', 'Tulis tanpa titik: 18000.'], ['Made at', 'Bar atau Kitchen.'],
      ['Recipe', 'Boleh kosong. Tulis nama bahan: takaran, dipisah tanda |. Bahannya harus sudah ada di Stock.'], ['Variants', 'Boleh kosong. Nama grup varian yang sudah ada, dipisah tanda |.']],
    head: ['Category', 'Price', 'Made at', 'Recipe'],
    cells: (v) => [<>{v.category}{v.new_category && <small>New category</small>}</>, rp(v.price), v.station === 'bar' ? 'Bar' : 'Kitchen', v.recipe.length ? `${v.recipe.length} ${v.recipe.length === 1 ? 'ingredient' : 'ingredients'}` : 'No recipe'],
  },
  bahan: {
    title: 'Import ingredients', path: '/ingredients/import', file: 'template-ingredients.csv', one: 'ingredient', many: 'ingredients',
    template: [['Ingredient name', 'Unit', 'Minimum stock', 'Opening stock', 'Cost per unit'], ['CONTOH Biji kopi', 'g', 500, 2000, 180], ['CONTOH Telur', 'butir', 10, 30, 2000]],
    help: [['Ingredient name', 'Nama bahan.'], ['Unit', 'Satuan, misalnya g, ml, atau pcs.'], ['Minimum stock', 'Batas untuk peringatan stok menipis.'], ['Opening stock', 'Jumlah yang ada sekarang, tanpa titik: 2000.'], ['Cost per unit', 'Harga per satuan, bukan per kemasan. Kopi Rp180.000 per kg berarti 180 per g.']],
    head: ['Unit', 'Minimum', 'Opening stock', 'Cost per unit'],
    cells: (v) => [v.unit, nf(v.min_qty), nf(v.qty), 'Rp' + nf(v.cost)],
  },
};
const TAG = { new: ['good', 'New'], skip: ['ok', 'Skipped'], error: ['fail', 'Error'] };

export default function Impor({ kind, onBack, onDone }) {
  const k = KINDS[kind];
  const [data, setData] = useState(null); // { blob, name, result }
  const [busy, act] = useAct();
  const count = (n) => `${n} ${n === 1 ? k.one : k.many}`;
  // Isi file dibaca sekali, jadi yang disimpan pasti sama dengan yang diperiksa.
  const pick = (file) => file && act(async () => { const blob = new Blob([await file.arrayBuffer()], { type: 'text/csv' }); setData(null); setData({ blob, name: file.name, result: await api(k.path, 'POST', blob) }); });
  const added = data?.result.added, errors = data?.result.errors;
  const save = () => act(async () => { await api(k.path + '?save=1', 'POST', data.blob); await onDone(); onBack(); }, `${count(added)} added`);
  const choose = <label className={'btn file ' + (data ? 'soft' : 'main')} aria-disabled={busy}>{busy && !data ? 'Checking file…' : data ? 'Choose another file' : 'Choose CSV file'}<input type="file" accept=".csv,text/csv" className="sr" disabled={busy} onChange={(e) => { const f = e.target.files[0]; e.target.value = ''; pick(f); }} /></label>;
  return (
    <main>
      <header className="top"><h1>{k.title}</h1><div className="acts"><button type="button" className="btn small white" onClick={onBack}>Back</button>{data && <button type="button" className="btn small white" onClick={() => downloadCsv(k.file, k.template)}>Download template</button>}</div></header>
      {!data ? <div className="scroll"><div className="stack po">
        <p>Unduh template, isi di Excel atau Google Sheets, simpan sebagai CSV, lalu pilih filenya di sini. Isinya ditampilkan dulu sebelum disimpan.</p>
        <div className="row2"><button type="button" className="btn soft" onClick={() => downloadCsv(k.file, k.template)}>Download template</button>{choose}</div>
        <table><thead><tr><th>Column</th><th>What to write</th></tr></thead><tbody>{k.help.map(([c, t]) => <tr key={c}><td className="nw"><b>{c}</b></td><td>{t}</td></tr>)}</tbody></table>
        <p className="muted">Nama yang sudah ada dan baris CONTOH dilewati. Data lama tidak diubah. Paling banyak 500 baris per file.</p>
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
