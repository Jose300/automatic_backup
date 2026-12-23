<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Evaluar y ejecutar respaldos programados de bases de datos cada minuto
Schedule::command('backups:run-scheduled')
    ->everyMinute()
    ->withoutOverlapping(30);
