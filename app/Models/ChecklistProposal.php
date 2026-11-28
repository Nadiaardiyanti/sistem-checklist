<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Usulan penambahan kriteria atau bagian checklist, menunggu keputusan Admin. */
class ChecklistProposal extends Model
{
    public const TYPE_CRITERIA = 'criteria';
    public const TYPE_SECTION = 'section';

    public const STATUS_MENUNGGU = 'menunggu';
    public const STATUS_DISETUJUI = 'disetujui';
    public const STATUS_DITOLAK = 'ditolak';

    public const STATUS_LABELS = [
        self::STATUS_MENUNGGU => 'Menunggu',
        self::STATUS_DISETUJUI => 'Disetujui',
        self::STATUS_DITOLAK => 'Ditolak',
    ];

    public const STATUS_BADGES = [
        self::STATUS_MENUNGGU => 'bg-yellow-100 text-yellow-800 ring-yellow-600/20',
        self::STATUS_DISETUJUI => 'bg-green-100 text-green-800 ring-green-600/20',
        self::STATUS_DITOLAK => 'bg-red-100 text-red-800 ring-red-600/20',
    ];

    protected $fillable = [
        'type',
        'section_code',
        'section_name',
        'criteria',
        'reason',
        'status',
        'inspection_id',
        'proposed_by',
        'decided_by',
        'decided_at',
        'decision_note',
    ];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    public function proposer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proposed_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function inspection(): BelongsTo
    {
        return $this->belongsTo(Inspection::class);
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_MENUNGGU;
    }
}
