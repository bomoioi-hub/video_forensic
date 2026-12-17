<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExtractedFrame extends Model
{
    protected $table = 'extracted_frames';

    protected $guarded = ['id'];

    protected $casts = ['is_bookmarked' => 'boolean'];

    public function job(): BelongsTo
    {
        return $this->belongsTo(AnalysisJob::class, 'analysis_job_id');
    }
}
