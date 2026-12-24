<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Halaman login admin dan mitra punya pilihan "Ingat Saya", tetapi kolom untuk
 * menyimpan tokennya tidak pernah ada, jadi pilihan itu tidak berpengaruh apa pun.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['admins', 'mitra'] as $tabel) {
            Schema::table($tabel, fn (Blueprint $table) => $table->rememberToken());
        }
    }

    public function down(): void
    {
        foreach (['admins', 'mitra'] as $tabel) {
            Schema::table($tabel, fn (Blueprint $table) => $table->dropRememberToken());
        }
    }
};
