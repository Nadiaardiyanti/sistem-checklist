<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Tambahan template checklist yang sudah disetujui Admin. */
class ChecklistTemplateItem extends Model
{
    protected $fillable = [
        'section_code',
        'section_name',
        'code',
        'criteria',
        'sort_order',
    ];
}
