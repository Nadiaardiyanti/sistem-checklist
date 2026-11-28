<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kriteria / bagian standar (dari config) yang disembunyikan Admin dari template.
        // code = null berarti seluruh bagian. Bisa dipulihkan dengan menghapus barisnya.
        Schema::create('checklist_template_removals', function (Blueprint $table) {
            $table->id();
            $table->string('section_code', 10);
            $table->string('code', 20)->nullable();
            $table->string('label')->nullable();
            $table->foreignId('removed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['section_code', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('checklist_template_removals');
    }
};
