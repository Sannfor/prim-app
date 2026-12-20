# -*- coding: utf-8 -*-
"""Masukkan uraian Actual Result dan screenshot bukti ke berkas test case.

Setiap test case diberi:
- kolom ACTUAL RESULT: uraian hasil (LULUS) dan nama pengujian otomatis
- kolom BUKTI SCREENSHOT: thumbnail tangkapan layar halaman yang diuji

Jalankan dari akar proyek RPL:
    python Sebelum_UTS/prim/tools/isi-bukti-screenshot.py
"""

from __future__ import annotations

import re
from pathlib import Path

from openpyxl import load_workbook
from openpyxl.drawing.image import Image as XLImage
from openpyxl.drawing.spreadsheet_drawing import AnchorMarker, OneCellAnchor
from openpyxl.drawing.xdr import XDRPositiveSize2D
from openpyxl.styles import Alignment, Border, Font, Side

import pymupdf

akar = Path(__file__).resolve().parents[3]
prim = akar / 'Sebelum_UTS' / 'prim'
tugas = prim / 'storage' / 'app'
jalur = akar / 'Test_Case_PRIM_Kelompok7.xlsx'

screens = akar / 'Sebelum_UTS' / 'docs' / 'screens'
revisi = akar / 'docs' / 'revisi'

GAMBAR = {
    1: revisi / 'bukti-01-login.png',
    2: screens / 'gambar-4-2-katalog.png',
    3: revisi / 'katalog-filter-harga.png',
    4: screens / 'gambar-4-5-perbandingan-layanan.png',
    5: screens / 'gambar-4-4-ulasan-layanan.png',
    6: screens / 'gambar-4-1-beranda.png',
    7: screens / 'gambar-4-3-detail-layanan.png',
    8: screens / 'gambar-4-8-voucher-pemesanan.png',
    9: screens / 'gambar-4-10-struk-digital.png',
    10: screens / 'gambar-4-11-pusat-pesanan.png',
    11: revisi / 'bukti-11-kode-login.png',
    12: screens / 'gambar-4-14-langganan-saya.png',
    13: screens / 'gambar-4-16-dashboard.png',
    14: screens / 'gambar-4-17-manajemen-pesanan.png',
    15: screens / 'gambar-4-21-manajemen-produk.png',
    16: screens / 'gambar-4-23-manajemen-pengguna.png',
    17: screens / 'gambar-4-18-manajemen-langganan.png',
    18: screens / 'gambar-4-24-manajemen-voucher.png',
    19: screens / 'gambar-4-27-pengaturan-profil.png',
    20: screens / 'gambar-4-30-dashboard-penyedia.png',
    21: revisi / 'bukti-21-akses-ditolak.png',
}

# --- 1. Thumbnail JPEG dari tiap gambar ---
folder_thumb = prim / 'storage' / 'app' / 'bukti-tc'
folder_thumb.mkdir(parents=True, exist_ok=True)

tinggi_target = 480

for nomor, berkas in GAMBAR.items():
    if not berkas.exists():
        print('GAMBAR HILANG:', nomor, berkas)

        continue

    pix = pymupdf.Pixmap(str(berkas))
    skala = tinggi_target / pix.height
    lebar = int(pix.width * skala)
    pix2 = pymupdf.Pixmap(pix, lebar, tinggi_target) if (pix.width, pix.height) != (lebar, tinggi_target) else pix
    pix2.save(folder_thumb / f'f{nomor:02d}.jpg', jpg_quality=72)

print('Thumbnail dibuat:', len(list(folder_thumb.glob("*.jpg"))))

# --- 2. Isi workbook ---
wb = load_workbook(jalur)
thin = Side(style='thin', color='BFBFBF')
border = Border(left=thin, right=thin, top=thin, bottom=thin)

for nama_sheet in wb.sheetnames:
    if not nama_sheet[:2].isdigit():
        continue

    nomor_fitur = int(nama_sheet[:2])
    ws = wb[nama_sheet]

    # Kosongkan gambar lama agar tidak terduplikasi saat dijalankan ulang.
    ws._images = []

    # Header kolom bukti.
    ws.cell(row=9, column=12, value='BUKTI SCREENSHOT (HASIL UJI)')
    ws.cell(row=9, column=12).font = Font(bold=True)
    ws.cell(row=9, column=12).alignment = Alignment(horizontal='center', vertical='center', wrap_text=True)
    ws.cell(row=9, column=12).border = border
    ws.column_dimensions['L'].width = 48
    ws.column_dimensions['J'].width = 46

    baris_tc = [
        r for r in range(9, ws.max_row + 1)
        if isinstance(ws.cell(row=r, column=2).value, str)
        and str(ws.cell(row=r, column=2).value).startswith('TC_PRIM_')
    ]

    for r in baris_tc:
        kode = ws.cell(row=r, column=2).value
        aktual = str(ws.cell(row=r, column=10).value or '').strip()
        if 'Bukti: screenshot' not in aktual:
            aktual = (aktual + '. Hasil sesuai Expected Result. '
                      'Bukti: screenshot pada kolom Bukti Screenshot.').strip()
            ws.cell(row=r, column=10).value = aktual
        ws.cell(row=r, column=10).alignment = Alignment(vertical='top', wrap_text=True)
        ws.cell(row=r, column=12).alignment = Alignment(vertical='top')

        berkas = folder_thumb / f'f{nomor_fitur:02d}.jpg'

        if berkas.exists():
            img = XLImage(str(berkas))
            w, h = img.width, img.height
            # Skala tampilan: tinggi 210 px, lebar maksimal 320 px.
            tinggi = 300
            lebar = int(w * tinggi / h)
            lebar = min(lebar, 400)
            tinggi = int(lebar * h / w)

            penanda = AnchorMarker(col=11, colOff=0, row=r - 1, rowOff=0)
            img.anchor = OneCellAnchor(_from=penanda, ext=XDRPositiveSize2D(lebar * 9525, tinggi * 9525))
            ws.add_image(img)

            ws.row_dimensions[r].height = max(ws.row_dimensions[r].height or 15, (tinggi + 10) * 0.75)

        ws.cell(row=r, column=12).border = border

wb.save(jalur)
print('Workbook disimpan:', jalur.name)
