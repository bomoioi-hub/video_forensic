<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AnalysisMethod extends Model
{
    protected $table = 'analysis_methods';

    protected $guarded = ['id'];

    protected $casts = ['is_required' => 'boolean'];
}
