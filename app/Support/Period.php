<?php

namespace App\Support;

use Carbon\Carbon;

/** Pembantu periode bulanan (YYYY-MM) dengan nama bulan bahasa Indonesia. */
class Period
{
    public const MONTHS = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni',
        7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    public const SHORT = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun',
        7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];

    /** "2026-11" -> "November 2026" */
    public static function label(string $period): string
    {
        [$year, $month] = array_map('intval', explode('-', $period));

        return self::MONTHS[$month] . ' ' . $year;
    }

    /**
     * Pilihan bulan inspeksi: bulan ini dan 11 bulan sebelumnya (12 bulan terakhir).
     *
     * @return array<string, string> [YYYY-MM => label], terbaru lebih dulu
     */
    public static function recent(int $count = 12): array
    {
        $cursor = Carbon::now()->startOfMonth();
        $result = [];

        for ($i = 0; $i < $count; $i++) {
            $result[$cursor->format('Y-m')] = self::label($cursor->format('Y-m'));
            $cursor = $cursor->copy()->subMonth();
        }

        return $result;
    }
}
