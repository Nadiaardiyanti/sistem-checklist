<?php

namespace App\Models;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Support\Period;

/**
 * Master mitra. Status kontrak dihitung otomatis dari tanggal mulai dan
 * tanggal berakhir, sehingga tidak perlu diisi manual.
 */
class Partner extends Model
{
    /** Mitra dengan sisa kontrak <= jumlah hari ini diberi status "akan berakhir". */
    public const SOON_DAYS = 30;

    public const STATUS_AKTIF = 'aktif';
    public const STATUS_AKAN_BERAKHIR = 'akan_berakhir';
    public const STATUS_BERAKHIR = 'berakhir';
    public const STATUS_BELUM_MULAI = 'belum_mulai';
    public const STATUS_NONAKTIF = 'nonaktif';

    public const STATUS_LABELS = [
        self::STATUS_AKTIF => 'Aktif',
        self::STATUS_AKAN_BERAKHIR => 'Akan berakhir',
        self::STATUS_BERAKHIR => 'Berakhir',
        self::STATUS_BELUM_MULAI => 'Belum mulai',
        self::STATUS_NONAKTIF => 'Nonaktif',
    ];

    /** Kelas Tailwind untuk lencana status. */
    public const STATUS_BADGES = [
        self::STATUS_AKTIF => 'bg-green-100 text-green-800 ring-green-600/20',
        self::STATUS_AKAN_BERAKHIR => 'bg-yellow-100 text-yellow-800 ring-yellow-600/20',
        self::STATUS_BERAKHIR => 'bg-red-100 text-red-800 ring-red-600/20',
        self::STATUS_BELUM_MULAI => 'bg-blue-100 text-blue-800 ring-blue-600/20',
        self::STATUS_NONAKTIF => 'bg-gray-200 text-gray-700 ring-gray-500/20',
    ];

    /**
     * Kategori baku mitra. Kode ruangan diawali singkatan kategori,
     * misalnya FB-01-02 untuk Food & Beverages.
     */
    public const CATEGORIES = [
        'F&B' => ['label' => 'Food & Beverages (F&B)', 'prefix' => 'FB'],
        'Duty Free' => ['label' => 'Duty Free', 'prefix' => 'DF'],
        'Retail' => ['label' => 'Retail', 'prefix' => 'RT'],
        'Services' => ['label' => 'Services', 'prefix' => 'SV'],
        'Lounge' => ['label' => 'Lounge', 'prefix' => 'LO'],
        'UMKM' => ['label' => 'UMKM', 'prefix' => 'UM'],
    ];

    /** Status inspeksi sebuah bulan pada rekap tahunan. */
    public const MONTH_DONE = 'sudah';
    public const MONTH_MISSED = 'terlewat';
    public const MONTH_CURRENT = 'berjalan';
    public const MONTH_UPCOMING = 'akan';
    public const MONTH_OUTSIDE = 'luar';

    public const MONTH_LABELS = [
        self::MONTH_DONE => 'Sudah diinspeksi',
        self::MONTH_MISSED => 'Belum diinspeksi (terlewat)',
        self::MONTH_CURRENT => 'Bulan ini, belum diinspeksi',
        self::MONTH_UPCOMING => 'Akan datang',
        self::MONTH_OUTSIDE => 'Di luar masa kontrak',
    ];

    protected $fillable = [
        'company_id',
        'partner_name',
        'brand',
        'room_code',
        'category',
        'location',
        'terminal',
        'contract_start',
        'contract_end',
    ];

    protected static function booted(): void
    {
        // Nama PT disimpan di tabel companies. Mengisi partner_name saja sudah cukup:
        // PT dicari atau dibuat otomatis, lalu nama pada gerai diselaraskan.
        static::saving(function (Partner $partner) {
            if (! $partner->company_id || $partner->isDirty('partner_name')) {
                $company = Company::findOrCreateByName((string) $partner->partner_name);
                $partner->company_id = $company->id;
                $partner->partner_name = $company->name;
            }
        });

        // PT yang sudah tidak punya gerai dibersihkan.
        static::saved(function (Partner $partner) {
            if ($partner->wasChanged('company_id') && ($old = $partner->getOriginal('company_id'))) {
                Company::whereKey($old)->whereDoesntHave('partners')->delete();
            }
        });

        static::deleted(function (Partner $partner) {
            Company::whereKey($partner->company_id)->whereDoesntHave('partners')->delete();
        });
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    protected function casts(): array
    {
        return [
            'contract_start' => 'date',
            'contract_end' => 'date',
            'archived_at' => 'datetime',
        ];
    }

    public function inspections(): HasMany
    {
        return $this->hasMany(Inspection::class);
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /** Status gabungan: nonaktif > belum mulai > berakhir > akan berakhir > aktif. */
    public function statusKey(?CarbonInterface $today = null): string
    {
        if ($this->isArchived()) {
            return self::STATUS_NONAKTIF;
        }

        $today = ($today ?? Carbon::today())->copy()->startOfDay();

        if ($today->lt($this->contract_start)) {
            return self::STATUS_BELUM_MULAI;
        }

        if ($today->gt($this->contract_end)) {
            return self::STATUS_BERAKHIR;
        }

        if ($today->diffInDays($this->contract_end) <= self::SOON_DAYS) {
            return self::STATUS_AKAN_BERAKHIR;
        }

        return self::STATUS_AKTIF;
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->statusKey()];
    }

    public function statusBadge(): string
    {
        return self::STATUS_BADGES[$this->statusKey()];
    }

    /** Sisa hari kontrak (negatif bila sudah berakhir). */
    public function daysLeft(?CarbonInterface $today = null): int
    {
        $today = ($today ?? Carbon::today())->copy()->startOfDay();

        return (int) $today->diffInDays($this->contract_end, false);
    }

    /** Mitra hanya bisa dipilih untuk inspeksi bila tidak nonaktif dan kontraknya mencakup periode. */
    public function isEligibleForPeriod(string $period): bool
    {
        if ($this->isArchived()) {
            return false;
        }

        [$start, $end] = self::periodRange($period);

        return $this->contract_start->lte($end) && $this->contract_end->gte($start);
    }

    /** Tebak kategori dari awalan kode ruangan (FB-01-02 -> F&B). Null bila tidak dikenali. */
    public static function categoryFromCode(?string $roomCode): ?string
    {
        $prefix = strtoupper(trim(explode('-', (string) $roomCode)[0]));

        foreach (self::CATEGORIES as $category => $meta) {
            if ($meta['prefix'] === $prefix) {
                return $category;
            }
        }

        return $prefix === 'UMKM' ? 'UMKM' : null;
    }

    /**
     * Status 12 bulan pada suatu tahun, menyesuaikan masa kontrak.
     *
     * @param  array<string, mixed>  $doneByPeriod  kunci = periode (YYYY-MM) yang sudah diinspeksi
     * @return array<int, array{month:int,period:string,name:string,state:string}>
     */
    public function monthStates(int $year, array $doneByPeriod, ?CarbonInterface $today = null): array
    {
        $today = ($today ?? Carbon::today())->copy()->startOfDay();
        $thisMonth = $today->copy()->startOfMonth();
        $result = [];

        for ($m = 1; $m <= 12; $m++) {
            $start = Carbon::create($year, $m, 1)->startOfDay();
            $end = $start->copy()->endOfMonth()->startOfDay();
            $period = sprintf('%04d-%02d', $year, $m);

            $inContract = $this->contract_start->lte($end) && $this->contract_end->gte($start);

            if (isset($doneByPeriod[$period])) {
                $state = self::MONTH_DONE;
            } elseif (! $inContract || ($this->isArchived() && $start->gt($this->archived_at->copy()->startOfDay()))) {
                $state = self::MONTH_OUTSIDE;
            } elseif ($start->lt($thisMonth)) {
                $state = self::MONTH_MISSED;
            } elseif ($start->eq($thisMonth)) {
                $state = self::MONTH_CURRENT;
            } else {
                $state = self::MONTH_UPCOMING;
            }

            $result[] = [
                'month' => $m,
                'period' => $period,
                'name' => Period::SHORT[$m],
                'state' => $state,
            ];
        }

        return $result;
    }

    /** Boleh dihapus permanen hanya bila belum pernah diinspeksi. */
    public function canBeDeleted(): bool
    {
        return ! $this->inspections()->exists();
    }

    /** Mitra yang kontraknya mencakup sebagian atau seluruh periode (YYYY-MM) dan tidak nonaktif. */
    public function scopeEligibleForPeriod(Builder $query, string $period): Builder
    {
        [$start, $end] = self::periodRange($period);

        return $query
            ->whereNull('archived_at')
            ->whereDate('contract_start', '<=', $end->toDateString())
            ->whereDate('contract_end', '>=', $start->toDateString());
    }

    /** Filter berdasarkan status gabungan (sama dengan statusKey, tetapi di tingkat SQL). */
    public function scopeWithStatus(Builder $query, ?string $status): Builder
    {
        $today = Carbon::today()->toDateString();
        $soon = Carbon::today()->addDays(self::SOON_DAYS)->toDateString();

        return match ($status) {
            self::STATUS_NONAKTIF => $query->whereNotNull('archived_at'),
            self::STATUS_BELUM_MULAI => $query->whereNull('archived_at')
                ->whereDate('contract_start', '>', $today),
            self::STATUS_BERAKHIR => $query->whereNull('archived_at')
                ->whereDate('contract_end', '<', $today),
            self::STATUS_AKAN_BERAKHIR => $query->whereNull('archived_at')
                ->whereDate('contract_start', '<=', $today)
                ->whereDate('contract_end', '>=', $today)
                ->whereDate('contract_end', '<=', $soon),
            self::STATUS_AKTIF => $query->whereNull('archived_at')
                ->whereDate('contract_start', '<=', $today)
                ->whereDate('contract_end', '>', $soon),
            default => $query,
        };
    }

    /** @return array{0: Carbon, 1: Carbon} awal dan akhir bulan */
    public static function periodRange(string $period): array
    {
        $start = Carbon::createFromFormat('!Y-m', $period)->startOfMonth();

        return [$start, $start->copy()->endOfMonth()->startOfDay()];
    }
}
