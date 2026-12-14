# -*- coding: utf-8 -*-
"""Ganti gambar di dalam kotak Bab 4 SRS dengan tangkapan layar terbaru.

Gambar tidak ditambah: isi berkas gambar pada tiap sel tabel diganti, lalu
ukuran tampil disesuaikan agar rasio benar dan tidak melebihi area cetak.

Jalankan dari akar proyek RPL:
    python Sebelum_UTS/prim/tools/ganti-gambar-srs.py
"""

from __future__ import annotations

import re
import shutil
from pathlib import Path

from docx import Document
from docx.shared import Cm, Emu

akar = Path(__file__).resolve().parents[3]
sumber = akar / 'SRS Aplikasi PRIM Kelompok 7_v1.0.docx'
folder = akar / 'Sebelum_UTS' / 'docs' / 'screens'
cadangan = akar / 'Sebelum_UTS' / 'docs' / 'backup' / 'SRS Aplikasi PRIM Kelompok 7 (sebelum gambar 2026-12-14 13).docx'

W = '{http://schemas.openxmlformats.org/wordprocessingml/2006/main}'
WP = '{http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing}'
A = '{http://schemas.openxmlformats.org/drawingml/2006/main}'
R = '{http://schemas.openxmlformats.org/officeDocument/2006/relationships}'

shutil.copy2(sumber, cadangan)
print('Cadangan:', cadangan.name)

gambar: dict[int, Path] = {}

for f in folder.glob('gambar-4-*.png'):
    m = re.match(r'gambar-4-(\d+)-', f.name)

    if m:
        gambar[int(m.group(1))] = f

print('Berkas gambar:', len(gambar))

dokumen = Document(sumber)
bagian = dokumen.sections[0]
tinggi_maks = Emu(int(bagian.page_height - bagian.top_margin - bagian.bottom_margin) - int(Cm(4)))


def ukuran_png(berkas: Path) -> tuple[int, int]:
    with berkas.open('rb') as f:
        kepala = f.read(24)

    return int.from_bytes(kepala[16:20], 'big'), int.from_bytes(kepala[20:24], 'big')


masuk = False
nomor = 0
diganti = 0

for el in dokumen.element.body.iterchildren():
    if el.tag == W + 'p':
        gaya = el.find('.//' + W + 'pStyle')
        nilai = gaya.get(W + 'val') if gaya is not None else None
        teks = ''.join(el.itertext())

        if nilai == 'Heading1' and 'Rancangan Antarmuka' in teks:
            masuk = True

            continue

        if masuk and nilai == 'Heading1' and nomor:
            break

    if not masuk or el.tag != W + 'tbl':
        continue

    blips = el.findall('.//' + A + 'blip')

    if not blips:
        continue

    nomor += 1
    berkas = gambar.get(nomor)

    if berkas is None:
        print(f'  Gambar 4-{nomor}: berkas tidak ditemukan')

        continue

    part = dokumen.part.related_parts[blips[0].get(R + 'embed')]
    part._blob = berkas.read_bytes()

    lebar_px, tinggi_px = ukuran_png(berkas)
    rasio = tinggi_px / lebar_px

    for extent in el.findall('.//' + WP + 'extent'):
        cx = int(extent.get('cx'))
        cy = int(cx * rasio)

        if cy > int(tinggi_maks):
            cy = int(tinggi_maks)
            cx = int(cy / rasio)

        extent.set('cx', str(cx))
        extent.set('cy', str(cy))

        for ext in el.findall('.//' + A + 'ext'):
            if ext.get('cx') is not None:
                ext.set('cx', str(cx))
                ext.set('cy', str(cy))

    diganti += 1

dokumen.save(sumber)

print('Gambar diganti:', diganti)
print('SRS disimpan:', sumber.name)
