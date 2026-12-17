<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiModel extends Model
{
    protected $table = 'ai_models';

    protected $guarded = ['id'];

    protected $casts = ['manifest' => 'array', 'is_enabled' => 'boolean'];
}
