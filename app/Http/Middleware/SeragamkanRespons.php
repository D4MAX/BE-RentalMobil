<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Satu bentuk untuk semua respons JSON di /api (Spek API bagian 1):
 *  sukses: {status:"berhasil", message, data?, ...}   gagal: {status:"gagal", message, code, errors?, ...}
 * Field yang sudah ada tidak diganti atau dihapus; hanya status ditambah dan message dilengkapi. Berkas (PDF) dan respons
 * non-JSON tidak disentuh. Pesan sukses: milik controller bila ada, bila tidak PESAN_AKSI (aksi khusus), lalu bawaan per metode.
 */
class SeragamkanRespons
{
    /** Pesan aksi khusus, kunci "METODE uri" tanpa awalan api/v1/. */
    private const PESAN_AKSI = [
        'POST auth/login' => 'Login berhasil',
        'POST profil' => 'Profil berhasil diperbarui',
        'POST pemesanan/{id}/pembayaran' => 'Transaksi pembayaran berhasil dibuat',
        'POST pemesanan/{id}/batalkan' => 'Pesanan berhasil dibatalkan',
        'POST pemesanan/{id}/ajukan-pembatalan' => 'Pengajuan pembatalan berhasil dikirim',
        'POST pemesanan/{id}/review' => 'Ulasan berhasil dikirim',
        'PATCH admin/review/{id}' => 'Tampilan ulasan berhasil diperbarui',
        'POST admin/tipe/{id}' => 'Tipe kendaraan berhasil diperbarui',
        'DELETE admin/tipe/{id}/foto/{id_foto}' => 'Foto berhasil dihapus',
        'PATCH admin/unit/{id}/status' => 'Status unit berhasil diperbarui',
        'POST admin/tipe/{id}/pulihkan' => 'Tipe kendaraan berhasil dipulihkan',
        'POST admin/unit/{id}/pulihkan' => 'Unit berhasil dipulihkan',
        'DELETE admin/sampah/tipe/{id}' => 'Tipe kendaraan berhasil dihapus permanen',
        'DELETE admin/sampah/unit/{id}' => 'Unit berhasil dihapus permanen',
        'POST admin/servis' => 'Servis berhasil dicatat',
        'POST admin/servis/{id}/selesai' => 'Servis berhasil diselesaikan',
        'POST admin/servis/{id}/batal' => 'Servis berhasil dibatalkan',
        'PUT admin/servis/interval' => 'Interval servis berhasil diperbarui',
        'PUT admin/pemesanan/{id}/catatan' => 'Catatan admin berhasil disimpan',
        'POST admin/pemesanan/{id}/serah-terima' => 'Serah terima berhasil dicatat',
        'POST admin/pemesanan/{id}/pengembalian/preview' => 'Pratinjau pengembalian berhasil dihitung',
        'POST admin/pemesanan/{id}/pengembalian' => 'Pengembalian kendaraan berhasil dicatat',
        'POST admin/pemesanan/{id}/setujui-pembatalan' => 'Pembatalan berhasil disetujui',
        'POST admin/pemesanan/{id}/tolak-pembatalan' => 'Pembatalan berhasil ditolak',
        'POST admin/pemesanan/{id}/refund-selesai' => 'Refund berhasil ditandai selesai',
        'POST admin/pemesanan/{id}/tagihan/lunas' => 'Tagihan berhasil ditandai lunas',
        'POST admin/pemesanan/{id}/jaminan/kembalikan' => 'Jaminan berhasil dikembalikan',
    ];

    private const PESAN_METODE = [
        'GET' => 'Data berhasil ditemukan',
        'PUT' => 'Data berhasil diperbarui',
        'PATCH' => 'Data berhasil diperbarui',
        'DELETE' => 'Data berhasil dihapus',
    ];

    /** Kode bawaan untuk galat dari framework yang tidak membawa code (abort, 405, 500, ...). */
    private const KODE_STATUS = [
        403 => 'AKSES_DITOLAK', 404 => 'TIDAK_DITEMUKAN', 405 => 'METODE_TIDAK_DIPERBOLEHKAN', 419 => 'SESI_KEDALUWARSA',
        500 => 'GALAT_SERVER', 503 => 'LAYANAN_TIDAK_TERSEDIA',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->is('api/*') || ! $response instanceof JsonResponse) {
            return $response;
        }

        $status = $response->getStatusCode();
        if ($status >= 400) {
            $response->setData($this->gagal($response->getData(true), $status));
        } elseif ($status >= 200 && $status < 300) {
            $response->setData($this->berhasil($response->getData(true), $request, $status));
        }

        return $response;
    }

    private function berhasil(mixed $isi, Request $request, int $status): array
    {
        // Daftar polos (bukan objek) dianggap data; kunci yang sudah ada dipertahankan
        $isi = is_array($isi) && ($isi === [] || ! array_is_list($isi)) ? $isi : ['data' => $isi];
        $metode = $request->method();
        $kunci = $metode.' '.preg_replace('#^api/v1/#', '', $request->route()?->uri() ?? '');

        $message = $isi['message'] ?? self::PESAN_AKSI[$kunci] ?? match (true) {
            $metode === 'POST' && $status === 201 => 'Data berhasil dibuat',
            $metode === 'POST' => 'Permintaan berhasil diproses',
            default => self::PESAN_METODE[$metode] ?? 'Permintaan berhasil diproses',
        };
        unset($isi['status'], $isi['message']);

        return ['status' => 'berhasil', 'message' => $message] + $isi;
    }

    private function gagal(mixed $isi, int $httpStatus): array
    {
        $isi = is_array($isi) && ! array_is_list($isi) ? $isi : [];
        $message = $isi['message'] ?? 'Terjadi kesalahan';
        $code = $isi['code'] ?? self::KODE_STATUS[$httpStatus] ?? 'PERMINTAAN_GAGAL';
        $errors = $isi['errors'] ?? null;
        unset($isi['status'], $isi['message'], $isi['code'], $isi['errors']);

        return ['status' => 'gagal', 'message' => $message, 'code' => $code]
            + ($errors === null ? [] : ['errors' => $errors]) + $isi;
    }
}
