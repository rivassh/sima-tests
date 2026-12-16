<?php

namespace App\Modules\ATS\Models;

use Illuminate\Database\Eloquent\Model;

class ShortlistItem extends Model
{
    protected $table = 'ats_shortlist_items';
    protected $primaryKey = 'id';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'shortlist_id',
        'candidate_id',
        'rank',
        'overall_score',
        'rationale',
        'verdicts',
    ];

    protected $casts = [
        'verdicts' => 'array',
    ];

    public function shortlist()
    {
        return $this->belongsTo(Shortlist::class);
    }

    public function candidate()
    {
        return $this->belongsTo(\App\Models\Candidate::class, 'candidate_id');
    }
}
