<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class ResetData extends Command
{
    protected $signature = 'data:reset {--force : Lewati pertanyaan konfirmasi}';

    protected $description = 'Hapus SEMUA data aplikasi (mitra, inspeksi, temuan, foto, tanda tangan, log, dll.) dan mulai dari nol. Akun pengguna beserta kata sandinya dipertahankan.';

    /** Tabel yang tidak dikosongkan: akun pengguna dan tabel milik framework. */
    private const KEEP = [
        'migrations',
        'users',
        'password_reset_tokens',
        'sessions',
        'cache',
        'cache_locks',
        'jobs',
        'job_batches',
        'failed_jobs',
    ];

    public function handle(): int
    {
        $tables = array_values(array_diff(
            Schema::getTableListing(schemaQualified: false),
            self::KEEP
        ));

        $this->warn('Perintah ini menghapus SEMUA data berikut secara permanen:');
        $this->line('  ' . implode(', ', $tables));
        $this->line('  + berkas foto dan tanda tangan inspeksi');
        $this->info('Yang dipertahankan: akun pengguna (nama, email, peran, kata sandi).');

        if (app()->isProduction() && ! $this->option('force')) {
            $this->error('Aplikasi berjalan di mode production. Tambahkan --force bila Anda yakin.');

            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm('Lanjutkan dan hapus semua data?', false)) {
            $this->line('Dibatalkan. Tidak ada data yang dihapus.');

            return self::SUCCESS;
        }

        Schema::disableForeignKeyConstraints();

        try {
            // Tabel induk tidak bisa dikosongkan sebelum tabel anaknya (kunci asing).
            // Cukup ulangi tabel yang tertunda sampai semuanya kosong.
            $pending = $tables;

            for ($pass = 0; $pass < 10 && $pending; $pass++) {
                $failed = [];

                foreach ($pending as $table) {
                    try {
                        DB::table($table)->truncate();
                    } catch (QueryException $e) {
                        $failed[] = $table;
                    }
                }

                if ($failed === $pending) {
                    break; // tidak ada kemajuan; hentikan agar tidak berputar
                }

                $pending = $failed;
            }

            if ($pending) {
                $this->error('Tabel yang gagal dikosongkan: ' . implode(', ', $pending));

                return self::FAILURE;
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        // Foto bukti temuan dan tanda tangan digital.
        Storage::disk('public')->deleteDirectory('inspections');

        $this->info('Selesai. ' . count($tables) . ' tabel dikosongkan; akun pengguna tetap ada (' . DB::table('users')->count() . ' akun).');

        return self::SUCCESS;
    }
}
