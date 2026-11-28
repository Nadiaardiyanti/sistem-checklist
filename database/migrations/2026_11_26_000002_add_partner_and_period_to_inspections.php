<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inspections', function (Blueprint $table) {
            // Null untuk inspeksi lama yang dibuat sebelum ada master mitra.
            // restrictOnDelete: mitra yang sudah punya inspeksi tidak bisa dihapus
            // permanen (cukup dinonaktifkan), sehingga riwayat tidak hilang.
            $table->foreignId('partner_id')
                ->nullable()
                ->after('inspection_number')
                ->constrained('partners')
                ->restrictOnDelete();

            // Periode inspeksi bulanan, format YYYY-MM.
            $table->string('period', 7)->nullable()->after('partner_id');

            // Satu mitra hanya boleh punya satu inspeksi per bulan.
            $table->unique(['partner_id', 'period'], 'inspections_partner_period_unique');
        });
    }

    public function down(): void
    {
        Schema::table('inspections', function (Blueprint $table) {
            $table->dropUnique('inspections_partner_period_unique');
            $table->dropConstrainedForeignId('partner_id');
            $table->dropColumn('period');
        });
    }
};
