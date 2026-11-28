<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Master data mitra: diisi Admin, dipakai Inspector saat membuat inspeksi.
        Schema::create('partners', function (Blueprint $table) {
            $table->id();

            $table->string('partner_name');
            $table->string('brand');
            $table->string('room_code', 100);
            $table->string('category', 100)->nullable();
            $table->string('location');
            $table->string('terminal', 20);

            // Masa kontrak mitra. Status (aktif / akan berakhir / berakhir)
            // dihitung otomatis dari dua tanggal ini.
            $table->date('contract_start');
            $table->date('contract_end');

            // Nonaktif (arsip): hilang dari pilihan inspeksi, riwayat tetap ada.
            $table->timestamp('archived_at')->nullable();

            $table->timestamps();

            $table->index('terminal');
            $table->index('archived_at');
            $table->index(['contract_start', 'contract_end']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partners');
    }
};
