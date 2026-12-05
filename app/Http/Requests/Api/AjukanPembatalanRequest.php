<?php

namespace App\Http\Requests\Api;

/**
 * Hanya alasan yang dipastikan di sini. Rekening tujuan refund wajib atau tidaknya bergantung pada channel pembayaran
 * pesanan (data di database), jadi diperiksa di PemesananService::ajukanPembatalan.
 */
class AjukanPembatalanRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'alasan' => ['required', 'string', 'max:255'],
            'bank' => ['nullable', 'string', 'max:50'],
            'no_rekening' => ['nullable', 'string', 'max:50'],
            'nama_rekening' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'alasan.required' => 'Alasan pembatalan wajib diisi',
            'alasan.string' => 'Alasan pembatalan harus berupa teks',
            'alasan.max' => 'Alasan pembatalan maksimal 255 karakter',
            'bank.string' => 'Nama bank harus berupa teks',
            'bank.max' => 'Nama bank maksimal 50 karakter',
            'no_rekening.string' => 'Nomor rekening harus berupa teks',
            'no_rekening.max' => 'Nomor rekening maksimal 50 karakter',
            'nama_rekening.string' => 'Nama pemilik rekening harus berupa teks',
            'nama_rekening.max' => 'Nama pemilik rekening maksimal 100 karakter',
        ];
    }
}
