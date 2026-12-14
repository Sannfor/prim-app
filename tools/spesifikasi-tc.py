# -*- coding: utf-8 -*-
"""Tulis spesifikasi tiap fitur ke berkas teks, satu berkas per sheet.

Berkas ini menjadi acuan penulisan pengujian per test case.

Jalankan dari akar proyek RPL:
    python Sebelum_UTS/prim/tools/spesifikasi-tc.py
"""

from __future__ import annotations

from pathlib import Path

from openpyxl import load_workbook

akar = Path(__file__).resolve().parents[3]
wb = load_workbook(akar / 'Test_Case_PRIM_Kelompok7.xlsx', data_only=True)

tujuan = akar / 'Sebelum_UTS' / 'prim' / 'storage' / 'app' / 'tc'
tujuan.mkdir(parents=True, exist_ok=True)

for nama in wb.sheetnames:
    if not nama[:2].isdigit():
        continue

    ws = wb[nama]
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
    i_kasus = kolom('TEST CASE')
    i_prasyarat = kolom('PRE-CONDITION')
    i_langkah = kolom('TEST STEPS')
    i_data = kolom('TEST DATA')
    i_harapan = kolom('EXPECTED RESULT')

    keluar: list[str] = []
    aktif: dict | None = None

    def tulis() -> None:
        if aktif is None:
            return

        keluar.append(f"### {aktif['kode']}: {aktif['skenario']}")
        keluar.append(f"Kasus    : {aktif['kasus']}")

        if aktif['prasyarat']:
            keluar.append(f"Prasyarat: {' / '.join(aktif['prasyarat'])}")

        if aktif['langkah']:
            keluar.append(f"Langkah  : {' / '.join(aktif['langkah'])}")

        if aktif['data']:
            keluar.append(f"Data     : {' / '.join(aktif['data'])}")

        keluar.append(f"Harapan  : {' / '.join(aktif['harapan'])}")
        keluar.append('')

    for isi in baris[i_header + 1:]:
        sel = ['' if v is None else str(v).strip().replace('\n', ' ') for v in isi]

        def ambil(indeks: int | None) -> str:
            if indeks is None or indeks >= len(sel):
                return ''

            return sel[indeks]

        kode = ambil(i_kode)

        if kode.upper().startswith('TC'):
            tulis()
            aktif = {
                'kode': kode,
                'skenario': ambil(i_skenario),
                'kasus': ambil(i_kasus),
                'prasyarat': [ambil(i_prasyarat)] if ambil(i_prasyarat) else [],
                'langkah': [],
                'data': [],
                'harapan': [],
            }

            if ambil(i_langkah):
                aktif['langkah'].append(ambil(i_langkah))

            if ambil(i_data):
                aktif['data'].append(ambil(i_data))

            if ambil(i_harapan):
                aktif['harapan'].append(ambil(i_harapan))
        elif aktif is not None:
            if ambil(i_langkah):
                aktif['langkah'].append(ambil(i_langkah))

            if ambil(i_data):
                aktif['data'].append(ambil(i_data))

            if ambil(i_harapan):
                aktif['harapan'].append(ambil(i_harapan))

    tulis()

    berkas = tujuan / f'{nama[:2]}.txt'
    berkas.write_text('\n'.join(keluar), encoding='utf-8')
    print(f'  {berkas.name}: {len([k for k in keluar if k.startswith("###")])} test case')

print('Selesai.')
