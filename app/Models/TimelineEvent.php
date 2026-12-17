<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TimelineEvent extends Model
{
    protected $table = 'forensic_timeline';

    protected $guarded = ['id'];
}
