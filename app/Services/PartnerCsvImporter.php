<?php

namespace App\Services;

use App\Models\Partner;
use DateTime;

/**
 * Membaca berkas CSV daftar mitra (hasil "Simpan sebagai CSV" dari Excel)
 * dan memeriksa tiap baris. Hanya membaca dan memvalidasi; penyimpanan
 * dilakukan oleh controller.
 *
 * Pemisah kolom (koma, titik koma, atau tab) dikenali otomatis, karena Excel
 * berbahasa Indonesia biasanya memakai titik koma.
 */
class PartnerCsvImporter
{
    public const MAX_ROWS = 1000;

    /** Kolom yang wajib ada, beserta nama-nama alternatif yang diterima pada judul kolom. */
    private const COLUMNS = [
        'partner_name' => ['namamitra', 'mitra', 'namapt', 'namapartner', 'partnername'],
        'brand' => ['brand', 'merek'],
        'room_code' => ['koderuangan', 'koderuang', 'ruangan', 'ruang', 'roomcode'],
        'category' => ['kategori', 'category'],
        'location' => ['lokasi', 'lokasigerai', 'location'],
        'terminal' => ['terminal'],
        'contract_start' => ['kontrakmulai', 'mulaikontrak', 'tanggalmulai', 'mulai', 'contractstart'],
        'contract_end' => ['kontrakberakhir', 'berakhirkontrak', 'tanggalberakhir', 'berakhir', 'akhir', 'contractend'],
    ];

    private const REQUIRED = ['partner_name', 'brand', 'room_code', 'location', 'terminal', 'contract_start', 'contract_end'];

    /** Penulisan kategori yang diterima (huruf kecil tanpa tanda baca) => kategori baku. */
    private const CATEGORY_ALIASES = [
        'fb' => 'F&B', 'fnb' => 'F&B', 'foodbeverages' => 'F&B', 'foodbeverage' => 'F&B',
        'foodandbeverages' => 'F&B', 'foodandbeverage' => 'F&B', 'foodbeveragesfb' => 'F&B',
        'dutyfree' => 'Duty Free', 'df' => 'Duty Free',
        'retail' => 'Retail', 'rt' => 'Retail',
        'services' => 'Services', 'service' => 'Services', 'jasa' => 'Services', 'sv' => 'Services',
        'lounge' => 'Lounge', 'lo' => 'Lounge',
        'umkm' => 'UMKM', 'um' => 'UMKM',
    ];

    private const TERMINALS = [
        'international' => 'International',
        'internasional' => 'International',
        'intl' => 'International',
        'domestic' => 'Domestic',
        'domestik' => 'Domestic',
        'dom' => 'Domestic',
    ];

    private const DATE_FORMATS = ['Y-m-d', 'd/m/Y', 'j/n/Y', 'd-m-Y', 'j-n-Y', 'd.m.Y', 'j.n.Y'];

    /**
     * @return array{rows: array<int, array<string,mixed>>, errors: array<int, string>}
     *         rows: baris valid; errors: pesan berisi nomor baris pada berkas
     */
    public function parse(string $path): array
    {
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            return ['rows' => [], 'errors' => ['Berkas tidak bisa dibaca.']];
        }

        $first = fgets($handle);

        if ($first === false || trim($first) === '') {
            fclose($handle);

            return ['rows' => [], 'errors' => ['Berkas kosong.']];
        }

        $first = $this->stripBom($first);
        $delimiter = $this->detectDelimiter($first);

        $header = str_getcsv($first, $delimiter, '"', '');
        $map = $this->mapHeader($header);

        $missing = array_diff(self::REQUIRED, array_keys($map));

        if ($missing) {
            fclose($handle);

            return ['rows' => [], 'errors' => [
                'Judul kolom tidak lengkap. Kolom yang belum ada: ' . implode(', ', array_map(
                    fn ($key) => self::label($key),
                    $missing
                )) . '. Gunakan templat CSV yang disediakan.',
            ]];
        }

        $rows = [];
        $errors = [];
        $seen = [];
        $line = 1;

        while (($cells = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
            $line++;

            if ($cells === [null] || $this->isEmpty($cells)) {
                continue;
            }

            if (count($rows) + count($errors) >= self::MAX_ROWS) {
                $errors[] = 'Jumlah baris melebihi batas ' . self::MAX_ROWS . ' per impor. Bagi berkas menjadi beberapa bagian.';
                break;
            }

            $data = ['category' => ''];
            foreach ($map as $key => $index) {
                $data[$key] = trim((string) ($cells[$index] ?? ''));
            }

            $problems = [];

            foreach (self::REQUIRED as $key) {
                if ($data[$key] === '') {
                    $problems[] = self::label($key) . ' kosong';
                }
            }

            foreach (['partner_name' => 255, 'brand' => 255, 'location' => 255, 'room_code' => 100, 'category' => 100] as $key => $max) {
                if (mb_strlen($data[$key] ?? '') > $max) {
                    $problems[] = self::label($key) . " terlalu panjang (maks {$max} karakter)";
                }
            }

            $terminal = self::TERMINALS[mb_strtolower($data['terminal'])] ?? null;
            if ($data['terminal'] !== '' && $terminal === null) {
                $problems[] = 'Terminal harus International atau Domestic';
            }
            $data['terminal'] = $terminal;

            $start = $data['contract_start'] !== '' ? $this->parseDate($data['contract_start']) : null;
            $end = $data['contract_end'] !== '' ? $this->parseDate($data['contract_end']) : null;

            if ($data['contract_start'] !== '' && $start === null) {
                $problems[] = 'Kontrak mulai "' . $data['contract_start'] . '" bukan tanggal valid (gunakan 2026-12-31 atau 31/12/2026)';
            }
            if ($data['contract_end'] !== '' && $end === null) {
                $problems[] = 'Kontrak berakhir "' . $data['contract_end'] . '" bukan tanggal valid (gunakan 2026-12-31 atau 31/12/2026)';
            }
            if ($start && $end && $end < $start) {
                $problems[] = 'Kontrak berakhir lebih awal dari kontrak mulai';
            }

            $data['contract_start'] = $start;
            $data['contract_end'] = $end;
            // Kategori baku. Jika kosong, ditebak dari awalan kode ruangan (FB-01-02 = F&B).
            if ($data['category'] !== '') {
                $normalized = preg_replace('/[^a-z0-9]/', '', mb_strtolower($data['category']));
                $category = self::CATEGORY_ALIASES[$normalized] ?? null;

                if ($category === null) {
                    $problems[] = 'Kategori "' . $data['category'] . '" tidak dikenal (pilih: ' . implode(', ', array_keys(Partner::CATEGORIES)) . ')';
                }
            } else {
                $category = Partner::categoryFromCode($data['room_code']);

                if ($category === null && $data['room_code'] !== '') {
                    $problems[] = 'Kategori kosong dan tidak bisa ditebak dari kode ruangan "' . $data['room_code'] . '"';
                }
            }
            $data['category'] = $category;

            if (! $problems) {
                $key = mb_strtolower($data['partner_name'] . '|' . $data['brand'] . '|' . $data['room_code']);

                if (isset($seen[$key])) {
                    $problems[] = 'Sama dengan baris ' . $seen[$key] . ' (nama mitra, brand, dan kode ruangan kembar)';
                } else {
                    $seen[$key] = $line;
                }
            }

            if ($problems) {
                $errors[] = "Baris {$line}: " . implode('; ', $problems) . '.';

                continue;
            }

            $rows[] = $data;
        }

        fclose($handle);

        if (! $rows && ! $errors) {
            $errors[] = 'Tidak ada baris data pada berkas.';
        }

        return ['rows' => $rows, 'errors' => $errors];
    }

    /** Isi templat CSV (titik koma, UTF-8 dengan BOM agar terbuka rapi di Excel). */
    public static function template(): string
    {
        $lines = [
            ['Nama Mitra', 'Brand', 'Kode Ruangan', 'Kategori', 'Lokasi', 'Terminal', 'Kontrak Mulai', 'Kontrak Berakhir'],
            ['PT Contoh Kopi Nusantara', 'Kopi Contoh', 'FB-01-02', 'F&B', 'Area keberangkatan, lantai 2', 'Domestic', '01/01/2026', '31/12/2027'],
            ['PT Contoh Busana', 'Busana Contoh', 'RT-21-05', 'Retail', 'Area kedatangan, lantai 1', 'International', '2026-03-01', '2028-02-29'],
        ];

        $out = "\xEF\xBB\xBF";
        foreach ($lines as $line) {
            $out .= implode(';', array_map(
                fn ($cell) => '"' . str_replace('"', '""', $cell) . '"',
                $line
            )) . "\r\n";
        }

        return $out;
    }

    private function stripBom(string $text): string
    {
        return str_starts_with($text, "\xEF\xBB\xBF") ? substr($text, 3) : $text;
    }

    private function detectDelimiter(string $headerLine): string
    {
        $best = ',';
        $bestCount = -1;

        foreach ([';', ',', "\t"] as $candidate) {
            $count = substr_count($headerLine, $candidate);

            if ($count > $bestCount) {
                $best = $candidate;
                $bestCount = $count;
            }
        }

        return $best;
    }

    /** @return array<string,int> kunci kolom => indeks kolom pada berkas */
    private function mapHeader(array $header): array
    {
        $map = [];

        foreach ($header as $index => $title) {
            $normalized = preg_replace('/[^a-z0-9]/', '', mb_strtolower(trim((string) $title)));

            foreach (self::COLUMNS as $key => $aliases) {
                if (! isset($map[$key]) && in_array($normalized, $aliases, true)) {
                    $map[$key] = $index;
                }
            }
        }

        return $map;
    }

    private function isEmpty(array $cells): bool
    {
        foreach ($cells as $cell) {
            if (trim((string) $cell) !== '') {
                return false;
            }
        }

        return true;
    }

    private function parseDate(string $value): ?string
    {
        foreach (self::DATE_FORMATS as $format) {
            $date = DateTime::createFromFormat('!' . $format, $value);
            $errors = DateTime::getLastErrors();

            // Tanggal mustahil (31/02/2026) menghasilkan peringatan, bukan galat.
            if ($date && (! $errors || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                return $date->format('Y-m-d');
            }
        }

        return null;
    }

    private static function label(string $key): string
    {
        return [
            'partner_name' => 'Nama Mitra',
            'brand' => 'Brand',
            'room_code' => 'Kode Ruangan',
            'category' => 'Kategori',
            'location' => 'Lokasi',
            'terminal' => 'Terminal',
            'contract_start' => 'Kontrak Mulai',
            'contract_end' => 'Kontrak Berakhir',
        ][$key];
    }
}
