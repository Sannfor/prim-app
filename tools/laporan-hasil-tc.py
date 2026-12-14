# -*- coding: utf-8 -*-
"""Susun laporan bukti pengujian per test case dari hasil JUnit.

Memetakan setiap TC_PRIM_XXX_NNN pada berkas test case ke hasil pengujian
otomatis (lulus / gagal / dilewati) dan menuliskannya sebagai Markdown.

Jalankan dari akar proyek RPL setelah:
    php artisan test tests/Feature/TestCase --log-junit=Sebelum_UTS/prim/storage/app/junit.xml
    python Sebelum_UTS/prim/tools/laporan-hasil-tc.py
"""

from __future__ import annotations

import re
import xml.etree.ElementTree as ET
from pathlib import Path

from openpyxl import load_workbook

akar = Path(__file__).resolve().parents[3]
junit = akar / 'Sebelum_UTS' / 'prim' / 'storage' / 'app' / 'junit.xml'
keluaran = akar / 'Sebelum_UTS' / 'docs' / 'Bukti-Test-Case-PRIM.md'

# --- 1. Baca hasil pengujian ---
akar_xml = ET.parse(junit).getroot()

hasil: dict[str, str] = {}

for kasus in akar_xml.iter('testcase'):
    nama = kasus.get('name', '')
    cocok = re.search(r'(TC_PRIM_[A-Z]{3}_\d{3})', nama)

    if not cocok:
        continue

    kode = cocok.group(1)

    if kasus.find('failure') is not None or kasus.find('error') is not None:
        hasil[kode] = 'gagal'
    elif kasus.find('skipped') is not None:
        hasil[kode] = 'dilewati'
    else:
        hasil[kode] = 'lulus'

# --- 2. Baca daftar test case resmi ---
wb = load_workbook(akar / 'Test_Case_PRIM_Kelompok7.xlsx', data_only=True)
daftar: list[tuple[str, str, str]] = []  # (kode, modul, skenario)

for nama_sheet in wb.sheetnames:
    if not nama_sheet[:2].isdigit():
        continue

    ws = wb[nama_sheet]
    baris = [list(r) for r in ws.iter_rows(values_only=True)]
    header: list[str] = []
    i_header = -1

    for i, isi in enumerate(baris):
        sel = ['' if v is None else str(v) for v in isi]

        if any('TEST CASE ID' in s.upper() for s in sel):
            header = sel
            i_header = i

            break

    def kolom(kunci: str) -> int | None:
        for j, sel in enumerate(header):
            if kunci.lower() in sel.lower():
                return j

        return None

    i_kode = kolom('TEST CASE ID')
    i_skenario = kolom('TEST SCENARIO')
    aktif = None

    for isi in baris[i_header + 1:]:
        sel = ['' if v is None else str(v).strip() for v in isi]

        if len(sel) <= max(i_kode or 0, i_skenario or 0):
            continue

        if sel[i_kode].upper().startswith('TC'):
            aktif = sel[i_kode]
            daftar.append((aktif, nama_sheet, sel[i_skenario]))

# --- 3. Tulis laporan ---
jumlah = {'lulus': 0, 'gagal': 0, 'dilewati': 0, 'belum': 0}
per_modul: dict[str, list[str]] = {}

for kode, modul, skenario in daftar:
    status = hasil.get(kode, 'belum')
    jumlah[status] = jumlah.get(status, 0) + 1
    lambang = {'lulus': 'LULUS', 'gagal': 'GAGAL', 'dilewati': 'DILEWATI', 'belum': 'BELUM ADA'}[status]

    per_modul.setdefault(modul, []).append(
        f'| {kode} | {skenario} | {lambang} |'
    )

baris: list[str] = [
    '# Bukti Pengujian Test Case PRIM',
    '',
    'Setiap test case pada `Test_Case_PRIM_Kelompok7.xlsx` diuji oleh satu pengujian',
    'otomatis tersendiri di `tests/Feature/TestCase/`. Nama pengujian diawali kode',
    'test case sehingga hasilnya dapat ditelusuri satu per satu.',
    '',
    '## Ringkasan',
    '',
    f'- Total test case: **{len(daftar)}**',
    f'- Lulus: **{jumlah["lulus"]}**',
    f'- Gagal: **{jumlah["gagal"]}**',
    f'- Dilewati (fitur belum ada): **{jumlah["dilewati"]}**',
    f'- Tidak ditemukan pengujiannya: **{jumlah["belum"]}**',
    '',
]

for modul in sorted(per_modul):
    baris += [
        f'## {modul}',
        '',
        '| Kode | Skenario | Hasil |',
        '|---|---|---|',
        *per_modul[modul],
        '',
    ]

keluaran.parent.mkdir(parents=True, exist_ok=True)
keluaran.write_text('\n'.join(baris), encoding='utf-8')

print('Laporan:', keluaran)
print('Total   :', len(daftar))
print('Lulus   :', jumlah['lulus'], '| gagal:', jumlah['gagal'], '| dilewati:', jumlah['dilewati'], '| belum:', jumlah['belum'])
