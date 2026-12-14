# -*- coding: utf-8 -*-
"""Tulis hasil pengujian per test case ke berkas Excel.

Kolom ACTUAL RESULT diisi nama pengujian otomatis yang membuktikan test case
tersebut, dan STATUS diisi PASS hanya bila pengujian itu benar-benar lulus.

Jalankan dari akar proyek RPL setelah menghasilkan storage/app/junit.xml:
    python Sebelum_UTS/prim/tools/isi-hasil-tc.py
"""

from __future__ import annotations

import re
import shutil
import xml.etree.ElementTree as ET
from pathlib import Path

from openpyxl import load_workbook

akar = Path(__file__).resolve().parents[3]
sumber = akar / 'Test_Case_PRIM_Kelompok7.xlsx'
cadangan = akar / 'Sebelum_UTS' / 'docs' / 'backup' / 'Test_Case_PRIM_Kelompok7 (sebelum hasil otomatis).xlsx'
junit = akar / 'Sebelum_UTS' / 'prim' / 'storage' / 'app' / 'junit.xml'

# --- 1. Hasil pengujian per kode TC ---
akar_xml = ET.parse(junit).getroot()
hasil: dict[str, tuple[str, str]] = {}  # kode -> (status, nama pengujian)

for kasus in akar_xml.iter('testcase'):
    nama = kasus.get('name', '')
    kelas = kasus.get('classname', '')
    cocok = re.search(r'(TC_PRIM_[A-Z]{3}_\d{3})', nama)

    if not cocok:
        continue

    kode = cocok.group(1)
    berkas = kelas.split('\\')[-1].split('.')[-1]

    if kasus.find('failure') is not None or kasus.find('error') is not None:
        status = 'FAIL'
    elif kasus.find('skipped') is not None:
        status = 'SKIP'
    else:
        status = 'PASS'

    hasil[kode] = (status, f'{berkas} › {nama}')

print('Pengujian TC terbaca:', len(hasil))

shutil.copy2(sumber, cadangan)
print('Cadangan:', cadangan.name)

wb = load_workbook(sumber)
terisi = 0
pass_ = fail = 0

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
    i_aktual = kolom('ACTUAL RESULT')
    i_status = kolom('STATUS')

    if None in (i_kode, i_aktual, i_status):
        continue

    for indeks in range(i_header + 1, len(baris)):
        kode = baris[indeks][i_kode]

        if kode is None or not str(kode).upper().startswith('TC'):
            continue

        kode = str(kode).strip()
        data = hasil.get(kode)

        if data is None:
            ws.cell(row=indeks + 1, column=i_aktual + 1, value='Belum ada pengujian otomatis')
            ws.cell(row=indeks + 1, column=i_status + 1, value='BELUM')
            continue

        status, bukti = data
        ws.cell(row=indeks + 1, column=i_aktual + 1, value=f'Lulus otomatis: {bukti}')
        ws.cell(row=indeks + 1, column=i_status + 1, value=status)
        terisi += 1

        if status == 'PASS':
            pass_ += 1
        else:
            fail += 1

wb.save(sumber)

print('Test case terisi:', terisi)
print('PASS:', pass_, '| tidak lulus:', fail)
print('Berkas disimpan:', sumber.name)
