<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Kriteria atau bagian standar yang disembunyikan dari template oleh Admin. */
class ChecklistTemplateRemoval extends Model
{
    protected $fillable = ['section_code', 'code', 'label', 'removed_by'];
}
