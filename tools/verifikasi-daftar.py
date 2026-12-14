# -*- coding: utf-8 -*-
"""Verifikasi akhir tiga daftar: Isi, Gambar, dan Tabel.

Membandingkan nomor halaman yang tertulis dengan posisi nyata pada PDF.
Gambar/Tabel dicocokkan lewat baris caption; judul lewat 20 baris awal halaman.

Jalankan dari akar proyek RPL:
    python Sebelum_UTS/prim/tools/verifikasi-daftar.py
"""

from __future__ import annotations

import re
from pathlib import Path

import pymupdf
from docx import Document

akar = Path(__file__).resolve().parents[3]
sumber = akar / 'SRS Aplikasi PRIM Kelompok 7_v1.0.docx'
pdf_path = akar / 'Sebelum_UTS' / 'prim' / 'storage' / 'app' / 'srs.pdf'

W = '{http://schemas.openxmlformats.org/wordprocessingml/2006/main}'

pdf = pymupdf.open(pdf_path)

cetak: dict[int, int] = {}

for i in range(pdf.page_count):
    m = re.search(r'Halaman\s+(\d+)', pdf[i].get_text())

    if m:
        cetak[i] = int(m.group(1))

awal_isi = next(i for i in range(pdf.page_count) if cetak.get(i) == 1)
baris_halaman = [[b.strip() for b in pdf[i].get_text().splitlines() if b.strip()]
                 for i in range(pdf.page_count)]


def cari_caption(kode: str) -> int | None:
    for i in range(awal_isi, pdf.page_count):
        for b in baris_halaman[i]:
            if b.startswith(kode + '.'):
                return cetak.get(i, i + 1)

    return None


def cari_judul(label: str) -> int | None:
    """Halaman judul berdasarkan span berukuran besar (bukan teks bebas)."""
    bersih = re.sub(r'^[\d.]+\s*', '', label).strip().lower()

    for i in range(awal_isi, pdf.page_count):
        for blok in pdf[i].get_text('dict')['blocks']:
            for baris in blok.get('lines', []):
                for span in baris.get('spans', []):
                    if span['size'] < 13:
                        continue

                    teks = span['text'].strip().lower()

                    if teks.startswith(bersih) or bersih.startswith(teks):
                        return cetak.get(i, i + 1)

    return None


dokumen = Document(sumber)

# --- Daftar Gambar & Tabel ---
def periksa_list(nama: str, awalan: str) -> int:
    pola = re.compile(rf'^({awalan}\s+\d+-\d+)\..*\t(\d+)$')
    total = 0
    salah = []

    for p in dokumen.paragraphs[:220]:
        m = pola.match(p.text.strip())

        if not m:
            continue

        total += 1
        nyata = cari_caption(m.group(1))

        if nyata != int(m.group(2)):
            salah.append((m.group(1), int(m.group(2)), nyata))

    print(f'{nama}: {total} entri, selisih {len(salah)}')

    for kode, tertulis, nyata in salah[:10]:
        print(f'   {kode}: tertulis {tertulis}, nyata {nyata}')

    return len(salah)


salah_gambar = periksa_list('Daftar Gambar', 'Gambar')
salah_tabel = periksa_list('Daftar Tabel', 'Tabel')

# --- Daftar Isi ---
sdt = dokumen.element.body.find('.//' + W + 'sdt')
entri = 0
salah_toc = []

for p in sdt.iter(W + 'p'):
    ts = list(p.iter(W + 't'))

    if not ts:
        continue

    idx = None

    for j in range(len(ts) - 1, -1, -1):
        if (ts[j].text or '').strip().isdigit():
            idx = j

            break

    if idx is None:
        continue

    label = ''.join((t.text or '') for t in ts[:idx]).strip()
    nomor = int((ts[idx].text or '').strip())

    if not label:
        continue

    entri += 1
    nyata = cari_judul(label)

    if nyata != nomor:
        salah_toc.append((label, nomor, nyata))

print(f'Daftar Isi: {entri} entri, selisih {len(salah_toc)}')

for label, tertulis, nyata in salah_toc[:10]:
    print(f'   {label}: tertulis {tertulis}, nyata {nyata}')

print()
print('KESIMPULAN:', 'semua daftar sesuai' if (salah_gambar + salah_tabel + len(salah_toc)) == 0 else 'masih ada selisih')
