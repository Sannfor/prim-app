# -*- coding: utf-8 -*-
"""Daftar 105 test case dari workbook, dipakai untuk memetakan bukti pengujian.

Jalankan dari akar proyek RPL:
    python Sebelum_UTS/prim/tools/daftar-tc.py
"""

from __future__ import annotations

from pathlib import Path

from openpyxl import load_workbook

akar = Path(__file__).resolve().parents[3]
wb = load_workbook(akar / 'Test_Case_PRIM_Kelompok7.xlsx', data_only=True)

baris: list[str] = []

for nama in wb.sheetnames:
    if not nama[:2].isdigit():
        continue

    ws = wb[nama]
    header: list[str] = []
    i_header = -1

    for i, isi in enumerate(ws.iter_rows(values_only=True)):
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

    for isi in ws.iter_rows(min_row=i_header + 2, values_only=True):
        sel = ['' if v is None else str(v).strip() for v in isi]

        if len(sel) <= max(i_kode or 0, i_skenario or 0):
            continue

        kode = sel[i_kode]

        if kode.upper().startswith('TC'):
            aktif = kode
            baris.append(f'{kode} | {nama[:2]} | {sel[i_skenario]}')

tujuan = akar / 'Sebelum_UTS' / 'prim' / 'storage' / 'app' / 'daftar-tc.txt'
tujuan.write_text('\n'.join(baris), encoding='utf-8')

print('Total TC:', len(baris))
