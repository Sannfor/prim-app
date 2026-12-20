# -*- coding: utf-8 -*-
"""Sisipkan screenshot bukti per test case ke berkas Excel.

- Sumber gambar: storage/app/bukti-tc-png/<kode>.png (satu gambar per test case)
- Gambar resolusi penuh ditanam ke workbook (sehingga dapat diperbesar/zoom)
- Sel ACTUAL RESULT diberi tautan ke berkas gambar ukuran penuh di folder
  Bukti-Screenshot/ di sebelah berkas Excel.

Jalankan dari akar proyek RPL:
    python Sebelum_UTS/prim/tools/isi-bukti-screenshot.py
"""

from __future__ import annotations

import shutil
from pathlib import Path

from openpyxl import load_workbook
from openpyxl.drawing.image import Image as XLImage
from openpyxl.drawing.spreadsheet_drawing import AnchorMarker, OneCellAnchor
from openpyxl.drawing.xdr import XDRPositiveSize2D
from openpyxl.styles import Alignment, Border, Font, Side

import pymupdf

akar = Path(__file__).resolve().parents[3]
prim = akar / 'Sebelum_UTS' / 'prim'
sumber_png = prim / 'storage' / 'app' / 'bukti-tc-png'
jalur = akar / 'Test_Case_PRIM_Kelompok7.xlsx'
folder_bukti = akar / 'Bukti-Screenshot'
folder_jpeg = prim / 'storage' / 'app' / 'bukti-tc-jpg'

folder_bukti.mkdir(parents=True, exist_ok=True)
folder_jpeg.mkdir(parents=True, exist_ok=True)

tinggi_target = 300  # px tampilan di dalam sel

# 1. Salin PNG resolusi penuh + buat JPEG untuk ditanam.
for png in sorted(sumber_png.glob('TC_PRIM_*.png')):
    shutil.copy2(png, folder_bukti / png.name)
    pix = pymupdf.Pixmap(str(png))
    # Simpan JPEG pada resolusi penuh agar gambar dapat diperbesar (zoom).
    pix.save(folder_jpeg / (png.stem + '.jpg'), jpg_quality=82)

print('Gambar bukti disalin:', len(list(folder_bukti.glob('*.png'))))

wb = load_workbook(jalur)
thin = Side(style='thin', color='BFBFBF')
border = Border(left=thin, right=thin, top=thin, bottom=thin)
tautan = Font(color='0563C1', underline='single')
normal = Font()

for nama_sheet in wb.sheetnames:
    if not nama_sheet[:2].isdigit():
        continue

    ws = wb[nama_sheet]
    ws._images = []

    ws.cell(row=9, column=12, value='BUKTI SCREENSHOT (HASIL UJI)')
    ws.cell(row=9, column=12).font = Font(bold=True)
    ws.cell(row=9, column=12).alignment = Alignment(horizontal='center', vertical='center', wrap_text=True)
    ws.cell(row=9, column=12).border = border
    ws.column_dimensions['L'].width = 48
    ws.column_dimensions['J'].width = 46

    for r in range(10, ws.max_row + 1):
        kode = ws.cell(row=r, column=2).value

        if not (isinstance(kode, str) and kode.startswith('TC_PRIM_')):
            continue

        aktual = str(ws.cell(row=r, column=10).value or '').strip()
        if 'Klik sel ini untuk membuka' not in aktual:
            aktual = (aktual + ' Klik sel ini untuk membuka screenshot ukuran penuh.').strip()
            ws.cell(row=r, column=10).value = aktual
        ws.cell(row=r, column=10).alignment = Alignment(vertical='top', wrap_text=True)

        berkas = folder_jpeg / f'{kode}.jpg'

        if berkas.exists():
            img = XLImage(str(berkas))
            w, h = img.width, img.height
            lebar = min(int(w * 300 / h), 420)
            tinggi = int(lebar * h / w) if lebar < int(w * 300 / h) else 300
            penanda = AnchorMarker(col=11, colOff=0, row=r - 1, rowOff=0)
            img.anchor = OneCellAnchor(_from=penanda, ext=XDRPositiveSize2D(lebar * 9525, tinggi * 9525))
            ws.add_image(img)
            ws.row_dimensions[r].height = max(ws.row_dimensions[r].height or 15, (tinggi + 12) * 0.75)

        sel_bukti = ws.cell(row=r, column=12)
        sel_bukti.alignment = Alignment(vertical='top')
        sel_bukti.border = border

        # Tautan pada sel ACTUAL RESULT ke berkas gambar ukuran penuh.
        sel_aktual = ws.cell(row=r, column=10)
        sel_aktual.hyperlink = f'Bukti-Screenshot/{kode}.png'
        sel_aktual.font = tautan

wb.save(jalur)
print('Workbook disimpan:', jalur.name)
