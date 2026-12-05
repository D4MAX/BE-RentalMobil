<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tahun pindah dari unit (kendaraan) ke tipe (tipe_kendaraan); unik tipe menjadi (nama, merk, tahun).
 *
 * Tahun tipe diisi dari tahun unitnya (termasuk unit di tempat sampah). Tidak ada tebakan: bila satu tipe punya unit dengan
 * tahun berbeda, atau tidak punya unit sama sekali, migrasi berhenti dengan daftar tipenya dan data tidak diubah.
 * Samakan tahun unitnya (atau hapus permanen tipenya) secara manual, lalu jalankan migrate lagi.
 */
return new class extends Migration
{
    public function up(): void
    {
        // DB::table tidak memakai soft delete: tipe dan unit di tempat sampah ikut terhitung
        $tahun = DB::table('kendaraan')->groupBy('id_tipe')->selectRaw('id_tipe, MIN(tahun) AS tahun, COUNT(DISTINCT tahun) AS beda')->get()->keyBy('id_tipe');

        $masalah = [];
        foreach (DB::table('tipe_kendaraan')->orderBy('id_tipe')->get(['id_tipe', 'merk', 'nama']) as $t) {
            $u = $tahun[$t->id_tipe] ?? null;
            if (! $u) {
                $masalah[] = "#{$t->id_tipe} {$t->merk} {$t->nama} (tidak punya unit)";
            } elseif ($u->beda > 1) {
                $daftar = DB::table('kendaraan')->where('id_tipe', $t->id_tipe)->distinct()->orderBy('tahun')->pluck('tahun')->implode(', ');
                $masalah[] = "#{$t->id_tipe} {$t->merk} {$t->nama} (unit bertahun beda: {$daftar})";
            }
        }

        if ($masalah) {
            throw new RuntimeException(
                'Migrasi dihentikan: tahun tipe tidak bisa ditentukan untuk '.count($masalah).' tipe: '.implode('; ', $masalah).'. Data tidak diubah. '
                .'Samakan tahun unit tiap tipe (atau hapus permanen tipenya), lalu jalankan migrate lagi.'
            );
        }

        Schema::table('tipe_kendaraan', fn (Blueprint $t) => $t->unsignedSmallInteger('tahun')->nullable()->after('merk'));
        foreach ($tahun as $idTipe => $u) {
            DB::table('tipe_kendaraan')->where('id_tipe', $idTipe)->update(['tahun' => $u->tahun]);
        }

        Schema::table('tipe_kendaraan', function (Blueprint $t) {
            $t->unsignedSmallInteger('tahun')->nullable(false)->change();
            $t->dropUnique(['nama', 'merk']);
            $t->unique(['nama', 'merk', 'tahun']);
        });
        Schema::table('kendaraan', fn (Blueprint $t) => $t->dropColumn('tahun'));
    }

    public function down(): void
    {
        // Indeks lama (nama, merk) tidak bisa dipulihkan bila ada model yang sama dengan beda tahun
        $ganda = DB::table('tipe_kendaraan')->groupBy('nama', 'merk')->havingRaw('COUNT(*) > 1')
            ->selectRaw('nama, merk, GROUP_CONCAT(id_tipe ORDER BY id_tipe) AS id')->get();

        if ($ganda->isNotEmpty()) {
            $daftar = $ganda->map(fn ($g) => "\"{$g->nama}\" merk \"{$g->merk}\" (tipe {$g->id})")->implode('; ');

            throw new RuntimeException("Migrasi dibatalkan, ada nama dan merk yang sama dengan tahun berbeda: {$daftar}. Data tidak diubah. Hapus atau ubah salah satunya, lalu ulangi.");
        }

        Schema::table('kendaraan', fn (Blueprint $t) => $t->unsignedSmallInteger('tahun')->nullable()->after('plat_nomor'));
        DB::table('kendaraan')->update(['tahun' => DB::raw('(SELECT tahun FROM tipe_kendaraan WHERE tipe_kendaraan.id_tipe = kendaraan.id_tipe)')]);
        Schema::table('kendaraan', fn (Blueprint $t) => $t->unsignedSmallInteger('tahun')->nullable(false)->change());

        Schema::table('tipe_kendaraan', function (Blueprint $t) {
            $t->dropUnique(['nama', 'merk', 'tahun']);
            $t->unique(['nama', 'merk']);
            $t->dropColumn('tahun');
        });
    }
};
