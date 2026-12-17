<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AnalysisResult extends Model
{
    protected $table = 'analysis_results';

    protected $guarded = ['id'];

    protected $casts = ['parameters' => 'array', 'measurements' => 'array', 'charts' => 'array'];

    public function method(): BelongsTo
    {
        return $this->belongsTo(AnalysisMethod::class, 'analysis_method_id');
    }
}
