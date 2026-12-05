<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('akun', fn (Blueprint $t) => $t->dropColumn('wajib_ganti_password'));
    }

    public function down(): void
    {
        Schema::table('akun', fn (Blueprint $t) => $t->boolean('wajib_ganti_password')->default(false));
    }
};
