<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UploadSession extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['meta' => 'array'];

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function case(): BelongsTo
    {
        return $this->belongsTo(ForensicCase::class, 'case_id');
    }

    public function path(): string
    {
        return 'tmp/uploads/'.$this->uuid.'.part';
    }
}
