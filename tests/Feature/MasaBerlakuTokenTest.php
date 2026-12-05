<?php

namespace Tests\Feature;

use App\Models\Akun;
use App\Models\Pelanggan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Masa berlaku token login: admin dan user sama-sama 120 menit (config rental.token_admin_menit dan token_user_menit),
 * diperpanjang selama ada aktivitas (idle timeout, middleware PerpanjangToken), tanpa refresh token.
 */
class MasaBerlakuTokenTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1';

    private function buatAkun(string $role, array $ubah = []): Akun
    {
        $akun = Akun::create($ubah + ['nama' => 'Tes', 'email' => "{$role}@mail.test", 'password' => 'benar12345', 'role' => $role, 'email_terverifikasi_at' => now()]);
        if ($role === 'user') {
            Pelanggan::create(['id_akun' => $akun->id_akun, 'nama' => 'Budi', 'no_hp' => '081234567890', 'provinsi' => 'Jawa Timur', 'kota' => 'Kota Malang']);
        }

        return $akun;
    }

    /** @return array{0: Akun, 1: string} akun dan token hasil login sungguhan */
    private function masuk(string $role): array
    {
        $akun = $this->buatAkun($role);
        $token = $this->postJson(self::API.'/auth/login', ['email' => $akun->email, 'password' => 'benar12345'])->assertOk()->json('data.token');

        return [$akun, $token];
    }

    private function panggil(string $metode, string $url, string $token)
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token)->json($metode, self::API.$url);
    }

    private function kedaluwarsa(Akun $akun)
    {
        return $akun->tokens()->first()->fresh()->expires_at;
    }

    private function atur(Akun $akun, $waktu): void
    {
        $akun->tokens()->update(['expires_at' => $waktu]);
    }

    public function test_masa_berlaku_token_per_peran_dari_config(): void
    {
        $this->assertSame(120, config('rental.token_admin_menit'));
        $this->assertSame(120, config('rental.token_user_menit'));

        [$admin] = $this->masuk('admin');
        [$user] = $this->masuk('user');

        $this->assertEqualsWithDelta(120 * 60, now()->diffInSeconds($this->kedaluwarsa($admin)), 5);
        $this->assertEqualsWithDelta(120 * 60, now()->diffInSeconds($this->kedaluwarsa($user)), 5);
        $this->assertNull(config('sanctum.expiration'), 'sanctum.expiration harus null agar tidak menimpa expires_at per token');
    }

    public function test_masa_berlaku_bisa_diubah_lewat_config(): void
    {
        config(['rental.token_admin_menit' => 5, 'rental.token_user_menit' => 45]);

        [$admin] = $this->masuk('admin');
        [$user] = $this->masuk('user');

        $this->assertEqualsWithDelta(5 * 60, now()->diffInSeconds($this->kedaluwarsa($admin)), 5);
        $this->assertEqualsWithDelta(45 * 60, now()->diffInSeconds($this->kedaluwarsa($user)), 5);
    }

    public function test_token_kedaluwarsa_ditolak_401_dengan_format_error_yang_sama_dan_tidak_diperpanjang(): void
    {
        foreach (['admin', 'user'] as $role) {
            [$akun, $token] = $this->masuk($role);
            $this->atur($akun, now()->subMinute());
            $sebelum = $this->kedaluwarsa($akun);

            $this->panggil('GET', '/profil', $token)->assertUnauthorized()
                ->assertExactJson(['status' => 'gagal', 'message' => 'Belum login', 'code' => 'BELUM_LOGIN']);

            $this->assertTrue($this->kedaluwarsa($akun)->equalTo($sebelum), "{$role}: token kedaluwarsa tidak boleh diperpanjang");
        }
    }

    public function test_token_diperpanjang_saat_aktif_dan_sisa_tinggal_separuh(): void
    {
        foreach (['admin' => 120, 'user' => 120] as $role => $menit) {
            [$akun, $token] = $this->masuk($role);
            $this->atur($akun, now()->addMinutes((int) ($menit / 2) - 1)); // sisa kurang dari separuh

            $this->panggil('GET', '/profil', $token)->assertOk();

            $this->assertEqualsWithDelta($menit * 60, now()->diffInSeconds($this->kedaluwarsa($akun)), 5, "{$role}: diperpanjang penuh");
            $this->panggil('GET', '/profil', $token)->assertOk(); // token tetap sah
        }
    }

    public function test_tidak_ada_query_perpanjangan_selama_sisa_waktu_masih_lebih_dari_separuh(): void
    {
        [$akun, $token] = $this->masuk('user');
        $this->atur($akun, now()->addMinutes(100)); // 100 dari 120 menit
        $sebelum = $this->kedaluwarsa($akun);

        DB::enableQueryLog();
        $this->panggil('GET', '/profil', $token)->assertOk();
        $perpanjangan = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'update `personal_access_tokens`') && str_contains($q['query'], '`expires_at`'));
        DB::disableQueryLog();

        $this->assertCount(0, $perpanjangan);
        $this->assertTrue($this->kedaluwarsa($akun)->equalTo($sebelum));
    }

    public function test_perpanjangan_hanya_satu_update_dan_permintaan_berikutnya_tidak_menambah(): void
    {
        [$akun, $token] = $this->masuk('admin');
        $this->atur($akun, now()->addMinutes(10)); // di bawah separuh dari 120

        DB::enableQueryLog();
        $this->panggil('GET', '/profil', $token)->assertOk();
        $this->panggil('GET', '/profil', $token)->assertOk();
        $this->panggil('GET', '/profil', $token)->assertOk();
        $perpanjangan = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'update `personal_access_tokens`') && str_contains($q['query'], '`expires_at`'));
        DB::disableQueryLog();

        $this->assertCount(1, $perpanjangan, 'hanya permintaan pertama yang memperpanjang');
    }

    public function test_permintaan_gagal_tidak_memperpanjang(): void
    {
        [$user, $tokenUser] = $this->masuk('user');
        $this->atur($user, now()->addMinutes(5));
        $sebelum = $this->kedaluwarsa($user);

        $this->panggil('GET', '/admin/dashboard', $tokenUser)->assertForbidden();   // 403 peran
        $this->panggil('GET', '/pemesanan/99999', $tokenUser)->assertNotFound();    // 404
        $this->panggil('PUT', '/profil/password', $tokenUser)->assertStatus(422);   // 422 validasi

        $this->assertTrue($this->kedaluwarsa($user)->equalTo($sebelum), 'permintaan gagal tidak memperpanjang');

        // Permintaan berhasil (ganti kata sandi) memperpanjang token
        $admin = $this->buatAkun('admin', ['email' => 'adm@mail.test']);
        $token = $this->postJson(self::API.'/auth/login', ['email' => $admin->email, 'password' => 'benar12345'])->json('data.token');
        $this->atur($admin, now()->addMinutes(5));
        $this->app['auth']->forgetGuards(); // guard masih menyimpan user dari permintaan sebelumnya
        $this->withToken($token)->putJson(self::API.'/profil/password', ['password_lama' => 'benar12345', 'password_baru' => 'baru12345', 'konfirmasi' => 'baru12345'])->assertOk();
        $this->assertEqualsWithDelta(120 * 60, now()->diffInSeconds($this->kedaluwarsa($admin)), 5);
    }

    public function test_logout_tidak_menghidupkan_token_dan_token_tanpa_masa_berlaku_tidak_disentuh(): void
    {
        [$akun, $token] = $this->masuk('user');
        $this->atur($akun, now()->addMinutes(5));
        $this->panggil('POST', '/auth/logout', $token)->assertOk()->assertJsonPath('status', 'berhasil');
        $this->assertSame(0, $akun->tokens()->count());
        $this->panggil('GET', '/profil', $token)->assertUnauthorized();

        // Token lama tanpa expires_at dibiarkan apa adanya
        $abadi = $akun->createToken('user', ['user'])->plainTextToken;
        $this->panggil('GET', '/profil', $abadi)->assertOk();
        $this->assertNull($akun->tokens()->first()->expires_at);
    }
}
