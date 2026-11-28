<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Penanda kriteria tambahan (hasil persetujuan Admin), supaya hanya
        // kriteria tambahan yang bisa dihapus. Kriteria standar tidak.
        Schema::table('inspection_checklist_items', function (Blueprint $table) {
            $table->boolean('is_addition')->default(false)->after('is_custom');
        });

        foreach (DB::table('checklist_template_items')->get(['section_code', 'code']) as $extra) {
            DB::table('inspection_checklist_items')
                ->where('section_code', $extra->section_code)
                ->where('code', $extra->code)
                ->update(['is_addition' => true]);
        }
    }

    public function down(): void
    {
        Schema::table('inspection_checklist_items', function (Blueprint $table) {
            $table->dropColumn('is_addition');
        });
    }
};
