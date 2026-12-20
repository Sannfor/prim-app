<?php

return [
    'required' => ':Attribute wajib diisi.',
    'email' => ':Attribute harus berupa alamat surel yang valid.',
    'unique' => ':Attribute sudah dipakai.',
    'string' => ':Attribute harus berupa teks.',
    'integer' => ':Attribute harus berupa bilangan bulat.',
    'numeric' => ':Attribute harus berupa angka.',
    'boolean' => ':Attribute harus bernilai benar atau salah.',
    'confirmed' => 'Konfirmasi :attribute tidak sama.',
    'accepted' => ':Attribute harus disetujui.',
    'in' => ':Attribute yang dipilih tidak valid.',
    'exists' => ':Attribute yang dipilih tidak ditemukan.',
    'date' => ':Attribute bukan tanggal yang valid.',
    'url' => ':Attribute harus berupa URL yang valid.',
    'image' => ':Attribute harus berupa gambar.',
    'mimes' => ':Attribute harus berformat: :values.',
    'min' => [
        'numeric' => ':Attribute minimal :min.',
        'string' => ':Attribute minimal :min karakter.',
        'array' => ':Attribute minimal :min item.',
    ],
    'max' => [
        'numeric' => ':Attribute maksimal :max.',
        'string' => ':Attribute maksimal :max karakter.',
        'array' => ':Attribute maksimal :max item.',
    ],
    'between' => [
        'numeric' => ':Attribute harus antara :min dan :max.',
        'string' => ':Attribute harus antara :min dan :max karakter.',
    ],
    'after_or_equal' => ':Attribute harus tanggal setelah atau sama dengan :date.',
    'digits' => ':Attribute harus :digits digit.',
    'regex' => 'Format :attribute tidak valid.',
    'attributes' => [],
];
