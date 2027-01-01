<?php

namespace App\Support;

use App\Exceptions\UserError;
use DOMDocument;
use DOMElement;

/** Baca dan tulis .xlsx sederhana. Sengaja tanpa ekstensi zip, karena tidak semua hosting menyalakannya. */
final class Excel
{
    /** Batas isi setelah dibuka, supaya file kecil yang mengembang besar tidak menghabiskan memori. */
    private const MAX_PART = 6 * 1024 * 1024;

    private const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /** @return array<int, list<string>> nomor baris => isi sel, dari lembar pertama */
    public static function read(string $file): array
    {
        $parts = self::unzip($file);
        $book = self::xml($parts, 'xl/workbook.xml');
        $id = $book->getElementsByTagNameNS('*', 'sheet')->item(0)?->getAttributeNS(self::REL, 'id');
        $path = 'xl/worksheets/sheet1.xml';
        foreach (self::xml($parts, 'xl/_rels/workbook.xml.rels')->getElementsByTagNameNS('*', 'Relationship') as $r) {
            if ($r->getAttribute('Id') === $id) {
                $target = $r->getAttribute('Target');
                $path = str_starts_with($target, '/') ? substr($target, 1) : 'xl/'.$target;
            }
        }
        $shared = [];
        if (isset($parts['xl/sharedStrings.xml'])) {
            foreach (self::xml($parts, 'xl/sharedStrings.xml')->getElementsByTagNameNS('*', 'si') as $si) {
                $shared[] = self::text($si);
            }
        }
        [$rows, $n] = [[], 0];
        foreach (self::xml($parts, $path)->getElementsByTagNameNS('*', 'row') as $row) {
            $n = (int) $row->getAttribute('r') ?: $n + 1;
            [$cells, $at] = [[], -1];
            foreach ($row->childNodes as $c) {
                if (! $c instanceof DOMElement || $c->localName !== 'c') {
                    continue;
                }
                $at = preg_match('/^[A-Z]{1,3}/', $c->getAttribute('r'), $m) ? self::column($m[0]) : $at + 1;
                // Kolom yang jauh di kanan tidak dipakai template.
                if ($at < 50) {
                    $cells[$at] = self::value($c, $shared);
                }
            }
            if ($cells) {
                $rows[$n] = array_map(fn ($i) => $cells[$i] ?? '', range(0, max(array_keys($cells))));
            }
        }

        return $rows;
    }

    private static function value(DOMElement $c, array $shared): string
    {
        $type = $c->getAttribute('t');
        if ($type === 'inlineStr') {
            return self::text($c);
        }
        $v = $c->getElementsByTagNameNS('*', 'v')->item(0)?->textContent ?? '';
        if ($type === 's') {
            return $shared[(int) $v] ?? '';
        }
        if ($type !== '' && $type !== 'n' || ! is_numeric($v)) {
            return $v;
        }
        $f = (float) $v;

        // Sepuluh angka desimal, supaya 1.234 dari Excel tidak disangka memakai pemisah ribuan.
        return floor($f) === $f ? sprintf('%.0F', $f) : sprintf('%.10F', $f);
    }

    /** Gabungan semua potongan teks, tanpa cara baca huruf Jepang (rPh). */
    private static function text(DOMElement $e): string
    {
        $s = '';
        foreach ($e->getElementsByTagNameNS('*', 't') as $t) {
            $s .= $t->parentNode->localName === 'rPh' ? '' : $t->textContent;
        }

        return $s;
    }

    private static function column(string $letters): int
    {
        return array_reduce(str_split($letters), fn ($n, $c) => $n * 26 + ord($c) - 64, 0) - 1;
    }

    private static function xml(array $parts, string $name): DOMDocument
    {
        $d = new DOMDocument;
        // DOCTYPE tidak pernah ada di file Excel; menolaknya menutup celah entitas XML.
        if (! isset($parts[$name]) || str_contains($parts[$name], '<!DOCTYPE') || ! @$d->loadXML($parts[$name], LIBXML_NONET | LIBXML_COMPACT)) {
            self::broken();
        }

        return $d;
    }

    private static function broken(): never
    {
        throw new UserError('The Excel file could not be read. Save it again as .xlsx and retry.');
    }

    /** @return array<string, string> hanya bagian yang dibutuhkan */
    private static function unzip(string $file): array
    {
        $end = strrpos($file, "PK\x05\x06");
        if ($end === false || strlen($file) < $end + 22) {
            self::broken();
        }
        ['n' => $n, 'at' => $at] = unpack('vn/Vsize/Vat', $file, $end + 10);
        $parts = [];
        for ($i = 0; $i < $n; $i++) {
            if (substr($file, $at, 4) !== "PK\x01\x02" || strlen($file) < $at + 46) {
                self::broken();
            }
            $h = unpack('vmethod/Vtime/Vcrc/Vpacked/Vsize/vname/vextra/vcomment/vdisk/vin/Vout/Vlocal', $file, $at + 10);
            $name = substr($file, $at + 46, $h['name']);
            $at += 46 + $h['name'] + $h['extra'] + $h['comment'];
            if (! preg_match('#^xl/(workbook\.xml|_rels/workbook\.xml\.rels|sharedStrings\.xml|worksheets/[^/]+\.xml)$#', $name)) {
                continue;
            }
            if ($h['size'] > self::MAX_PART) {
                throw new UserError('The file is too large', 413);
            }
            if (strlen($file) < $h['local'] + 30) {
                self::broken();
            }
            $l = unpack('vname/vextra', $file, $h['local'] + 26);
            $data = substr($file, $h['local'] + 30 + $l['name'] + $l['extra'], $h['packed']);
            $data = match ($h['method']) {
                0 => $data, 8 => @gzinflate($data, self::MAX_PART), default => false
            };
            $parts[$name] = $data === false ? self::broken() : $data;
        }

        return $parts;
    }

    /**
     * Lembar isian dengan dropdown, dan lembar Lists berisi pilihannya.
     *
     * @param  array<string, array{width: int, strict?: bool, money?: bool, text?: bool}>  $columns  judul => pengaturan
     * @param  list<list<string|int>>  $examples  baris contoh, dicetak miring
     * @param  array<string, list<string>>  $lists  judul => isi kolom di lembar Lists; kolom dengan judul yang sama mendapat dropdown
     */
    public static function template(array $columns, array $examples, array $lists, int $rows): string
    {
        [$cols, $checks, $i] = ['', '', 0];
        foreach ($columns as $title => $c) {
            $i++;
            $letter = chr(64 + $i);
            $cols .= "<col min=\"$i\" max=\"$i\" width=\"{$c['width']}\" customWidth=\"1\"".(empty($c['money']) ? (empty($c['text']) ? '' : ' style="4"') : ' style="2"').'/>';
            $range = "sqref=\"{$letter}2:$letter".($rows + 1).'"';
            $at = array_search($title, array_keys($lists), true);
            if ($at !== false && $lists[$title]) {
                $from = chr(65 + $at);
                // Peringatan, bukan larangan: bahan bisa saja baru ditambahkan setelah template diunduh.
                $alert = empty($c['strict']) ? '' : ' showErrorMessage="1" errorStyle="warning" errorTitle="'.self::escape($title).'" error="Tidak ada di daftar. Pilih dari dropdown supaya bisa diimport."';
                $checks .= "<dataValidation type=\"list\" allowBlank=\"1\"$alert $range><formula1>Lists!\${$from}\$2:\${$from}\$".(count($lists[$title]) + 1).'</formula1></dataValidation>';
            } elseif (! empty($c['money'])) {
                $checks .= "<dataValidation type=\"decimal\" operator=\"greaterThanOrEqual\" allowBlank=\"1\" showErrorMessage=\"1\" errorStyle=\"warning\" errorTitle=\"".self::escape($title)."\" error=\"Tulis harga tanpa titik, misalnya 18000.\" $range><formula1>100</formula1></dataValidation>";
            }
        }
        $sheet = fn (string $view, string $cols, array $rows, string $checks) => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="'.self::NS."\"><sheetViews><sheetView workbookViewId=\"0\"$view><pane ySplit=\"1\" topLeftCell=\"A2\" activePane=\"bottomLeft\" state=\"frozen\"/></sheetView></sheetViews><cols>$cols</cols><sheetData>".implode('', $rows).'</sheetData>'.($checks ? '<dataValidations count="'.substr_count($checks, '<dataValidation ')."\">$checks</dataValidations>" : '').'</worksheet>';
        $form = [self::row(1, array_keys($columns), 1)];
        foreach ($examples as $n => $cells) {
            $form[] = self::row($n + 2, $cells, 3);
        }
        $choices = [self::row(1, array_keys($lists), 1)];
        for ($n = 0; $n < max(array_map(count(...), $lists)); $n++) {
            $choices[] = self::row($n + 2, array_map(fn ($l) => $l[$n] ?? '', array_values($lists)), 0);
        }
        $type = 'application/vnd.openxmlformats-officedocument.spreadsheetml.';
        $head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $pkg = 'http://schemas.openxmlformats.org/package/2006/';

        return self::zip([
            '[Content_Types].xml' => "$head<Types xmlns=\"{$pkg}content-types\"><Default Extension=\"rels\" ContentType=\"application/vnd.openxmlformats-package.relationships+xml\"/><Default Extension=\"xml\" ContentType=\"application/xml\"/><Override PartName=\"/xl/workbook.xml\" ContentType=\"{$type}sheet.main+xml\"/><Override PartName=\"/xl/worksheets/sheet1.xml\" ContentType=\"{$type}worksheet+xml\"/><Override PartName=\"/xl/worksheets/sheet2.xml\" ContentType=\"{$type}worksheet+xml\"/><Override PartName=\"/xl/styles.xml\" ContentType=\"{$type}styles+xml\"/></Types>",
            '_rels/.rels' => "$head<Relationships xmlns=\"{$pkg}relationships\"><Relationship Id=\"rId1\" Type=\"".self::REL.'/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => "$head<workbook xmlns=\"".self::NS.'" xmlns:r="'.self::REL.'"><sheets><sheet name="Import" sheetId="1" r:id="rId1"/><sheet name="Lists" sheetId="2" r:id="rId2"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => "$head<Relationships xmlns=\"{$pkg}relationships\"><Relationship Id=\"rId1\" Type=\"".self::REL.'/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="'.self::REL.'/worksheet" Target="worksheets/sheet2.xml"/><Relationship Id="rId3" Type="'.self::REL.'/styles" Target="styles.xml"/></Relationships>',
            // Gaya: 0 biasa, 1 judul, 2 uang, 3 contoh, 4 teks (angka nol di depan tidak dibuang Excel).
            'xl/styles.xml' => "$head<styleSheet xmlns=\"".self::NS.'"><fonts count="3"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font><font><i/><sz val="11"/><color rgb="FF808080"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFC60606"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="5"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/><xf numFmtId="3" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="3" fontId="2" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1"/><xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs></styleSheet>',
            'xl/worksheets/sheet1.xml' => $sheet(' tabSelected="1"', $cols, $form, $checks),
            'xl/worksheets/sheet2.xml' => $sheet('', '<col min="1" max="'.count($lists).'" width="26" customWidth="1"/>', $choices, ''),
        ]);
    }

    private static function row(int $n, array $cells, int $style): string
    {
        $xml = '';
        foreach ($cells as $i => $v) {
            $at = 'r="'.chr(65 + $i).$n.'" s="'.$style.'"';
            $xml .= match (true) {
                $v === '' => '', is_string($v) => "<c $at t=\"inlineStr\"><is><t xml:space=\"preserve\">".self::escape($v).'</t></is></c>', default => "<c $at><v>$v</v></c>"
            };
        }

        return "<row r=\"$n\">$xml</row>";
    }

    private static function escape(string $s): string
    {
        return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s), ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE);
    }

    private static function zip(array $files): string
    {
        [$out, $list] = ['', ''];
        foreach ($files as $name => $data) {
            $packed = gzdeflate($data);
            // Versi 2.0, nama UTF-8, deflate, tanggal tetap 1 Januari 1980.
            $head = pack('vvvvvVVVvv', 20, 0x800, 8, 0, 33, crc32($data), strlen($packed), strlen($data), strlen($name), 0);
            $list .= "PK\x01\x02".pack('v', 20).$head.pack('vvvVV', 0, 0, 0, 0, strlen($out)).$name;
            $out .= "PK\x03\x04".$head.$name.$packed;
        }

        return $out.$list."PK\x05\x06".pack('vvvvVVv', 0, 0, count($files), count($files), strlen($list), strlen($out), 0);
    }
}
