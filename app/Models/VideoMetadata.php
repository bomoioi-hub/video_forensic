<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VideoMetadata extends Model
{
    protected $table = 'video_metadata';

    protected $guarded = ['id'];

    protected $casts = ['summary' => 'array', 'raw' => 'array'];
}
