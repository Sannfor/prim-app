<?php

namespace App\Support;

use Livewire\WithPagination as BaseWithPagination;

/**
 * Paginasi dengan tampilan PRIM.
 *
 * Livewire menimpa tampilan paginasi bawaan Laravel selama komponen dirender
 * (lihat Livewire\SupportPagination). Bila komponen menyediakan method
 * paginationView(), Livewire memakai nilai itu. Trait ini menyediakan kedua
 * method tersebut agar seluruh halaman memakai tampilan paginasi PRIM yang
 * seragam dan terbaca pada latar terang maupun ungu.
 *
 * Pemakaian: ganti `use WithPagination;` dengan `use WithPrimPagination;`.
 */
trait WithPrimPagination
{
    use BaseWithPagination;

    /**
     * Tampilan paginasi utama.
     */
    public function paginationView(): string
    {
        return 'vendor.pagination.prim';
    }

    /**
     * Tampilan paginasi sederhana (tanpa nomor halaman).
     */
    public function paginationSimpleView(): string
    {
        return 'vendor.pagination.prim';
    }
}
