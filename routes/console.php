<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('vfa:maintenance')->hourly()->withoutOverlapping();
