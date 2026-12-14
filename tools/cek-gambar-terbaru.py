# -*- coding: utf-8 -*-
"""Bandingkan gambar Bab 4 di dalam SRS dengan berkas sumber di docs/screens.

Jalankan dari akar proyek RPL:
    python Sebelum_UTS/prim/tools/cek-gambar-terbaru.py
"""

from __future__ import annotations

import hashlib
import re
from datetime import datetime
from pathlib import Path

from docx import Document

akar = Path(__file__).resolve().parents[3]
sumber_srs = akar / 'SRS Aplikasi PRIM Kelompok 7_v1.0.docx'
folder = akar / 'Sebelum_UTS' / 'docs' / 'screens'

W = '{http://schemas.openxmlformats.org/wordprocessingml/2006/main}'
A = '{http://schemas.openxmlformats.org/drawingml/2006/main}'
R = '{http://schemas.openxmlformats.org/officeDocument/2006/relationships}'

# Berkas sumber per nomor gambar.
berkas: dict[int, Path] = {}

for f in folder.glob('gambar-4-*.png'):
    m = re.match(r'gambar-4-(\d+)-', f.name)

    if m:
        berkas[int(m.group(1))] = f

print(f'Berkas sumber: {len(berkas)}')
print('Waktu berkas sumber:')

waktu = sorted({datetime.fromtimestamp(p.stat().st_mtime) for p in berkas.values()})
for w in waktu:
    print('  ', w.strftime('%Y-%m-%d %H:%M'))

# Gambar di dalam SRS, urut tabel Bab 4.
dokumen = Document(sumber_srs)
masuk = False
nomor = 0
cocok = 0
beda: list[int] = []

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
    blob = dokumen.part.related_parts[blips[0].get(R + 'embed')].blob
    md5 = hashlib.md5(blob).hexdigest()
    target = berkas.get(nomor)

    if target is not None and md5 == hashlib.md5(target.read_bytes()).hexdigest():
        cocok += 1
    else:
        beda.append(nomor)

print()
print(f'Gambar di Bab 4 SRS : {nomor}')
print(f'Sama dengan sumber  : {cocok}')
print('Berbeda             :', sorted(beda))
