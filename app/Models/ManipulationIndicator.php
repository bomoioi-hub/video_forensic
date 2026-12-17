<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ManipulationIndicator extends Model
{
    public const SEVERITIES = ['info' => 'Informasi', 'low' => 'Rendah', 'medium' => 'Sedang', 'high' => 'Tinggi'];

    public const DOMAINS = ['visual' => 'Visual', 'audio' => 'Audio', 'metadata' => 'Metadata', 'deepfake' => 'Deepfake'];

    protected $table = 'manipulation_indicators';

    protected $guarded = ['id'];

    protected $casts = ['metrics' => 'array'];

    public function method(): BelongsTo
    {
        return $this->belongsTo(AnalysisMethod::class, 'analysis_method_id');
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(AnalysisJob::class, 'analysis_job_id');
    }
}
