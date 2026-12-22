<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Needs one cron entry on the server: * * * * * php artisan schedule:run
Schedule::command('billing:sync')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('billing:remind')->dailyAt('08:00')->timezone('Africa/Dar_es_Salaam');
