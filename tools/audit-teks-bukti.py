# -*- coding: utf-8 -*-
"""Audit isi teks halaman bukti terhadap kata kunci Expected Result.

Membaca storage/app/bukti-tc-txt/<ID>.txt hasil runner browser dan memastikan
kata kunci penting muncul untuk tiap test case.

Jalankan dari akar proyek RPL:
    python Sebelum_UTS/prim/tools/audit-teks-bukti.py
"""

from __future__ import annotations

from pathlib import Path

akar = Path(__file__).resolve().parents[3]
folder = akar / 'Sebelum_UTS' / 'prim' / 'storage' / 'app' / 'bukti-tc-txt'

# Kata kunci: daftar alternatif (cukup salah satu muncul).
KUNCI: dict[str, list[str]] = {
    'TC_PRIM_AUT_001': ['Pusat Pesanan', 'Pengunjung Uji'],
    'TC_PRIM_AUT_002': ['digunakan', 'dipakai', 'sudah'],
    'TC_PRIM_AUT_003': ['Andi Susanto', 'Pesanan'],
    'TC_PRIM_AUT_004': ['Terlalu banyak', 'terlalu banyak', 'menit'],
    'TC_PRIM_AUT_005': ['kode', 'Kode'],
    'TC_PRIM_PCR_003': ['Tidak ada layanan yang cocok'],
    'TC_PRIM_PCR_005': ['Tidak ada layanan yang cocok'],
    'TC_PRIM_FLT_004': ['Tidak ada layanan yang cocok'],
    'TC_PRIM_BDG_004': ['maksimal 4', 'Maksimal 4', 'maksimal empat', 'Maksimal empat'],
    'TC_PRIM_BDG_005': ['minimal dua', 'Minimal dua'],
    'TC_PRIM_ULS_001': ['Pelayanan cepat dan sesuai deskripsi.'],
    'TC_PRIM_ULS_002': ['Ulasan pengguna'],
    'TC_PRIM_ULS_003': ['wajib', 'Wajib', 'minimal 1'],
    'TC_PRIM_ULS_005': ['sudah', 'Sudah'],
    'TC_PRIM_VCH_001': ['Kamu hemat', 'hemat', 'NEWMEMBER'],
    'TC_PRIM_VCH_002': ['tidak ditemukan'],
    'TC_PRIM_VCH_003': ['sudah pernah'],
    'TC_PRIM_VCH_004': ['minimal'],
    'TC_PRIM_VCH_005': ['bukan', 'tidak aktif', 'kedaluwarsa', 'tidak berlaku'],
    'TC_PRIM_BYR_001': ['Menunggu Pembayaran'],
    'TC_PRIM_BYR_002': ['Selesai', 'Cetak Struk'],
    'TC_PRIM_BYR_003': ['Gagal', 'Dibatalkan'],
    'TC_PRIM_BYR_004': ['kedaluwarsa', 'Kedaluwarsa', 'batas waktu'],
    'TC_PRIM_PSN_002': ['Menunggu Pembayaran'],
    'TC_PRIM_PSN_003': ['Dibatalkan'],
    'TC_PRIM_PSN_005': ['notifikasi', 'Notifikasi', 'belum dibaca'],
    'TC_PRIM_KDL_003': ['Kode login belum tersedia'],
    'TC_PRIM_KDL_004': ['kode login', 'Kode login'],
    'TC_PRIM_LGN_004': ['Perpanjang', 'perpanjang'],
    'TC_PRIM_LGN_005': ['Perpanjangan Otomatis: Aktif'],
    'TC_PRIM_SUB_005': ['Perpanjangan Otomatis'],
    'TC_PRIM_SET_002': ['Admin PRIM Baru'],
    'TC_PRIM_SET_003': ['wajib', 'Wajib'],
    'TC_PRIM_SET_005': ['tersimpan', 'Tersimpan'],
    'TC_PRIM_ORD_002': ['Selesai', 'selesai'],
    'TC_PRIM_ORD_004': ['Kode Login', 'kode login', 'kata sandi', 'Kata Sandi'],
    'TC_PRIM_LYN_001': ['Kategori Uji Otomatis'],
    'TC_PRIM_LYN_002': ['wajib', 'Wajib'],
    'TC_PRIM_LYN_003': ['Layanan Uji Otomatis'],
    'TC_PRIM_LYN_004': ['Layanan Nonaktif Otomatis'],
    'TC_PRIM_LYN_005': ['Nonaktif', 'nonaktif'],
    'TC_PRIM_USR_002': ['Penyedia Layanan'],
    'TC_PRIM_USR_004': ['Administrator'],
    'TC_PRIM_USR_005': ['tidak dapat', 'Tidak dapat'],
    'TC_PRIM_ADM_001': ['UJIOTOMATIS'],
    'TC_PRIM_ADM_002': ['sudah', 'Sudah', 'digunakan', 'dipakai'],
    'TC_PRIM_ADM_003': ['dinonaktifkan', 'Nonaktif', 'nonaktif'],
    'TC_PRIM_ADM_004': ['Dana dikembalikan'],
    'TC_PRIM_ADM_005': ['melebihi', 'wajib', 'Wajib'],
    'TC_PRIM_PNY_002': ['Layanan Penyedia Uji'],
    'TC_PRIM_PNY_003': ['tidak dapat dihapus', 'Tidak dapat dihapus', 'pernah ditransaksikan'],
    'TC_PRIM_PNY_004': ['tidak dapat dihapus', 'Tidak dapat dihapus', 'pernah ditransaksikan'],
}

gagal = []
diperiksa = 0

for tc, alternatif in KUNCI.items():
    berkas = folder / f'{tc}.txt'

    if not berkas.exists():
        gagal.append((tc, 'teks tidak tersedia'))
        continue

    teks = berkas.read_text(encoding='utf-8')
    diperiksa += 1

    if not any(a in teks for a in alternatif):
        cuplikan = ' '.join(teks.split())[:160]
        gagal.append((tc, f'tidak ditemukan {alternatif} | awal: {cuplikan}'))

print(f'Diperiksa: {diperiksa} | gagal: {len(gagal)}')

for tc, alasan in gagal:
    print(f'  ❌ {tc}: {alasan}')
