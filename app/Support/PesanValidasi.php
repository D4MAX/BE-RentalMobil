<?php

namespace App\Support;

/**
 * Pesan validasi bawaan Bahasa Indonesia per aturan, dipakai semua validator (FormRequest dan $request->validate()) lewat
 * Validator::resolver di AppServiceProvider. Pesan khusus per field (messages() di request) selalu lebih dulu.
 * :attribute memakai nama field dengan garis bawah diganti spasi.
 */
final class PesanValidasi
{
    public const UMUM = [
        'required' => ':attribute wajib diisi',
        'required_if' => ':attribute wajib diisi',
        'present' => ':attribute wajib disertakan',
        'accepted' => ':attribute harus disetujui',
        'accepted_if' => ':attribute harus disetujui',
        'string' => ':attribute harus berupa teks',
        'integer' => ':attribute harus berupa bilangan bulat',
        'numeric' => ':attribute harus berupa angka',
        'boolean' => ':attribute harus true atau false',
        'array' => ':attribute harus berupa daftar',
        'email' => 'Format email tidak valid',
        'date' => ':attribute bukan tanggal yang valid',
        'date_format' => 'Format :attribute tidak valid, gunakan :format',
        'after_or_equal' => ':attribute tidak boleh sebelum :date',
        'before_or_equal' => ':attribute tidak boleh setelah :date',
        'in' => ':attribute tidak valid, pilih salah satu pilihan yang tersedia',
        'exists' => ':attribute tidak ditemukan',
        'regex' => 'Format :attribute tidak valid',
        'confirmed' => 'Konfirmasi :attribute tidak cocok',
        'min' => ':attribute tidak boleh kurang dari :min',
        'max' => ':attribute tidak boleh lebih dari :max',
        'between' => ':attribute harus antara :min dan :max',
        'file' => ':attribute harus berupa berkas',
        'image' => ':attribute harus berupa gambar',
        'mimes' => ':attribute harus berformat :values',
        'uploaded' => ':attribute gagal diunggah',
    ];
}
