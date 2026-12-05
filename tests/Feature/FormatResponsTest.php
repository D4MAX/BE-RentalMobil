<?php

namespace Tests\Feature;

use App\Http\Middleware\SeragamkanRespons;
use App\Models\Akun;
use App\Models\Pelanggan;
use App\Models\TokenAkun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * Format respons seragam di /api (Spek API bagian 1): sukses {status:"berhasil", message, data}, gagal {status:"gagal",
 * message, code, errors?}. Diterapkan satu tempat oleh middleware SeragamkanRespons.
 */
class FormatResponsTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1';

    private function akun(string $role = 'user'): Akun
    {
        $akun = Akun::create(['nama' => 'Tes', 'email' => "{$role}@mail.test", 'password' => 'benar12345', 'role' => $role, 'email_terverifikasi_at' => now()]);
        if ($role === 'user') {
            Pelanggan::create(['id_akun' => $akun->id_akun, 'nama' => 'Budi', 'no_hp' => '081234567890', 'provinsi' => 'Jawa Timur', 'kota' => 'Kota Malang']);
        }

        return $akun;
    }

    private function token(Akun $akun): string
    {
        return $this->postJson(self::API.'/auth/login', ['email' => $akun->email, 'password' => 'benar12345'])->assertOk()->json('data.token');
    }

    private function dariIp(string $ip): static
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip]);
    }

    // ---- (a) sukses ----

    public function test_sukses_memuat_status_message_data_dengan_urutan_kunci_tetap(): void
    {
        $r = $this->getJson(self::API.'/info')->assertOk();
        $this->assertSame(['status', 'message', 'data'], array_keys($r->json()));
        $r->assertJsonPath('status', 'berhasil')->assertJsonPath('message', 'Data berhasil ditemukan');
    }

    public function test_pesan_sukses_bawaan_per_jenis_aksi_dan_pesan_controller_dipakai_bila_ada(): void
    {
        $akun = $this->akun();

        $this->postJson(self::API.'/auth/login', ['email' => $akun->email, 'password' => 'benar12345'])
            ->assertOk()->assertJsonPath('status', 'berhasil')->assertJsonPath('message', 'Login berhasil');

        $this->dariIp('10.9.0.1')->postJson(self::API.'/auth/register', [
            'nama' => 'Ani', 'email' => 'ani@mail.test', 'no_hp' => '081234567891', 'provinsi' => 'Jawa Timur', 'kota' => 'Kota Malang',
            'password' => 'rahasia123', 'password_confirmation' => 'rahasia123',
        ])->assertCreated()->assertJsonPath('status', 'berhasil')->assertJsonPath('message', 'Cek email Anda untuk verifikasi'); // pesan controller

        $token = $this->token($akun);
        $this->withToken($token)->putJson(self::API.'/profil/password', ['password_lama' => 'benar12345', 'password_baru' => 'baru12345', 'konfirmasi' => 'baru12345'])
            ->assertOk()->assertJsonPath('message', 'Kata sandi berhasil diganti');
    }

    public function test_logout_200_dengan_body_status_dan_message_tanpa_data(): void
    {
        $token = $this->token($this->akun());

        $r = $this->withToken($token)->postJson(self::API.'/auth/logout')->assertOk();
        $this->assertSame(['status', 'message'], array_keys($r->json())); // (c) bukan 204
        $r->assertJsonPath('status', 'berhasil')->assertJsonPath('message', 'Logout berhasil');
    }

    public function test_webhook_midtrans_membalas_status_dan_message_baru(): void
    {
        // Tanda tangan salah ditolak (logika verifikasi tidak berubah) dan memakai format galat seragam
        $this->postJson(self::API.'/webhook/midtrans', ['order_id' => 'X', 'status_code' => '200', 'gross_amount' => '1', 'signature_key' => 'salah'])
            ->assertForbidden()->assertJsonPath('status', 'gagal')->assertJsonPath('code', 'TANDA_TANGAN_SALAH');
    }

    // ---- (b) gagal ----

    public function test_semua_jenis_galat_memuat_status_gagal_message_dan_code(): void
    {
        $semua = [
            'validasi 422' => $this->postJson(self::API.'/auth/login', ['password' => 'x']),
            'belum login 401' => $this->getJson(self::API.'/me'),
            'rute tidak ada 404' => $this->getJson(self::API.'/tidak-ada'),
            'data tidak ada 404' => $this->getJson(self::API.'/katalog/tipe/999999?tgl_mulai='.now()->addDays(2)->toDateString().'&durasi=1'),
            'ApiException 401' => $this->postJson(self::API.'/auth/login', ['email' => 'hantu@mail.test', 'password' => 'x']),
            'metode salah 405' => $this->deleteJson(self::API.'/info'),
        ];
        foreach ($semua as $nama => $r) {
            $this->assertSame('gagal', $r->json('status'), $nama);
            $this->assertIsString($r->json('message'), $nama);
            $this->assertNotEmpty($r->json('message'), $nama);
            $this->assertIsString($r->json('code'), $nama);
            $this->assertSame(['status', 'message', 'code'], array_slice(array_keys($r->json()), 0, 3), $nama);
        }

        $this->assertSame(['status', 'message', 'code', 'errors'], array_keys($semua['validasi 422']->json()));
        $semua['validasi 422']->assertStatus(422)->assertJsonPath('code', 'VALIDASI_GAGAL')->assertJsonStructure(['errors' => ['email']]);
        $semua['belum login 401']->assertUnauthorized()->assertJsonPath('code', 'BELUM_LOGIN');
        $semua['rute tidak ada 404']->assertNotFound()->assertJsonPath('code', 'TIDAK_DITEMUKAN');
        $semua['metode salah 405']->assertStatus(405)->assertJsonPath('code', 'METODE_TIDAK_DIPERBOLEHKAN');
    }

    public function test_galat_429_memuat_status_gagal_dan_header_retry_after_tetap(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->dariIp('10.9.1.1')->postJson(self::API.'/auth/login', ['email' => "u{$i}@mail.test", 'password' => 'x'])->assertUnauthorized();
        }

        $this->dariIp('10.9.1.1')->postJson(self::API.'/auth/login', ['email' => 'u6@mail.test', 'password' => 'x'])
            ->assertStatus(429)->assertJsonPath('status', 'gagal')->assertJsonPath('code', 'TERLALU_BANYAK_PERCOBAAN')
            ->assertHeader('Retry-After');
    }

    public function test_galat_403_dari_peran_dan_ganti_password_juga_seragam(): void
    {
        $token = $this->token($this->akun('user'));

        $this->withToken($token)->getJson(self::API.'/admin/dashboard')
            ->assertForbidden()->assertJsonPath('status', 'gagal')->assertJsonPath('code', 'AKSES_DITOLAK');
    }

    public function test_respons_non_json_seperti_pdf_tidak_disentuh(): void
    {
        $pdf = response('%PDF-1.4 isi', 200, ['Content-Type' => 'application/pdf']);

        $hasil = (new SeragamkanRespons)->handle(Request::create('/api/v1/pemesanan/1/nota'), fn () => $pdf);

        $this->assertSame($pdf, $hasil);
        $this->assertSame('%PDF-1.4 isi', $hasil->getContent());
        $this->assertSame('application/pdf', $hasil->headers->get('Content-Type'));
    }

    // ---- pesan validasi Indonesia ----

    public function test_pesan_validasi_katalog_dan_pembatalan_berbahasa_indonesia(): void
    {
        $this->getJson(self::API.'/katalog/tipe')->assertStatus(422)
            ->assertJsonPath('errors.tgl_mulai.0', 'Tanggal mulai wajib diisi')
            ->assertJsonPath('errors.durasi.0', 'Durasi sewa wajib diisi');

        $this->getJson(self::API.'/katalog/tipe?tgl_mulai=besok&durasi=x&kursi=0&transmisi=cvt')->assertStatus(422)
            ->assertJsonPath('errors.tgl_mulai.0', 'Format tanggal mulai harus YYYY-MM-DD')
            ->assertJsonPath('errors.durasi.0', 'Durasi sewa harus berupa bilangan bulat')
            ->assertJsonPath('errors.kursi.0', 'Jumlah kursi minimal 1')
            ->assertJsonPath('errors.transmisi.0', 'Transmisi harus manual atau matic');

        $token = $this->token($this->akun());
        $this->withToken($token)->postJson(self::API.'/pemesanan/1/ajukan-pembatalan', [])->assertStatus(422)
            ->assertJsonPath('errors.alasan.0', 'Alasan pembatalan wajib diisi');
    }

    public function test_aturan_tanpa_pesan_khusus_tetap_berbahasa_indonesia(): void
    {
        $token = $this->token($this->akun('admin'));

        // validate() di controller (tanpa messages) memakai pesan umum Indonesia, bukan "The ... field is required."
        $r = $this->withToken($token)->putJson(self::API.'/admin/servis/interval', [])->assertStatus(422);
        $this->assertStringNotContainsString('field', $r->json('errors.interval_km.0'));
        $this->assertSame('interval km wajib diisi', $r->json('errors.interval_km.0'));
    }

    // ---- (d) kode token ----

    public function test_verifikasi_email_token_salah_tidak_valid_dan_lewat_masa_berlaku_kedaluwarsa(): void
    {
        $akun = Akun::create(['nama' => 'Ani', 'email' => 'ani@mail.test', 'password' => 'benar12345']);
        TokenAkun::create(['id_akun' => $akun->id_akun, 'jenis' => 'verifikasi_email', 'token_hash' => hash('sha256', 'lama'), 'kedaluwarsa_at' => now()->subMinute()]);
        TokenAkun::create(['id_akun' => $akun->id_akun, 'jenis' => 'verifikasi_email', 'token_hash' => hash('sha256', 'dipakai'), 'kedaluwarsa_at' => now()->addHour(), 'dipakai_at' => now()]);

        $this->postJson(self::API.'/auth/verifikasi-email', ['token' => 'salah'])->assertStatus(422)->assertJsonPath('code', 'TOKEN_TIDAK_VALID');
        $this->postJson(self::API.'/auth/verifikasi-email', ['token' => 'dipakai'])->assertStatus(422)->assertJsonPath('code', 'TOKEN_TIDAK_VALID');
        $this->postJson(self::API.'/auth/verifikasi-email', ['token' => 'lama'])->assertStatus(422)->assertJsonPath('code', 'TOKEN_KEDALUWARSA');
    }

    public function test_reset_password_memakai_kode_token_yang_sama_dan_kode_lama_hilang(): void
    {
        $akun = Akun::create(['nama' => 'Ani', 'email' => 'ani@mail.test', 'password' => 'benar12345', 'email_terverifikasi_at' => now()]);
        TokenAkun::create(['id_akun' => $akun->id_akun, 'jenis' => 'reset_password', 'token_hash' => hash('sha256', 'lama'), 'kedaluwarsa_at' => now()->subMinute()]);
        $isi = ['email' => 'ani@mail.test', 'password' => 'baru12345', 'konfirmasi' => 'baru12345'];

        $this->dariIp('10.9.2.1')->postJson(self::API.'/auth/reset-password', ['token' => 'salah'] + $isi)->assertStatus(422)->assertJsonPath('code', 'TOKEN_TIDAK_VALID');
        $this->dariIp('10.9.2.1')->postJson(self::API.'/auth/reset-password', ['token' => 'lama'] + $isi)->assertStatus(422)->assertJsonPath('code', 'TOKEN_KEDALUWARSA');

        $this->assertStringNotContainsString('TOKEN_RESET', file_get_contents(base_path('app/Services/AuthService.php')));
    }
}
