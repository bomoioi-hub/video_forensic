<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EvidenceHash extends Model
{
    public $timestamps = false;

    protected $table = 'evidence_hashes';

    protected $guarded = ['id'];

    protected $casts = ['matches' => 'boolean', 'computed_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
