<?php

namespace App\Services;

use App\Models\ChecklistTemplateItem;
use App\Models\ChecklistTemplateRemoval;

/**
 * Template checklist = template dasar (config/inspection_checklist.php)
 * ditambah kriteria/bagian tambahan yang sudah disetujui Admin.
 *
 * Bentuk keluaran sama dengan config:
 *   [['code' => 'A', 'name' => '...', 'items' => [['code' => 'A1', 'criteria' => '...'], ...]], ...]
 */
class ChecklistTemplate
{
    /** @return array<int, array{code:string,name:string,items:array<int,array{code:?string,criteria:string}>}> */
    public static function sections(bool $includeRemoved = false): array
    {
        $sections = [];

        foreach (config('inspection_checklist', []) as $section) {
            $sections[$section['code']] = [
                'code' => $section['code'],
                'name' => $section['name'],
                'items' => array_values($section['items']),
            ];
        }

        $extras = ChecklistTemplateItem::query()
            ->orderBy('id')
            ->get();

        foreach ($extras as $extra) {
            $sections[$extra->section_code] ??= [
                'code' => $extra->section_code,
                'name' => $extra->section_name,
                'items' => [],
            ];

            $sections[$extra->section_code]['items'][] = [
                'code' => $extra->code,
                'criteria' => $extra->criteria,
                'addition' => true,
            ];
        }

        if (! $includeRemoved) {
            foreach (ChecklistTemplateRemoval::all() as $removal) {
                if ($removal->code === null) {
                    unset($sections[$removal->section_code]);

                    continue;
                }

                if (isset($sections[$removal->section_code])) {
                    $sections[$removal->section_code]['items'] = array_values(array_filter(
                        $sections[$removal->section_code]['items'],
                        fn ($item) => ($item['code'] ?? null) !== $removal->code
                    ));
                }
            }
        }

        return array_values($sections);
    }

    /** @return array{code:string,name:string,items:array}|null */
    public static function section(string $code, bool $includeRemoved = false): ?array
    {
        foreach (self::sections($includeRemoved) as $section) {
            if (strcasecmp($section['code'], $code) === 0) {
                return $section;
            }
        }

        return null;
    }

    /** Kode kriteria berikutnya pada suatu bagian: angka tertinggi yang ada + 1 (mis. C16 setelah C15). */
    public static function nextItemCode(string $sectionCode): string
    {
        // Kode yang pernah dipakai (termasuk yang disembunyikan) tidak dipakai ulang.
        $section = self::section($sectionCode, true);
        $prefix = $section['code'] ?? $sectionCode;

        $max = 0;

        foreach ($section['items'] ?? [] as $item) {
            $code = (string) ($item['code'] ?? '');

            if (preg_match('/^' . preg_quote($prefix, '/') . '(\d+)$/i', $code, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }

        return $prefix . ($max + 1);
    }
}
