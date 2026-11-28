<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** PT (mitra induk). Satu PT punya banyak brand dan gerai (Partner). */
class Company extends Model
{
    protected $fillable = ['name'];

    protected static function booted(): void
    {
        // Ganti nama PT = nama pada semua gerainya ikut berubah.
        static::updated(function (Company $company) {
            if ($company->wasChanged('name')) {
                Partner::where('company_id', $company->id)->update(['partner_name' => $company->name]);
            }
        });
    }

    public function partners(): HasMany
    {
        return $this->hasMany(Partner::class);
    }

    /** Cari PT dengan nama sama (tanpa membedakan huruf besar/kecil), atau buat baru. */
    public static function findOrCreateByName(string $name): self
    {
        $name = trim(preg_replace('/\s+/', ' ', $name));

        return self::whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first()
            ?? self::create(['name' => $name]);
    }

    /** Boleh dihapus bila tidak punya gerai. */
    public function isEmpty(): bool
    {
        return ! $this->partners()->exists();
    }
}
