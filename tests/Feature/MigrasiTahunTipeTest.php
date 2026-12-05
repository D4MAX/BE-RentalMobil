<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/** Tahun pindah dari kendaraan ke tipe_kendaraan. Migrasi berhenti (tanpa mengubah data) bila tahun tipe tidak bisa ditentukan. */
class MigrasiTahunTipeTest extends TestCase
{
    use RefreshDatabase;

    private const BERKAS = '2026_11_24_000001_pindah_tahun_dari_kendaraan_ke_tipe_kendaraan';

    private function migrasi(): object
    {
        return require database_path('migrations/'.self::BERKAS.'.php');
    }

    private function tipe(string $nama, string $merk = 'Uji'): int
    {
        return DB::table('tipe_kendaraan')->insertGetId(['nama' => $nama, 'merk' => $merk, 'kursi' => 5, 'bahan_bakar' => 'bensin', 'harga_sopir_per_hari' => 1]);
    }

    private function unit(int $idTipe, string $plat, int $tahun): void
    {
        DB::table('kendaraan')->insert(['id_tipe' => $idTipe, 'plat_nomor' => $plat, 'tahun' => $tahun, 'warna' => 'Putih', 'transmisi' => 'manual', 'status' => 'tersedia']);
    }

    /** ALTER TABLE meng-commit transaksi: hapus data tes dan kembalikan skema ke keadaan terbaru supaya tes lain tidak terpengaruh. */
    private function pulihkan(): void
    {
        DB::table('kendaraan')->delete();
        DB::table('tipe_kendaraan')->delete();
        if (! Schema::hasColumn('tipe_kendaraan', 'tahun')) {
            $this->migrasi()->up();
        }
    }

    public function test_naik_berhenti_dan_melapor_tipe_dengan_unit_beda_tahun_atau_tanpa_unit_lalu_berhasil_setelah_diperbaiki(): void
    {
        $this->migrasi()->down(); // kembali ke skema lama: tahun ada di kendaraan

        try {
            $campur = $this->tipe('Avanza', 'Toyota');
            $this->unit($campur, 'N 1 AB', 2019);
            $this->unit($campur, 'N 2 AB', 2024);
            $kosong = $this->tipe('Kosong');
            $sama = $this->tipe('Brio', 'Honda');
            $this->unit($sama, 'N 3 AB', 2023);
            $this->unit($sama, 'N 4 AB', 2023);

            try {
                $this->migrasi()->up();
                $this->fail('Migrasi seharusnya berhenti');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString("#{$campur} Toyota Avanza (unit bertahun beda: 2019, 2024)", $e->getMessage());
                $this->assertStringContainsString("#{$kosong} Uji Kosong (tidak punya unit)", $e->getMessage());
                $this->assertStringNotContainsString("#{$sama} ", $e->getMessage());
                $this->assertStringContainsString('Data tidak diubah', $e->getMessage());
            }
            $this->assertFalse(Schema::hasColumn('tipe_kendaraan', 'tahun'), 'Skema tidak disentuh');
            $this->assertSame(4, DB::table('kendaraan')->count());

            // Diperbaiki: samakan tahun unit dan hapus tipe tanpa unit
            DB::table('kendaraan')->where('plat_nomor', 'N 1 AB')->update(['tahun' => 2024]);
            DB::table('tipe_kendaraan')->where('id_tipe', $kosong)->delete();
            $this->migrasi()->up();

            $this->assertSame([2024, 2023], DB::table('tipe_kendaraan')->orderBy('id_tipe')->pluck('tahun')->map(fn ($t) => (int) $t)->all());
            $this->assertFalse(Schema::hasColumn('kendaraan', 'tahun'));
            $this->tipe('Avanza', 'Toyota'); // tanpa tahun: kolom wajib
            $this->fail('Tahun tipe harus wajib');
        } catch (\Illuminate\Database\QueryException) {
            $this->assertTrue(true); // insert tanpa tahun ditolak (mode strict MySQL)
        } finally {
            $this->pulihkan();
        }
    }
}
