<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Tambahan template checklist yang SUDAH disetujui Admin.
        // Template dasar tetap di config/inspection_checklist.php.
        Schema::create('checklist_template_items', function (Blueprint $table) {
            $table->id();

            $table->string('section_code', 10);
            $table->string('section_name');
            $table->string('code', 20);
            $table->text('criteria');
            $table->unsignedInteger('sort_order')->default(0);

            $table->timestamps();

            $table->index('section_code');
        });

        // Usulan penambahan kriteria / bagian dari Inspector.
        Schema::create('checklist_proposals', function (Blueprint $table) {
            $table->id();

            // criteria = tambah kriteria pada bagian yang sudah ada,
            // section  = tambah bagian (kategori) baru beserta kriteria pertamanya.
            $table->string('type', 20);
            $table->string('section_code', 10);
            $table->string('section_name');
            $table->text('criteria');
            $table->text('reason')->nullable();

            $table->string('status', 20)->default('menunggu');

            $table->foreignId('inspection_id')
                ->nullable()
                ->constrained('inspections')
                ->nullOnDelete();

            $table->foreignId('proposed_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->foreignId('decided_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();

            $table->timestamps();

            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('checklist_proposals');
        Schema::dropIfExists('checklist_template_items');
    }
};
