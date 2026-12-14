# -*- coding: utf-8 -*-
"""Perbarui nomor halaman Daftar Gambar sesuai hasil tata letak terbaru.

Nomor halaman dihitung dari PDF hasil konversi, lalu ditulis sebagai teks biasa
pada 30 entri daftar gambar (satu entri per paragraf).

Jalankan dari akar proyek RPL setelah PDF terbaru tersedia:
    python Sebelum_UTS/prim/tools/perbarui-daftar-gambar.py
"""

from __future__ import annotations

import json
import re
import shutil
from pathlib import Path

import pymupdf
from docx import Document

akar = Path(__file__).resolve().parents[3]
sumber = akar / 'SRS Aplikasi PRIM Kelompok 7_v1.0.docx'
pdf = akar / 'Sebelum_UTS' / 'prim' / 'storage' / 'app' / 'srs.pdf'
cadangan = akar / 'Sebelum_UTS' / 'docs' / 'backup' / 'SRS Aplikasi PRIM Kelompok 7 (sebelum daftar gambar 13).docx'

W = '{http://schemas.openxmlformats.org/wordprocessingml/2006/main}'

# --- 1. Nomor halaman tiap gambar dari PDF ---
dokumen_pdf = pymupdf.open(pdf)
pola = re.compile(r'Gambar\s+4-(\d+)\.')
halaman: dict[int, int] = {}

for i in range(40, dokumen_pdf.page_count):
    teks = dokumen_pdf[i].get_text()

    for m in pola.finditer(teks):
        nomor = int(m.group(1))

        if nomor in halaman:
            continue

        footer = re.search(r'Halaman\s+(\d+)', teks)
        halaman[nomor] = int(footer.group(1)) if footer else i + 1

print('Halaman gambar terbaca:', len(halaman))

if len(halaman) != 30:
    raise SystemExit('Jumlah gambar tidak 30, dibatalkan.')

# --- 2. Tulis ulang nomor pada entri daftar gambar ---
shutil.copy2(sumber, cadangan)
print('Cadangan:', cadangan.name)

dokumen = Document(sumber)
pola_entri = re.compile(r'^(Gambar\s+4-(\d+)\.\s*.*?)\t\d+$')
diperbarui = 0

for p in dokumen.paragraphs[:130]:
    teks = p.text

    if '\t' not in teks or 'Gambar 4-' not in teks:
        continue

    m = pola_entri.match(teks.strip())

    if not m:
        continue

    judul = m.group(1).rstrip()
    nomor = int(m.group(2))

    if p.runs:
        p.runs[0].text = f'{judul}\t{halaman[nomor]}'

        for run in p.runs[1:]:
            run._element.getparent().remove(run._element)

    diperbarui += 1

dokumen.save(sumber)

(akar / 'Sebelum_UTS' / 'prim' / 'storage' / 'app' / 'halaman-gambar.json').write_text(
    json.dumps(halaman), encoding='utf-8'
)

print('Entri diperbarui:', diperbarui)
