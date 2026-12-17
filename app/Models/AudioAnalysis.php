<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AudioAnalysis extends Model
{
    protected $table = 'audio_analysis';

    protected $guarded = ['id'];

    protected $casts = ['measurements' => 'array', 'sync' => 'array'];
}
