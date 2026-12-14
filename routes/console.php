<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('nara:autoclean')->hourly()->withoutOverlapping();
Schedule::command('print:work --once')->everyMinute()->withoutOverlapping();
