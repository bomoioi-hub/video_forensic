<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeepfakeAnalysis extends Model
{
    protected $table = 'deepfake_analysis';

    protected $guarded = ['id'];

    protected $casts = ['parameters' => 'array', 'scores' => 'array'];

    public function model(): BelongsTo
    {
        return $this->belongsTo(AiModel::class, 'ai_model_id');
    }
}
