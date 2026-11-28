<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // PT (mitra induk). Satu PT bisa punya banyak brand dan gerai.
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

        Schema::table('partners', function (Blueprint $table) {
            $table->foreignId('company_id')->nullable()->after('id')
                ->constrained('companies')->restrictOnDelete();
        });

        // Data lama: satu PT untuk setiap nama mitra yang berbeda.
        $names = DB::table('partners')->select('partner_name')->distinct()->pluck('partner_name');
        $ids = [];

        foreach ($names as $name) {
            $key = mb_strtolower(trim($name));

            $ids[$key] ??= DB::table('companies')->insertGetId([
                'name' => trim($name),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('partners')->where('partner_name', $name)->update(['company_id' => $ids[$key]]);
        }
    }

    public function down(): void
    {
        Schema::table('partners', function (Blueprint $table) {
            $table->dropConstrainedForeignId('company_id');
        });

        Schema::dropIfExists('companies');
    }
};
